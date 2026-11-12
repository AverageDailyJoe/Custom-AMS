#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# Migrasi database AMS ke Neon (PostgreSQL terkelola)
#
#   ./migrate-db-to-neon.sh --dump ams-2026-11-12-1008.dump --neon "postgresql://..."
#
# Langkah:
#   1. verifikasi dump
#   2. cek koneksi Neon
#   3. restore dengan --no-owner --no-acl (Neon tidak punya superuser)
#   4. verifikasi jumlah baris antar sumber & tujuan
#
# Aman diulang: bila database tujuan sudah berisi data, skrip berhenti kecuali
# diberi --force (yang akan mengosongkan objek milik aplikasi lebih dulu).
# ---------------------------------------------------------------------------
set -euo pipefail

DUMP=""
NEON_URL=""
NEON_FILE=""
FORCE=false
SKIP_VERIFY=false
SOURCE_URL=""

usage() {
  cat <<'EOF'
Penggunaan:
  ./migrate-db-to-neon.sh --dump <file.dump> --neon <connection-string> [opsi]

Opsi:
  --dump <path>      Dump format custom hasil pg_dump -Fc
  --neon-file <path> Baca connection string dari file (lebih aman: password
                     tidak muncul di daftar proses `ps`)
  --neon <url>       Connection string Neon, mis.
                     postgresql://user:pass@ep-xxx.aws.neon.tech/neondb?sslmode=require
  --force            Lanjut walau database tujuan sudah berisi data
  --skip-verify      Lewati verifikasi jumlah baris
  --source <url>     Connection string database SUMBER (opsional). Bila diisi,
                     jumlah baris tiap tabel dibandingkan sumber vs tujuan.
  -h, --help         Tampilkan bantuan ini

Contoh:
  ./migrate-db-to-neon.sh \
      --dump ~/backup-ams/ams-2026-11-12-1008.dump \
      --neon "postgresql://ams:PASS@ep-xxx.ap-southeast-1.aws.neon.tech/ams?sslmode=require"
EOF
}

while [ $# -gt 0 ]; do
  case "$1" in
    --dump)        DUMP="$2"; shift 2 ;;
    --neon)        NEON_URL="$2"; shift 2 ;;
    --neon-file)   NEON_FILE="$2"; shift 2 ;;
    --force)       FORCE=true; shift ;;
    --skip-verify) SKIP_VERIFY=true; shift ;;
    --source)      SOURCE_URL="$2"; shift 2 ;;
    -h|--help)     usage; exit 0 ;;
    *) echo "Opsi tidak dikenal: $1"; usage; exit 1 ;;
  esac
done

[ -n "$NEON_FILE" ] && [ -z "$NEON_URL" ] && NEON_URL=$(cat "$NEON_FILE")

[ -n "$DUMP" ]     || { echo "ERROR: --dump wajib"; usage; exit 1; }
[ -n "$NEON_URL" ] || { echo "ERROR: --neon wajib"; usage; exit 1; }
[ -f "$DUMP" ]     || { echo "ERROR: dump tidak ditemukan: $DUMP"; exit 1; }

for bin in pg_restore psql; do
  command -v "$bin" >/dev/null 2>&1 || {
    echo "ERROR: '$bin' tidak ditemukan. Pasang postgresql-client."
    exit 1
  }
done

# Jangan pernah mencetak connection string utuh (mengandung password)
mask_url() { echo "$1" | sed -E 's#(://[^:]+:)[^@]+(@)#\1***\2#'; }

echo "=============================================================="
echo " Migrasi database AMS ke Neon"
echo "=============================================================="
echo "Dump   : $DUMP ($(du -h "$DUMP" | cut -f1))"
echo "Tujuan : $(mask_url "$NEON_URL")"
echo

# --- 1. verifikasi dump -----------------------------------------------------
echo "[1/4] Memeriksa dump..."
pg_restore --list "$DUMP" > /dev/null || { echo "ERROR: dump tidak valid"; exit 1; }
TABLES=$(pg_restore --list "$DUMP" | grep -c "TABLE DATA" || true)
echo "      OK — $TABLES tabel berisi data"

# --- 2. cek koneksi Neon ----------------------------------------------------
echo "[2/4] Menguji koneksi ke Neon..."
SERVER_VER=$(psql "$NEON_URL" -tAc "show server_version;" 2>&1) || {
  echo "ERROR: tidak bisa terhubung ke Neon:"
  echo "$SERVER_VER"
  echo
  echo "Periksa:"
  echo "  - connection string benar (host, user, password, dbname)"
  echo "  - parameter ?sslmode=require ada"
  echo "  - project Neon tidak dalam keadaan suspended"
  exit 1
}
echo "      OK — PostgreSQL $SERVER_VER"

DB_NAME=$(psql "$NEON_URL" -tAc "select current_database();")
echo "      Database: $DB_NAME"

# --- 3. cek apakah tujuan sudah berisi data --------------------------------
EXISTING=$(psql "$NEON_URL" -tAc "
  select count(*) from information_schema.tables
  where table_schema='public' and table_type='BASE TABLE';")

if [ "$EXISTING" -gt 0 ] && [ "$FORCE" != "true" ]; then
  echo
  echo "PERINGATAN: database tujuan sudah punya $EXISTING tabel."
  echo "            Gunakan --force untuk menimpa, atau pakai database kosong."
  exit 1
fi

if [ "$EXISTING" -gt 0 ] && [ "$FORCE" = "true" ]; then
  echo "      --force: menghapus schema public lebih dulu..."
  psql "$NEON_URL" -q -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;" \
    || { echo "ERROR: gagal mengosongkan schema"; exit 1; }
fi

# --- 4. restore -------------------------------------------------------------
echo "[3/4] Restore ke Neon (bisa memakan waktu beberapa menit)..."
set +e
RESTORE_LOG=$(pg_restore \
  --dbname "$NEON_URL" \
  --no-owner \
  --no-acl \
  --no-comments \
  --verbose \
  "$DUMP" 2>&1)
RESTORE_CODE=$?
set -e

# pg_restore mengembalikan non-zero untuk peringatan kecil (mis. role tidak ada).
# Yang penting: tidak ada "ERROR:" yang fatal.
ERRORS=$(echo "$RESTORE_LOG" | grep -c "^pg_restore: error:" || true)

if [ "$ERRORS" -gt 0 ]; then
  echo "      Ada $ERRORS error. Cuplikan:"
  echo "$RESTORE_LOG" | grep "^pg_restore: error:" | head -10 | sed 's/^/        /'
  echo
  echo "      Beberapa error bisa diabaikan (mis. 'role does not exist' karena"
  echo "      --no-owner sudah dipakai). Lanjut ke verifikasi..."
else
  echo "      OK — tanpa error"
fi

# --- 5. verifikasi ----------------------------------------------------------
if [ "$SKIP_VERIFY" != "true" ]; then
  echo "[4/4] Verifikasi jumlah baris..."

  # daftar tabel aplikasi (bukan tabel internal Neon/pg)
  TABLES_LIST="assets checkouts tickets users locations categories asset_models
               pengajuan_asets dispose_asets berita_acaras asset_maintenance_logs
               notifications sessions cache jobs"

  # pg_restore --list tidak menyertakan jumlah baris. Kolom di bawah adalah
  # jumlah baris di TUJUAN; bila --source diberikan, hasilnya dibandingkan.
  printf "      %-30s %12s  %s\n" "TABEL" "BARIS" "STATUS"
  printf "      %-30s %12s  %s\n" "------------------------------" "------------" "------"

  for t in $TABLES_LIST; do
    NEON_N=$(psql "$NEON_URL" -tAc "select count(*) from public.$t;" 2>/dev/null || echo "")

    if [ -z "$NEON_N" ]; then
      printf "      %-30s %12s  %s\n" "$t" "-" "tidak ada"
      continue
    fi

    if [ "$NEON_N" -gt 0 ] 2>/dev/null; then
      printf "      %-30s %12s  %s\n" "$t" "$NEON_N" "OK"
    else
      printf "      %-30s %12s  %s\n" "$t" "$NEON_N" "(0 baris)"
    fi
  done

  # Bandingkan dengan database SUMBER bila disediakan
  if [ -n "$SOURCE_URL" ]; then
    echo
    echo "      Membandingkan dengan database sumber..."
    MISMATCH=0
    VOLATILE=" sessions cache cache_locks jobs job_batches failed_jobs "

    for t in $TABLES_LIST; do
      SRC_N=$(psql "$SOURCE_URL" -tAc "select count(*) from public.$t;" 2>/dev/null || echo "")
      DST_N=$(psql "$NEON_URL" -tAc "select count(*) from public.$t;" 2>/dev/null || echo "")

      if [ -z "$SRC_N" ] || [ -z "$DST_N" ]; then
        continue
      fi

      if [ "$SRC_N" = "$DST_N" ]; then
        continue
      fi

      # Tabel volatil (session/cache/queue) memang berubah terus — bukan indikasi
      # kegagalan migrasi, jadi hanya dicatat sebagai catatan.
      case "$VOLATILE" in
        *" $t "*)
          echo "        catatan: $t berubah (sumber=$SRC_N, tujuan=$DST_N) — tabel volatil, diabaikan"
          ;;
        *)
          echo "        BEDA: $t (sumber=$SRC_N, tujuan=$DST_N)"
          MISMATCH=$((MISMATCH + 1))
          ;;
      esac
    done
    if [ "$MISMATCH" -eq 0 ]; then
      echo "        Semua tabel cocok."
    else
      echo "        $MISMATCH tabel TIDAK cocok."
    fi
  fi

  echo
  echo "      Total baris tabel inti:"
  psql "$NEON_URL" -tAc "
    select 'assets=' || (select count(*) from assets)
        || ' checkouts=' || (select count(*) from checkouts)
        || ' tickets=' || (select count(*) from tickets)
        || ' users=' || (select count(*) from users)
        || ' pengajuan=' || (select count(*) from pengajuan_asets);"
fi

echo
echo "=============================================================="
echo " SELESAI"
echo "=============================================================="
echo
echo "Langkah berikutnya:"
echo "  1. Set di .env aplikasi:"
echo "       DB_HOST=<host-neon>"
echo "       DB_DATABASE=$DB_NAME"
echo "       DB_USERNAME=<user-neon>"
echo "       DB_PASSWORD=<password-neon>"
echo "       DB_SSLMODE=require"
echo "  2. Pastikan tidak ada migrasi tertunda:"
echo "       php artisan migrate:status"
echo "  3. Uji aplikasi: login, buka aset, buat tiket"
echo
echo "CATATAN: Neon tidak punya superuser. Bila ada error 'must be owner of',"
echo "         objek tersebut dibuat dengan --no-owner sehingga aman diabaikan."

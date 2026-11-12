# Langkah Migrasi: VPS → Neon + R2 + Cloud Run

Panduan operasional. Untuk arsitektur & alasan, lihat [CLOUD-RUN.md](CLOUD-RUN.md).
Status pengerjaan: [../TODO_ServerlessMigration.md](../TODO_ServerlessMigration.md).

---

## Prasyarat

| Item | Cara cek |
|---|---|
| Backup DB + lampiran | `ls -lh ~/backup-ams/` |
| `psql` & `pg_restore` lokal | `psql --version` |
| PHP + Composer | `php -v` |
| Podman/Docker | `podman --version` |

---

## BAGIAN 1 — Neon (database)

### 1.1 Buat project Neon

1. Daftar di https://console.neon.tech (gratis, tanpa kartu kredit)
2. **New Project**
   - Region: **Asia Pacific (Singapore)** — terdekat dengan Jakarta
   - PostgreSQL version: **17** (atau 18 bila tersedia)
   - Database name: `ams`
3. Salin **Connection string** dari dashboard, bentuknya:

```
postgresql://ams_owner:PASSWORD@ep-cool-name-123456.ap-southeast-1.aws.neon.tech/ams?sslmode=require
```

> Simpan password-nya. Neon hanya menampilkan sekali.

### 1.2 Restore dump

```bash
cd ~/Dokumen/.../ams/deploy

./migrate-db-to-neon.sh \
  --dump ~/backup-ams/ams-2026-11-12-1008.dump \
  --neon "postgresql://ams_owner:PASSWORD@ep-xxx.ap-southeast-1.aws.neon.tech/ams?sslmode=require"
```

Skrip akan:
- memverifikasi dump bisa dibaca
- menguji koneksi Neon
- restore dengan `--no-owner --no-acl`
- membandingkan jumlah baris per tabel

**Keluaran yang diharapkan** (angka sesuai data Anda):

```
assets=250 checkouts=242 tickets=11 users=3 pengajuan=36
```

### 1.3 Verifikasi manual

```bash
psql "postgresql://..." -c "select count(*) from assets;"
psql "postgresql://..." -c "select count(*) from checkouts;"
```

### 1.4 Catatan Neon

| Hal | Keterangan |
|---|---|
| Superuser | Tidak ada. Karena itu `--no-owner --no-acl` |
| SSL | **Wajib**. `DB_SSLMODE=require` |
| Scale-to-zero | Compute tidur saat idle → query pertama bisa ~1 detik |
| Ekstensi | Hanya `plpgsql` di DB Anda — aman |
| Versi | Dump dari PG 18 → Neon PG 17 umumnya aman (tabel biasa) |

---

## BAGIAN 2 — Cloudflare R2 (lampiran)

### 2.1 Buat bucket

1. Cloudflare Dashboard → **R2** → **Create bucket**
   - Name: `ams-attachments`
   - Location: **APAC**
2. Buka bucket → **Settings** → catat **S3 API endpoint**:

```
https://<account-id>.r2.cloudflarestorage.com
```

### 2.2 Buat API token

1. R2 → **Manage R2 API Tokens** → **Create API token**
2. Permission: **Object Read & Write**
3. Bucket: `ams-attachments` saja (least privilege)
4. Simpan **Access Key ID** dan **Secret Access Key**

### 2.3 Set env di aplikasi

Tambahkan ke `.env` (jangan commit):

```env
PUBLIC_DISK_DRIVER=s3
LIVEWIRE_TEMP_DISK=s3

AWS_ACCESS_KEY_ID=<access-key-id>
AWS_SECRET_ACCESS_KEY=<secret>
AWS_DEFAULT_REGION=auto
AWS_BUCKET=ams-attachments
AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
AWS_USE_PATH_STYLE_ENDPOINT=true
```

> `AWS_DEFAULT_REGION=auto` khusus R2. `AWS_USE_PATH_STYLE_ENDPOINT=true` wajib
> untuk R2.

### 2.4 Uji koneksi sebelum menyalin

```bash
php artisan tinker --execute="
  \$d = Storage::disk('s3');
  \$d->put('uji.txt', 'halo');
  echo \$d->exists('uji.txt') ? 'R2 OK' : 'R2 GAGAL';
  \$d->delete('uji.txt');
"
```

### 2.5 Salin 61 file lampiran

```bash
# lihat rencana dulu
php artisan ams:storage-sync --dry-run

# eksekusi
php artisan ams:storage-sync
```

Keluaran yang diharapkan:

```
Disalin              | 61
Dilewati (sudah ada) | 0
Gagal                | 0
Total ukuran         | 41 MB
Verifikasi: semua 61 file ada di tujuan.
```

Ulangi perintah yang sama bila ada yang gagal — file yang sudah ada dilewati.

### 2.6 Verifikasi isi bucket

```bash
php artisan tinker --execute="
  \$files = Storage::disk('s3')->allFiles();
  echo count(\$files) . ' file di R2' . PHP_EOL;
  echo Storage::disk('s3')->url(\$files[0] ?? '') . PHP_EOL;
"
```

---

## BAGIAN 3 — Uji sebelum deploy

### 3.1 Kembalikan ke mode lokal bila perlu

```env
PUBLIC_DISK_DRIVER=local   # VPS tetap jalan seperti biasa
```

### 3.2 Uji mode R2 di lokal

```env
PUBLIC_DISK_DRIVER=s3
DB_HOST=<neon-host>
```

Lalu:

```bash
php artisan optimize:clear
php artisan serve
```

Uji:
1. Login
2. Buka **Aset** → lihat lampiran
3. **Upload JPG >5 MB** → cek muncul di R2
4. Cetak **PDF serah terima** yang memuat foto
5. Buat **tiket baru**

### 3.3 Kembalikan .env VPS

Setelah uji, kembalikan `PUBLIC_DISK_DRIVER=local` dan `DB_HOST` semula,
lalu `php artisan optimize`.

---

## BAGIAN 4 — Deploy Cloud Run

Lihat [CLOUD-RUN.md](CLOUD-RUN.md) bagian 3–6.

---

## Rollback cepat

| Situasi | Tindakan |
|---|---|
| Neon bermasalah | `pg_restore -d ams_prod --no-owner --no-acl ams-*.dump` di VPS |
| R2 bermasalah | `PUBLIC_DISK_DRIVER=local` + `tar -xzf storage-public-*.tar.gz -C storage/app` |
| Cloud Run bermasalah | Arahkan DNS ke IP VPS, nyalakan VPS |

**Jangan hapus VPS** sampai Cloud Run stabil 1–2 minggu.

---

## Checklist

- [ ] Project Neon dibuat, connection string disimpan
- [ ] Dump di-restore, jumlah baris cocok
- [ ] Bucket R2 dibuat, token API dibuat
- [ ] `ams:storage-sync --dry-run` menunjukkan 61 file
- [ ] `ams:storage-sync` selesai tanpa gagal
- [ ] Verifikasi 61 file ada di R2
- [ ] Uji 5 skenario di mode R2 + Neon
- [ ] Image Docker dibuild & diuji lokal
- [ ] Deploy Cloud Run
- [ ] Pantau 1–2 minggu

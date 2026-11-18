# TODO — Migrasi AMS ke Serverless Container

Status: **dalam persiapan** · Dimulai 12 Nov 2026
Target: Google Cloud Run + Neon (PostgreSQL) + Cloudflare R2 (object storage)

---

## 0. Catatan jujur sebelum mulai

> "Serverless" **bukan** berarti lebih sedikit infra. Ia memindahkan beban:
> dari *mengurus 1 VPS* menjadi *mengurus 5–6 layanan kecil*.

| | VPS sekarang | Serverless |
|---|---|---|
| Komponen | 1 server | Cloud Run + Artifact Registry + Neon + R2 + Secret Manager + Scheduler |
| Disk permanen | ✅ ada | ❌ tidak ada (harus eksternal) |
| Backup | manual | otomatis (Neon PITR) |
| Cold start | tidak ada | 3–5 detik saat idle |
| Biaya | Rp ~75–150rb/bln | ~$0 (free tier) |
| Debugging | SSH + `tail -f` | Cloud Logging |

**Kesimpulan:** layak dicoba untuk menekan biaya, tapi VPS tidak dihapus sampai
Cloud Run terbukti stabil 1–2 minggu.

---

## 1. Infra Stack

| # | Komponen | Fungsi | Status |
|---|---|---|---|
| 1 | **Cloud Run** | Compute container AMS | ⬜ belum |
| 2 | **Artifact Registry** | Registry image Docker | ⬜ belum |
| 3 | **Neon** | PostgreSQL terkelola | ⬜ belum |
| 4 | **Cloudflare R2** | Object storage lampiran | ⬜ belum |
| 5 | **Secret Manager** | APP_KEY, DB_PASSWORD, AWS_SECRET | ⬜ belum |
| 6 | **Cloud Scheduler** | Cron SLA `/internal/cron/sla` | ⬜ belum |
| 7 | Cloudflare DNS/TLS/WAF | `gtkportal.my.id` | ✅ sudah |
| 8 | healthchecks.io | Dead-man's switch | ✅ sudah |
| 9 | Cloud Logging | Log aplikasi (stderr) | otomatis |
| 10 | GitHub Actions | CI/CD (opsional) | ⬜ opsional |
| 11 | **Disk `public` → R2** | Jembatan app ↔ R2 | ⬜ belum |

---

## 2. Tahap A — Persiapan kode (aman, VPS tetap jalan)

Tujuan: satu kode yang bisa jalan di **VPS (local disk)** maupun **Cloud Run (R2)**,
dipilih lewat env. Tidak ada perubahan perilaku selama env belum diganti.

- [x] **A1.** Tambah paket `league/flysystem-aws-s3-v3` ✅
  - Prasyarat driver `s3` di Laravel
  - Tanpa ini: `Class "AwsS3V3Adapter" not found`

- [x] **A2.** Disk `public` bisa dialihkan lewat env ✅
  ```env
  PUBLIC_DISK_DRIVER=local   # VPS (default, perilaku sekarang)
  PUBLIC_DISK_DRIVER=s3      # Cloud Run
  ```
  - `config/filesystems.php`: driver & root mengikuti env
  - **Jangan** mengubah nama disk — 12 field upload memakai `->disk('public')`

- [x] **A3.** Ganti 4 hardcode `asset('storage/...')` ✅ → `Storage::disk('public')->url()`
  | File | Baris |
  |---|---|
  | `resources/views/pdf/disposal-form.blade.php` | 147 |
  | `resources/views/filament/components/attachments-modal.blade.php` | 8 |
  | `app/Filament/Resources/CheckoutResource.php` | 87 |
  | `app/Filament/Resources/AssetResource/RelationManagers/CheckoutsRelationManager.php` | 70 |

- [x] **A4.** Route `/storage/{path}` membaca lewat disk ✅, bukan `storage_path()`
  - Sekarang: `storage_path('app/public/' . $path)` → hanya disk lokal
  - Sesudah: `Storage::disk('public')->exists()` + `response()`
  - Di Cloud Run folder lokal kosong, jadi route ini wajib disesuaikan

- [x] **A5.** Dokumentasikan variabel env baru ✅ di `.env.example` + README

---

## 3. Tahap B — Uji dengan layanan sungguhan (tanpa menyentuh VPS)

- [x] **B1.** Bikin object storage + token (Supabase Storage, bukan R2 — R2 butuh CC) ✅
- [x] **B2.** Buat project Neon + salin connection string ✅ (12 Nov 2026)
- [ ] **B3.** Uji lokal dengan `PUBLIC_DISK_DRIVER=s3`:
  - upload JPG >5 MB → cek muncul di R2
  - buka lampiran lama → pastikan URL benar
  - cetak PDF yang memuat gambar lampiran
- [x] **B4.** Restore dump ke Neon (`ams-2026-11-12-1008.dump`) ✅
- [x] **B5.** Pindahkan 60 lampiran ke Supabase Storage (`ams:storage-sync`) ✅
- [x] **B6.** Verifikasi 60 file di Supabase (39 gambar + 21 PDF) ✅

---

## 4. Tahap C — Deploy & uji

- [ ] **C1.** Build image (`podman build` / `docker build`) — **belum teruji**
- [ ] **C2.** Uji `docker compose up` lokal → app jalan
- [ ] **C3.** Push ke Artifact Registry
- [ ] **C4.** Deploy Cloud Run (`--min-instances 0`, `--max-instances 3`)
- [ ] **C5.** Jalankan job migrasi (bukan di setiap start)
- [ ] **C6.** Pasang Cloud Scheduler → `/internal/cron/sla`
- [ ] **C7.** Uji 5 skenario:
  1. Login admin
  2. Buka aset / tiket / pengajuan
  3. **Upload JPG >5 MB** (uji R2 + Livewire temp)
  4. Cetak PDF serah terima (uji GD + font)
  5. Buat tiket baru (uji DB write)
- [ ] **C8.** Pantau 1–2 minggu (cold start, error rate, biaya)

---

## 5. Prasyarat yang belum terpenuhi

| Item | Status | Catatan |
|---|---|---|
| **Backup database** | ✅ `ams-2026-11-12-1008.dump` (110 KB) | terverifikasi restore |
| **Backup lampiran** | ✅ `storage-public-2026-11-12-1008.tar.gz` (38 MB, 61 file) | jumlah cocok |
| **Salinan di luar laptop** | ⬜ **BELUM** | backup masih di `/dev/sda4` (92% penuh) |
| **Docker/Podman di Manjaro** | ⬜ belum | `sudo pacman -S podman podman-docker` |
| **Ruang disk untuk build** | ⚠️ sisa 4 GB | image PHP+nginx ~1–2 GB |
| **Resize disk VPS** | ⬜ rencana pemilik | live USB Manjaro |

---

## 6. Risiko & mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Cold start 3–5 detik | UX lambat saat pertama buka | `--min-instances 1` (±$5–10/bln) |
| Upload gagal acak | File hilang antar instance | `LIVEWIRE_TEMP_DISK=s3` (sudah disiapkan) |
| Ketergantungan 3 vendor | Sulit pindah | semua free tier, rollback mudah |
| VPS dihapus terlalu cepat | Tidak bisa kembali | **jangan hapus sampai 1–2 minggu stabil** |
| Data di R2 bocor | Lampiran publik | bucket private + signed URL |
| Biaya membengkak | Tak terduga | `--max-instances 3` + budget alert GCP |

---

## 7. Rollback

1. Arahkan DNS Cloudflare kembali ke IP VPS
2. Nyalakan VPS, `git pull`, `php artisan optimize`
3. Restore DB dari dump terakhir bila Neon bermasalah:
   `pg_restore -d ams_prod --no-owner --no-acl ams-*.dump`
4. Lampiran: `tar -xzf storage-public-*.tar.gz -C storage/app`

Tidak ada data yang hilang selama dump + arsip lampiran disimpan.

---

## 8. Yang TIDAK ikut pindah

| Layanan | Alasan | Rencana |
|---|---|---|
| **n8n** | butuh proses panjang + SQLite lokal | VPS kecil / Railway |
| **WireGuard** | butuh kernel module (NET_ADMIN) | VPS kecil / Tailscale |
| Vaultwarden | sudah dinonaktifkan | — |
| Uptime Kuma | sudah dinonaktifkan | healthchecks.io |

---

## 9. Estimasi biaya

| Komponen | Pemakaian | Biaya |
|---|---|---|
| Cloud Run | ~10 user, jam kerja | **$0** (free: 2 jt req/bln) |
| Neon free | DB 10 MB / 1 GB | **$0** |
| R2 | 41 MB / 10 GB | **$0** |
| Cloud Scheduler | 3 job | **$0** (3 gratis) |
| Secret Manager | 3 secret | ~$0,02/bln |
| **Total** | | **~$0/bln** |

Bandingkan VPS: Rp 75–150rb/bln.


---

## 10. Catatan deploy Tahap A (12 Nov 2026)

Commit: `c8d49df` (Tahap A) + `d88dd5d` (blokir dotfile).

Diverifikasi di production:

| Uji | Hasil |
|---|---|
| `config('filesystems.disks.public.driver')` | `local` (tidak berubah) |
| Tulis/baca/hapus di disk public | OK |
| 61 file lampiran terdeteksi | OK |
| URL lampiran via `Storage::disk('public')->url()` | OK |
| `/storage/<lampiran>` via HTTPS | 200 |
| `/storage/.gitignore` via HTTPS | 403 (diblokir) |
| `/up` | 200 |
| Test suite | 17/17 pass |

Mode `s3` diuji tanpa kredensial asli: konfigurasi resolve ke
`AwsS3V3Adapter` dengan URL R2 yang benar.

### ⚠️ Temuan: nginx punya konfigurasi duplikat

`/etc/nginx/sites-enabled/apps` dan `custom-ams` sama-sama memakai
`server_name gtkportal.my.id` dengan root yang sama. `apps` **tidak** punya
aturan keamanan (blokir dotfile, blokir PHP di /storage) dan hanya listen
port 80.

Dampak: akses HTTP langsung (bypass Cloudflare) memakai konfigurasi tanpa
aturan keamanan. Production saat ini via HTTPS (443) sehingga tidak terkena.

**Tindakan disarankan:** hapus `apps` dari `sites-enabled` setelah konfirmasi
pemilik.


---

## 11. Hasil migrasi Neon (12 Nov 2026)

Project: `ep-holy-heart-aovx1xje.c-2.ap-southeast-1.aws.neon.tech` · database `ams`
PostgreSQL 18.6 · UTF8 · 9 MB

### Restore

```
[1/4] Dump valid — 20 tabel berisi data
[2/4] Koneksi OK — PostgreSQL 18.6
[3/4] Restore — tanpa error
[4/4] Verifikasi semua tabel cocok
```

| Tabel | Baris |
|---|---|
| assets | 250 |
| checkouts | 242 |
| asset_models | 81 |
| sessions | 57 |
| pengajuan_asets | 36 |
| dispose_asets | 29 |
| locations | 12 |
| cache | 12 |
| tickets | 11 |
| categories | 11 |
| notifications | 10 |
| users | 3 |
| berita_acaras | 2 |
| asset_maintenance_logs, jobs | 0 |

### Integritas

| Pemeriksaan | Hasil |
|---|---|
| Migrasi tercatat | 52 (sampai `2026_10_26_000001`) |
| Aset tanpa model | 0 |
| Checkout tanpa aset | 0 |
| Tiket tanpa lokasi | 0 |
| Sequence `assets_id_seq` | `last_value` = `max(id)` = 258 ✅ |

### Uji aplikasi (Laravel → Neon)

Dijalankan dengan `APP_CONFIG_CACHE` diarahkan ke file lain agar config cache
production tidak terganggu:

| Uji | Hasil |
|---|---|
| Koneksi + SSL | OK, `sslmode=require` |
| Eloquent eager loading (`asset.assetModel`, `location`) | OK |
| Baca 250 aset / 11 tiket / 3 user | OK |
| **Tulis** (insert user + rollback) | OK, data kembali bersih |

### Latensi (penting)

| Lokasi | Rata-rata per query |
|---|---|
| **Neon** (Singapore) | **19,5 ms** |
| PostgreSQL lokal (VPS) | **1,94 ms** |

Selisih ~17 ms/query. Halaman dengan 20–30 query bertambah **~350–500 ms**.
Masih layak untuk aplikasi internal, tetapi perlu diingat saat mengukur
cold start nanti.

> Catatan: pengukuran awal 330–400 ms itu **bukan** latensi query, melainkan
> waktu start proses `psql` + TLS handshake.

### Keamanan kredensial

- Connection string ditulis ke `/tmp/neon.url` (mode 600), dihapus dengan
  `shred` setelah selesai.
- Password tidak pernah masuk ke file repo atau `.env` production.
- `.env` production **tidak diubah** (`DB_HOST=127.0.0.1`).
- **Password Neon sudah terekspos di chat → WAJIB direset** di dashboard Neon
  (Project → Roles → `ams_owner` → Reset password) sebelum produksi memakainya.


---

## 12. Hasil migrasi lampiran ke Supabase Storage (12 Nov 2026)

Object storage **Supabase Storage** (bukan R2 — R2 butuh kartu kredit).

| Item | Nilai |
|---|---|
| Endpoint S3 API | `https://<project-ref>.supabase.co/storage/v1/s3` |
| Bucket | `ams-attachments` (public) |
| Region | ap-northeast-1 |
| File tersinkron | **60/60** (39 gambar + 21 PDF, 40,13 MB) |
| Verifikasi | semua ada, akses publik 200 |

### Temuan teknis penting

1. **MIME types bucket**: Supabase menolak `application/pdf` bila bucket hanya
   mengizinkan gambar. Pastikan bucket mengizinkan semua tipe yang diterima AMS:
   `image/*`, `application/pdf`, `application/msword`, `application/vnd.*`, dll.

2. **`AWS_URL` WAJIB diisi** (bedanya dari `AWS_ENDPOINT`):
   - `AWS_ENDPOINT` = API untuk operasi (upload/baca) → butuh auth
   - `AWS_URL` = URL publik untuk TAMPIL di browser → tanpa auth
   - Tanpa `AWS_URL`, `Storage::disk('s3')->url()` menghasilkan URL API
     (`/storage/v1/s3/...`) yang 403 di browser.
   - Supabase: `AWS_URL=https://<ref>.supabase.co/storage/v1/object/public/ams-attachments`

### Catatan keamanan

Access key & secret Supabase (dan password Neon) sempat terekspos di chat.
Saat deploy final ke Cloud Run, gunakan key & password BARU (setelah di-rotate).

---

## 13. Insiden 526 (18 Nov 2026) — sertifikat Let's Encrypt kedaluwarsa

### Gejala
- n8n mengirim notifikasi: **HTTP 526** pada `gtkportal.my.id`
- `https://gtkportal.my.id` → 526, tetapi `n8n.gtkportal.my.id` → 401 (normal)
- Arti 526: Cloudflare tidak bisa memverifikasi sertifikat SSL di origin (beda
  dengan 522 yang berarti origin mati total)

### Penyebab berlapis

| # | Penyebab | Penjelasan |
|---|---|---|
| 1 | **Sertifikat LE kedaluwarsa** | `notAfter = 18 Nov 2026 05:08 UTC` (12:08 WIB). Sekitar 10 jam sebelum insiden. |
| 2 | **Renewal gagal berbulan-bulan** | `certbot.timer` aktif, tapi renewal error 403 berulang (`1 renew failure(s)`) |
| 3 | **Port 80 me-redirect SEMUA request** | Akibat menghapus site `apps` (12 Nov), port 80 hanya berisi `return 301 https://...` — termasuk `/.well-known/acme-challenge/` |
| 4 | **Validasi LE lewat Cloudflare tetap 403** | Bahkan setelah ACME path dikecualikan, LE menerima 403 dari IP Cloudflare (`2606:4700:...`) meski curl lokal/eksternal mendapat 200 |

Poin 3 adalah **regresi yang saya perkenalkan** saat membersihkan konfigurasi nginx
duplikat. Sebelumnya port 80 dilayani site `apps` yang tanpa redirect, sehingga
ACME challenge masih bisa divalidasi.

### Perbaikan yang diterapkan

1. **Blok port 80 diperbaiki** — `/.well-known/acme-challenge/` dilayani langsung,
   sisanya tetap redirect ke HTTPS:
   ```nginx
   location ^~ /.well-known/acme-challenge/ {
       root /var/www/html;
       default_type "text/plain";
       try_files $uri =404;
   }
   location / { return 301 https://$host$request_uri; }
   ```

2. **Beralih ke Cloudflare Origin Certificate** untuk domain utama (menyelesaikan
   526 seketika). Certificate n8n ternyata mencakup `*.gtkportal.my.id` **dan**
   `gtkportal.my.id`, berlaku s/d **16 Okt 2041**:
   ```
   ssl_certificate     /etc/ssl/n8n-origin.crt;
   ssl_certificate_key /etc/ssl/n8n-origin.key;
   ```

3. **Sertifikat LE dihapus** (`certbot delete --cert-name gtkportal.my.id`) agar
   renewal tidak terus gagal. Backup di `/var/backups/ams/le-live-backup-2026-11-18`.

### Hasil verifikasi

| Uji | Hasil |
|---|---|
| `https://gtkportal.my.id/up` | 200 |
| `https://gtkportal.my.id/gondowangi/login` | 200 |
| `https://gtkportal.my.id/admin` | 302 → login (normal) |
| `https://n8n.gtkportal.my.id/` | 401 (basic auth, normal) |
| `https://www.gtkportal.my.id/up` | 200 |
| Sertifikat di origin | Cloudflare Origin CA, valid s/d 2041 |
| Sertifikat di edge (yang dilihat pengunjung) | Google Trust Services (dikelola Cloudflare) |

### Pelajaran

- **Redirect total di port 80 mematikan ACME HTTP-01.** Selalu kecualikan
  `/.well-known/acme-challenge/` sebelum redirect.
- **Cloudflare + Let's Encrypt = kombinasi rapuh.** Origin Certificate jauh lebih
  stabil: tidak perlu renewal, tidak terpengaruh WAF/bot protection.
- **Verifikasi renewal, bukan hanya status timer.** `certbot.timer` terlihat
  `active` padahal renewal gagal terus sejak lama.
- Monitoring sebaiknya memantau **tanggal kedaluwarsa sertifikat**, bukan hanya
  status HTTP. Tambahkan pengecekan `<30 hari` bila memakai LE lagi.

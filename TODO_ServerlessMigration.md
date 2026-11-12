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

- [ ] **B1.** Buat bucket R2 `ams-attachments` + API token (S3 compatible)
- [ ] **B2.** Buat project Neon + salin connection string
- [ ] **B3.** Uji lokal dengan `PUBLIC_DISK_DRIVER=s3`:
  - upload JPG >5 MB → cek muncul di R2
  - buka lampiran lama → pastikan URL benar
  - cetak PDF yang memuat gambar lampiran
- [ ] **B4.** Restore dump ke Neon (`ams-2026-11-12-1008.dump`)
- [ ] **B5.** Pindahkan 61 file lampiran lama ke R2 (`rclone` / `aws s3 sync`)
- [ ] **B6.** Verifikasi jumlah: 61 file di R2 = 61 di arsip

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

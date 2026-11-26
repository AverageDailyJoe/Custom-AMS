# 🖥️ Custom AMS — Asset Management & IT Service Management

Sistem manajemen aset TI, helpdesk tiket, pengadaan (PPB/LBS), dan disposal untuk
**PT Gondowangi Tradisional Kosmetika** — dibangun dengan **Laravel 13**, **Filament v3**,
**Livewire 3**, dan **PostgreSQL**.

**Produksi:** https://gtkportal.my.id
**Portal user:** https://gtkportal.my.id/user

---

## 🧱 Stack & Versi

| Komponen | Versi |
|---|---|
| PHP | `^8.3` (produksi: 8.5.x) |
| Laravel | 13.39 |
| Filament | 3.3.54 |
| Livewire | 3.8.11 |
| PostgreSQL | 14+ (produksi: 18) |
| PhpSpreadsheet | 5.10 |
| Vite + TailwindCSS | 8.x + 4.x |

---

## ✨ Modul & Fitur

### 1. Manajemen Aset
- Master data aset: Asset Tag, serial, model, kategori, lokasi, ruangan, departemen,
  pengguna utama & pendamping, jabatan, spesifikasi hardware, harga, tahun pembelian,
  garansi, kondisi.
- Perhitungan **penyusutan garis lurus** (standar akuntansi 4 tahun / 25% per tahun).
- Arsip dokumen fisik (invoice, manual, kartu garansi) per aset.
- Label **QR Tom & Jerry 103** (3 × 4 per lembar) + halaman verifikasi publik `/verify/{token}`.

### 2. Checkout / Checkin
- Serah terima ke **dua pengguna** (utama + pendamping) lengkap dengan departemen,
  jabatan, ruangan, dan lampiran bukti.
- Checkin mengembalikan status aset ke stok, mencatat waktu & petugas, serta
  menyimpan **snapshot transaksi** (departemen/lokasi/jabatan tetap terbaca di
  dokumen meski data aset sudah dikosongkan).
- Riwayat transaksi per aset lengkap (checkout, checkin, maintenance, disposal).

### 3. IT Service Ticket (Helpdesk)
- Penomoran otomatis `TCK/IT/YYYY/MM/XXX`.
- **SLA resmi: konfirmasi laporan < 30 menit jam kerja** (Senin–Jumat 09:00–17:00,
  sadar hari libur nasional & cuti bersama — lihat `config/ams.php`).
- Status: open → scheduled → in_progress → pending_sparepart → resolved → closed
  (plus cancelled / rescheduled).
- Aksi: Konfirmasi Terima, Ubah Jadwal, Batalkan, **Tutup Tiket** (pesan closing wajib
  + lampiran opsional), Cetak Work Order.
- Pengingat SLA otomatis lewat scheduler + notifikasi database.

### 4. Pengajuan Aset (PPB & LBS)
- **PPB** (Permohonan Pembelian Barang): estimasi budget, item, target aset.
- **LBS** (Laporan Biaya Settlement): realisasi nota, PPN, biaya layanan/ongkir/handling,
  uang muka, selisih saldo.
- Indikator **Sudah LBS / Belum LBS**, kolom analitis, filter periode & kelengkapan dokumen.

### 5. Disposal & Berita Acara
- Penonaktifan aset dengan alasan, nilai buku, dan dokumen berita acara.
- Cetak form disposal, serah terima disposal, dan quotation penjualan.

### 6. Laporan & Cetak
- Rekap aset (PDF, Excel, CSV), rekap tiket, laporan per departemen/lokasi.
- Dokumen resmi: **Form Pemberian**, **Form Pengembalian**, Work Order tiket,
  PPB, LBS, Disposal, Berita Acara, Stiker 103.
- Form pemberian/pengembalian mengikuti format manual perusahaan: identitas unit →
  tabel kondisi (Baik/Rusak/Keterangan) → blok Pihak Pertama (Pengawas Pekerjaan) &
  Pihak Kedua (Pengguna) → klausul → tanda tangan.

### 7. Master Data & Impor
- Lokasi (dengan hierarki area/gudang), kategori, model, akun pengguna.
- Impor CSV/Excel via CLI:
  ```bash
  php artisan ams:import-csv path/ke/file.csv
  ```
  Detail 24 kolom header ada di [HowTo.MD](HowTo.MD).

### 8. Portal User (`/user`)
- Dashboard pengguna, daftar tiket miliknya, buat tiket baru, cetak tiket.
- User biasa **tidak** dapat mengakses panel admin maupun route export/rekap.

### 9. Dashboard Admin
- Kartu statistik aset & tiket, grafik tiket per bulan, beban kerja 7 hari,
  5 tiket terbaru, **20 riwayat checkout/checkin terbaru**, jadwal preventive maintenance.

---

## 🔐 Keamanan

- **Registrasi mandiri dimatikan** (`/user/register` dan `/register` → 404).
  Akun dibuat oleh admin melalui **Accounts** (`/admin/users`).
- Role: `admin`, `it_staff`, `user`.
- Route export/rekap/PDF hanya untuk `admin` & `it_staff` (middleware
  `EnsureUserIsAdmin`); user biasa hanya bisa mencetak tiket miliknya sendiri.
- HTTPS dipaksa di production melalui `FORCE_HTTPS` (lihat bagian konfigurasi).
- Backup database harian via cron (contoh skrip di bawah).
- **Jangan commit `.env`** — `.gitignore` sudah mengecualikan `.env*`, `package-lock.json`,
  `project_context.json`, `key.txt`.

---

## ⚙️ Kebutuhan Server

- PHP 8.3+ dengan ekstensi: `pdo_pgsql`, `pgsql`, `gd`, `intl`, `mbstring`, `xml`,
  `fileinfo`, `openssl`, `zip`, `curl`.
- PostgreSQL 14+.
- Composer 2, Node.js 20+ & npm (untuk build aset), Git.
- Cron (scheduler Laravel).

**Arch/Manjaro:**
```bash
sudo pacman -S php php-pgsql php-gd php-intl php-zip composer postgresql git nodejs npm
```

**Ubuntu/Debian:**
```bash
sudo apt install php8.3-cli php8.3-pgsql php8.3-gd php8.3-intl php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-zip postgresql postgresql-contrib composer git nodejs npm
```

---

## 🚀 Instalasi Lokal

```bash
git clone git@github.com:AverageDailyJoe/Custom-AMS.git
cd Custom-AMS

composer install
npm install && npm run build

cp .env.example .env
php artisan key:generate

# sesuaikan DB_* di .env, lalu:
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear

# buat akun admin pertama
php artisan make:filament-user
```

Jalankan:
```bash
php artisan serve          # http://127.0.0.1:8000
npm run dev                # opsional, untuk aset frontend
```

---

## 🔧 Konfigurasi Penting (`.env`)

| Variabel | Keterangan |
|---|---|
| `APP_URL` | `https://gtkportal.my.id` di production |
| `APP_TIMEZONE` | `Asia/Jakarta` (WAJIB — dipakai mesin SLA jam kerja) |
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | koneksi PostgreSQL |
| `DB_SSLMODE` | `prefer` untuk lokal, `require` bila server mewajibkan TLS |
| `FORCE_HTTPS` | `false` untuk dev lokal; biarkan kosong/`true` di production (Cloudflare/Nginx) |
| `SESSION_DRIVER` | `database` |
| `QUEUE_CONNECTION` | `database` |
| `MAIL_MAILER` | `log` untuk dev; isi SMTP untuk notifikasi email |

> **Cloudflare:** gunakan SSL/TLS mode **Full (strict)**. Mode *Flexible* menyebabkan
> mixed content pada aset Filament.

---

## ⏱ Scheduler & Queue

Pengingat SLA & pekerjaan terjadwal membutuhkan cron:

```cron
* * * * * cd /var/www/Custom-AMS && php artisan schedule:run >> /dev/null 2>&1
```

Daftar jadwal: `php artisan schedule:list`.

Queue memakai driver `database`. Notifikasi SLA dikirim langsung (`notifyNow`),
jadi **tidak wajib** ada worker — tetapi jika menambah job queue, jalankan
`php artisan queue:work`.

---

## 💾 Backup

Contoh skrip harian (retensi 14 hari) — simpan di `/usr/local/bin/ams-db-backup.sh`:

```bash
#!/usr/bin/env bash
set -euo pipefail
APP_DIR=/var/www/Custom-AMS
DEST=/var/backups/ams
KEEP_DAYS=14
ENV_FILE="$APP_DIR/.env"

getval() { grep -m1 "^$1=" "$ENV_FILE" | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

mkdir -p "$DEST"
OUT="$DEST/ams-$(date +%F-%H%M).dump"
PGPASSWORD="$(getval DB_PASSWORD)" pg_dump \
  -h "$(getval DB_HOST)" -p "$(getval DB_PORT)" \
  -U "$(getval DB_USERNAME)" -d "$(getval DB_DATABASE)" -Fc -f "$OUT"
chmod 600 "$OUT"
pg_restore --list "$OUT" > /dev/null
find "$DEST" -name 'ams-*.dump' -mtime +"$KEEP_DAYS" -delete
```

---

## 🧪 Testing

```bash
php artisan test
```

---

## 🚢 Deployment (production)

```bash
cd /var/www/Custom-AMS
git pull origin main
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize          # config + route + view cache (WAJIB untuk performa)
```

> **Penting:** `php artisan optimize` men-cache konfigurasi. Setiap kali `.env`
> diubah, jalankan ulang perintah itu — kalau tidak, perubahan `.env` tidak terbaca.
> Untuk membatalkan: `php artisan optimize:clear`.

Server memakai **deploy key SSH read-only** (tidak menyimpan token di `.git/config`).

---

## 🗂 Struktur Penting

| Path | Isi |
|---|---|
| `app/Filament/Resources/` | Resource panel admin (Asset, Ticket, Pengajuan, Disposal, Berita Acara, dll) |
| `app/Filament/Widgets/` | Widget dashboard |
| `app/Models/` | Model Eloquent (Asset, Checkout, Ticket, PengajuanAset, …) |
| `app/Support/WorkingHours.php` | Mesin perhitungan jam kerja untuk SLA |
| `config/ams.php` | Jam kerja, ambang SLA, daftar hari libur |
| `resources/views/pdf/` | Template cetak (serah terima, pengembalian, PPB, LBS, tiket, stiker) |
| `app/Console/Commands/` | `ams:import-csv`, `ams:check-ticket-sla` |
| `database/migrations/` | Skema database |

---

## 📚 Dokumentasi Lain

- [HowTo.MD](HowTo.MD) — panduan operasional & format impor CSV.
- [Instalation.MD](Instalation.MD) — instalasi per OS.
- [Ticketing-Scaffoldi.MD](Ticketing-Scaffoldi.MD) — skema modul tiket.
- [Future-Scaffolding.MD](Future-Scaffolding.MD) — roadmap fitur.

---

## 🐳 Container (opsional)

Image Docker tersedia (nginx + php-fpm dalam satu container) bila suatu saat
perlu dijalankan di lingkungan container:

```bash
docker compose up --build      # uji lokal, http://localhost:8080
```

Deployment produksi saat ini **tetap di VPS** (nginx + php-fpm + PostgreSQL
lokal). Container belum dipakai.

---

## 🔐 Catatan Keamanan

Riwayat advisory keamanan yang pernah menyentuh infrastruktur ini (CVE PHP,
CVE nginx, insiden sertifikat SSL) beserta status mitigasinya ada di
[SECURITY-NOTES.md](SECURITY-NOTES.md).

---

## 📄 Lisensi

Laravel framework berlisensi [MIT](https://opensource.org/licenses/MIT).
Aplikasi ini digunakan secara internal oleh PT Gondowangi Tradisional Kosmetika.

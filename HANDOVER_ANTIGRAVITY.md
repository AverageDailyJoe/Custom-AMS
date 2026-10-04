# 🚀 PROJECT HANDOVER & RECOVERY GUIDE FOR ANTIGRAVITY
**Project**: Custom-AMS (Asset Management System IT - PT. Gondowangi Tradisional Kosmetika / BMS)  
**Repository**: `https://github.com/AverageDailyJoe/Custom-AMS` (Branch: `main`)  
**Production Domain**: `https://gtkportal.my.id`  
**Stack**: PHP 8.2+ / Laravel 12-13, Filament v3, Livewire 3, PostgreSQL, TailwindCSS  

---

## 📌 1. OVERVIEW & SYSTEM ARCHITECTURE

Custom-AMS adalah sistem manajemen aset IT, ticketing service, permohonan pengadaan barang (PPB), dan laporan biaya settlement (LBS).

### Key Features & Modules:
1. **Assets (`AssetResource`)**:
   - Tracking hardware IT (PC, Laptop, Monitor, Printer, Network, Sparepart).
   - Field `room` (*Ruangan / Detail Lokasi*) terinjeksi untuk **235 aset IT** (Head Office, Factory, & Gudang Cabang Area seperti Makassar, Medan, Surabaya, dll).
   - Depresiasi otomatis metode garis lurus (Straight-Line) berbasis standar akuntansi IT (4 Tahun / 25% per tahun).
   - Cetak stiker barcode/QR pada kertas label Tom & Jerry 103 (slot 1 s/d 12).
2. **Pengajuan Baru / PPB & LBS (`PengajuanAsetResource`)**:
   - **PPB (Permohonan Pembelian Barang)**: Input estimasi budget & item awal.
   - **LBS (Laporan Biaya Settlement)**: Input realisasi nota/faktur, PPN, dan biaya tambahan (*Biaya Layanan, Ongkir, Handling*).
   - **Indikator Tabel `LBS`**: Kolom badge otomatis **`Sudah LBS`** (Hijau) / **`Belum LBS`** (Abu-abu) menggunakan helper `$record->isLbsFilled()`.
3. **IT Service Tickets (`TicketResource`)**:
   - Penanganan insiden & preventive maintenance rutin.
   - Penomoran otomatis `TCK/IT/YYYY/MM/XXX`.
4. **Cetak PDF Resmi**:
   - Form Serah Terima (`pdf-handover`), Form Pengembalian (`pdf-return`), Form PPB (`pdf-ppb`), Form LBS (`pdf-lbs`), Berita Acara, & Disposal.

---

## ⚙️ 2. SETUP DAFTAR PERINTAH INSTALASI DI LAPTOP BARU

Setel di laptop baru dengan langkah berikut:

```bash
# 1. Clone repository
git clone https://github.com/AverageDailyJoe/Custom-AMS.git
cd Custom-AMS

# 2. Install PHP & Node Dependencies
composer install
npm install
npm run build

# 3. Setup Environment File
cp .env.example .env
php artisan key:generate

# 4. Konfigurasi Database PostgreSQL di .env
# Edit .env:
# DB_CONNECTION=pgsql
# DB_HOST=127.0.0.1
# DB_PORT=5432
# DB_DATABASE=ams_prod
# DB_USERNAME=ams_user
# DB_PASSWORD=your_password

# 5. Jalankan Migrasi & Link Storage
php artisan migrate --force
php artisan storage:link

# 6. (Opsional) Jalankan Script Re-inject Specific Room Locations
php inject_specific_locations.php
```

---

## 🌐 3. CATATAN PENTING SERVER & CLOUDFLARE (VPS)

> [!IMPORTANT]
> **Cloudflare SSL/TLS Setting**:
> - Cloudflare MUST be set to **Full** or **Full (Strict)**.
> - **DO NOT USE `Flexible`!** Setting Flexible will cause Nginx to receive HTTP traffic, triggering Chrome **Mixed Content Blocking** on Filament dynamic JS scripts (`select.js`, `textarea.js`).

### Force HTTPS di Laravel:
File [AppServiceProvider.php](file:///app/Providers/AppServiceProvider.php) sudah dikonfigurasi dengan:
```php
public function boot(): void
{
    URL::forceScheme('https');
    request()->server->set('HTTPS', 'on');
}
```

### Perintah Maintenance / Deploy di VPS (`https://gtkportal.my.id`):
```bash
cd /var/www/Custom-AMS
git pull origin main
php artisan migrate --force
php artisan view:clear
php artisan cache:clear
```

---

## 🛠️ 4. FILE-FILE PENTING & CUSTOM LOGIC

- **Model Assets**: `app/Models/Asset.php`
- **Model Pengajuan**: `app/Models/PengajuanAset.php` (memiliki helper `isLbsFilled()`)
- **Filament Asset**: `app/Filament/Resources/AssetResource.php`
- **Filament Pengajuan**: `app/Filament/Resources/PengajuanAsetResource.php`
- **PDF Controllers**: `app/Http/Controllers/HandoverFormController.php`
- **Excel Room Mapping**: `excel_room_mapping.php` (235 asset tags $\rightarrow$ specific rooms)
- **Room Injector Script**: `inject_specific_locations.php`

---

## 🤖 5. PROMPT UNTUK DIKIRIMKAN KE ANTIGRAVITY PADA CHAT BARU

*Saat Anda membuka workspace baru di Antigravity di laptop baru, cukup paste prompt berikut:*

```text
Halo Antigravity! Saya baru saja memindahkan project Custom-AMS ke laptop baru ini. 
Tolong baca file HANDOVER_ANTIGRAVITY.md di root project untuk memahami seluruh arsitektur, struktur database PostgreSQL, fitur LBS/PPB, inject lokasi ruangan (235 aset), dan konfigurasi Cloudflare HTTPS yang sudah diterapkan. 
Mari kita lanjutkan pengembangan dari commit terakhir di branch main.
```

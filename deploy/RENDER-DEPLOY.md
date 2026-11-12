# Deploy ke Render

Panduan langkah demi langkah. Arsitektur & alasan: lihat [CLOUD-RUN.md](CLOUD-RUN.md)
(prinsipnya sama, hanya platformnya berbeda).

Status prasyarat: lihat [../TODO_ServerlessMigration.md](../TODO_ServerlessMigration.md).

---

## Ringkasan arsitektur

```
Pengguna → Render (container nginx+php-fpm) → Neon (database)
                                            → Supabase (lampiran)
                          Render Cron Job → /internal/cron/sla (SLA tiket)
```

Semua **tanpa kartu kredit** pada plan Free.

---

## 0. Persiapan nilai

### 0.1 Rotasi kredensial (WAJIB bila pernah tampil di chat)

| Kredensial | Cara |
|---|---|
| Password Neon | Neon → project → Roles → `ams_owner` → **Reset password** |
| Supabase S3 key | Supabase → Storage → S3 Access Keys → **revoke** → buat baru |

### 0.2 Generate nilai baru

```bash
php artisan key:generate --show      # APP_KEY
openssl rand -hex 24                 # CRON_TOKEN
```

### 0.3 Kumpulkan

| Variabel | Dari mana |
|---|---|
| `APP_KEY` | hasil generate di atas |
| `CRON_TOKEN` | hasil generate di atas |
| `DB_HOST` | Neon: `<endpoint>.ap-southeast-1.aws.neon.tech` |
| `DB_DATABASE` | `ams` |
| `DB_USERNAME` | `ams_owner` |
| `DB_PASSWORD` | hasil reset Neon |
| `AWS_ACCESS_KEY_ID` | Supabase S3 key baru |
| `AWS_SECRET_ACCESS_KEY` | Supabase S3 secret baru |
| `AWS_ENDPOINT` | `https://<project-ref>.supabase.co/storage/v1/s3` |
| `AWS_URL` | `https://<project-ref>.supabase.co/storage/v1/object/public/ams-attachments` |

---

## 1. Isi `render.yaml`

Ganti semua `<GANTI-...>` di repo:

| Placeholder | Isi |
|---|---|
| `APP_URL` | `https://ams.onrender.com` (atau nama lain bila sudah dipakai) |
| `DB_HOST` | host Neon |
| `DB_USERNAME` | `ams_owner` |
| `AWS_ACCESS_KEY_ID` | key Supabase |
| `AWS_ENDPOINT` | endpoint S3 Supabase |
| `AWS_URL` | URL publik bucket |

Commit & push:

```bash
git add render.yaml && git commit -m "Render: isi konfigurasi produksi" && git push
```

---

## 2. Buat Blueprint di Render

1. Login [dashboard.render.com](https://dashboard.render.com)
2. **New +** → **Blueprint**
3. Connect GitHub → pilih repo `AverageDailyJoe/Custom-AMS`
4. Render membaca `render.yaml` → klik **Apply**

Service `ams` akan dibuat dan mulai build (10–20 menit pertama kali).

---

## 3. Isi 4 rahasia

Buka service `ams` → tab **Environment** → isi variabel bertanda *sync: false*:

| Key | Nilai |
|---|---|
| `APP_KEY` | hasil `key:generate --show` |
| `DB_PASSWORD` | password Neon (baru) |
| `AWS_SECRET_ACCESS_KEY` | secret Supabase (baru) |
| `CRON_TOKEN` | hasil `openssl rand -hex 24` |

Simpan → Render otomatis redeploy.

---

## 4. Verifikasi

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://ams.onrender.com/up
# harapan: 200
```

Di browser:
1. Buka `https://ams.onrender.com/gondowangi/login`
2. Login akun admin
3. Buka **Aset** → cek lampiran tampil (uji Supabase)
4. **Upload JPG** di tiket/pengajuan (uji R2/Supabase + Livewire temp)
5. Buat **tiket baru** (uji tulis ke Neon)
6. Cetak **PDF serah terima** (uji GD + font)

---

## 5. Buat Cron Job untuk SLA

1. Service `ams` → tab **Cron Jobs** → **New Cron Job**
2. **Schedule**: `*/5 * * * *`
3. **Command type**: `HTTP request`
4. **URL**: `https://ams.onrender.com/internal/cron/sla`
5. **Header**: `X-Cron-Token: <nilai CRON_TOKEN>`
6. Simpan

Uji manual dulu:

```bash
curl -H "X-Cron-Token: <token>" https://ams.onrender.com/internal/cron/sla
# harapan: "ok"
curl https://ams.onrender.com/internal/cron/sla
# harapan: 403
```

---

## 6. Setelah stabil

- [ ] Pantau 1–2 minggu (cold start, error, biaya)
- [ ] Baru pertimbangkan mematikan VPS
- [ ] Simpan dump database + arsip lampiran di luar VPS

---

## Perbedaan yang perlu diingat

| Aspek | VPS | Render Free |
|---|---|---|
| Cold start | tidak ada | **30–60 detik** setelah 15 menit idle |
| Cron | cron sistem | **Render Cron Job** (HTTP) |
| Log | `storage/logs/laravel.log` | dashboard Render (stderr) |
| Shell | SSH | tidak ada (pakai Job/one-off command) |
| Biaya | Rp 75–150rb/bln | **$0** |

### Mengurangi cold start

Pilihan:
1. **Biarkan** — request pertama lambat, sisanya normal
2. **Keep-alive** — healthchecks.io / cron-job.org ping `/up` tiap 5 menit
3. **Upgrade ke Starter ($7/bln)** — always on, tanpa spin-down

---

## Troubleshooting

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| Build gagal: `cp: cannot stat modules/*` | `docker-php-ext-install` PHP 8.5 | sudah diperbaiki: pakai `install-php-extensions` |
| 500 saat buka halaman | `APP_KEY` kosong / salah | isi ulang di Environment |
| Lampiran 403 | `AWS_URL` belum diisi | isi URL `object/public/<bucket>` |
| Upload gagal | `LIVEWIRE_TEMP_DISK` bukan `s3` | set `s3` |
| Data hilang setelah redeploy | `SESSION_DRIVER`/`CACHE_STORE` masih `file` | harus `database` |
| Cron SLA tidak jalan | `CRON_TOKEN` kosong → endpoint 404 | isi token, buat ulang cron |

---

## Rollback

1. Arahkan DNS Cloudflare kembali ke IP VPS
2. Nyalakan VPS, `git pull`, `php artisan optimize`
3. Data: Neon tetap menyimpan semua; VPS masih punya salinan lokal

**Jangan hapus VPS** sampai Render terbukti stabil.

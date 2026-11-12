# Deploy AMS ke Google Cloud Run

Panduan ini memindahkan AMS dari VPS (nginx + php-fpm + PostgreSQL lokal) ke
**Cloud Run** + **PostgreSQL terkelola** + **object storage**.

Dokumen ini **belum dieksekusi** — masih menunggu VPS hidup kembali untuk dump.

---

## 0. Prasyarat

| Kebutuhan | Keterangan |
|---|---|
| Google Cloud project | billing aktif (Cloud Run punya free tier) |
| `gcloud` CLI | terpasang di mesin lokal |
| Container runtime | docker / podman untuk build image |
| PostgreSQL terkelola | Neon / Supabase / Cloud SQL |
| Object storage | Cloudflare R2 / S3 / GCS |

Aktifkan API:

```bash
gcloud services enable run.googleapis.com artifactregistry.googleapis.com
```

---

## 1. Database terkelola

Buat instance PostgreSQL, lalu ambil connection string-nya.

**Neon (gratis, disarankan untuk mencoba):**
1. Buat project → salin `postgresql://user:pass@host/db?sslmode=require`
2. Cloud Run mewajibkan TLS: `DB_SSLMODE=require`

Catat:

```
DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD
```

---

## 2. Object storage (lampiran)

Cloud Run memakai filesystem **ephemeral** — file di `storage/app` hilang setiap
instance didaur ulang. Lampiran **wajib** dipindah ke object storage.

**Cloudflare R2 (10 GB gratis, tanpa biaya egress):**

1. Buat bucket, mis. `ams-attachments`
2. Buat API token (S3 compatible) → dapat Access Key + Secret
3. Endpoint: `https://<account-id>.r2.cloudflarestorage.com`

Nilai yang dipakai:

```env
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=auto
AWS_BUCKET=ams-attachments
AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
AWS_USE_PATH_STYLE_ENDPOINT=true

# WAJIB: file sementara Livewire juga ke object storage
# (form submit bisa ditangani instance berbeda)
LIVEWIRE_TEMP_DISK=s3
```

> Tanpa `LIVEWIRE_TEMP_DISK=s3`, upload akan gagal acak saat ada lebih dari
> satu instance: file diunggah ke instance A, lalu submit ditangani instance B.

---

## 3. Build & push image

```bash
PROJECT_ID=your-project
REGION=asia-southeast2          # Jakarta
IMAGE="$REGION-docker.pkg.dev/$PROJECT_ID/ams/app:$(git rev-parse --short HEAD)"

# registry
gcloud artifacts repositories create ams \
  --repository-format=docker --location=$REGION

gcloud auth configure-docker $REGION-docker.pkg.dev

# build
docker build -t "$IMAGE" .
docker push "$IMAGE"
```

Uji lokal dulu (wajib, sebelum push):

```bash
APP_KEY=$(php artisan key:generate --show 2>/dev/null || openssl rand -base64 32)
echo "APP_KEY=$APP_KEY"
docker compose up --build
# buka http://localhost:8080
```

---

## 4. Deploy

Simpan rahasia di Secret Manager (jangan di env biasa):

```bash
echo -n "$APP_KEY"        | gcloud secrets create APP_KEY --data-file=-
echo -n "$DB_PASSWORD"    | gcloud secrets create DB_PASSWORD --data-file=-
echo -n "$AWS_SECRET"     | gcloud secrets create AWS_SECRET_ACCESS_KEY --data-file=-
```

Deploy:

```bash
gcloud run deploy ams \
  --image "$IMAGE" \
  --region $REGION \
  --platform managed \
  --allow-unauthenticated \
  --port 8080 \
  --memory 512Mi \
  --cpu 1 \
  --min-instances 0 \
  --max-instances 3 \
  --timeout 300 \
  --set-env-vars "APP_ENV=production,APP_DEBUG=false,APP_URL=https://ams.example.com,APP_TIMEZONE=Asia/Jakarta,LOG_CHANNEL=stderr,DB_CONNECTION=pgsql,DB_HOST=...,DB_PORT=5432,DB_DATABASE=...,DB_USERNAME=...,DB_SSLMODE=require,SESSION_DRIVER=database,CACHE_STORE=database,QUEUE_CONNECTION=database,FILESYSTEM_DISK=s3,LIVEWIRE_TEMP_DISK=s3,AWS_BUCKET=...,AWS_ENDPOINT=...,AWS_USE_PATH_STYLE_ENDPOINT=true,AWS_DEFAULT_REGION=auto,RUN_OPTIMIZE=true,FORCE_HTTPS=true" \
  --set-secrets "APP_KEY=APP_KEY:latest,DB_PASSWORD=DB_PASSWORD:latest,AWS_SECRET_ACCESS_KEY=AWS_SECRET_ACCESS_KEY:latest"
```

### Migrasi database

Jalankan sekali sebagai job (jangan di setiap start):

```bash
gcloud run jobs create ams-migrate \
  --image "$IMAGE" \
  --region $REGION \
  --set-env-vars "APP_ENV=production,..." \
  --set-secrets "APP_KEY=APP_KEY:latest,DB_PASSWORD=DB_PASSWORD:latest" \
  --command "php" --args "artisan,migrate,--force"

gcloud run jobs execute ams-migrate --region $REGION --wait
```

---

## 5. Cron SLA

Cloud Run tidak punya cron. Endpoint `ams:check-ticket-sla` harus dipicu dari luar.

**Opsi A — Cloud Scheduler (paling rapi):**

```bash
gcloud scheduler jobs create http ams-sla \
  --schedule "*/5 * * * *" \
  --uri "https://<cloud-run-url>/internal/cron/sla" \
  --http-method POST \
  --headers "X-Cron-Token=<token-rahasia>" \
  --location $REGION
```

Butuh route baru di `routes/web.php`:

```php
Route::post('/internal/cron/sla', function (Request $request) {
    abort_unless(hash_equals(config('app.cron_token'), $request->header('X-Cron-Token')), 403);
    Artisan::call('ams:check-ticket-sla');
    return response('ok');
})->middleware('throttle:10,1');
```

**Opsi B — cron-job.org** (gratis, tanpa GCP): arahkan ke URL yang sama.

---

## 6. Verifikasi

```bash
URL=$(gcloud run services describe ams --region $REGION --format='value(status.url)')

curl -fsS "$URL/up"                      # 200
curl -s -o /dev/null -w "%{http_code}\n" "$URL/gondowangi/login"   # 200
```

Uji manual di browser:
1. Login admin
2. Buka daftar aset, tiket, pengajuan
3. **Upload JPG >5 MB** (uji storage + Livewire temp)
4. Cetak PDF serah terima (uji GD + font)
5. Buat tiket baru (uji DB write)

---

## 7. Perkiraan biaya

| Komponen | Pemakaian | Biaya |
|---|---|---|
| Cloud Run | ~10 user, jam kerja | **$0** (free tier: 2 jt req/bulan) |
| Neon free | DB 10 MB | **$0** |
| R2 | lampiran < 10 GB | **$0** |
| Egress | Cloudflare | **$0** |
| **Total** | | **~$0/bulan** |

Bandingkan VPS 2 GB yang sekarang. **Catatan:** `min-instances=0` berarti
cold start 3–5 detik pada request pertama setelah idle. Untuk internal app,
ini biasanya dapat diterima; bila tidak, set `--min-instances 1`
(±$5–10/bulan, setara VPS).

---

## 8. Yang TIDAK ikut pindah

| Layanan | Alasan | Saran |
|---|---|---|
| **n8n** | butuh proses panjang + SQLite lokal | VPS kecil terpisah / Railway |
| **WireGuard** | butuh kernel module & NET_ADMIN | VPS kecil / Tailscale |
| **Vaultwarden** | sudah dinonaktifkan | — |
| **Uptime Kuma** | sudah dinonaktifkan | healthchecks.io (sudah dipakai) |

---

## 9. Rollback

VPS **jangan dihapus** sampai Cloud Run terbukti stabil minimal 1–2 minggu.

Rollback = arahkan DNS Cloudflare kembali ke IP VPS, atau hentikan service
Cloud Run dan nyalakan lagi VPS. Tidak ada data yang hilang karena DB tetap
di Neon (bisa di-dump balik ke PostgreSQL VPS bila perlu).

---

## 10. Checklist migrasi

- [ ] VPS hidup → buat dump database terbaru
- [ ] Unduh dump + folder `storage/app/public` ke PC (jangan hanya di VPS)
- [ ] Buat DB di Neon, restore dump
- [ ] Buat bucket R2, unggah 52 lampiran lama
- [ ] Build image lokal, uji `docker compose up`
- [ ] Push image, deploy Cloud Run
- [ ] Jalankan job migrasi
- [ ] Pasang cron SLA
- [ ] Uji 5 skenario di bagian 6
- [ ] Pantau 1–2 minggu
- [ ] Baru putuskan: perpanjang VPS atau tidak

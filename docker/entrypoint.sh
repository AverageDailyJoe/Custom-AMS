#!/bin/sh
# ---------------------------------------------------------------------------
# Entrypoint container AMS
#
# Tugas:
#   1. substitusi $PORT ke konfigurasi nginx
#   2. siapkan direktori storage yang writable (filesystem container ephemeral)
#   3. opsional: jalankan migrasi (RUN_MIGRATIONS=true) — untuk job/deploy
#   4. opsional: cache konfigurasi (RUN_OPTIMIZE=true)
#   5. serahkan ke CMD (supervisord)
# ---------------------------------------------------------------------------
set -e

PORT="${PORT:-8080}"
export PORT

# --- 1. nginx ---------------------------------------------------------------
echo "[entrypoint] menyiapkan nginx pada port ${PORT}"
mkdir -p /etc/nginx/conf.d
envsubst '${PORT}' \
    < /etc/nginx/templates/ams.conf.template \
    > /etc/nginx/conf.d/default.conf

# --- 2. storage -------------------------------------------------------------
echo "[entrypoint] menyiapkan direktori storage"
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true

# Symlink public/storage -> storage/app/public (untuk lampiran lokal).
# Diabaikan bila sudah ada.
if [ ! -e public/storage ]; then
    php artisan storage:link >/dev/null 2>&1 || true
fi

# --- 3. migrasi (opsional) --------------------------------------------------
if [ "${RUN_MIGRATIONS}" = "true" ]; then
    echo "[entrypoint] menjalankan migrasi database"
    php artisan migrate --force
fi

# --- 4. cache konfigurasi (opsional) ---------------------------------------
if [ "${RUN_OPTIMIZE}" = "true" ]; then
    echo "[entrypoint] membangun cache konfigurasi/route/view"
    php artisan optimize
fi

# --- 5. serahkan ke supervisord --------------------------------------------
echo "[entrypoint] mulai supervisord"
exec "$@"

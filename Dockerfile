# syntax=docker/dockerfile:1

###############################################################################
# Custom AMS — image produksi (Laravel 13 + Filament 3 + PostgreSQL)
#
# Dirancang untuk Cloud Run / container serverless lain:
#   - satu container berisi nginx + php-fpm (supervisord)
#   - mendengarkan $PORT (Cloud Run default 8080)
#   - aset Filament SUDAH ter-commit di public/css & public/js
#     sehingga TIDAK butuh Node/npm saat build
#   - tidak menyimpan state: DB & lampiran harus eksternal (lihat README)
###############################################################################

# ---------------------------------------------------------------------------
# ARG global (harus sebelum FROM pertama agar bisa dipakai di FROM)
# ---------------------------------------------------------------------------
# Versi PHP dapat dipin saat build:
#   docker build --build-arg PHP_VERSION=8.5 .
# 8.5.12+ WAJIB (perbaikan CVE-2026-109618 & CVE-2026-109619).
ARG PHP_VERSION=8.5

###############################################################################
# Stage 1 — vendor (composer)
###############################################################################
FROM composer:2 AS vendor

WORKDIR /app

# Salin manifest lebih dulu agar layer cache composer tidak invalid
# setiap kali kode berubah.
COPY composer.json composer.lock ./

# --no-scripts      : artisan belum ada di stage ini
# --ignore-platform-reqs : image composer:2 tidak punya ext-intl/gd/pgsql.
#                   Ekstensi itu diverifikasi di stage runtime (php:8.5-fpm),
#                   jadi pengecekan di stage ini aman dilewati.
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --no-scripts \
        --prefer-dist \
        --optimize-autoloader \
        --ignore-platform-reqs

###############################################################################
# Stage 2 — runtime (nginx + php-fpm)
###############################################################################
FROM php:${PHP_VERSION}-fpm-bookworm AS runtime

# ARG yang dipakai SETELAH FROM harus dideklarasikan ulang di dalam stage.
# Nilainya diwarisi dari ARG global di atas blok pertama.
ARG PHP_VERSION
# Jumlah job kompilasi ekstensi PHP.
#   default: semua core
#   VPS kecil (RAM < 2 GB): --build-arg BUILD_JOBS=1 untuk menghindari OOM
ARG BUILD_JOBS=0

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

# ---------------------------------------------------------------------------
# Paket sistem
#   nginx        : web server
#   supervisor   : menjalankan nginx + php-fpm sekaligus
#   gettext-base : envsubst untuk substitusi $PORT
#   *-dev        : header untuk kompilasi ekstensi PHP
# ---------------------------------------------------------------------------
RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx \
        supervisor \
        gettext-base \
        curl \
        ca-certificates \
        libpq-dev \
        libicu-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"${BUILD_JOBS:-$(nproc)}" \
        pdo_pgsql \
        pgsql \
        gd \
        intl \
        bcmath \
        zip \
        opcache \
        exif \
        pcntl \
    && apt-get purge -y --auto-remove \
        libpq-dev libicu-dev libpng-dev libjpeg62-turbo-dev \
        libfreetype6-dev libzip-dev libonig-dev libxml2-dev \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# ---------------------------------------------------------------------------
# Konfigurasi PHP & nginx
# ---------------------------------------------------------------------------
COPY docker/php.ini          /usr/local/etc/php/conf.d/99-ams.ini
COPY docker/nginx.conf.template /etc/nginx/templates/ams.conf.template
COPY docker/supervisord.conf /etc/supervisor/conf.d/ams.conf
COPY docker/entrypoint.sh    /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint \
    && rm -f /etc/nginx/sites-enabled/default

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# Aplikasi
# ---------------------------------------------------------------------------
COPY --from=vendor /app/vendor ./vendor
COPY . .

# Direktori yang harus bisa ditulis runtime.
# (Pada Cloud Run ini ephemeral — pakai object storage untuk data permanen.)
RUN mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Cache konfigurasi/route/view saat build supaya cold start ringan.
# CATATAN: config:cache membekukan nilai .env. Karena itu konfigurasi yang
# berubah antar-environment (DB, S3, APP_URL) dibaca dari env var runtime,
# dan pada Cloud Run kita TIDAK memakai config:cache untuk file .env —
# lihat docker/entrypoint.sh.
RUN php artisan package:discover --ansi || true

# Cloud Run mengirim $PORT; 8080 adalah default-nya.
ENV PORT=8080
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT}/up" || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisor/conf.d/ams.conf"]

#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/dmp"
PHP_BIN="${PHP_BIN:-php8.3}"

cd "$APP_DIR"

# Tarik kode terbaru dari GitHub
git fetch --all --prune
git reset --hard origin/main

# Install dependency produksi jika composer tersedia
if command -v composer >/dev/null 2>&1; then
    composer install --no-dev --optimize-autoloader --no-interaction
fi

# Rapikan permission sebelum cache & migrasi
chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
chmod -R 775 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

# Migrasi & rebuild cache
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache

# Pastikan ownership cache tetap milik www-data
chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

# Reload PHP-FPM & Nginx tanpa drop keras
systemctl reload php8.3-fpm 2>/dev/null || true
systemctl reload nginx

echo "🚀 Deployment Selesai! Website DMP sudah update."
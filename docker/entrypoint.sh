#!/bin/sh
set -e

# Ensure required writable Laravel and DomPDF directories exist inside persistent storage
mkdir -p \
    /var/www/html/storage/app/public \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/firebase \
    /var/www/html/storage/fonts \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R ug+rwX /var/www/html/storage /var/www/html/bootstrap/cache

# Ensure local public/storage symlink inside app container (for DomPDF / file_exists checks)
if [ ! -L /var/www/html/public/storage ]; then
    rm -rf /var/www/html/public/storage
    ln -s /var/www/html/storage/app/public /var/www/html/public/storage
fi

# Sync fresh baked public assets (including Vite public/build) to shared Nginx volume on boot
if [ -d /var/www/html/public-shared ]; then
    rm -rf /var/www/html/public-shared/build
    cp -a /var/www/html/public/. /var/www/html/public-shared/
    rm -rf /var/www/html/public-shared/storage
    ln -s /var/www/html/storage/app/public /var/www/html/public-shared/storage
fi

exec "$@"

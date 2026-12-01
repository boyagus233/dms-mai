#!/bin/sh
set -e

mkdir -p \
  /var/www/html/storage/app/public/signature \
  /var/www/html/storage/app/public/adhoc_documents \
  /var/www/html/storage/app/public/kalibrasi \
  /var/www/html/storage/app/public/documents \
  /var/www/html/storage/app/public/alat-ukur \
  /var/www/html/storage/framework/cache/data \
  /var/www/html/storage/framework/sessions \
  /var/www/html/storage/framework/views \
  /var/www/html/storage/logs \
  /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R u+rwX,g+rwX /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R o+rX /var/www/html/storage/app/public

if [ ! -L /var/www/html/public/storage ]; then
  rm -rf /var/www/html/public/storage
  ln -s ../storage/app/public /var/www/html/public/storage
fi

php /var/www/html/artisan config:cache --no-interaction || true
php /var/www/html/artisan route:clear --no-interaction || true
php /var/www/html/artisan view:cache --no-interaction || true

exec "$@"

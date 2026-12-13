#!/bin/sh
# Runs before every role in the image.
#
# Config and route caches are built here rather than in the Dockerfile because they capture
# the environment, and the environment is not known at build time. Migrations run only in the
# php role, so four containers starting together do not race each other to the same lock.
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache

if [ "$1" = "php-fpm" ]; then
  php artisan migrate --force
  php artisan storage:link || true
fi

exec "$@"

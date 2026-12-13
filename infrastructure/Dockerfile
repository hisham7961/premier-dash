# One image, four roles: php-fpm, the Horizon worker, the scheduler, and the public assets
# nginx serves out of a shared volume.
#
# Two stages so the compiled assets and the vendor tree are built with tools that do not ship
# in the runtime image.

# ─── Stage 1: PHP dependencies ────────────────────────────────────────────────
FROM composer:2 AS vendor

WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
# --no-scripts because artisan is not here yet; the scripts run in the final stage.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# ─── Stage 2: frontend assets ─────────────────────────────────────────────────
FROM node:22-alpine AS assets

WORKDIR /app
COPY backend/package.json backend/package-lock.json ./
RUN npm ci
COPY backend/ ./
RUN npm run build

# ─── Stage 3: runtime ─────────────────────────────────────────────────────────
FROM php:8.3-fpm-alpine AS runtime

RUN apk add --no-cache postgresql-dev icu-dev oniguruma-dev libzip-dev $PHPIZE_DEPS \
 && docker-php-ext-install pdo_pgsql bcmath intl opcache pcntl zip \
 && pecl install redis && docker-php-ext-enable redis \
 && apk del $PHPIZE_DEPS

COPY infrastructure/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY infrastructure/php/php.ini /usr/local/etc/php/conf.d/premier.ini
COPY infrastructure/php/www.conf /usr/local/etc/php-fpm.d/zz-premier.conf

WORKDIR /var/www/html

COPY backend/ ./
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev --classmap-authoritative \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R 775 storage bootstrap/cache

# The caches are built at start, not here: they bake in the environment, and the environment
# is not known until the container runs.
COPY infrastructure/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

USER www-data
ENTRYPOINT ["/usr/local/bin/entrypoint"]
CMD ["php-fpm", "-F"]

# One image for the four PHP roles — php-fpm, the Horizon worker, the scheduler and the
# artisan commands an operator runs — and a second, built from it, that is nginx carrying
# this release's compiled dashboard.
#
# Four stages so the compiled assets and the vendor tree are built with tools that do not
# ship in the runtime image, and so nginx serves assets that belong to the same commit as
# the API they talk to. What reaches any of them is bounded by /.dockerignore.
#
# The application stage is `runtime` and the nginx stage is `web`. Both are named in
# infrastructure/docker-compose.prod.yml as `target:`, and they have to be: `runtime` is no
# longer the last stage in this file, and a build with no target builds the last one.

# ─── Stage 1: PHP dependencies ────────────────────────────────────────────────
FROM composer:2 AS vendor

WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
# --no-scripts because artisan is not here yet; the scripts run in the final stage.
#
# --ignore-platform-req, named per extension rather than blanket. Two are named, and for the
# same reason: this stage only downloads and unpacks archives, it runs nothing, and the
# composer:2 image lacks both. laravel/horizon requires pcntl. The application requires bcmath
# — `OdooReconciliationDiscrepancies` calls `bccomp`, `bcmul` and `bcdiv` directly, and the
# requirement was added to composer.json in this review after the suite failed 46 tests on a
# container without the extension while nothing declared it.
#
# The runtime stage below installs both, and its `composer dump-autoload` re-checks the
# platform there, which is where the requirement is real: an image whose PHP lacked bcmath
# would fail that step rather than ship.
#
# The comment here used to say pcntl was the only extension composer:2 lacks. That was true
# when it was written and the `deployment` job disproved it the first run after bcmath was
# declared — which is the second time this job has caught an unbuildable image, and the reason
# it exists.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction \
    --ignore-platform-req=ext-pcntl \
    --ignore-platform-req=ext-bcmath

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

# The privacy policy is served unauthenticated, to the app stores' reviewers among others,
# and LegalController reads it from base_path('../docs/legal/') — which resolves to
# /var/www/docs/legal here. Without this copy the route answers 404 in the image while
# passing every test in the repository, where the directory is simply there.
COPY docs/legal /var/www/docs/legal

# The autoloader is dumped here rather than in the vendor stage for two reasons:
# --classmap-authoritative maps the application's own classes, which exist only after the
# `COPY backend/ ./` above, and the post-autoload-dump hook runs `artisan package:discover`,
# which needs this image's PHP and its extensions rather than the composer image's.
#
# But php:8.3-fpm-alpine has no composer, so this line exited 127 — command not found — the
# first time the image was ever built, which was in CI this cycle. Mounted rather than copied:
# the binary is present for this one step and is not a layer of the image that runs in
# production, which has no business carrying a package manager. Verified that the mount both
# appears during the step and leaves nothing behind afterwards.
#
# No --ignore-platform-req here, unlike the vendor stage: this image installs pcntl and bcmath,
# so both platform requirements are genuinely satisfied at the point they are genuinely checked.
# This step is the enforcement — an image whose PHP lacked either would fail here rather than
# ship and fatal in the Data Quality Center on the day somebody opened it.
RUN --mount=from=composer:2,source=/usr/bin/composer,target=/usr/local/bin/composer \
    composer dump-autoload --optimize --no-dev --classmap-authoritative \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R 775 storage bootstrap/cache

# The caches are built at start, not here: they bake in the environment, and the environment
# is not known until the container runs.
COPY infrastructure/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

USER www-data
ENTRYPOINT ["/usr/local/bin/entrypoint"]
CMD ["php-fpm", "-F"]

# ─── Stage 4: the web server ──────────────────────────────────────────────────
#
# nginx carries its own copy of this release's `public/`, taken from the stage above, rather
# than reading a named volume shared with php. A named volume is filled from the image only
# while it is empty: the first deployment populated it and every deployment after that found
# it non-empty and left release 1's JavaScript in place, served against a newer API, with
# nothing anywhere reporting a fault. An image rebuilt per release cannot do that.
#
# The nginx configuration itself stays a bind mount from infrastructure/nginx/, because it is
# edited and reloaded independently of a release.
FROM nginx:1.27-alpine AS web

COPY --from=runtime /var/www/html/public /var/www/html/public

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
# --ignore-platform-req, named per extension rather than blanket. Three are named, and for the
# same reason: this stage only downloads and unpacks archives, it runs nothing, and the
# composer:2 image lacks all three. laravel/horizon requires pcntl. The application requires
# bcmath — `OdooReconciliationDiscrepancies` calls `bccomp`, `bcmul` and `bcdiv` directly — and
# intl, which V4's legal sources need for the collator and the formatters they cite text with.
#
# The runtime stage below installs all three, and its `composer dump-autoload` re-checks the
# platform there, which is where the requirement is real: an image whose PHP lacked bcmath or
# intl would fail that step rather than ship.
#
# The comment here used to say pcntl was the only extension composer:2 lacks, then that it was
# two. Each time the `deployment` job disproved it on the first run after a new requirement was
# declared — ext-intl arrived with M1b's versioned legal sources and this stage has been
# failing since, which is the third time this job has caught an unbuildable image and exactly
# the reason it exists. The lesson the first two did not teach: *declaring* a platform
# requirement in composer.json is a change to this file as well, because this stage's image is
# not the runtime's.
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction \
    --ignore-platform-req=ext-pcntl \
    --ignore-platform-req=ext-bcmath \
    --ignore-platform-req=ext-intl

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

# The headless browser PDF export needs, and the fonts it needs to draw Arabic with.
#
# Until this layer existed, no documented deployment installed a browser and no deployment
# document said which package to add — so `ReportWriter::findBrowser()` returned null on every
# by-the-book installation and the five export surfaces answered 503 `pdf_unavailable` for the
# life of the install. The answer was honest and nothing told the owner how to make it false.
#
# `chromium` is Alpine's own build, which puts the binary at /usr/bin/chromium — the first
# path `findBrowser()` tries. It is the largest thing in this image by a distance: roughly
# 450 MB of the layer, against about 200 MB for everything else. That is the price of the
# feature, and it is paid once per release on a host that `DEPLOYMENT.md` §1 already asks for
# 40 GB on. An installation that does not want it can remove this line and get the honest 503
# back; nothing else in the image depends on it.
#
# The fonts are not optional with it. Chromium draws with the fontconfig fonts the machine
# has, and php:8.3-fpm-alpine has none at all: without these an Arabic report renders as a
# page of empty boxes, which is worse than no PDF because it looks like a file.
# `font-noto-arabic` carries the Arabic script and `ttf-dejavu` the Latin digits and the
# product names that travel beside it.
RUN apk add --no-cache chromium font-noto-arabic ttf-dejavu fontconfig \
 && fc-cache -f \
 && chromium --version

# What reads the words on photographs and scanned pages: Tesseract with its data for Arabic and
# English and for pages that lie on their side, and poppler, whose `pdftoppm` draws the pages of a
# PDF for it. About 48 MB. Without them the application says of every scan that it is kept and that
# nothing in it was read, so a language that has gone missing would be noticed by nobody. It fails
# the build here instead.
#
# `prlimit` (util-linux-misc) starts each of them with a bound on its memory. Without it none of them
# is started at all, which would look the same as a language gone missing, so it is asked for here too.
RUN apk add --no-cache tesseract-ocr tesseract-ocr-data-ara tesseract-ocr-data-eng tesseract-ocr-data-osd poppler-utils util-linux-misc \
 && test "$(tesseract --list-langs | grep -cxE 'ara|eng|osd')" = 3 \
 && test -x /usr/bin/pdftoppm && test -x /usr/bin/pdfinfo && test -x /usr/bin/prlimit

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
# No --ignore-platform-req here, unlike the vendor stage: this image installs pcntl, bcmath and
# intl, so every platform requirement is genuinely satisfied at the point it is genuinely
# checked. This step is the enforcement — an image whose PHP lacked one would fail here rather
# than ship and fatal in the Data Quality Center, or in a legal citation, on the day somebody
# opened it.
RUN --mount=from=composer:2,source=/usr/bin/composer,target=/usr/local/bin/composer \
    composer dump-autoload --optimize --no-dev --classmap-authoritative \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R 775 storage bootstrap/cache

# The caches are built at start, not here: they bake in the environment, and the environment
# is not known until the container runs.
COPY infrastructure/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

# Which commit and which release this image is. Declared after the build steps so a change to
# either does not invalidate a single cached layer.
#
# The rollback procedure addresses a release by `APP_VERSION` and its fallback says to
# "rebuild it from the tag it was built from" — and before this there was no mapping from
# either to a commit anywhere: `git tag | wc -l` was 0, no document created one, and no image
# carried a label. An operator at 2am had `APP_VERSION` and nothing to resolve it with. Now
# `docker image inspect premier-dashboard:$APP_VERSION` answers, offline, from the artefact
# that is actually running.
#
# Empty by default and passed from compose, which reads GIT_SHA from the environment
# (`docs/RUNBOOK.md` §1 exports it). CI's `deployment` job refuses an image whose revision
# label is absent or disagrees with the commit being built, so a release cannot ship without
# one.
ARG GIT_SHA=""
ARG APP_VERSION=""
LABEL org.opencontainers.image.revision=$GIT_SHA \
      org.opencontainers.image.version=$APP_VERSION \
      org.opencontainers.image.title="Premier Dashboard" \
      org.opencontainers.image.source="https://github.com/hisham7961/premier-dash"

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

# The same provenance on the front-end image. Both are built from one commit in one
# `docker compose build`, and a rollback that restored one and rebuilt the other from a
# different commit is precisely the failure this pair of labels makes visible.
ARG GIT_SHA=""
ARG APP_VERSION=""
LABEL org.opencontainers.image.revision=$GIT_SHA \
      org.opencontainers.image.version=$APP_VERSION \
      org.opencontainers.image.title="Premier Dashboard (web)" \
      org.opencontainers.image.source="https://github.com/hisham7961/premier-dash"

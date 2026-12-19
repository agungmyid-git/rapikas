# RapiKas di atas FrankenPHP.
#
# Tanpa Octane: RapiKas tidak memasang laravel/octane, jadi FrankenPHP bekerja
# sebagai peladen web biasa yang melayani /app/public. Kalau nanti Octane
# dipasang, yang berubah cuma CMD di bagian bawah.
FROM dunglas/frankenphp:1-php8.4 AS base

# pdo_mysql wajib — RapiKas memakai MySQL, satu basis data pusat dan satu per
# usaha. intl untuk pemformatan, bcmath untuk perbandingan nilai uang yang
# tepat, gd untuk logo usaha.
RUN install-php-extensions \
        pcntl \
        intl \
        bcmath \
        zip \
        gd \
        opcache \
        pdo_mysql

# mysqldump dipanggil oleh rapikas:cadangkan dari dalam container.
RUN apt-get update \
    && apt-get install -y --no-install-recommends default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# ---------------------------------------------------------------- dependensi
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# --------------------------------------------------------------- aset depan
FROM node:22-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# ------------------------------------------------------------------ produksi
FROM base AS production

ENV APP_ENV=production \
    APP_DEBUG=false

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

# Jalur ditulis satu per satu, bukan dengan brace expansion. RUN dijalankan
# /bin/sh — dash, bukan bash — yang tidak mengenal {a,b,c} dan akan membuat
# satu direktori bernama harfiah seperti itu. FINURA pernah gagal berulang
# tanpa henti karena hal ini.
RUN rm -rf public/storage \
    && composer dump-autoload --optimize --no-dev --classmap-authoritative \
    && mkdir -p storage/framework/cache \
    && mkdir -p storage/framework/sessions \
    && mkdir -p storage/framework/views \
    && mkdir -p storage/logs \
    && mkdir -p storage/app/cadangan \
    && chown -R www-data:www-data storage bootstrap/cache

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'opcache.enable=1' \
        'opcache.jit=tracing' \
        'opcache.jit_buffer_size=64M' \
        'memory_limit=512M' \
        'upload_max_filesize=16M' \
        'post_max_size=20M' \
        > "$PHP_INI_DIR/conf.d/rapikas.ini"

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 80 443

ENTRYPOINT ["entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

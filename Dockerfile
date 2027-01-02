# syntax=docker/dockerfile:1

# ------------------------------------------------------------------------------
# Stage 1: Base runtime (PHP 8.5 FPM + Nginx + Supervisor + PostgreSQL drivers)
# ------------------------------------------------------------------------------
FROM php:8.5-fpm-alpine AS base

RUN apk add --no-cache \
        nginx \
        supervisor \
        curl \
        tzdata \
        libpq \
        icu-libs \
        libstdc++ \
        libzip \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        postgresql-dev \
        icu-dev \
        libzip-dev \
        linux-headers \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        pdo_mysql \
        bcmath \
        intl \
        zip \
        pcntl \
        exif \
    && apk del .build-deps \
    && rm -rf /tmp/pear /var/cache/apk/*

# PHP, PHP-FPM, Nginx & Supervisor configurations
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/nginx/default.conf.template /etc/nginx/templates/default.conf.template
COPY docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY docker/keep-alive.sh /usr/local/bin/keep-alive.sh

RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh /usr/local/bin/keep-alive.sh \
    && chmod +x /usr/local/bin/entrypoint.sh /usr/local/bin/keep-alive.sh \
    && mkdir -p /run/nginx /var/lib/nginx/tmp \
    && sed 's/__PORT__/80/g' /etc/nginx/templates/default.conf.template > /etc/nginx/http.d/default.conf \
    && chown -R www-data:www-data /var/lib/nginx /var/log/nginx /run/nginx \
    && nginx -t

WORKDIR /var/www/html

# ------------------------------------------------------------------------------
# Stage 2: Composer production dependencies (built on matching PHP 8.5 runtime)
# ------------------------------------------------------------------------------
FROM base AS composer_deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

COPY . .
RUN mkdir -p \
        bootstrap/cache \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan package:discover --ansi

# ------------------------------------------------------------------------------
# Stage 3: Frontend production build (React 19 + Tailwind CSS v4 + Vite 8)
# ------------------------------------------------------------------------------
FROM node:22-alpine AS frontend_assets

ARG NEON_REALTIME_URL=""
ARG NEON_AUTH_BASE_URL=""

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
COPY --from=composer_deps /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views

RUN mkdir -p storage/framework/views && npm run build

# ------------------------------------------------------------------------------
# Stage 4: Local development target (includes dev packages & live OPcache)
# ------------------------------------------------------------------------------
FROM base AS development

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php-dev.ini /usr/local/etc/php/conf.d/99-dev.ini

COPY composer.json composer.lock ./
RUN composer install \
    --no-interaction \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

COPY . .
COPY --from=frontend_assets /app/public/build ./public/build

RUN mkdir -p \
        bootstrap/cache \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
    && composer dump-autoload --no-interaction \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=local \
    APP_DEBUG=true \
    LOG_CHANNEL=stderr \
    PORT=80

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT:-80}/up" || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

# ------------------------------------------------------------------------------
# Stage 5: Production image (default final target)
# ------------------------------------------------------------------------------
FROM base AS production

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PORT=80

COPY --from=composer_deps --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=frontend_assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

RUN rm -rf /var/www/html/docker \
    && mkdir -p \
        bootstrap/cache \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT:-80}/up" || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

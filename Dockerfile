# syntax=docker/dockerfile:1

FROM php:8.4-cli

# PHP extensions required by Laravel + Posty (PostgreSQL/pgvector, phpredis, Horizon, medialibrary, ...)
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
        bcmath \
        curl \
        exif \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        redis \
        sockets \
        zip

# Node.js (Vite + Wayfinder run `php artisan` during `npm run build`)
COPY --from=node:22-bookworm /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

# PHP runtime tuning for the `php artisan serve` built-in server
ENV PHP_CLI_SERVER_WORKERS=4

COPY . .

# Laravel needs these writable; `artisan` must exist before composer's post-autoload-dump hook
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader

RUN npm ci --no-audit --no-fund

# Build frontend assets (generates resources/js/{actions,routes,wayfinder} via Wayfinder)
RUN npm run build

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

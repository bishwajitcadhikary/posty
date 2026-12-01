# syntax=docker/dockerfile:1

# ------------------------------------------------------------------------------
# Stage 1: Base PHP + FrankenPHP runtime with required extensions (heavily cached)
# ------------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4-bookworm AS php-base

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

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-posty.ini

WORKDIR /var/www/html

# ------------------------------------------------------------------------------
# Stage 2: Composer production dependencies (cached until composer.lock changes)
# ------------------------------------------------------------------------------
FROM php-base AS composer-deps

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY composer.json composer.lock ./

RUN --mount=type=cache,target=/root/.composer/cache \
    composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --no-interaction \
        --no-progress \
        --prefer-dist

# ------------------------------------------------------------------------------
# Stage 3: Node dependencies (cached until package-lock.json changes)
# ------------------------------------------------------------------------------
FROM php-base AS node-deps

COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY package.json package-lock.json ./

RUN --mount=type=cache,target=/root/.npm \
    npm ci --no-audit --no-fund

# ------------------------------------------------------------------------------
# Stage 4: App + optimized autoloader
# ------------------------------------------------------------------------------
FROM composer-deps AS vendor

COPY app app
COPY bootstrap bootstrap
COPY config config
COPY database database
COPY lang lang
COPY public public
COPY resources resources
COPY routes routes
COPY artisan ./

RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

# ------------------------------------------------------------------------------
# Stage 5: Frontend build (Vite + Wayfinder; reuses cached node_modules)
# ------------------------------------------------------------------------------
FROM node-deps AS assets

COPY --from=vendor /var/www/html /var/www/html
COPY vite.config.ts tsconfig.json components.json ./

RUN npm run build

# ------------------------------------------------------------------------------
# Stage 6: Lean production runtime (no Node, no npm, no Composer)
# ------------------------------------------------------------------------------
FROM php-base AS runtime

ENV XDG_DATA_HOME=/tmp/caddy-data \
    XDG_CONFIG_HOME=/tmp/caddy-config

COPY --chown=www-data:www-data --from=vendor /var/www/html /var/www/html
COPY --chown=www-data:www-data --from=assets /var/www/html/public/build /var/www/html/public/build

COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint.sh

RUN chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage \
    && chown -R www-data:www-data storage bootstrap/cache public/storage

USER www-data

EXPOSE 8000

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

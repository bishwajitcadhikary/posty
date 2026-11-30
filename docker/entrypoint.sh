#!/bin/sh
set -e

# Ensure Laravel writable directories exist (storage may be a fresh named volume)
mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Only the primary web container runs migrations and warms framework caches
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
    if [ "${APP_ENV:-production}" = "production" ]; then
        php artisan optimize
    fi
fi

exec "$@"

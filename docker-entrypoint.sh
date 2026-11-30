#!/bin/sh
set -e

# Ensure Laravel writable directories exist (storage may be a fresh volume)
mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Public symlink for uploaded media / public files (harmless if it already exists)
php artisan storage:link --force 2>/dev/null || true

# Run database migrations
php artisan migrate --force

exec "$@"

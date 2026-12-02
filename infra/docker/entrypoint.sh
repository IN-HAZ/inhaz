#!/bin/sh
set -e

cd /var/www/html

# Ensure Laravel's required directory structure exists
# (bind-mount or fresh clone may be missing these)
mkdir -p \
    storage/framework/views \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/app/private \
    storage/logs \
    bootstrap/cache

# Fix ownership so www-data can write
chown -R www-data:www-data storage bootstrap/cache

# Only the main `php` service migrates; reverb/queue reuse the image and
# would otherwise race on the migrations table.
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
    # Non-fatal: RustFS may still be starting; re-run with `make storage`.
    php artisan inhaz:storage:init || true
fi

exec "$@"

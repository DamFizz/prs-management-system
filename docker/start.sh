#!/bin/sh
# Boot sequence for the production container.
set -e

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY is not set. Generate one locally with: php artisan prs:secrets" >&2
    exit 1
fi

php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Safe on every boot: migrations only run what's new; the seeder only creates missing roles/accounts.
php artisan migrate --force --no-interaction
php artisan db:seed --force --no-interaction

# Emergency admin recovery — does nothing unless ADMIN_FORCE_RESET=true.
php artisan prs:recover-admin

exec frankenphp php-server --listen ":${PORT:-8080}" --root /app/public

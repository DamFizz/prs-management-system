#!/bin/sh
# Boot sequence for the production container.
set -e

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY is not set. Generate one locally with: php artisan prs:secrets" >&2
    exit 1
fi

# Cache on the server's own disk, never in the database: settings are read on every request
# (including Render's health checks), and a database cache would keep Neon awake all day and
# use up its free monthly compute. (Overrides CACHE_STORE from the dashboard on purpose.)
export CACHE_STORE=file

php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Safe on every boot: migrations only run what's new; the seeder only creates missing roles/accounts.
# If the database can't be reached (e.g. Neon's free monthly limit), still start: pages then show
# a "database unavailable" notice instead of the whole deploy failing.
if php artisan migrate --force --no-interaction; then
    # Moving databases: copies the old one's rows in (only when COPY_FROM_DB_URL is set and the
    # new database is still empty). Must run before the seeder adds the starting accounts.
    if php artisan prs:copy-old-database; then
        php artisan db:seed --force --no-interaction || echo "WARNING: seeding failed" >&2
    else
        echo "WARNING: copying the old database failed — not seeding, so the next deploy can try again" >&2
    fi
    # Emergency admin recovery — does nothing unless ADMIN_FORCE_RESET=true.
    php artisan prs:recover-admin || true
else
    echo "WARNING: database not reachable — starting without migrations" >&2
fi

exec frankenphp php-server --listen ":${PORT:-8080}" --root /app/public

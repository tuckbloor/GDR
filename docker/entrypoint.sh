#!/bin/sh
set -eu

cd /var/www/html

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/database \
    /srv/gdr/repositories

# Persist the Laravel application key with the Docker data so sessions remain
# valid when the container is rebuilt.
if [ -z "${APP_KEY:-}" ]; then
    KEY_FILE="/var/www/html/storage/.gdr-app-key"
    if [ ! -s "$KEY_FILE" ]; then
        umask 077
        printf 'base64:%s\n' "$(php -r 'echo base64_encode(random_bytes(32));')" > "$KEY_FILE"
    fi
    export APP_KEY="$(cat "$KEY_FILE")"
fi

DB_FILE="${DB_DATABASE:-/var/www/html/storage/database/database.sqlite}"
mkdir -p "$(dirname "$DB_FILE")"
touch "$DB_FILE"

# Docker Desktop bind mounts can report ownership differently by platform,
# so permission changes are best-effort on mounted folders.
chown -R www-data:www-data storage /srv/gdr/repositories 2>/dev/null || true
chmod -R u+rwX,g+rwX storage /srv/gdr/repositories 2>/dev/null || true

php artisan migrate --force
php artisan optimize:clear >/dev/null 2>&1 || true

exec "$@"

#!/bin/bash
# Entrypoint for the production image (see Dockerfile).
# Prepares writable directories, which may be freshly-mounted empty volumes,
# and runs database migrations before handing off to the given command.

set -e

cd /var/www/bookstack

mkdir -p storage/uploads/files storage/uploads/images \
    storage/framework/cache storage/framework/sessions storage/framework/views \
    storage/logs public/uploads themes bootstrap/cache
chown -R www-data:www-data storage/uploads public/uploads themes \
    storage/framework storage/logs bootstrap/cache

if [[ "${BOOKSTACK_SKIP_MIGRATIONS:-false}" != "true" ]]; then
    php artisan migrate --force
fi

exec docker-php-entrypoint "$@"

#!/bin/sh
set -e

if [ -n "$DB_SSL_CA_BASE64" ]; then
    echo "$DB_SSL_CA_BASE64" | base64 -d > /tmp/db-ca.pem
    chmod 644 /tmp/db-ca.pem
    export MYSQL_ATTR_SSL_CA=/tmp/db-ca.pem
fi

if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

if [ "$RUN_SEED" = "true" ]; then
    php artisan db:seed --force --no-interaction
fi

exec "$@"

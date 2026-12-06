#!/bin/sh
set -e

PORT_TO_USE="${PORT:-10000}"
sed -i "s/__PORT__/${PORT_TO_USE}/g" /etc/nginx/http.d/default.conf

mkdir -p storage/app/mpdf storage/app/public/avatars storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

attempt=0
until php artisan migrate --database=pgsql_direct --force; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 15 ]; then
        echo "Migrations failed after 15 attempts." >&2
        exit 1
    fi
    echo "Waiting for PostgreSQL..."
    sleep 2
done

if php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    exit(\App\Models\User::count() === 0 ? 0 : 1);
'; then
    echo "Seeding initial admin user..."
    php artisan db:seed --force
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

php-fpm -D

if [ "${RUN_EMBEDDED_WORKER:-true}" = "true" ]; then
    (
        while true; do
            su-exec www-data php artisan queue:work --tries=5 --sleep=3 --max-time=3600 || true
            sleep 2
        done
    ) &
    (
        while true; do
            su-exec www-data php artisan schedule:work || true
            sleep 5
        done
    ) &
fi

exec nginx -g "daemon off;"

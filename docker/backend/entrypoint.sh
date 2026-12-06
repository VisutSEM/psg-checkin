#!/bin/sh
set -e

mkdir -p storage/app/mpdf storage/app/public/avatars storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

echo "Waiting for PostgreSQL ${DB_HOST:-db}:${DB_PORT:-5432}..."
attempt=0
until php -r '
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv("DB_HOST") ?: "db", getenv("DB_PORT") ?: "5432", getenv("DB_DATABASE") ?: "psg_checkin");
    try {
        new PDO($dsn, getenv("DB_USERNAME") ?: "psg", getenv("DB_PASSWORD") ?: "");
        exit(0);
    } catch (Throwable $e) {
        exit(1);
    }
' >/dev/null 2>&1; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 45 ]; then
        echo "Database did not become ready in time." >&2
        exit 1
    fi
    sleep 2
done

if [ "$1" = "php-fpm" ]; then
    php artisan migrate --force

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
    exec "$@"
fi

exec su-exec www-data "$@"

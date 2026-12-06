# Task 8: Deployment and maintenance

## Build (paths assume /var/www/psg)
```bash
cd /var/www/psg/backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache
cd ../frontend && npm ci && npm run build
```
Set `APP_ENV=production`, `APP_DEBUG=false`. Make `storage` and `bootstrap/cache` writable by `www-data`.
Do not run the demo seeder blindly: edit its values first.

**/etc/nginx/sites-available/psg** (then add HTTPS with certbot)
```nginx
server {
    listen 80;
    server_name checkin.example.com;
    root /var/www/psg/frontend/dist;

    location / { try_files $uri $uri/ /index.html; }

    location /api {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/psg/backend/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

**/etc/supervisor/conf.d/psg-queue.conf**
```ini
[program:psg-queue]
command=php /var/www/psg/backend/artisan queue:work --tries=5
user=www-data
autostart=true
autorestart=true
```

**crontab for www-data**
```
* * * * * cd /var/www/psg/backend && php artisan schedule:run >> /dev/null 2>&1
```

## Maintenance
- Daily database backup.
- Check `php artisan queue:failed`.
- Run `php artisan queue:restart` after each deploy.
- Staff location is personal data: tell staff what is recorded and set a retention period (PDPA).

## Later
Admin web screens, leave requests, shift schedules, monthly reports.

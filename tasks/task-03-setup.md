# Task 3: Project setup

Needs PHP 8.3+, Composer, Node 22+, MySQL.

```bash
mkdir PSG-Checkin-app && cd PSG-Checkin-app
composer create-project laravel/laravel backend
cd backend
php artisan install:api
composer require mpdf/mpdf
cd ..
npm create vite@latest frontend -- --template vue
cd frontend
npm install
npm install vue-router vue-qrcode-reader qrcode
npm install -D vite-plugin-pwa
```

**backend/.env** (edit these keys)
```
APP_NAME=PSG-Checkin
DB_CONNECTION=mysql
DB_DATABASE=psg_checkin
DB_USERNAME=psg
DB_PASSWORD=change-me
QUEUE_CONNECTION=database
CACHE_STORE=database
TELEGRAM_BOT_TOKEN=
GPS_MAX_ACCURACY_M=50
```

In `backend/config/app.php` set `'timezone' => 'Asia/Bangkok',`.

## Telegram
1. In Telegram, message **@BotFather**, send `/newbot`, copy the token to `.env`.
2. Add the bot to each branch group and send `/start@your_bot_name`.
3. Open `https://api.telegram.org/bot<TOKEN>/getUpdates` and copy `chat.id` (groups are negative). Keep the token private.

## Done when
- [ ] `php artisan serve` and `npm run dev` both start.

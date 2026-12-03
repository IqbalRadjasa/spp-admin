#!/bin/sh
set -e

cd /var/www/html

# Pastikan permission tetap aman saat runtime
chown -R www-data:www-data storage bootstrap/cache

# Jalankan migrasi & cache konfigurasi/route/view
php artisan migrate --force || true
php artisan config:clear
php artisan cache:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Jalankan PHP-FPM di background
php-fpm -D

# Jalankan Laravel Queue Worker di background (hemat memori untuk free tier)
php artisan queue:work --tries=3 --sleep=3 --max-time=3600 &

# Jalankan Laravel Scheduler loop setiap 60 detik di background
(
  while true; do
    php artisan schedule:run --no-interaction >> /var/log/laravel-schedule.log 2>&1
    sleep 60
  done
) &

# Jalankan Nginx di foreground agar container tetap hidup
exec nginx -g "daemon off;"
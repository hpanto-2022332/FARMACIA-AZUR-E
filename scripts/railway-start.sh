#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

mkdir -p \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/storage/app/public/products \
    /var/www/html/storage/app/private/backups \
    /var/www/html/bootstrap/cache

php artisan migrate --force

USER_COUNT="$(php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Models\User::count();')"
if [ "${USER_COUNT}" = "0" ]; then
    php artisan db:seed --class=BranchAndUserSeeder --force
fi

if [ ! -L /var/www/html/public/storage ]; then
    php artisan storage:link || true
fi

php artisan optimize:clear
php artisan filament:optimize
php artisan optimize

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

exec apache2-foreground

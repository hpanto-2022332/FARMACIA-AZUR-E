FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    git \
    libicu-dev \
    libonig-dev \
    libzip-dev \
    unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip bcmath opcache \
    && rm -rf /var/lib/apt/lists/*

RUN { \
    echo 'memory_limit=256M'; \
    echo 'upload_max_filesize=20M'; \
    echo 'post_max_size=25M'; \
    echo 'max_execution_time=120'; \
    echo 'opcache.enable=1'; \
    echo 'opcache.memory_consumption=128'; \
    echo 'opcache.interned_strings_buffer=16'; \
    echo 'opcache.max_accelerated_files=10000'; \
    echo 'opcache.validate_timestamps=0'; \
    echo 'expose_php=Off'; \
} > /usr/local/etc/php/conf.d/app.ini

RUN a2enmod rewrite headers deflate expires \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && { \
        echo '<Directory /var/www/html/public>'; \
        echo '    Options -Indexes +FollowSymLinks'; \
        echo '    AllowOverride All'; \
        echo '    Require all granted'; \
        echo '</Directory>'; \
        echo 'ServerTokens Prod'; \
        echo 'ServerSignature Off'; \
        echo 'Header always unset X-Powered-By'; \
        echo '<IfModule mod_deflate.c>'; \
        echo '    AddOutputFilterByType DEFLATE text/html text/plain text/css application/javascript text/javascript application/json image/svg+xml font/woff2'; \
        echo '</IfModule>'; \
        echo '<IfModule mod_expires.c>'; \
        echo '    ExpiresActive On'; \
        echo '    ExpiresByType image/svg+xml "access plus 1 month"'; \
        echo '    ExpiresByType image/png "access plus 1 month"'; \
        echo '    ExpiresByType image/jpeg "access plus 1 month"'; \
        echo '    ExpiresByType image/webp "access plus 1 month"'; \
        echo '    ExpiresByType image/x-icon "access plus 1 month"'; \
        echo '    ExpiresByType text/css "access plus 1 month"'; \
        echo '    ExpiresByType application/javascript "access plus 1 month"'; \
        echo '    ExpiresByType font/woff2 "access plus 1 year"'; \
        echo '</IfModule>'; \
    } > /etc/apache2/conf-available/laravel.conf \
    && a2enconf laravel

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .

RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        storage/app/private/backups \
        bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan package:discover --ansi \
    && php artisan filament:upgrade \
    && php artisan filament:assets \
    && sed -i 's/\r$//' /var/www/html/scripts/railway-start.sh \
    && chmod +x /var/www/html/scripts/railway-start.sh \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 8080

CMD ["/var/www/html/scripts/railway-start.sh"]

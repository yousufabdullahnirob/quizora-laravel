
FROM php:8.4-apache

RUN apt-get update && apt-get install -y \
    libcurl4-openssl-dev \
    libonig-dev \
    libpq-dev \
    libzip-dev \
    unzip \
    && docker-php-ext-install \
    pdo_pgsql mbstring zip curl bcmath \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

RUN mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    public/uploads/avatars \
    && chown -R www-data:www-data storage bootstrap/cache public/uploads \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' \
       /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:10000>/' \
       /etc/apache2/sites-available/000-default.conf \
    && printf '\n<Directory /var/www/html/public>\nAllowOverride All\nRequire all granted\n</Directory>\nServerName localhost\n' \
       >> /etc/apache2/apache2.conf \
    && printf 'upload_max_filesize=20M\npost_max_size=25M\nmemory_limit=256M\n' \
       > /usr/local/etc/php/conf.d/quizora.ini

ENV PORT=10000

EXPOSE 10000

CMD ["sh", "-c", "set -e; php artisan storage:link || true; php artisan migrate --force; php artisan queue:work --tries=1 --timeout=300 & (while true; do php artisan schedule:run --no-interaction; sleep 1; done) & exec apache2-foreground"]

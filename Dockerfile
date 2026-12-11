FROM composer:2 AS composer

FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev libxml2-dev poppler-utils unzip \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring dom \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/counsel-php
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

COPY *.php ./
COPY app/ app/
COPY lang/ lang/
COPY public/ public/
COPY views/ views/
COPY schema/create-admin.php schema/create-admin.php
COPY schema/migrate-additions.php schema/migrate-additions.php
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/uploads.ini /usr/local/etc/php/conf.d/uploads.ini
COPY docker/create-admin.sh /usr/local/bin/counsel-create-admin

RUN mkdir -p /var/www/storage/private \
    && chown www-data:www-data /var/www/storage/private \
    && chmod 0755 /usr/local/bin/counsel-create-admin

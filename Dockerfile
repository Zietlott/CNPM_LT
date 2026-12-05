FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader


FROM php:8.3-apache

COPY docker/apache-fitzone.conf /etc/apache2/conf-available/fitzone.conf
RUN docker-php-ext-install pdo_mysql \
    && a2enmod ssl \
    && a2disconf other-vhosts-access-log \
    && sed -i 's/ combined$/ fitzone_access/' /etc/apache2/sites-available/000-default.conf \
    && a2enconf fitzone

COPY --from=vendor /app/vendor/ /var/www/html/vendor/

COPY backend/ /var/www/html/backend/
COPY frontend/ /var/www/html/frontend/

FROM php:8.2-apache

RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd pdo pdo_mysql mysqli

RUN a2enmod rewrite

RUN mkdir -p /var/lib/php/sessions && chmod 777 /var/lib/php/sessions

COPY php.ini /usr/local/etc/php/php.ini

EXPOSE 80

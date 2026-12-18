FROM php:8.3-apache-bookworm

ARG DEV_UID=1000
ARG DEV_GID=1000

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
       libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
       libzip-dev libonig-dev libcurl4-openssl-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd mysqli pdo_mysql zip \
    && for ext in curl mbstring; do \
         if ! php -r "exit(extension_loaded('$ext') ? 0 : 1);"; then \
           docker-php-ext-install -j"$(nproc)" "$ext" || exit 1; \
         fi; \
       done \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers

# Apache's PHP worker matches the WSL checkout owner.
RUN test "$DEV_UID" -gt 0 && test "$DEV_GID" -gt 0 \
    && groupmod -g "$DEV_GID" www-data \
    && usermod -u "$DEV_UID" -g "$DEV_GID" www-data

COPY site.conf /etc/apache2/sites-available/000-default.conf
COPY development.ini /usr/local/etc/php/conf.d/99-commerce-development.ini

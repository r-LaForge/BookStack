# Production image for this fork of BookStack.
#
# BookStack upstream does not publish an official image (dev/docker is a
# development setup that bind-mounts the source), so this builds a
# self-contained one: front-end assets and composer dependencies are built in
# separate stages and copied into a php/apache runtime.
#
# Configure everything via environment variables (see .env.example.complete);
# no .env file is baked in. Persist storage/uploads, public/uploads and themes.

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY dev/build ./dev/build
COPY resources ./resources
COPY tsconfig.json ./
RUN npm run production

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist \
        --ignore-platform-req=ext-gd --ignore-platform-req=ext-ldap
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM php:8.3-apache

RUN apt-get update && \
    apt-get install -y --no-install-recommends \
        libfreetype-dev \
        libjpeg62-turbo-dev \
        libldap2-dev \
        libpng-dev \
        libzip-dev && \
    docker-php-ext-configure ldap --with-libdir="lib/$(gcc -dumpmachine)" && \
    docker-php-ext-configure gd --with-freetype --with-jpeg && \
    docker-php-ext-install -j"$(nproc)" pdo_mysql gd ldap zip opcache && \
    rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/bookstack/public
RUN a2enmod rewrite headers && \
    sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf && \
    sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf && \
    printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/security-hardening.conf && \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" && \
    { \
        echo 'memory_limit = 512M'; \
        echo 'upload_max_filesize = 50M'; \
        echo 'post_max_size = 50M'; \
        echo 'expose_php = Off'; \
    } > "$PHP_INI_DIR/conf.d/bookstack.ini"

WORKDIR /var/www/bookstack
COPY --from=vendor /app ./
COPY --from=assets /app/public/dist ./public/dist
COPY docker-entrypoint.sh /usr/local/bin/bookstack-entrypoint
RUN rm -rf .git node_modules tests dev/docker && \
    chmod +x /usr/local/bin/bookstack-entrypoint && \
    chown -R www-data:www-data storage bootstrap/cache public/uploads themes

EXPOSE 80
ENTRYPOINT ["bookstack-entrypoint"]
CMD ["apache2-foreground"]

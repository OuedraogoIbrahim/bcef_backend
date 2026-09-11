# ============================================================
# Dockerfile — Laravel Backend (PHP 8.3-FPM)
# Build context : BCEF/ (racine du projet)
#
# Stages :
#   base  → PHP + extensions communes
#   dev   → + Xdebug, dev environment
#   prod  → code copié, Composer --no-dev, entrypoint
# ============================================================

# ─────────────────────────────────────────────────────────────
# Stage 1 : Base — PHP 8.3 FPM Alpine + extensions
# ─────────────────────────────────────────────────────────────
FROM php:8.3-fpm-alpine AS base

# Dépendances système
RUN apk add --no-cache \
        bash \
        curl \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libzip-dev \
        zip \
        unzip \
        git \
        oniguruma-dev \
        icu-dev

# Extensions PHP
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo \
        pdo_mysql \
        mbstring \
        bcmath \
        opcache \
        gd \
        zip \
        pcntl \
        exif \
        intl

# Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html

# ─────────────────────────────────────────────────────────────
# Stage 2 : Dev — + Xdebug, volume mount en docker-compose
# ─────────────────────────────────────────────────────────────
FROM base AS dev

# Xdebug pour le débogage
RUN apk add --no-cache $PHPIZE_DEPS linux-headers \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && apk del $PHPIZE_DEPS

# Config PHP
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini

# Entrypoint pour dev
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 9000
ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]

# ─────────────────────────────────────────────────────────────
# Stage 3 : Prod — code copié, optimisé, entrypoint
# ─────────────────────────────────────────────────────────────
FROM base AS prod

# Config PHP + OPcache
COPY docker/php/php.ini     /usr/local/etc/php/conf.d/custom.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini

# Code source avec bonne propriété
COPY --chown=www-data:www-data backend/ .

# Dépendances de production uniquement
RUN composer install \
        --no-dev \
        --optimize-autoloader \
        --no-interaction \
        --prefer-dist \
        --no-scripts

# Répertoires storage
RUN mkdir -p storage/logs \
             storage/framework/cache \
             storage/framework/sessions \
             storage/framework/views \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Entrypoint
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 9000
ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]

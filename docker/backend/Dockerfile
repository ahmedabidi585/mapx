FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
        bash git curl unzip libpq-dev libzip-dev icu-dev oniguruma-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql pgsql pdo_mysql zip intl bcmath opcache \
    && apk del --no-cache $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY mapx-backend/composer.json mapx-backend/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY mapx-backend/ ./
COPY docker/backend/entrypoint.sh /usr/local/bin/mapx-entrypoint

RUN composer dump-autoload --optimize --no-dev \
    && chmod +x /usr/local/bin/mapx-entrypoint \
    && mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/mapx-entrypoint"]
CMD ["php-fpm"]

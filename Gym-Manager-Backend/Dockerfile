FROM composer:2 AS dependencies
WORKDIR /deps
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --no-progress

FROM php:8.3-fpm-bookworm AS app
WORKDIR /srv/gym
RUN docker-php-ext-install pdo_mysql opcache
COPY --from=dependencies /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
COPY --from=dependencies /deps/vendor vendor/

COPY artisan ./
COPY app app/
COPY bootstrap bootstrap/
COPY config config/
COPY database database/
COPY lang lang/
COPY public public/
COPY routes routes/
RUN mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer check-platform-reqs --no-dev \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize \
    && chown -R www-data:www-data bootstrap/cache storage

USER www-data
CMD ["php-fpm"]

FROM caddy:2-alpine AS web
COPY --from=app /srv/gym/public /srv/gym/public

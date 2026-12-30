# syntax=docker/dockerfile:1

# ── Shared runtime ───────────────────────────────────────────────────────────
FROM php:8.4-fpm-alpine AS base

# Redis is accessed through predis and RabbitMQ through php-amqplib (pure PHP),
# so no PECL extensions are needed.
RUN apk add --no-cache fcgi freetype libjpeg-turbo libpng libpq libzip \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS freetype-dev libjpeg-turbo-dev libpng-dev libpq-dev libzip-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd pcntl pdo_pgsql sockets zip \
    && apk del .build-deps

COPY docker/php/php.ini "$PHP_INI_DIR/conf.d/zz-nexora.ini"
COPY docker/php/fpm.conf /usr/local/etc/php-fpm.d/zzz-nexora.conf
COPY --chmod=755 docker/php/healthcheck.sh /usr/local/bin/fpm-healthcheck

WORKDIR /var/www
EXPOSE 9000

# ── Development: sources are bind-mounted, dependencies come from `setup` ─────
FROM base AS development

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_HOME=/tmp/composer

# ── Production dependencies ──────────────────────────────────────────────────
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative

# ── Production: self-contained, runs as www-data ─────────────────────────────
FROM base AS production

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/opcache.ini "$PHP_INI_DIR/conf.d/zz-opcache.ini"
COPY --chmod=755 docker/php/entrypoint.sh /usr/local/bin/nexora-entrypoint
COPY --from=vendor --chown=root:root /var/www /var/www
RUN chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENTRYPOINT ["nexora-entrypoint"]
CMD ["php-fpm"]

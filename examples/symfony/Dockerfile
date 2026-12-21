# syntax=docker/dockerfile:1
ARG PHP_RESTATE=php-restate

FROM docker.io/dunglas/frankenphp:1.14.0-php8.4-bookworm AS php-restate
RUN --mount=type=bind,from=ghcr.io/php/pie:bin,source=/pie,target=/usr/local/bin/pie \
    pie install restate/ext-restate:~0.2.0 && php --ri restate > /dev/null

# compose.local.yaml substitutes this checkout's FrankenPHP image, extension and packages.
FROM ${PHP_RESTATE} AS app
COPY --from=docker.io/library/composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip curl && rm -rf /var/lib/apt/lists/*
ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
COPY composer.json .
RUN composer install --no-dev --no-interaction --no-progress --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize && php bin/console cache:warmup
CMD ["frankenphp", "run", "--config", "/app/Caddyfile"]

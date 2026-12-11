# LeadFlow Laravel control plane image (STORY-028). Immutable, non-root.
# Build from the repository root so the synthetic fixtures are available:
#   docker build -f apps/backend/Dockerfile -t leadflow-backend:<sha> .
FROM composer:2 AS vendor
WORKDIR /app
COPY apps/backend/composer.json apps/backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --no-autoloader --ignore-platform-req=ext-sockets
COPY apps/backend ./
RUN composer dump-autoload --no-dev --optimize --no-interaction

FROM php:8.4-cli-alpine

RUN apk upgrade --no-cache && apk add --no-cache icu-libs libzip libpq oniguruma \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers icu-dev libzip-dev postgresql-dev oniguruma-dev \
    && docker-php-ext-install pdo_pgsql pcntl sockets bcmath zip opcache \
    && apk del .build-deps

RUN adduser -D -u 10001 app

WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY apps/backend ./
COPY testdata /testdata

RUN rm -f bootstrap/cache/*.php \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R app:app storage bootstrap/cache

USER app

EXPOSE 8000

# The built-in server is sufficient for the single-host staging demo. A
# production deployment should front php-fpm with nginx/Caddy.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

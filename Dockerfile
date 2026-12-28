# syntax=docker/dockerfile:1

# One image runs every role of the stack (php-fpm, reverb, queue, scheduler,
# migrate, nginx); docker-compose.yml picks the role through `command`.

FROM php:8.4-fpm-bookworm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx curl \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log \
    && install-php-extensions bcmath gd intl opcache pcntl pdo_mysql redis zip \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# Upload and memory limits for Attachments; gd above makes their thumbnails.
COPY docker/php.ini $PHP_INI_DIR/conf.d/chat.ini

WORKDIR /var/www/html

# Wayfinder runs `php artisan` during the frontend build, so this stage has both PHP and Node.
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && npm run build \
    && rm -rf node_modules

FROM base AS app

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/init.sh /usr/local/bin/chat-init
COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html

# The bootstrap .env lives on the shared `config` volume and is written by the init service (ADR 0003).
RUN ln -s /config/.env /var/www/html/.env

CMD ["php-fpm"]

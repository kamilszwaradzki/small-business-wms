FROM php:8.4.28-fpm-alpine3.24

COPY --from=ghcr.io/mlocati/php-extension-installer:2.13.2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql intl opcache zip bcmath gd

RUN apk add --no-cache bash git unzip rsync

COPY --from=composer:2.11.1 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

ARG UID=1000
ARG GID=1000
RUN addgroup -g "${GID}" app && adduser -D -u "${UID}" -G app app
USER app

WORKDIR /app/backend

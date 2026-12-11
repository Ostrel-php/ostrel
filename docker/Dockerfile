# syntax=docker/dockerfile:1

# Development image for Ostrel.
# Two targets share the same PHP configuration and extensions:
#   - frankenphp: FrankenPHP (classic or worker mode)
#   - fpm:        php-fpm, served by the nginx service

ARG PHP_VERSION=8.6
ARG FRANKENPHP_VERSION=1

FROM composer:2 AS composer
FROM mlocati/php-extension-installer:2 AS php_extension_installer

# -----------------------------------------------------------------------------
# php-fpm
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-trixie AS fpm

ARG UID=1000
ARG GID=1000
ARG PHP_EXTENSIONS="bcmath intl mbstring opcache pdo_pgsql zip"

COPY --from=php_extension_installer /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer /usr/bin/composer /usr/local/bin/composer

RUN <<EOF
set -eux
install-php-extensions ${PHP_EXTENSIONS}
# Git is needed by the backward compatibility check (make bc)
apt-get update
apt-get install --yes --no-install-recommends git
rm -rf /var/lib/apt/lists/*
groupadd --non-unique --gid "${GID}" app
useradd --non-unique --uid "${UID}" --gid "${GID}" --create-home app
EOF

COPY php/conf.d/ /usr/local/etc/php/conf.d/

WORKDIR /app
USER app

# -----------------------------------------------------------------------------
# FrankenPHP
# -----------------------------------------------------------------------------
FROM dunglas/frankenphp:${FRANKENPHP_VERSION}-php${PHP_VERSION}-trixie AS frankenphp

ARG UID=1000
ARG GID=1000
ARG PHP_EXTENSIONS="bcmath intl mbstring opcache pdo_pgsql zip"

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

RUN <<EOF
set -eux
install-php-extensions ${PHP_EXTENSIONS}
# Git is needed by the backward compatibility check (make bc)
apt-get update
apt-get install --yes --no-install-recommends git
rm -rf /var/lib/apt/lists/*
groupadd --non-unique --gid "${GID}" app
useradd --non-unique --uid "${UID}" --gid "${GID}" --create-home app
# Listen on an unprivileged port: no capability needed
setcap -r /usr/local/bin/frankenphp
chown -R app:app /config/caddy /data/caddy
EOF

COPY php/conf.d/ /usr/local/etc/php/conf.d/

# HTTP only on port 8080, document root of the sandbox application
ENV SERVER_NAME=:8080
ENV SERVER_ROOT=sandbox/public/

WORKDIR /app
USER app

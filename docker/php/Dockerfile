ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-cli

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && if ! php -r 'exit(extension_loaded("mbstring") ? 0 : 1);'; then \
        apt-get install -y --no-install-recommends libonig-dev \
        && docker-php-ext-install -j"$(nproc)" mbstring; \
    fi \
    && rm -rf /var/lib/apt/lists/*

ENV HOME=/tmp COMPOSER_HOME=/tmp/composer
WORKDIR /app

CMD ["sh", "-ec", "rm -f composer.lock && composer install --no-interaction --prefer-dist && composer qa"]

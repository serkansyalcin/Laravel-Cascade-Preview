ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

CMD ["php", "vendor/bin/phpunit", "--testsuite=PostgreSQL,LaravelPostgreSQL", "--fail-on-skipped", "--cache-directory=/tmp/phpunit-cache"]

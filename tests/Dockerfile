ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli-bookworm

RUN docker-php-ext-install pdo_mysql

WORKDIR /app

CMD ["php", "vendor/bin/phpunit", "--testsuite=MySQL,LaravelMySQL", "--fail-on-skipped", "--cache-directory=/tmp/phpunit-cache"]

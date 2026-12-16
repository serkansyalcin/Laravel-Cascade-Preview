# Contributing

Thank you for contributing to Laravel Cascade Preview.

## Development

```bash
git clone https://github.com/serkansyalcin/Laravel-Cascade-Preview.git
cd Laravel-Cascade-Preview
composer install
composer check
```

PHP 8.2 or newer and PDO are required; Laravel 13 requires PHP 8.3+. The default tests cover unit behavior and Laravel/Testbench integration without a MySQL server. Enable `pdo_sqlite` for the unsupported-driver checks. MySQL integration tests require `pdo_mysql` and an isolated MySQL test server.

Use `composer format` to apply code style and `composer test` to run the default tests. `composer check` validates package metadata, style, and tests together.

Composer selects compatible framework dependencies for the current PHP version. To explicitly test Laravel 12 or 13 in a disposable checkout:

```bash
# Laravel 12 / Testbench 10
composer require 'illuminate/support:12.*' --no-update
composer require --dev 'orchestra/testbench:10.*' --no-update
composer update
composer check

# Laravel 13 / Testbench 11 (PHP 8.3+)
composer require 'illuminate/support:13.*' --no-update
composer require --dev 'orchestra/testbench:11.*' --no-update
composer update
composer check
```

These commands temporarily narrow development constraints; do not commit those narrower constraints to the package manifest.

## MySQL integration tests

After `composer install`, run the isolated Docker test environment:

```bash
docker compose -f compose.testing.yml up --build --abort-on-container-exit --exit-code-from tests
docker compose -f compose.testing.yml down --volumes
```

The default is PHP 8.5 with MySQL 8.4. Both the core MySQL and Laravel/MySQL suites run. To test MySQL 8.0, clean up the previous environment first, then run:

```bash
MYSQL_VERSION=8.0 docker compose -f compose.testing.yml up --build --abort-on-container-exit --exit-code-from tests
docker compose -f compose.testing.yml down --volumes
```

Set `PHP_VERSION=8.2` to build the PHP 8.2 runner. Dependencies are mounted from the host's `vendor` directory, so install them with constraints compatible with the runner's PHP version. The test runner mounts the source read-only; MySQL is not exposed on a host port.

With native PHP and `pdo_mysql`, point the suite at a dedicated test server:

```bash
export CASCADE_PREVIEW_MYSQL_DSN='mysql:host=127.0.0.1;port=3306;charset=utf8mb4'
export CASCADE_PREVIEW_MYSQL_USER='root'
export CASCADE_PREVIEW_MYSQL_PASSWORD='your-test-password'
composer test:mysql
composer test:laravel-mysql
```

The suite creates and drops randomly named `cascade_preview_test_*` schemas, and creates short-lived users for permission tests. The test account therefore needs schema and user administration privileges on the test server. These requirements belong to the test harness; the analyzer itself works with a SELECT-only account. Never point the suite at a production server. `composer test:mysql` fails if database tests are skipped.

## Pull requests

- Branch from `master` using a focused name such as `feat/mysql-inspector` or `fix/duplicate-row-counts`.
- Keep each PR focused on one reviewable change; follow the sequence in [the roadmap](docs/ROADMAP.md).
- Add tests for behavior changes, including incorrect counts and unsupported cases.
- Update the English documentation and the `Unreleased` changelog section when public behavior changes.
- Explain what changed, why, and how you verified it in the PR description.

Use clear commit messages, for example `feat: add MySQL foreign key inspection`. Do not commit dependencies, credentials, or local environment files.

For a bug report, include a minimal schema and sample data whenever possible. Expected and actual row counts are especially useful.

## Releases

Maintainers follow the [release process](docs/RELEASING.md). Feature branches are reviewed and merged before a version is tagged. Composer package publication is a separate Packagist step.

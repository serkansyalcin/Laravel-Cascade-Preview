# Contributing

Thank you for contributing to Laravel Cascade Preview.

## Development

```bash
git clone https://github.com/serkansyalcin/Laravel-Cascade-Preview.git
cd Laravel-Cascade-Preview
composer install
composer check
```

PHP 8.2 or newer is required. The current report tests do not require a database. MySQL integration tests will be introduced with the analyzer.

Use `composer format` to apply code style and `composer test` to run the tests. `composer check` validates package metadata, style, and tests together.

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

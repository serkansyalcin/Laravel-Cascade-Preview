# Laravel Cascade Preview

[![Tests](https://github.com/serkansyalcin/Laravel-Cascade-Preview/actions/workflows/tests.yml/badge.svg)](https://github.com/serkansyalcin/Laravel-Cascade-Preview/actions/workflows/tests.yml)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

See what a delete will affect before you confirm it.

Laravel Cascade Preview is being built to show the database rows that MySQL would delete through foreign keys with `ON DELETE CASCADE`. The goal is a small Laravel API, a clear per-table report, and an optional Filament confirmation dialog.

> **Development status:** This first increment provides the report objects and package tooling. It does not inspect a database or add `previewDelete()` to Eloquent yet. No Composer release has been published. Follow the [roadmap](docs/ROADMAP.md) for the remaining PRs.

## Planned usage

The following API is planned and is **not available in this increment**:

```php
use CascadePreview\Concerns\PreviewsCascadeDeletes;
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    use PreviewsCascadeDeletes;
}

$preview = User::findOrFail(15)->previewDelete();

$preview->totalAffectedRows(); // 910, including the user
$preview->totalRelatedRows();  // 909, excluding the user
$preview->rowsFor('orders');   // 142
```

For a database with the corresponding foreign keys and rows, the intended report would look like this:

```text
User #15

Table             Affected rows
users                         1
orders                      142
order_items                 583
invoices                    142
comments                     38
addresses                     4

Related rows                909
Total affected rows         910
```

The planned Filament integration will display these counts before the application's delete action runs. Filament will remain optional.

## Available now: report objects

The immutable report objects can already be used directly. They represent supplied counts; they do not discover or verify those counts against a database.

```php
use CascadePreview\Reports\DeletePreview;
use CascadePreview\Reports\TableImpact;

$preview = new DeletePreview(
    connection: 'mysql',
    rootTable: 'users',
    rootKey: 15,
    tables: [
        new TableImpact('users', 1),
        new TableImpact('orders', 142),
    ],
);

$preview->totalAffectedRows(); // 143
$preview->totalRelatedRows();  // 142
$preview->rowsFor('orders');   // 142
$preview->rowsFor('comments'); // 0 (no entry in this report)

$preview->toArray();
json_encode($preview, JSON_THROW_ON_ERROR);
```

Each table must appear once, with its distinct affected row count. The root table must include the selected record. If cascading rows belong to the root table too, they are included in that table's count. Negative counts, duplicate tables, and totals that exceed PHP's integer limit are rejected with `InvalidArgumentException`.

JSON preserves integer and string record keys and includes the connection, root record, per-table counts, `total_affected_rows`, and `total_related_rows`.

## Requirements and installation

The current report objects require PHP 8.2+. For local development:

```bash
git clone https://github.com/serkansyalcin/Laravel-Cascade-Preview.git
cd Laravel-Cascade-Preview
composer install
composer check
```

Once the first release is published on Packagist, the intended application installation command will be:

```bash
composer require serkansyalcin/laravel-cascade-preview
```

Laravel 12 and 13 are the integration targets, subject to the compatibility tests added with that integration. MySQL 8.0 and 8.4 are the analyzer test targets. These are targets, not compatibility claims for the current increment. Filament's supported versions will be documented after its integration tests are in place.

## First-release scope

The analyzer will follow database foreign keys, including nested `ON DELETE CASCADE` relationships. Eloquent relationship methods alone will not define the preview.

- Count each affected database row once, even when multiple paths reach it.
- Run read queries; never simulate a delete, fire model events, or write application data.
- Show the selected record separately from the related-row total.
- Fail explicitly when an unsupported schema or an analysis limit prevents a complete preview.

Application observers, triggers, queued jobs, and external services can cause additional side effects that this package will not calculate. Soft deletion does not invoke a database cascade; an Eloquent integration must distinguish soft deletes from physical deletes. `RESTRICT`, `NO ACTION`, and `SET NULL` are outside the initial cascade count and must not be interpreted as permission to delete.

A preview describes the rows visible during analysis. Concurrent changes may alter the result before deletion. The package will not replace authorization, database constraints, or the application's delete action.

## Development and releases

```bash
composer test    # Report behavior and validation
composer lint    # Check PHP formatting
composer check   # Validate metadata, formatting, and tests
```

Development is split into focused branches and PRs: foundation, MySQL analysis, Laravel integration, Filament integration, and release preparation. See the [roadmap](docs/ROADMAP.md), [release process](docs/RELEASING.md), and [changelog](CHANGELOG.md).

## Contributing

Issues and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) for setup and review expectations.

## License

The [MIT License](LICENSE). Copyright © 2026 Serkan Yalçın.

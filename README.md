# Laravel Cascade Preview

[![Tests](https://github.com/serkansyalcin/Laravel-Cascade-Preview/actions/workflows/tests.yml/badge.svg)](https://github.com/serkansyalcin/Laravel-Cascade-Preview/actions/workflows/tests.yml)
[![Packagist Version](https://img.shields.io/packagist/v/serkansyalcin/laravel-cascade-preview)](https://packagist.org/packages/serkansyalcin/laravel-cascade-preview)
[![Downloads](https://img.shields.io/packagist/dt/serkansyalcin/laravel-cascade-preview)](https://packagist.org/packages/serkansyalcin/laravel-cascade-preview)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![Sponsor](https://img.shields.io/badge/Sponsor-GitHub%20Sponsors-EA4AAA?logo=githubsponsors&logoColor=white)](https://github.com/sponsors/serkansyalcin)

See what a delete will affect before you confirm it.

Laravel Cascade Preview counts the rows that MySQL, MariaDB, PostgreSQL, or SQLite can delete through `ON DELETE CASCADE` foreign keys. It follows nested constraints, counts each affected row once, and returns a per-table report without deleting anything.

## Filament preview

The confirmation below was captured from a real Filament 5 panel backed by MySQL. Deleting the selected customer affects **909 related rows**, or **910 rows including the customer**, across six tables.

![Filament confirmation showing the real cascade report for Alex Morgan](docs/images/filament-cascade-preview.png)

Use the [Filament delete actions](docs/FILAMENT.md) to add this confirmation to your own panel. Cancel leaves the record intact; confirming delegates deletion to Filament's existing action.

## Usage

Add the opt-in trait to a model:

```php
namespace App\Models;

use CascadePreview\Concerns\PreviewsCascadeDeletes;
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    use PreviewsCascadeDeletes;
}
```

Preview a persisted record before your application deletes it:

```php
use App\Models\User;

$user = User::findOrFail(15);
$preview = $user->previewDelete();

$preview->totalAffectedRows(); // Includes the selected user
$preview->totalRelatedRows();  // Excludes the selected user
$preview->rowsFor('orders');   // Distinct affected orders
$preview->toArray();
json_encode($preview, JSON_THROW_ON_ERROR);
```

For a database with the corresponding cascade constraints and rows, a report could be presented as:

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

Counts follow database foreign keys; Eloquent relationship methods are not required.

### Without changing your models

Use the facade with any Eloquent model:

```php
use CascadePreview\Facades\CascadePreview;

$preview = CascadePreview::previewDelete($user);
```

Or resolve the service through Laravel's container:

```php
use CascadePreview\CascadePreview;

$preview = app(CascadePreview::class)->previewDelete($user);
```

### Soft deletes

Soft deletion updates a timestamp and does not invoke database cascades. `previewDelete()` therefore throws `SoftDeleteNotSupported` for a model using `SoftDeletes`. To inspect a physical deletion explicitly:

```php
$preview = $user->previewForceDelete();

// Your application decides whether and when to call $user->forceDelete().
```

The facade and service also expose `previewForceDelete($model)`. Already soft-deleted records can be previewed when loaded with `withTrashed()`. The preview does not change the model, its timestamps, or the database.

## Requirements and installation

| Laravel | Minimum PHP | Testbench (development) |
| --- | --- | --- |
| 12 | 8.2 | 10 |
| 13 | 8.3 | 11 |

Database analysis requires PDO and either `pdo_mysql` for MySQL 8.0/8.4 or MariaDB 10.11/11.4, or `pdo_pgsql` for PostgreSQL 15/18. MySQL/MariaDB tables require InnoDB with foreign key checks enabled. PostgreSQL requires ordinary tables and enabled constraint triggers; [its schema and transaction scope](docs/POSTGRESQL.md) is explicit. Roots must have a single integer or string primary key. Descendants also require a single key, except SQLite descendants can use non-null integer/text composite primary keys such as pivot tables. Cascade constraints must use one column referencing a single-column unique key. Filament is not required.

MariaDB connections can use Laravel's `mariadb` driver or an existing `mysql` configuration; PostgreSQL uses `pgsql`. Server versions are detected on each preview. MariaDB requires `SELECT, REFERENCES` privileges on the relevant schema for readable foreign key rules. PostgreSQL requires schema `USAGE` and full `SELECT` on relevant tables. SQLite uses `sqlite`, requires `pdo_sqlite` and SQLite 3.37+, and requires enabled foreign key enforcement; see [its schema and deferred-constraint scope](docs/SQLITE.md). MariaDB, PostgreSQL, and SQLite support starts with [v0.3.0](docs/releases/v0.3.0.md); [v0.4.0](docs/releases/v0.4.0.md) adds SQLite composite child primary keys. v0.2.0 supports MySQL only.

For development:

```bash
git clone https://github.com/serkansyalcin/Laravel-Cascade-Preview.git
cd Laravel-Cascade-Preview
composer install
composer check
```

Install the package in your Laravel application:

```bash
composer require serkansyalcin/laravel-cascade-preview
```

The service provider and facade alias are auto-discovered in a consuming Laravel application. If your application disables package discovery, register `CascadePreview\CascadePreviewServiceProvider` manually. There are no migrations to run.

## Artisan command

```bash
php artisan cascade:preview 'App\Models\User' 15
php artisan cascade:preview 'App\Models\User' 15 --format=json
php artisan cascade:preview 'App\Models\User' 15 --connection=tenant
php artisan cascade:preview 'App\Models\User' 15 --force
```

Pass the model class and record key. Use `--format=json` for a machine-readable report, `--connection` to select a connection, and `--force` to preview physical deletion of soft-deleted records. The command never deletes data.

Exit codes: **0** complete preview, **1** analysis error, **2** invalid usage, **3** restrictive references found. Root lookup respects model scopes and uses the write connection.

## Delete blockers

```php
$preview = $user->previewDelete();

$preview->hasBlockers();
$preview->blockers; // Constraint, table, referenced table, rule, and matching rows
```

The report checks `RESTRICT` and `NO ACTION` references to the selected record and its cascade descendants. Filament shows these references and disables confirmation; the Artisan command returns exit code `3`. Cascade totals remain separate from blocker counts.

## Configuration

Optionally publish the configuration:

```bash
php artisan vendor:publish --tag=cascade-preview-config
```

`config/cascade-preview.php` contains:

```php
return [
    'max_rows' => 10000,
    'max_queries' => 1000,
    'max_depth' => 15,
    'batch_size' => 500,
];
```

Limits apply to each preview separately. The root counts toward `max_rows`; metadata reads count toward `max_queries`. Depth is checked against the reachable schema, including branches with no matching rows. An unsupported schema or exceeded limit raises an exception instead of returning a partial report.

Options must be integers. Cast environment values when using them in your published config, for example `(int) env('CASCADE_PREVIEW_MAX_ROWS', 10000)`. The configuration supports `php artisan config:cache`.

```php
use CascadePreview\Exceptions\PreviewException;

try {
    $preview = $user->previewDelete();
} catch (PreviewException $exception) {
    // Show that a complete preview is unavailable.
}
```

See [Laravel behavior](docs/LARAVEL.md), [MySQL/MariaDB behavior](docs/MYSQL.md), [PostgreSQL behavior](docs/POSTGRESQL.md), and [SQLite behavior](docs/SQLITE.md) for connections, model keys, limits, and exception types.

## Direct PDO analysis

The lower-level analyzer remains available when you already have a PDO connection:

```php
use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\MySqlCascadeAnalyzer;
use Illuminate\Support\Facades\DB;

$analyzer = new MySqlCascadeAnalyzer(
    pdo: DB::connection('mysql')->getPdo(),
    connectionName: 'mysql',
    limits: new AnalysisLimits(maxRows: 5000),
);

$preview = $analyzer->preview('app_users', 15);
```

Pass exact physical table names, including any prefix. The direct analyzer uses the supplied `AnalysisLimits`; the Laravel config is consumed by the model/facade/service APIs. `MySqlCascadeAnalyzer` also accepts PDO connections to MariaDB; use `PostgreSqlCascadeAnalyzer` for PostgreSQL connections and `SqliteCascadeAnalyzer` for SQLite.

## Scope and limitations

- Follows nested `ON DELETE CASCADE` constraints and counts each distinct affected row once across overlapping paths.
- Uses the model's current connection and write PDO. Applies the connection prefix once and validates the model key column against the database primary key.
- Uses the original persisted key when the model has unsaved key changes or a key accessor.
- Includes child rows hidden by Eloquent global scopes or soft deletes when the database would physically cascade to them.
- Issues only `SELECT` queries. Does not fire model events, alter model attributes, change PDO settings, manage transactions, or cache row counts between previews.
- Rejects unsaved models, cycles/self-references, composite root keys and foreign keys, visible cross-schema cascades, and non-unique referenced keys.

Counts describe potential cascade deletions; they do not prove a delete will succeed. `RESTRICT` and `NO ACTION` references are included in the blocker report. `SET NULL` updates, observers, triggers, owner timestamp touches, jobs, and external side effects are outside the count. Authorize access in your application before requesting a preview.

The connection must be able to read the relevant tables and see their foreign key metadata. MySQL can hide constraints involving inaccessible tables. Concurrent changes can affect a preview during analysis and before deletion. The analyzer inherits the caller's transaction and isolation context. See the [consistency and permissions requirements](docs/MYSQL.md#consistency-and-permissions).

## Filament 5

```php
use CascadePreview\Filament\Actions\DeleteAction;
use CascadePreview\Filament\Actions\ForceDeleteAction;

DeleteAction::make();
ForceDeleteAction::make();
```

These extend Filament's per-record actions with a cascade table in the confirmation modal. Incomplete previews disable submission and halt deletion. Use the standard Filament delete action for normal soft deletion. Filament remains optional; bulk actions and Filament 3/4 are not supported. See [the Filament guide](docs/FILAMENT.md).

## Report objects

`DeletePreview` and `TableImpact` are immutable and can also represent counts supplied by your own code:

```php
use CascadePreview\Reports\DeletePreview;
use CascadePreview\Reports\TableImpact;

$preview = new DeletePreview('mysql', 'users', 15, [
    new TableImpact('users', 1),
    new TableImpact('orders', 142),
]);

$preview->totalAffectedRows(); // 143
$preview->totalRelatedRows();  // 142
```

Each table appears once and the root table includes the selected record. Negative counts, duplicate tables, missing root entries, and integer overflow are rejected. `rowsFor()` returns zero for absent tables. JSON includes the connection, root record, table counts, and both totals. Binary root keys need application encoding before JSON export; `toArray()` preserves their original bytes.

## Testing

```bash
composer test                 # Unit and Laravel tests; no MySQL server required
composer lint                 # PHP formatting
composer check                # Metadata, formatting, and default tests
composer test:mysql           # Core analyzer against real MySQL or MariaDB
composer test:laravel-mysql    # Eloquent APIs against real MySQL or MariaDB
composer test:pgsql           # Core analyzer against real PostgreSQL
composer test:laravel-pgsql    # Eloquent APIs against real PostgreSQL
composer test:sqlite          # SQLite analyzer and Eloquent APIs; requires pdo_sqlite
```

Run both database suites in isolated Docker containers:

```bash
docker compose -f compose.testing.yml up --build --abort-on-container-exit --exit-code-from tests
docker compose -f compose.testing.yml down --volumes
```

See [CONTRIBUTING.md](CONTRIBUTING.md) for MariaDB/PostgreSQL Docker commands, server credentials, and compatible dependency versions. CI covers Laravel 12 on PHP 8.2–8.5 and Laravel 13 on PHP 8.3–8.5, with MySQL 8.0/8.4, MariaDB 10.11/11.4, and PostgreSQL 15/18 integration jobs for both framework versions. MariaDB jobs exercise both Laravel connection drivers.

## Contributing

Issues and pull requests are welcome. See the [contribution guidelines](CONTRIBUTING.md), [roadmap](docs/ROADMAP.md), [release process](docs/RELEASING.md), and [changelog](CHANGELOG.md).

## Support this project

If Laravel Cascade Preview helps you build safer applications, consider [sponsoring its development](https://github.com/sponsors/serkansyalcin). Your support helps maintain the package, improve its tests, and keep it compatible with new Laravel and Filament releases. Every contribution is appreciated, and the package remains open source under the MIT license.

## License

The [MIT License](LICENSE). Copyright © 2026 Serkan Yalçın.

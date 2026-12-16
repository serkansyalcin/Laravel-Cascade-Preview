# Laravel Cascade Preview

[![Tests](https://github.com/serkansyalcin/Laravel-Cascade-Preview/actions/workflows/tests.yml/badge.svg)](https://github.com/serkansyalcin/Laravel-Cascade-Preview/actions/workflows/tests.yml)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](composer.json)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

See what a delete will affect before you confirm it.

Laravel Cascade Preview counts the rows that MySQL can delete through `ON DELETE CASCADE` foreign keys. It follows nested constraints, counts each affected row once, and returns a per-table report without deleting anything.

> **Development status:** The MySQL analyzer and immutable reports are available on the development branch. The Eloquent `previewDelete()` trait and optional Filament confirmation dialog are planned in separate PRs. No Composer release has been published yet. See the [roadmap](docs/ROADMAP.md).

## Preview a cascade

Use an existing MySQL PDO connection. In a Laravel application:

```php
use CascadePreview\MySqlCascadeAnalyzer;
use Illuminate\Support\Facades\DB;

$analyzer = new MySqlCascadeAnalyzer(
    pdo: DB::connection('mysql')->getPdo(),
    connectionName: 'mysql',
);

$preview = $analyzer->preview('users', 15);

$preview->totalAffectedRows(); // Includes the selected user
$preview->totalRelatedRows();  // Excludes the selected user
$preview->rowsFor('orders');   // Distinct affected orders
$preview->toArray();
json_encode($preview, JSON_THROW_ON_ERROR);
```

The analyzer discovers the table's primary key. Pass its exact physical name, including any prefix, for example `app_users`. A missing record throws `RecordNotFound`; unsupported schemas and analysis limits throw explicit exceptions.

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

This is a display example, not a built-in console command. The analyzer returns data for your application to present.

## Requirements and installation

- PHP 8.2+ with PDO and `pdo_mysql` for database analysis.
- MySQL 8.0 or 8.4 with InnoDB tables and foreign key checks enabled.
- A single integer or string primary key on every table reachable through a cascade.
- Single-column cascade foreign keys referencing a single-column unique key.

The core analyzer has no Laravel or Filament dependency. Laravel 12/13 are targets for the upcoming framework integration; the model trait and service provider are not included yet.

For development:

```bash
git clone https://github.com/serkansyalcin/Laravel-Cascade-Preview.git
cd Laravel-Cascade-Preview
composer install
composer check
```

After the first release is published on Packagist, application installation will use:

```bash
composer require serkansyalcin/laravel-cascade-preview
```

## Analysis limits and errors

```php
use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\MySqlCascadeAnalyzer;

$analyzer = new MySqlCascadeAnalyzer(
    pdo: $pdo,
    limits: new AnalysisLimits(
        maxRows: 10000,
        maxQueries: 1000,
        maxDepth: 15,
        batchSize: 500,
    ),
);

try {
    $preview = $analyzer->preview('users', 15);
} catch (PreviewException $exception) {
    // Show that a complete preview is unavailable.
}
```

Limits apply to each preview separately. The root counts toward `maxRows`; metadata reads count toward `maxQueries`. Depth is checked against the reachable schema, including branches with no matching rows. Limits and unsupported schemas never return partial counts as a complete report.

See [MySQL behavior and limitations](docs/MYSQL.md) for the algorithm, exception types, permissions, consistency, and supported key types.

## Scope

- Follows database foreign keys, including nested `ON DELETE CASCADE` relationships.
- Counts each distinct affected row once across overlapping paths.
- Uses MySQL comparisons, preserving foreign key collation behavior.
- Issues only `SELECT` queries. Does not change PDO settings, start or finish transactions, fire Eloquent events, or cache counts between previews.
- Rejects cyclic/self-referencing cascades, composite keys, cross-schema cascades visible to the connection, and non-unique referenced keys.

The report describes potential cascade deletions; it does not prove that a delete will succeed. `RESTRICT` or `NO ACTION` constraints can still block deletion. `SET NULL` updates, observers, triggers, jobs, and external side effects are outside the count. Soft-deleted child rows are included when the database would physically delete them. Soft deletion of the root itself does not trigger a database cascade.

The connection must be able to read the relevant tables and see their foreign key metadata. MySQL can hide constraints involving tables the account cannot access. Concurrent changes can affect a preview during analysis and before deletion. See the [consistency and permissions requirements](docs/MYSQL.md#consistency-and-permissions).

## Planned Laravel and Filament integration

The following model API is planned and **not available yet**:

```php
use CascadePreview\Concerns\PreviewsCascadeDeletes;
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    use PreviewsCascadeDeletes;
}

$preview = User::findOrFail(15)->previewDelete();
```

The optional Filament integration will show the report before the application's delete action. Supported Filament versions will be documented alongside its integration tests.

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

Each table appears once and the root table includes the selected record. Negative counts, duplicate tables, missing root entries, and integer overflow are rejected. `rowsFor()` returns zero for tables absent from the report. JSON includes the connection, root record, table counts, and both totals. Binary root keys require application encoding before JSON export; `toArray()` preserves their original bytes.

## Testing

```bash
composer test    # Unit tests; no database required
composer lint    # PHP formatting
composer check   # Metadata, formatting, and unit tests
```

Real MySQL tests compare previews with actual cascades in isolated test schemas and verify read-only operation. Run them with Docker:

```bash
docker compose -f compose.testing.yml up --build --abort-on-container-exit --exit-code-from tests
docker compose -f compose.testing.yml down --volumes
```

See [CONTRIBUTING.md](CONTRIBUTING.md) for MySQL 8.0 and native PHP instructions. CI includes MySQL 8.0/8.4 jobs on PHP 8.2/8.5, alongside the PHP 8.2–8.5 unit matrix.

## Contributing

Issues and pull requests are welcome. See the [contribution guidelines](CONTRIBUTING.md), [roadmap](docs/ROADMAP.md), [release process](docs/RELEASING.md), and [changelog](CHANGELOG.md).

## License

The [MIT License](LICENSE). Copyright © 2026 Serkan Yalçın.

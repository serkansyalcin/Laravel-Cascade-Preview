# PostgreSQL analysis

PostgreSQL 15 and 18 are the integration test targets. The analyzer accepts PostgreSQL 15+ through `pdo_pgsql`, using Laravel's `pgsql` driver or the direct `PostgreSqlCascadeAnalyzer`. Newer server versions are accepted but are outside this compatibility matrix.

## Laravel and PDO usage

Configure a normal Laravel PostgreSQL connection. The model trait, service, facade, Artisan command, and optional Filament actions use the model's current connection and write PDO automatically. Table prefixes, original model keys, scopes during Artisan root lookup, and explicit force-delete previews follow the [Laravel guide](LARAVEL.md).

For direct PDO usage:

```php
use CascadePreview\PostgreSqlCascadeAnalyzer;
use Illuminate\Support\Facades\DB;

$analyzer = new PostgreSqlCascadeAnalyzer(
    pdo: DB::connection('pgsql')->getPdo(),
    connectionName: 'pgsql',
);
$preview = $analyzer->preview('app_users', 15);
```

Pass the exact physical table name. The root resolves through the connection's `search_path`; every later read explicitly quotes its resolved schema and table separately. Quoted mixed-case names, identifiers containing double quotes, custom schemas, and connection prefixes are supported. A model table must be unqualified; select its schema through the connection's `search_path` configuration. Referencing tables in other schemas are explicitly rejected, so unqualified report table names remain unambiguous.

## Supported schemas and counts

The analyzer reads `pg_catalog.pg_class`, `pg_namespace`, `pg_index`, `pg_attribute`, `pg_type`, `pg_constraint`, `pg_operator`, and `pg_trigger`. PostgreSQL constraint OIDs identify catalog entries; constraint names need not be unique across tables.

Every cascade-reachable table needs a valid, immediate, single-column primary key with a built-in `SMALLINT`, `INTEGER`, `BIGINT`, `TEXT`, `VARCHAR`, `CHAR`, or `UUID` type. Foreign keys must be validated, single-column constraints using built-in equality operators and enabled enforcement triggers. Alternate unique referenced columns are supported. Matching follows PostgreSQL comparisons, including its normal case-sensitive text behavior, rather than PHP string comparisons.

Nested and overlapping paths share the same counting rules as MySQL/MariaDB: each distinct affected row is counted once, the root contributes one, and blocker references remain separate. The report's array/JSON shape and Artisan exit codes are identical. `max_rows`, `max_queries`, `max_depth`, and `batch_size` apply to each call; metadata reads count against the query budget. The current shared depth limit is 0–15, an analysis limit rather than a claim about PostgreSQL's own cascade limit.

The analyzer rejects cycles/self-references, composite keys, partitioned/inherited tables, views, active row-level security, incomplete SELECT access, unvalidated constraints, disabled foreign key triggers, custom equality operators, and deferrable primary/foreign keys. `session_replication_role=replica` is rejected. These cases fail explicitly even if the selected row has no matching children. SET NULL/SET DEFAULT updates and user-defined triggers/rules remain outside the report.

## RESTRICT, NO ACTION, and deferred checks

PostgreSQL [distinguishes RESTRICT from NO ACTION](https://www.postgresql.org/docs/18/ddl-constraints.html#DDL-CONSTRAINTS-FK). RESTRICT prevents the referenced deletion immediately. An immediate NO ACTION constraint is checked against the statement's resulting state; rows that are also cascade-deleted may therefore allow the delete to succeed. PostgreSQL 18 additionally [uses SQLSTATE 23001 for RESTRICT violations](https://www.postgresql.org/docs/18/release-18.html), while earlier tested versions use 23503.

The blocker list conservatively reports existing matching RESTRICT/NO ACTION references, including rows also reached through a cascade path. It is a reference inventory, not a simulation of PostgreSQL trigger/check order or proof that deletion must fail. Filament's existing conservative confirmation guard applies to these reports; review overlapping paths before using it for such schemas.

Deferrable constraints are explicitly unsupported, including `INITIALLY IMMEDIATE`: the application can change their current timing with [SET CONSTRAINTS](https://www.postgresql.org/docs/18/sql-set-constraints.html). A read-only preview does not change that mode or simulate later transaction repairs. The tests verify a deferred delete can be repaired before constraint checking while analysis fails clearly and leaves the caller's transaction intact.

## Visibility and consistency

Use an account with `USAGE` on the schema and full `SELECT` on the affected and referencing tables. PostgreSQL catalogs expose incoming foreign key relationships even when child data is inaccessible; the analyzer rejects unreadable child tables and active row-level security instead of returning smaller counts. A SELECT-only account with schema USAGE is covered by integration tests; REFERENCES and data-write privileges are not required for previews.

No preview changes data, connection attributes, search paths, constraint timing, or transaction boundaries. Arrange an appropriate snapshot in the application if multiple reads need a consistent view. Pending writes, deferred application work, concurrent data/schema changes, user triggers/rules, and later transaction commits can affect deletion outcomes. A successful preview inherits the current connection context and does not certify deletion success.

## Tests

```bash
docker compose -f compose.pgsql-testing.yml up --build --abort-on-container-exit --exit-code-from tests
docker compose -f compose.pgsql-testing.yml down --volumes
```

The default is PostgreSQL 18 / PHP 8.5. Clean up before switching to `POSTGRES_VERSION=15`. A dedicated schema and test role are created and removed by fixtures; the server is not exposed on a host port. See [CONTRIBUTING.md](../CONTRIBUTING.md) for native runner variables and Laravel compatibility.

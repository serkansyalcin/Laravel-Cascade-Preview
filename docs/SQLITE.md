# SQLite analysis

SQLite previews require `pdo_sqlite`, SQLite 3.37+, and enabled foreign key enforcement on the supplied connection. Local integration tests use SQLite 3.46.1; CI runs the independent SQLite suite across the Laravel/PHP matrix and prints the linked SQLite version. MySQL, MariaDB, and PostgreSQL retain their separate real-server suites.

## Usage

Use Laravel's normal `sqlite` connection and enable `foreign_key_constraints` in its configuration before opening the connection. Model traits, the facade/service, Artisan, and optional Filament actions use that model's write PDO and existing API. File databases and `:memory:` databases use the same analyzer.

```php
use CascadePreview\SqliteCascadeAnalyzer;
use Illuminate\Support\Facades\DB;

$preview = (new SqliteCascadeAnalyzer(
    pdo: DB::connection('sqlite')->getPdo(),
    connectionName: 'sqlite',
))->preview('app_users', 15);
```

The preview reads `PRAGMA foreign_keys` and fails when enforcement is disabled; it never enables it or changes the caller's transaction settings. Configure enforcement before beginning a transaction: SQLite does not switch that setting inside an active transaction.

## Supported schema

The analyzer reads SQLite schema metadata and table-valued PRAGMAs for tables, columns, indexes, foreign keys, and integrity checks. It qualifies reads with `main` and quotes each identifier. Physical prefixes, mixed-case names, double quotes in identifiers, integer keys, text keys, ordinary STRICT tables, and WITHOUT ROWID tables are supported.

The selected root needs a single non-null integer- or text-affinity primary key. Cascade descendants can also use composite primary keys, including existing pivot tables without a surrogate `id`. Every key column must have integer or text affinity and enforce non-nullability; both ordinary and WITHOUT ROWID tables are supported. Rows are identified by their full typed primary-key tuple, so shared key components and overlapping cascade paths do not inflate counts. Descendants of a composite-key table remain supported through single-column unique references.

For single-column keys, `INTEGER PRIMARY KEY` rowid aliases satisfy non-nullability; other declarations must enforce it explicitly. Nullable legacy primary keys, including `INTEGER PRIMARY KEY DESC`, are rejected. Key rows must use the declared integer/text storage class; mixed REAL/BLOB key storage fails explicitly instead of risking identity collisions.

References must use one column and matching parent/child type affinities. Alternate unique keys, parent collations such as NOCASE, and omitted parent column names that refer to the single primary key are supported. Mixed affinities are explicitly rejected: real-delete fixtures show SQLite can reject cascades for otherwise insertable mixed-affinity references. Invalid parent indexes/collations or pre-existing foreign key violations prevent a complete report.

Only ordinary tables in `main` are supported. Attached databases, temporary tables/views, virtual/shadow tables, views, composite root primary keys, composite foreign keys, and cyclic/self-referencing cascade graphs are rejected. Model table names remain unqualified. SET NULL/SET DEFAULT updates, custom triggers, and application side effects are outside the deletion totals.

SQLite's `foreign_key_list` exposes a table-local numeric FK ID rather than declared constraint names. Blocker `constraint` fields therefore use `sqlite_fk_<id>`; combine that value with the blocker table to identify the reference. IDs may change when tables are rebuilt.

## Counts and constraint timing

Nested and overlapping cascade paths count each distinct row once. Existing report fields, root/related totals, limits, Artisan exit codes, and conservative Filament guards keep their meaning. Every preview starts a fresh row/query/depth budget; schema and integrity reads share the query budget. Key-storage and foreign-key checks can scan tables, so these limits do not impose a wall-clock timeout or bound all metadata-validation work by `max_rows`.

Blockers are a conservative inventory of matching RESTRICT/NO ACTION references. They are not a statement/transaction execution simulation. SQLite [distinguishes immediate RESTRICT actions from deferred NO ACTION checks](https://www.sqlite.org/foreignkeys.html#fk_actions). A deferred NO ACTION reference may allow the DELETE statement but reject COMMIT; the transaction can instead repair the reference before committing. `PRAGMA defer_foreign_keys` can change checking behavior for a transaction.

The analyzer preserves deferral settings and reports existing references regardless of check timing. Tests cover immediate rejection, deferred commit failure/rollback, successful repair before commit, and session-wide deferral. Filament conservatively disables confirmation for reported references even when a later transaction repair could allow deletion. Cascade counts describe potential deletion, not proof of success; overlaps and other constraints can affect the outcome.

Pending foreign key violations in an inspected child table are explicitly unsupported. Use a consistent transaction context if multiple reads need a stable snapshot. Concurrent changes and application work after preview can change the eventual result.

## Tests

```bash
composer test:sqlite
```

The suite creates isolated in-memory databases, compares previews with actual SQLite deletes, and exercises model/PDO APIs, prefixes, tenant connections, soft deletes, Artisan, Filament, limits, quoted identifiers, and constraint timing. It requires `pdo_sqlite` and fails if database tests are skipped.

# Laravel integration

The package supports Laravel 12 with PHP 8.2+ and Laravel 13 with PHP 8.3+. Filament 5 integration is optional; see [the Filament guide](FILAMENT.md).

## Registration and APIs

Composer metadata declares `CascadePreview\CascadePreviewServiceProvider` for Laravel package discovery. The provider merges the package configuration, registers the `CascadePreview\CascadePreview` service, and offers the `cascade-preview-config` publish tag. Applications disabling discovery can register the provider manually.

Three entry points expose the same behavior:

```php
// With the PreviewsCascadeDeletes model trait:
$preview = $user->previewDelete();

// No model trait required:
$preview = \CascadePreview\Facades\CascadePreview::previewDelete($user);

// Through dependency injection or the service container:
$preview = app(\CascadePreview\CascadePreview::class)->previewDelete($user);
```

The service can be injected by its class name. It is shared by the container, but does not hold a model, connection, PDO handle, analyzer, or previous result. Each call resolves the model's current connection and fresh configuration limits. This supports switching named or tenant connections between calls without reusing another model's counts.

The service uses the write PDO via `getPdo()`, rather than a potentially stale read replica. It applies the configured table prefix once to the model's table name. The report uses physical table names and the resolved connection name.

Both Laravel's `mysql` and `mariadb` connection drivers are supported. For MariaDB 10.11+, use a normal Laravel MariaDB connection (`'driver' => 'mariadb'`) or keep an existing MySQL connection configuration pointing to MariaDB. Both require `pdo_mysql`; the analyzer checks the actual server version, selected database, and foreign key enforcement independently of the Laravel driver label. Model, facade, Artisan, and Filament usage is identical on both engines. See the [tested database versions and schema scope](MYSQL.md).

PostgreSQL 15+ uses Laravel's `pgsql` driver and `pdo_pgsql`. Its analyzer resolves the root through the connection's `search_path` and then qualifies all reads with that schema. Configure custom schemas through the connection; model table names remain unqualified. PostgreSQL-specific constraints, permissions, and deferred checks follow the [PostgreSQL guide](POSTGRESQL.md).

SQLite 3.37+ uses Laravel's `sqlite` driver and `pdo_sqlite`. Enable `foreign_key_constraints` on the connection before requesting previews. The analyzer requires ordinary tables in `main`, validates key storage and foreign keys, and preserves the connection's deferral settings. See the [SQLite guide](SQLITE.md) for supported schemas and blocker timing. `SqliteCascadeAnalyzer` exposes the same direct PDO API.

## Model identity

The model must represent a persisted record: `$model->exists` must be true and its stored key must be an integer or string. A new unsaved model throws `InvalidModel`, even if an ID was assigned manually.

The package follows the default Eloquent delete-key behavior. It prefers the raw original primary key, falling back to `getKey()` when no original is present. Consequently:

- Unsaved changes to the primary key do not redirect the preview to another row.
- Accessors and casts do not replace a stored raw key with a presentation value.
- Non-standard key names, UUID/string keys, and custom table names are supported when the model's key column matches the database's single primary key.
- A stale model whose row was already deleted throws `RecordNotFound`.

The analyzer validates the model key name against the real primary key. An Eloquent model configured to use another unique column is rejected with `UnsupportedSchema`. Schema-qualified model tables such as `other_database.users` are also rejected; select the database through the connection instead. Composite keys remain unsupported.

Custom overrides of Eloquent deletion/query methods, observers, owner touches, application cascades, and trigger effects are outside the preview contract. Database row counts are not filtered through Eloquent relationships or global scopes. Authorize access and deletion in your application before requesting the report.

## Soft deletion and force deletion

`previewDelete()` throws `SoftDeleteNotSupported` when `SoftDeletes` is present, including through a parent class or nested trait. A timestamp update does not trigger database cascade deletion, so a physical cascade report would describe a different operation.

Use `previewForceDelete()` to explicitly preview physical deletion:

```php
$user = User::withTrashed()->findOrFail(15);
$preview = $user->previewForceDelete();

// Your application controls authorization, confirmation, and the actual forceDelete().
```

The service/facade equivalents are `previewForceDelete($user)`. Physical previews are also valid for ordinary models. Soft-deleted child rows are counted because a database cascade operates on physical rows, independently of Laravel scopes.

Neither preview method calls `delete()`, `forceDelete()`, `save()`, or any model event. The model's attributes, original values, dirty state, and existence flag remain unchanged.

## Configuration and errors

Publish `config/cascade-preview.php` with:

```bash
php artisan vendor:publish --tag=cascade-preview-config
```

The service reads `max_rows`, `max_queries`, `max_depth`, and `batch_size` on each call. Defaults and ranges follow [the analyzer limits](MYSQL.md#limits). Values must be integers; invalid types or ranges throw `InvalidArgumentException`. Cast environment values in the config file. All options are scalar and compatible with `config:cache`.

`InvalidModel` and `SoftDeleteNotSupported` extend `PreviewException`, alongside the [database analysis exceptions](MYSQL.md#errors). A failed preview is not an empty or partial report. The package never starts, commits, or rolls back a transaction; the current connection context determines visibility and isolation.

The lower-level `MySqlCascadeAnalyzer` can still be instantiated directly. It accepts optional `keyColumn` in `preview($table, $key, keyColumn: 'uuid')` to require the specified primary key name. Direct analyzer instances consume their supplied `AnalysisLimits`, rather than resolving Laravel configuration.

`PostgreSqlCascadeAnalyzer` exposes the same direct API for PostgreSQL PDO connections. Laravel's service selects the implementation for each model connection; no previous connection or schema is retained between previews.

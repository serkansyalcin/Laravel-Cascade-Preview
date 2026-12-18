# MySQL and MariaDB analysis

`MySqlCascadeAnalyzer` accepts a PDO connection with a selected database and previews one record identified by its table's primary key. The connection name is a label recorded in the report; the PDO connection determines the actual database.

## Supported schemas

MySQL 8.0/8.4 and MariaDB 10.11/11.4 are covered by real database integration tests. The analyzer requires the `mysql` PDO driver for both engines. MySQL below 8.0, MariaDB below 10.11, and other PDO drivers are rejected. Newer server versions are accepted but are outside the tested compatibility matrix.

MariaDB is detected through `VERSION()`, including version strings with the `5.5.5-` compatibility prefix. The existing `MySqlCascadeAnalyzer` class serves both engines; report objects, limits, Artisan exit codes, and Filament actions keep the same APIs. Foreign keys are discovered through each engine's `information_schema` tables, grouping by child table and constraint name to respect [MariaDB's constraint-name scope](https://mariadb.com/docs/server/ha-and-performance/optimization-and-tuning/optimization-and-indexes/foreign-keys).

Every reachable table must use InnoDB and have one primary key column with an integer, `CHAR`, `VARCHAR`, `BINARY`, or `VARBINARY` data type. String keys and unsigned `BIGINT` keys exceeding PHP's integer range are preserved without casting them to integers. Binary root keys are valid for querying and `toArray()`; encode the root key in the returned array before JSON export if its bytes are not valid UTF-8.

Cascade constraints must contain one column and reference a single-column unique index or primary key. Referenced alternate keys are supported. MySQL compares foreign key values in a join, so the analyzer does not substitute PHP string comparisons for database collation rules.

The analyzer rejects:

- Cycles, including self-referencing cascade constraints.
- Composite foreign keys or composite/missing primary keys on reachable tables.
- Cascade references to non-unique parent columns, including legacy MySQL schemas that permit them.
- Cross-schema cascade constraints visible in the connection's metadata.
- Views and non-InnoDB tables.
- Connections with `foreign_key_checks` disabled or no selected database.

Validation follows the reachable schema before row discovery. An unsupported relationship is rejected even if no records currently match it. Unrelated tables outside the cascade graph do not affect the preview.

Pass the exact physical table name, including its prefix and case. Do not prepend a schema name; the schema is taken from the connection. Identifiers are quoted separately from bound record keys, including identifiers containing backticks.

## How counts are calculated

1. Read the selected database, server version, and foreign key check setting.
2. Inspect reachable tables through `information_schema.TABLES`, `STATISTICS`, `COLUMNS`, `KEY_COLUMN_USAGE`, and `REFERENTIAL_CONSTRAINTS`. Only `ON DELETE CASCADE` edges enter the graph.
3. Validate the graph, key requirements, and maximum path depth. Arrange tables so each parent is processed before its children.
4. Select the root record's primary key. If it does not exist, stop with `RecordNotFound`.
5. Join each affected parent-key batch to its cascade children. Store distinct child primary keys per table. When paths overlap, collect all incoming rows before traversing that table's descendants.
6. Return the root table first, followed by affected child tables sorted by name. Tables without affected rows are omitted.

The root contributes one to `totalAffectedRows()`. `totalRelatedRows()` subtracts exactly that selected record. No SQL delete, model event, temporary table, transaction statement, or session-setting statement is issued by the analyzer. Schema metadata and row counts are not cached across calls.

## Limits

| Setting | Default | Meaning |
| --- | --- | --- |
| `maxRows` | `10000` | Maximum distinct affected rows, including the root. Must be positive and below `PHP_INT_MAX`. |
| `maxQueries` | `1000` | Maximum read queries, including server and metadata inspection. Must be positive. |
| `maxDepth` | `15` | Maximum cascade edges along any reachable path. Accepts 0–15; zero permits a root with no cascade edges. |
| `batchSize` | `500` | Maximum parent keys bound in one child query. Accepts 1–1000. |

Each row-discovery query limits its result to `maxRows + 1`; the combined distinct row count is also checked. Every preview starts a fresh budget. Query-count and row-count limits do not impose a wall-clock timeout: configure connection or server timeouts for your workload.

The maximum depth follows [MySQL's documented cascade nesting limit](https://dev.mysql.com/doc/refman/8.4/en/ansi-diff-foreign-keys.html). The schema check is conservative: it can reject a deep graph even when a particular record has no rows along its deepest path.

## Errors

All analysis failures below extend `CascadePreview\Exceptions\PreviewException`:

| Exception | Meaning |
| --- | --- |
| `UnsupportedDatabase` | Unsupported driver/version, no selected schema, or disabled foreign key checks. |
| `UnsupportedSchema` | Unsupported table, key, or cascade topology. |
| `RecordNotFound` | No root record matches the supplied key. |
| `AnalysisLimitExceeded` | A row, query, or depth limit prevented complete analysis. |
| `PreviewException` | A database read failed. A thrown PDO error is retained as the previous exception. |

Invalid analyzer arguments and invalid limit settings throw `InvalidArgumentException`. Failed queries are not treated as empty result sets, including when the PDO connection uses silent error mode. The package does not change the connection's error mode, case mode, buffering, or prepare settings.

## Consistency and permissions

The analyzer uses the supplied connection and its current transaction/isolation context. It does not start, commit, or roll back transactions. If you need a consistent data snapshot across multiple queries, arrange an appropriate InnoDB snapshot transaction in your application before analysis. A snapshot still does not guarantee that a later deletion sees the same rows. Concurrent schema changes are not covered by a data snapshot.

The account needs `SELECT` access to all relevant tables and visibility of their foreign key metadata. A SELECT-only account is sufficient on MySQL in a self-contained schema. On the tested MariaDB versions, grant `SELECT, REFERENCES` on the relevant schema: `SELECT` alone hides delete rules in `REFERENTIAL_CONSTRAINTS`. The analyzer throws `PreviewException` when a visible incoming foreign key has an unreadable delete rule, rather than silently omitting it. No data-write privilege is required.

Both engines filter `information_schema` by account privileges, so inaccessible referencing tables can hide constraints. Use an account that sees every table that can reference this database. Do not treat a preview under incomplete metadata visibility as a complete cross-database impact assessment. The package does not escalate database privileges or infer hidden constraints.

Use the same database server and schema that will execute the delete; a read replica may lag. In Laravel, `DB::connection('mysql')->getPdo()` obtains the write connection's PDO handle. The analyzer does not merge tenant connections or discover application-level cascades.

`RESTRICT` and `NO ACTION` references are now included in the blocker report. `SET NULL` can update rows, but those rows are not cascade deletions. The report is not a deletion-success check. Observers, triggers, queued jobs, external services, and application-managed cascades remain outside this analysis.

## Restrictive references

The report includes matching `RESTRICT` and `NO ACTION` references to every affected parent, including cascade descendants. Counts are per constraint, use MySQL comparisons, and do not contribute to cascade totals. Blocker tables do not need a primary key; composite foreign keys and visible cross-schema references remain unsupported. Count queries share `max_queries`; `max_rows` bounds cascade row discovery, not aggregate blocker counts. Server/connection timeouts govern count-query duration.

The report is conservative: references are retained even when the same rows are reachable by a cascade path. MySQL and MariaDB check constraints during execution, so overlapping paths can require manual review. `hasBlockers()` indicates restrictive references were found, not a simulation of deletion order. An empty list does not guarantee deletion success. Existing metadata-visibility and concurrency limitations apply.

# Roadmap

Laravel Cascade Preview is developed through small, reviewable pull requests. The report foundation, MySQL analyzer, and Laravel integration are implemented; optional Filament 5 integration is implemented; [v0.1.0](https://packagist.org/packages/serkansyalcin/laravel-cascade-preview) is published. The steps below record the initial delivery sequence. Later phases may refine the unreleased API when integration tests reveal a better design.

| Step | Branch | Deliverable | Completion criteria |
| --- | --- | --- | --- |
| 1 | `feat/01-package-foundation` | Composer package, immutable reports, tests, CI, English documentation | Metadata, style, and report tests pass; PR opened for review. |
| 2 | `feat/02-mysql-cascade-analyzer` | MySQL foreign key discovery and a read-only cascade analyzer | Real MySQL 8.0/8.4 tests verify nested cascades, distinct counts across multiple paths, quoted identifiers, table prefixes, and non-primary referenced keys. Cycles, composite keys, and cross-schema references are either correctly supported and tested or explicitly rejected. Unsupported drivers and limits fail clearly. |
| 3 | `feat/03-laravel-integration` | Auto-discovered provider, configuration, service API, and opt-in `previewDelete()` trait | Testbench covers Laravel 12/13, model connections, string keys, missing records, and soft-delete behavior. No preview triggers model events or changes data. Documentation uses working examples. |
| 4 | `feat/04-filament-integration` | Optional per-record delete confirmation with table counts | The selected Filament versions are tested. Existing authorization and delete behavior are preserved. Incomplete previews never appear as complete reports. Core installation works without Filament. |
| 5 | `release/0.1.0` | Compatibility table, final documentation, changelog, release notes, repository metadata | All release criteria pass; reviewed changes are merged before creating the `v0.1.0` tag and GitHub release. |

## After v0.2.0

Continue in issue order, with one focused branch and PR targeting `master` for each step. Update English documentation and `Unreleased` entries with each public change. Prepare releases from reviewed changes on `master`; tag only after CI succeeds on the exact release commit, following [the release process](RELEASING.md).

| Issue | Branch | Deliverable |
| --- | --- | --- |
| [#12](https://github.com/serkansyalcin/laravel-cascade-preview/issues/12) | `feat/mariadb-support` | MariaDB 10.11/11.4 support, real database tests, and both Laravel connection drivers. |
| [#13](https://github.com/serkansyalcin/laravel-cascade-preview/issues/13) | `feat/postgresql-analyzer` | Dedicated PostgreSQL analyzer and engine-specific constraint semantics. |
| [#14](https://github.com/serkansyalcin/laravel-cascade-preview/issues/14) | `feat/sqlite-support` | SQLite metadata inspection, enforcement checks, and actual-delete tests. |
| [#15](https://github.com/serkansyalcin/laravel-cascade-preview/issues/15) | `feat/composite-keys` | Composite foreign keys and child primary keys, starting with MySQL. |
| [#16](https://github.com/serkansyalcin/laravel-cascade-preview/issues/16) | `feat/self-referencing-cascades` | Supported self-referencing trees with bounded traversal and cycle errors. |
| [#17](https://github.com/serkansyalcin/laravel-cascade-preview/issues/17) | `feat/set-null-impact` | Separate SET NULL update reports with verified operation semantics. |

## Counting rules

- `totalAffectedRows()` includes the selected root record.
- `totalRelatedRows()` excludes exactly that selected record.
- Per-table counts include every distinct affected row in that table, including the selected record in the root table.
- Rows reached through more than one cascade path are counted once.
- If analysis cannot produce a complete result, it must fail explicitly rather than return a smaller number as a complete preview.

## Decisions to validate with MySQL tests

MySQL enforces its own cascade limits and restrictions. The analyzer follows database constraints rather than Eloquent relationship methods. The current implementation supports alternate unique referenced keys and overlapping paths. Composite keys, self-references/cycles, and visible cross-schema cascade references are explicitly rejected and covered by MySQL fixtures. See [MySQL behavior](MYSQL.md) for the exact scope.

The engine must account for the configured connection and table prefix. Counts must reflect database rows rather than Eloquent global scopes, including soft-deleted child rows when the database would physically cascade to them. Resource limits must stop expensive analysis with an explicit error, and repeated previews must not reuse stale row counts.

## Deferred

PostgreSQL, SQLite, composite keys, self-referencing trees, and `SET NULL` impact reports are tracked above for separate PRs. Inferred Eloquent relationships, application-managed cascades, trigger analysis, and bulk deletion previews remain outside the current scope.

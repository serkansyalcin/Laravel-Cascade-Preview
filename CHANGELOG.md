# Changelog

All notable changes to this project will be documented here. Releases follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.4.0] - 2026-12-18

### Added

- SQLite cascade previews for existing child/pivot tables with composite non-null integer/text primary keys, including WITHOUT ROWID tables, overlapping paths, descendants through single-column unique references, and blocker counts. Root and foreign keys remain single-column.

## [0.3.0] - 2026-12-18

### Added

- SQLite 3.37+ support through Laravel's `sqlite` driver and direct `SqliteCascadeAnalyzer`, with explicit enforcement/key checks, conservative deferred-reference reports, and actual-delete integration tests.
- PostgreSQL 15+ previews through Laravel's `pgsql` driver and direct `PostgreSqlCascadeAnalyzer`, with catalog inspection, quoted schemas, UUID/text keys, and real PostgreSQL 15/18 tests.
- Explicit PostgreSQL errors for unsupported deferrable constraints, active row-level security, unreadable child tables, partitioning/inheritance, and disabled enforcement.
- MariaDB 10.11+ support through Laravel's `mariadb` or `mysql` driver and direct PDO analysis, preserving existing report, Artisan, and Filament APIs.
- MariaDB 10.11/11.4 CI coverage for both Laravel connection drivers, using shared real-database fixtures and actual-delete comparisons.
- An isolated MariaDB Docker test override and explicit server-version validation, including compatibility-prefixed version strings.

### Fixed

- Fail explicitly when a visible incoming foreign key has an unreadable delete rule instead of returning incomplete counts; MariaDB requires metadata visibility through `REFERENCES` privileges.

## [0.2.0] - 2026-12-16

### Added

- `cascade:preview` Artisan command with text/JSON output, connection override, and physical-delete previews.
- RESTRICT/NO ACTION reference detection on roots and cascade descendants, with constraint details and per-constraint counts.
- Blocker display and deletion guards in Filament; Artisan exit code 3 for detected references.
- Real Filament screenshots and version-aware release publishing.

### Fixed

- Preview table spacing and alignment with Filament's default assets.

### Documentation

- Simplify installation and usage instructions, and add Packagist badges.

## [0.1.0] - 2026-12-16

Initial public release, available on Packagist and as a GitHub prerelease.

### Added

- Optional Filament 5 delete/force-delete actions with escaped per-table previews, authorization checks, and execution guards for incomplete previews.
- Laravel 12/13 integration with an auto-discovered provider, publishable/cacheable configuration, container service, facade, and opt-in `PreviewsCascadeDeletes` model trait.
- Explicit `previewForceDelete()` support and rejection of normal soft-delete previews.
- Model connection/write-PDO selection, connection table prefixes, original persisted keys, and validation against database primary key metadata.
- Testbench coverage for package discovery and configuration, plus Eloquent/MySQL tests for tenant connections, soft deletes, model events, dirty keys, and transaction preservation.
- Read-only `MySqlCascadeAnalyzer` using MySQL foreign key metadata, with nested cascade counts and deduplication across overlapping paths.
- Support for physical table prefixes, quoted identifiers, alternate unique referenced keys, string/binary keys, and unsigned BIGINT keys beyond PHP's integer range.
- Per-preview row, query, and depth limits, with explicit failures for unsupported schemas, missing root records, and failed reads.
- Real MySQL 8.0/8.4 integration tests, an isolated Docker test setup, and database CI jobs on PHP 8.2/8.5.
- Immutable `DeletePreview` and `TableImpact` report objects with per-table counts and JSON serialization.
- Separate totals for all affected rows and related rows, excluding the selected record.
- Validation against duplicate table entries, negative counts, missing root records, and integer overflow.
- PHPUnit tests, Laravel Pint formatting, and a PHP 8.2–8.5 GitHub Actions matrix.
- Contribution guidelines, issue templates, and an incremental release roadmap.

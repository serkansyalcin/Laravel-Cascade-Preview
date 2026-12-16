# Changelog

All notable changes to this project will be documented here. Releases follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `cascade:preview` Artisan command with text/JSON reports, connection override, explicit physical-delete previews, and nonzero failure exit codes.

### Added

- Real Filament panel screenshots and a concise explanation of the confirmation flow.

### Fixed

- Make the preview table readable with Filament's default assets, without requiring a custom Tailwind build to include package view utility classes.

### Documentation

- Update installation instructions and package badges after Packagist publication.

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

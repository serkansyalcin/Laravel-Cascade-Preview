# Changelog

All notable changes to this project will be documented here. Releases follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Immutable `DeletePreview` and `TableImpact` report objects with per-table counts and JSON serialization.
- Separate totals for all affected rows and related rows, excluding the selected record.
- Validation against duplicate table entries, negative counts, missing root records, and integer overflow.
- PHPUnit tests, Laravel Pint formatting, and a PHP 8.2–8.5 GitHub Actions matrix.
- Contribution guidelines, issue templates, and an incremental release roadmap.

No version has been released yet. MySQL inspection, Eloquent integration, and Filament support are planned in separate pull requests.

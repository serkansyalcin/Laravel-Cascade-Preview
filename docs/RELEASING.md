# Release process

Version-specific notes are stored in [docs/releases](releases), including the [v0.3.0 notes](releases/v0.3.0.md). Check [GitHub releases](https://github.com/serkansyalcin/laravel-cascade-preview/releases) and [Packagist](https://packagist.org/packages/serkansyalcin/laravel-cascade-preview) for published versions. Continue the same branch, PR, CI, and tag process for subsequent versions. The maintainer performs branch and tag pushes.

For each release, add `docs/releases/vX.Y.Z.md`. The workflow accepts semantic version tags, requires successful master CI on the tagged commit, and publishes the matching release notes.

## Before tagging

1. Complete and review the focused PRs in the [roadmap](ROADMAP.md).
2. Confirm CI is green for the documented PHP, Laravel, MySQL, MariaDB, PostgreSQL, SQLite, and optional Filament versions, including lowest dependencies. Run the independent real-server suites alongside SQLite tests.
3. Run `composer check` and `composer audit` against fresh dependencies. Resolve failures before release.
4. Verify the installation and README examples in a clean Laravel application, with and without Filament.
5. Replace planned examples and compatibility targets with verified instructions. Keep unsupported behavior explicit.
6. Move the appropriate `Unreleased` changelog entries into a dated section for the new version. Keep a fresh `Unreleased` section at the top.
7. Open and merge the release-preparation PR into `master` after review.

## Repository presentation

Use the following repository description:

> Preview the rows affected by ON DELETE CASCADE on MySQL, MariaDB, PostgreSQL, or SQLite before deleting a Laravel model, with optional Filament confirmation dialogs.

Suggested GitHub topics:

`laravel`, `laravel-package`, `php`, `mysql`, `mariadb`, `postgresql`, `sqlite`, `foreign-keys`, `cascade-delete`, `delete-preview`, `eloquent`, `filament`

Suggested PR labels:

| Label | Purpose |
| --- | --- |
| `enhancement` | New capabilities |
| `bug` | Behavior fixes |
| `documentation` | Documentation changes |
| `maintenance` | Tooling and project upkeep |
| `breaking-change` | Incompatible public behavior changes |
| `skip-changelog` | Changes intentionally excluded from generated release notes |

The release-note categories are configured in `.github/release.yml`. Repository topics and labels must be created on GitHub; listing them here does not configure them remotely.

## Tag and GitHub release

From the reviewed release commit on `master`, using the next minor version for new capabilities such as MariaDB support:

```bash
git switch master
git pull --ff-only origin master

# Wait for the Tests workflow on this exact master commit to succeed.
git tag -a v0.3.0 -m "Laravel Cascade Preview v0.3.0"
git push origin v0.3.0
```

The tag push triggers `.github/workflows/release.yml`. It verifies that the tagged commit belongs to `master` and has a successful Tests run on that exact commit, then publishes a GitHub release using the matching notes file (for example, `docs/releases/v0.3.0.md`). If CI is still running, wait for success and rerun the failed Release workflow. The workflow does not publish to Packagist. Do not create the tag from an unmerged feature branch.

If publishing manually instead, use the title **Laravel Cascade Preview vX.Y.Z** for the selected tag. Include the supported versions, installation command, a short working example, and known limitations. Select the prerelease flag only when deliberately publishing an evaluation release; the current automated workflow publishes regular releases. Tags identify reviewed release commits; do not move a published tag to another commit.

Follow Semantic Versioning. During `0.x`, document any incompatible change prominently and increment the minor version. Fixes that preserve the documented public API increment the patch version. Composer derives package versions from Git tags; do not add a hardcoded `version` field to `composer.json`.

## Packagist

Submit `https://github.com/serkansyalcin/Laravel-Cascade-Preview` to Packagist as `serkansyalcin/laravel-cascade-preview` using the maintainer's account. Configure GitHub synchronization through the maintainer's Packagist integration, then verify the new tag appears and installation succeeds in a clean application. A GitHub release alone does not establish Packagist publication.

The Packagist listing is live and the README includes version/download badges. Configure repository metadata using the description and topics above; set the repository website to the Packagist listing. Add screenshots only from a real running Filament example.

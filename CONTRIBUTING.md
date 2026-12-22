# Contributing

Run the development commands from the package directory with Composer 2
and PHP 8.3 or later within PHP 8.x.

```sh
composer install
composer test
composer phpstan
composer phpcs
composer cs-check
```

Use `composer cs-fix` to apply formatting fixes before reviewing the diff.
Use strict types and PSR-12 in PHP files. Add regression tests for behavior
changes, including invalid inputs where applicable. Keep runtime code
framework-independent.

Docker mounts the package directory with write access. Run these commands from
the package directory.

```sh
tools/test-php-version 8.3 --install-only
tools/test-php-version 8.3
tools/test-php-versions
```

`--install-only` leaves `vendor/` and `composer.lock` in the package directory
for local use and IDE indexing. The command without the flag installs the
dependencies and runs `composer qa`. Use a separate checkout and independently resolved lock/vendor tree for each PHP
version. Do not share incompatible dependency trees or ignore platform requirements.

The version list lives in `tools/php-versions`. GitHub Actions runs the
quality checks on the same PHP versions.

## IANA snapshot maintenance

The synchronization workflow checks the official CSV and XML weekly and can
also run on demand. A changed snapshot must pass the suffix and status
comparison and Composer QA before the workflow opens a pull request.
The repository must allow GitHub Actions to create pull requests with the
workflow token. The workflow never merges the pull request.

To verify the checked-in snapshot offline, install development dependencies
and run `php tools/registry-snapshot.php --check`. The tool uses the DOM
extension for XML comparison. To regenerate after replacing both raw files
in `resources/iana/` with the official downloads, run
`php tools/registry-snapshot.php YYYY-MM-DD` using the UTC retrieval date.
Review provenance, added and removed suffixes, and changes to statuses and
references in the diff. If IANA registers a bundled vendor extension, update
the vendor catalog as part of the reviewed change to resolve the collision.

## Standard documentation catalog

From the Core repository, with Composer dependencies installed, regenerate
the README catalog section and the standard guide index. The tool reads and
writes files only within this repository.

```sh
php tools/standard-catalog.php
php tools/standard-catalog.php --check
```

Update the tool's editorial group and description when adding a resource.
The tool discovers publication modes from Core's document and route
definitions and checks that Core has the corresponding guide.
`composer qa` runs the read-only check. Keep the index, README and guides
in the distribution. CLI and Bundle use these files from installed Core to
check shared descriptions, levels, titles and introductory text. Each
adapter maintains its own examples and publication modes.

## Contributions and compatibility

Discuss substantial API or standard additions in an issue before implementation.
Keep standard-specific logic in Core, preserve disabled defaults and document
supported specification profiles and exclusions. Include positive, negative and
security regressions where behavior changes. Run `composer validate --strict`
and the affected checks before proposing a pull request.

Contributions to owner-controlled code are under the [MIT License](LICENSE);
preserve attribution and [third-party notices](THIRD-PARTY-NOTICES.md).
Report vulnerabilities through the private channel in [SECURITY.md](SECURITY.md).

## Release Policy

The project uses a single-maintainer governance model. Direct commits to the
default branch are permitted. Applicable CI checks must pass before release.
Published release tags must never be modified or reused. Registry and dependency
updates require maintainer review.

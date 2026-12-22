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
extension for XML comparison. Save the original CSV outside the repository
before replacing both official downloads in `resources/iana/`. Run
`php tools/registry-snapshot.php YYYY-MM-DD /path/to/previous.csv` using the UTC
retrieval date. A changed CSV requires a previous file matching provenance.
Review the proposed last known rows and first observed removal dates in
`resources/iana/removed.csv`. A returning registration leaves the archive.
Review provenance, added and removed suffixes, and changes to statuses and
references in the diff. If IANA registers a bundled vendor extension, update
the vendor catalog as part of the reviewed change to resolve the collision.

## Release coverage

Run `composer registry-release` before tagging. Native qualification and tag CI
also run this check. It compares exact missing suffixes with the existing
backlog in `tools/iana-backlog.txt`. Remove resolved or retired items from
that file as coverage advances. Never append new gaps. The synchronization
workflow and ordinary QA must be able to propose newly registered suffixes.

## Adding a document

1. Append the public cases to `Document/Standard` and `Http/Route` under
   `src/`. Keep existing values and order. The configuration template follows
   Standard case order. The resource catalog sorts by concrete ID.
2. Add one entry in `src/Document/Definitions.php`. Provide the validation
   reference, catalog metadata, validator, origin rule and diagnostic.
   Set the MIME type, path and identifier field, publication binding, response
   options and byte limit as required. Use the registration's parent suffix
   for a registered subpath. Vendor resources have no IANA suffix.
3. Validate fields in a protocol-specific callable. Return an array for the
   shared JSON encoder, a string for already encoded bytes, or a
   `RenderedDocument` for a supplied file. Validation and rendering run the
   same encoder. `DocumentEncoder::lines` terminates each line with LF or
   CRLF. `DocumentEncoder::file` accepts inline content and an explicitly
   allowed bare media type matching the definition. It reads no paths and
   rejects forbidden control bytes and PEM private key markers. Apply any
   additional format and key checks required by the protocol.
4. Update `resources/authoring-fields.json`, the catalog count, tests,
   guide and changelog. Check registry categorization and remove newly
   covered suffixes from the release backlog. Verify disabled defaults,
   profile diagnostics, origin isolation and static/HTTP parity.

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

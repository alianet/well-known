# ADR 0001 — Core bootstrap

**Status** Accepted

The package uses PHP `^8.3` and Composer PSR-4 autoloading from `src/`
under `Alianet\WellKnown`. PHP and its required platform extensions are the only runtime requirements.
The actual extension declarations are recorded in composer.json; no
third-party runtime library is required. Framework
integrations belong in separate packages that depend on the core library.

Development dependencies provide PHPUnit, PHPStan, PHP_CodeSniffer and
PHP CS Fixer. Composer scripts provide the quality checks used locally,
in Docker and in GitHub Actions. PHPStan checks compatibility against the
minimum supported PHP version.

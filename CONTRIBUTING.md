# Contributing to SLAED Migration Tool

Use English for issues, pull requests and project documentation. Keep the wizard and its offline guide available in all [six languages](lang/). See [AGENTS.md](AGENTS.md) for the repository rules and [SECURITY.md](SECURITY.md) for private reporting.

## Build and test

Use PHP with ZipArchive, Node.js and Chromium on your development machine. Run from the repository root.

```sh
npm ci
npx playwright install chromium
php build.php
php -l dist/migrate.php
php tests/release.php
npm test
```

To validate a private package locally without importing it, run `php tests/package.php /path/to/your-file.slaed`. Never commit packages or session data. The site owner only needs the release ZIP containing `migrate.php` and `readme.html`.

## Project structure

| Path | Responsibility |
| --- | --- |
| [core/entry.php](core/entry.php) | Boots the selected CMS in global scope |
| [adapters/](adapters/) | Reads records from each source and converts them to a common structure |
| [core/package.php](core/package.php) | Identifies the source and writes the package stream |
| [core/import.php](core/import.php) | Manages temporary storage, transactions, mappings, publication and reports |
| [core/content.php](core/content.php) | Converts content |
| [templates/](templates/) and [lang/](lang/) | Provide the wizard, offline guide and translations |
| [benchmark/](benchmark/README.md) | Generates synthetic sites and verifies transfers |

The `SLAED-MIGRATION-1` format uses LF-separated JSON records. A `photo` line is followed by exactly `size` bytes. The last record contains a count and a SHA-256 chain over the lines. Each image has its own SHA-256 digest. These checks detect corruption and cannot authenticate a sender.

Keep the legacy WordPress table and receipt names for duplicate protection. Preserve the transaction that commits records, mappings and progress together. Never transfer passwords or administrative privileges.

## Pull requests and releases

- Describe the source CMS version, schema, visibility rules and test coverage. Use synthetic data for examples.
- Check the generated script as well as the source files. For an adapter change, [test an isolated migration](benchmark/README.md), verify the target independently and include restart and rollback checks.
- For a stable release, save English notes in `docs/releases/<version>.md` and the approved file checksums in `docs/releases/<version>.sha256`. From `dist/`, run `sha256sum migrate.php readme.html` to produce the two lines. The release job compares both files against this manifest before publishing.
- Before a release, update the version in `core/package.php`, the download links and [CHANGELOG.md](CHANGELOG.md). Use a matching tag such as `v2.0.0`.

[GitHub Actions](.github/workflows/release.yml) runs checks on pull requests and pushes to `main`. A matching version tag triggers publication of the ZIP and its SHA-256 checksum. Tags containing a hyphen produce prereleases.

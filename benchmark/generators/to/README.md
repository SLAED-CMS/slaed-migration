# TYPO3 and October CMS with RainLab Blog load tests

Run from the root of an isolated checkout. The release excludes this harness.

- TYPO3 13.4.42 uses its native `setup` command. SQL adds 51,000 pages with blocks, 5,000 active users and 10,000 FAL image references. Three extra pages, two blocks and three users must remain hidden. Routes and frontend rendering are outside the test scope.
- For October CMS the harness executes three original RainLab Blog 2.0.2 table migrations through Illuminate Database 12.0.0. It adds 500 categories, 50,000 published posts and three exclusions covering a draft, a missing date and a future date. Images appear in 10,000 posts. The harness creates two CMS detection files. It does not install or run the licensed October core or its administration panel.

## Setup

Use PHP CLI 8.4 with PDO MySQL, mysqli, cURL, GD, Zip and TYPO3 extensions, Composer, local MariaDB, free ports 18916–18917 and about 20 GiB. Keep `benchmark/runtime` inaccessible from the web. The filesystem must support hard links.

1. Point `SLAED_DB_CONFIG` to a local PHP file returning an array with `host`, `uname` and `pass` under `db`. Setup and cleanup require permission to create and drop databases and users and grant privileges. Each source gets its own database and temporary account prefixed with `bto`.
2. Extract the official TYPO3 13.4.42 ZIP under `benchmark/runtime/to` with directory `typo3_src-13.4.42`. The reference ZIP SHA-256 is `a16e10341b491b62084dab304e0ebd04c5c4889e4992c62080c43bd3ee9bbfea`.
3. Put [RainLab Blog](https://github.com/rainlab/blog-plugin) in `benchmark/runtime/to/blog-plugin` or set `RAINLAB_BLOG`. Migration checksums are pinned in `rainlab.php`. In an empty `benchmark/runtime/to/lib` run `composer require illuminate/database:12.0.0 --no-plugins --no-scripts -n`.
4. Generate shared media from the project root using `php benchmark/generators/media.php` or reuse the 10,000 JPEGs and manifests. The `link.php` script links both sources to the same files at distinct paths.

## Run

Use fresh databases. Follow the steps in order and resolve any errors before continuing.

```text
php benchmark/generators/to/db.php typo3 init
php benchmark/generators/to/db.php typo3 install
php benchmark/generators/to/db.php october init
php benchmark/generators/to/rainlab.php october migrate
php benchmark/generators/to/seed.php typo3 seed
php benchmark/generators/to/seed.php october seed
php benchmark/generators/to/link.php
php benchmark/generators/to/seed.php typo3 files
php benchmark/generators/to/bench-query.php
php benchmark/generators/to/export.php typo3 export
php benchmark/generators/to/export.php october export
php benchmark/generators/to/verify.php typo3 verify
php benchmark/generators/to/verify.php october verify
```

The two exports may run in parallel as in the reference run. Each process starts a local PHP server serving only `/migrate.php` with 128 MiB and 30 seconds per request. The client checks HTTP 403, creates a proof file, obtains a token and sends signed cursors in sequence. Reported time includes POST requests and file writes. The server measures peak memory with `memory_get_peak_usage(true)`.

Streaming verification checks the chain, IDs, relationships, UTF-8, exclusion of hidden items and every JPEG against the original SHA-256 manifest. Validated packages go to `benchmark/runtime/packages` and reports to `benchmark/reports/to-*.json`. The separate `bench-query.php` case checks root selection, hidden sections, broken links and cycles in a rolled-back transaction.

## Cleanup

```text
php benchmark/generators/to/db.php typo3 drop
php benchmark/generators/to/db.php october drop
php benchmark/generators/to/link.php unlink
```

These commands remove temporary databases, accounts, generated configuration containing passwords and media links. Shared media and completed packages remain available.

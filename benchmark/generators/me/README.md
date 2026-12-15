# MODX Revolution and Evolution CMS load tests

Run from the repository root in an isolated environment. Keep the harness off production sites. Use PHP 8.4 CLI with PDO MySQL, cURL, Zip, SimpleXML and OPcache, MariaDB, Composer and free ports 18914 and 18915. The reference run used PHP 8.4.27 and separate databases on local MariaDB. Allow about 6 GiB per site for its package and database plus another 6 GiB for shared media. Without hard links, each source also copies the media set.

## Setup

Point `SLAED_DB_CONFIG` to a local PHP file returning an array with `host`, `uname` and `pass` under `db`. The database host must resolve to 127.x.x.x. Allow creation and removal of separate databases and temporary users. The harness leaves existing site tables untouched.

Run `php benchmark/generators/media.php` or reuse the 10,000 JPEGs and `manifest-*.json` files. Place the build at `dist/migrate.php`. Start each run with empty source directories and unused package paths. Existing packages are preserved.

```sh
php benchmark/generators/me/lab.php modx fetch
php benchmark/generators/me/lab.php modx create
php benchmark/generators/me/lab.php modx install
php benchmark/generators/me/lab.php modx seed
php benchmark/generators/me/lab.php modx inspect
php benchmark/generators/me/lab.php modx export
php benchmark/generators/me/lab.php modx privacy
php benchmark/generators/me/lab.php modx dispose

php benchmark/generators/me/lab.php evo fetch
composer install --working-dir=benchmark/runtime/me/evolution-3.5.12/core --no-interaction --no-dev --no-scripts --no-plugins --prefer-dist
php benchmark/generators/me/lab.php evo create
php benchmark/generators/me/lab.php evo install
php benchmark/generators/me/lab.php evo seed
php benchmark/generators/me/lab.php evo inspect
php benchmark/generators/me/lab.php evo export
php benchmark/generators/me/lab.php evo privacy
php benchmark/generators/me/lab.php evo dispose
```

The `fetch` command verifies distribution SHA-256 digests. MODX uses 3.2.4-pl. The Evolution CMS archive has tag 3.5.12 while `core/factory/version.php` and the CLI installer report 3.5.11. Native CLI installers create both sites. SQL populates their schemas. Admin interfaces are outside the test scope.

## Checks

- Each source contains 1,000 root sections and 50,000 children. Both adapters export 51,000 pages. Six controls including scheduled, deleted and restricted pages must be excluded.
- Each export includes 5,000 synthetic profiles including a renamed test administrator. One additional account is blocked.
- Both loopback HTTP servers use 128 MiB and 30 seconds per request. The runner checks rejection before ownership verification, creates the proof file, checks rejection of an invalid token and begins exporting profiles and content. Request 151 repeats a cursor and must give identical results.
- The stream validator checks the chain, IDs, parents, authors, Unicode, links, omissions and duplicates. Each JPEG must match the shared manifest SHA-256. Only verified packages become `benchmark/runtime/packages/modx.slaed` or `evo.slaed`.
- Reports in `benchmark/reports/me-*.json` include the repeated request in total export time and exclude installation, generation, authentication and subsequent validation. Latency uses primary export requests only. Both exports shared disk and database resources with concurrent tests.
- After export, `privacy` restricts page 2 through a document group, disables profiles and checks the first five batches, document order and zero author IDs. Changing the profile option while reusing an old cursor must fail. The runner removes the temporary group assignment and writes `benchmark/reports/me-*-privacy.json`.
- A separate SLAED harness imports the packages.

If validation fails after writing a package, use `verify` in place of `export`. After verification, run `dispose` for each database. This removes its temporary database, account, local connection settings and script copy. Packages and shared media remain available.

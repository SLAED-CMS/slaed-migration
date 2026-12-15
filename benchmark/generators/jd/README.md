# Joomla and Drupal export tests

Joomla 5.4.9 and 6.2.2 use separate MySQL-compatible databases. Drupal 11.3.0 uses SQLite. Each CMS installs through its own CLI. SQL populates synthetic data in batches. Playwright authenticates through the Joomla admin login and the native Drupal JSON login. Node.js reuses each session for wizard HTTP requests and writes responses sequentially to disk. Timing excludes UI rendering and browser file writes.

One local PHP server per CMS listens on 127.0.0.1, ports 18911–18913, with 128 MiB and 30 seconds per request. PowerShell manages the Windows test environment only. The release excludes these files.

| Fixture | Authors | Categories | Tags | Articles | Pages | JPEGs | Comments |
|---|---:|---:|---:|---:|---:|---:|---:|
| Joomla, small | 5 | 6 | 5 | 30 | 0 | 3 | 0 |
| Drupal, small | 5 | 5 | 5 | 30 | 3 | 3 | 60 |
| Joomla, full | 5,000 | 501 | 2,000 | 50,000 | 0 | 10,000 | 0 |
| Drupal, full | 5,000 | 500 | 2,000 | 50,000 | 1,000 | 10,000 | 100,000 |

Joomla retains its default *Uncategorised* category. Negative cases include a blocked account, a draft, a restricted article and a scheduled article. Drupal includes a blocked account and an unpublished page. Its full dataset contains 50,000 replies including 10,000 pending moderation. Joomla uses cover images and Drupal embeds images in HTML.

## Reproduce the test

Work from `benchmark` in an isolated checkout. Use PowerShell 7, PHP 8.4 with both CMS extension sets, OPcache, ZipArchive, PDO MySQL and SQLite, a MySQL-compatible server, Node.js and Playwright with Chromium. The shared JPEG directory and test sites must share a volume supporting hard links. Set `NODE_PATH` to the directory containing `playwright` if needed.

1. Prepare an empty `runtime/jd`. Supply full release ZIPs for Joomla 5.4.9 as `j.zip`, Joomla 6.2.2 as `j6.zip` and Drupal 11.3.0 as `dru.zip`. The repository includes pinned checksums in `setup.ps1` and excludes the distributions.
2. Point `SLAED_DB_CONFIG` to a local SLAED configuration containing `db.host`, `db.uname` and `db.pass`. The server account needs permission to create databases and users. A random prefix identifies the temporary user and two databases. The source tests leave the SLAED database untouched.
3. Run `php generators/media.php` once or reuse `runtime/media` and its manifests. Ensure all three output names are available in `runtime/packages`.
4. Run the small checks first. Full runs may use separate terminals, one per system. Shared load makes timing unsuitable for ranking CMS performance.

```powershell
New-Item -ItemType Directory -Force -Path reports,runtime/packages
./generators/jd/setup.ps1
./generators/jd/server.ps1
foreach ($mode in 'smoke','full') {
    foreach ($s in 'joomla5','joomla6','drupal') {
        php generators/jd/seed.php $s $mode
        if ($LASTEXITCODE) {throw "Seed $s"}
        node generators/jd/export.cjs $s $mode
        if ($LASTEXITCODE) {throw "Export $s"}
    }
}
```

Reports in `reports/jd-*.json` include CMS version, build hash, request count, HTTP export time including disk writes, peak PHP memory and checksums. Installation, login, independent validation and import are timed separately or excluded. The parser verifies the SHA-256 chain, whole-file digest, uniqueness, relationships, exact counts and each JPEG against the original manifest. Only verified packages appear in `runtime/packages`.

After completion or interruption, stop clients first, then stop the servers and remove temporary databases and credentials. Extracted CMS files may remain in the isolated directory. Use a fresh directory with archives for a new installation.

```powershell
./generators/jd/server.ps1 -Action stop
./generators/jd/dispose.ps1
```

## Compare builds

The first full run of each CMS switched builds between requests while keeping the open session and signed cursor. The `builds` array in `jd-*-full.json` lists PHP times, memory peaks and request counts per build. The first segment includes JPEGs, so dividing segment times cannot isolate the speedup.

- Before stopping the servers, run `php generators/jd/plan.php` on the full Joomla tables. This compares article and tag results, EXPLAIN plans and timing at the initial cursor, end of the image range, intermediate positions and end of table.
- `php generators/jd/drupal-profile.php` compares batch content and boundaries with consecutive smaller reads. The historical comparison used `runtime/jd/baseline-drupal.php` with function prefix `originalDrupal`. The CLI shares memory and Drupal caches between samples. Use the HTTP run for performance measurements.
- After the full run and before cleanup, use `node generators/jd/export.cjs joomla6 repeat` with another 5.2 GiB free. Keep the same URL and data and run sequentially. The repeat validates the whole package and compares the hash of all lines and binary content between the first and last control records. Creation time and the dependent final chain differ. Remaining manifest fields are compared separately.

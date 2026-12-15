# Load testing SLAED Migration Tool

[Stable release checks](reports/2.0.0.md) · [17 beta.4 scenarios](reports/RESULTS.md) · [Counts and SHA-256](reports/summary.json) · [Media set](reports/media.json) · [Findings and timing](reports/NOTES.md)

Site owners only need the [two-file ZIP](https://github.com/SLAED-CMS/slaed-migration/releases). This directory is for developers. Keep it off public servers. The local `runtime` directory can contain administrator sessions, licensed distributions and database configuration.

## Coverage

Ten server adapters produce 11 packages, including both Joomla branches. Chromium builds six more from synthetic exports. Each server run uses the same 10,000 distinct 960 × 768 JPEGs. GD generates random pixels totaling over 5 GiB. SHA-256 verifies the files. This exercises storage, transfer and integrity checks. Real photographs, arbitrary encodings and other formats need separate tests.

Each source has a separate destination database with SLAED 8.0.0 table structures and settings for `news` and `content`. The harness creates a test administrator and session without copying production articles or visitor records. HTTP servers bind to 127.0.0.1. Run scenarios individually for performance comparisons because concurrent runs share CPU, storage and MariaDB.

| Source | Setup and fixtures |
| --- | --- |
| WordPress, DLE | [Installations, posts, pages, comments and replies](generators/wd/README.md) |
| Joomla 5 and 6, Drupal | [Joomla on MariaDB and Drupal on SQLite](generators/jd/README.md) |
| 1C-Bitrix, InstantCMS | [Installers, information blocks and content types](generators/bi/README.md) |
| MODX Revolution, Evolution CMS | [Page trees, internal links and access controls](generators/me/README.md) |
| TYPO3, October CMS | [Installed TYPO3 and a RainLab Blog schema without the October core](generators/to/README.md) |
| Tilda, Wix, uCoz, WordPress XML, Squarespace | [Synthetic CSV, RSS and WXR processed in Chromium](generators/cloud/README.md) |

Generators populate source tables programmatically. File tests use no cloud accounts. Providers can impose smaller export limits. Images in file imports remain external links. An automated client reads and writes large packages via the wizard HTTP interface. Check hosting and CDN limits, mail delivery and multi-gigabyte browser downloads separately.

## Reproduce the suite

Use a dedicated computer or VM with local databases and permission to install each CMS. Allow at least 250 GiB of free space for parallel runs. The reference environment used Windows, PHP 8.4.27 x64 with PDO MySQL, GD, DOM, Zip and OPcache, MariaDB 11.7, Node.js 26, Playwright with Chromium and PowerShell 7 for local process management.

Point `SLAED_ROOT` to a test installation with `config/db.php`, `config/local.php` and `core`. Some generators also need `SLAED_DB_CONFIG`. Install Playwright in the project root or set `NODE_PATH`.

1. Start with a fresh checkout without `benchmark/runtime`. Save existing reports elsewhere. The runner skips a case if `import-<name>.json` already exists. Prepare empty `benchmark/reports` and `benchmark/runtime/packages` directories. Run all examples from the project root.
2. Build the tool and generate media. For four parallel workers, replace the single media generation command with four calls such as `php benchmark/generators/media.php 1 4`, using worker numbers 1 through 4. Wait for all four before validation.

```sh
php build.php
php tests/release.php
php benchmark/generators/media.php
php benchmark/validators/media.php
node benchmark/generators/cloud/run.cjs
```

3. Follow the source guides above. A full run needs all 11 completed server packages in `benchmark/runtime/packages`. Keep unfinished packages elsewhere. A short test can use the Tilda output and the media set.
4. Use a free port per command. Comma-separated cases run sequentially. The runner waits up to three hours for each package. In `tildab=tilda` the left side names the test site and the right side names its package. Keep these names to reproduce the summary.

```powershell
pwsh -File benchmark/scenarios/extra.ps1
pwsh -File benchmark/scenarios/run.ps1 -Cases tildab=tilda,ucoz -Port 18931 -Scenario faults
pwsh -File benchmark/scenarios/run.ps1 -Cases wix,wixrss,wxr,squarespace -Port 18932
pwsh -File benchmark/scenarios/run.ps1 -Cases wordpress,modx -Port 18940 -Scenario faults
pwsh -File benchmark/scenarios/run.ps1 -Cases joomla5,joomla6,drupal,dle,bitrix,typo3,evo,october,instant -Port 18941
node benchmark/validators/build.cjs
node benchmark/validators/summary.cjs
```

5. Follow `benchmark/runtime/target-<name>/run.log`. If the client stops, verify that its server has exited before repeating the command with the same port, package and case name. The runner reuses the saved script and database progress. Elapsed time includes the interruption recorded in the log. Start with a fresh site for clean timings.
6. Stop the processes before cleanup. For example, `node benchmark/scenarios/dispose.cjs wix tildab` checks the reports, files and publication counts before deleting the test databases, packages and images. To retain the files, use `php benchmark/scenarios/site.php wix drop`. This checks the random database name, rejects the configured database and verifies the test administrator. Follow the source guides to remove temporary databases and accounts. Only remove the dedicated `benchmark/runtime` directory after all processes exit.

## Additional release checks

The [publication test](scenarios/publication.cjs) uses a fresh empty local target per browser. It opens all six guides, tests four viewport widths, prints to A4 in Chromium and Edge, and imports CSV and XML fixtures into the same database. It checks draft visibility, pending comments, report downloads and cleanup. The engine can be `chromium`, `firefox`, `webkit` or `msedge`. Install the corresponding Playwright browser or use an installed Edge.

From the repository root with `SLAED_ROOT` set and the tool built, run this example on an unused loopback port. The optional third argument to the Node command supplies the port of a local HTTPS proxy for the same isolated test site. Never point it at another service.

```powershell
. ./benchmark/scenarios/server.ps1
Start-BenchmarkTarget pubcheck 18986
$server = Get-Process -Id (Get-Content benchmark/runtime/target-pubcheck/php.pid)
try {
    node benchmark/scenarios/publication.cjs pubcheck chromium
    if ($LASTEXITCODE) { throw 'Publication check failed' }
} finally {
    if (!$server.HasExited) { $server.Kill(); $server.WaitForExit() }
    php benchmark/scenarios/site.php pubcheck drop
}
```

For a destination-only media test, prepare and verify the shared media set as above. Run `php benchmark/generators/covers.php` followed by `pwsh -File benchmark/scenarios/run.ps1 -Cases covers -Port 18982 -Scenario faults`. The generator creates 5,000 image-only posts and 5,000 cover-only posts in the WordPress package format. The validator checks SHA-256, attachment references, publication and the public URL map. After a successful run use `node benchmark/scenarios/dispose.cjs covers` to release this target.

## Acceptance checks

- The [target validator](validators/target.php) checks publication, profiles, categories, routes, parents, authors, comment counts, attachments and file hashes. The [summary](validators/summary.cjs) compares the results with independent fixture counts. Fault scenarios expect one injected transaction error.
- No imported material may be visible before confirmation or final publication. SHA-256 must match the original package. Cleanup must remove the partial upload and temporary table.
- [Chromium checks](reports/browser.json) cover smaller chunks after HTTP 413, lost responses after upload and commit, retries from another tab, backup confirmation, CSV and TXT reports, duplicate rejection and missing authorization. Playwright simulates the network failure.
- [Failure tests](reports/faults.json) use a real MariaDB lock, bad hashes, conflicting photos and a line over 16 MiB. The disk space test declares a size greater than available capacity without filling the disk.
- [Password recovery](reports/recovery.json) uses the installed account module in a rolled-back transaction without sending mail. [Existing records](reports/existing.json) are checked by importing two sites into one database.
- Each destination PHP request has a 128 MiB memory limit and a 30-second time limit. PHP measurements exclude overall process, OS, database server and browser memory.

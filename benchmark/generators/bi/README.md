# InstantCMS and 1C-Bitrix load tests

Use an isolated local machine with PHP CLI, PDO MySQL and cURL. Only upload the built `dist/migrate.php` to a website. Keep `benchmark/runtime/bi` private because it holds temporary configuration, cookies and logs.

## Prepare the installations

1. Extract the official 1C-Bitrix Start 26.150.0 demo into `benchmark/runtime/bi/realbitrix` and InstantCMS 2.18.3 with its installer into `benchmark/runtime/bi/realinstant`. Supply your own distributions and use clean directories for each run.
2. Prepare `00001.jpg` through `10000.jpg` totaling at least 5 GiB and `manifest-*.json` with SHA-256 values in `benchmark/runtime/media`. Hard links require the same volume. Point `SLAED_DB_CONFIG` to a local test configuration with `host`, `uname` and `pass` under `db`. The test account must be able to create temporary databases and users and grant permissions on the default MySQL port.
3. Work in `benchmark/generators/bi`. Replace `CMS` with `instant` or `bitrix`. Run `php source.php CMS seed` and `php source.php CMS link`. The first step creates a separate fixture database from the distribution schema.
4. Set `BI_AGREED=yes` only after accepting the selected product license. Run its web installer on localhost. On Windows, `./server.ps1 CMS install` enables short tags, 512 MiB and a 180-second timeout. The manual equivalent for InstantCMS is `php -d short_open_tag=1 -d memory_limit=512M -d max_execution_time=180 -S 127.0.0.1:18919 -t ../../runtime/bi/realinstant`. Use port 18918 and `realbitrix` for Bitrix.
5. For InstantCMS, run `php install.php instant` with demo content and the modern theme, then move `install` outside the web root. For Bitrix, run `php install.php bitrix` once per wizard step. Automatic registration and updates are disabled. After administrator creation and selection of the bundled solution, the wizard redirects to demo site configuration. The installed core and modules are sufficient.
6. Stop the installer server with `./server.ps1 CMS stop` on Windows. Run `php install.php CMS load` to replace sample rows in the dedicated test database with generated SQL data. Bitrix retains the administrator ID referenced by the security module. Timings exclude the admin UI, themes and custom extensions.

## Measure and verify

Copy `dist/migrate.php` to the installed CMS directory. Restart on the same port with `-d memory_limit=128M -d max_execution_time=30 -d opcache.enable_cli=1`. On Windows, `./server.ps1 CMS export` handles both steps.

Run `php export.php CMS`. The client verifies directory ownership and checks rejection of an invalid token. It requests every batch and checks authors, categories, content types, exclusion of private records, all image hashes and the final record chain. Timing includes verification and package writes.

To recheck a completed `.part` file before moving it, use `php export.php CMS verify`. This mode takes elapsed time from the server log to the nearest second. Validated packages go to `benchmark/runtime/packages` and reports to `benchmark/reports`.

While the server is running, `php export.php CMS privacy` exports 1,000 records from one section with profiles disabled. It checks rejection of a modified cursor, section changes and mid-export profile activation. At shutdown the Windows helper records the server peak working set, including PHP and OPcache overhead.

Before removing the generator database, run `php seek.php` for 182 InstantCMS cursor boundaries, `php explain.php` to compare two Bitrix query plans and row equality, and `php profile.php instant` to measure batches. Disk and database load affect timings.

## Cleanup

Stop the server. Run `php install.php CMS drop` to remove the installed test database and temporary account, then `php source.php CMS drop` to remove the generator database. Remove the private test directory after both runs. Packages and shared media live outside it.

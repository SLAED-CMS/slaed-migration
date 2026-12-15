# WordPress 7.2 and DLE 21.0 Demo load tests

Two sites run on 127.0.0.1, ports 18920 and 18921. The wizard receives normal HTTP requests after administrator login. Native installers create the schemas. SQL inserts synthetic records in batches.

Each site has 50,000 articles, 1,000 pages, 5,000 users, 500 categories, 2,000 tags, 100,000 comments and 10,000 images. Source numbers and hashes identify missing or duplicate files. Five extra publications are inaccessible. DLE also has five associated tags and comments.

## Setup

These commands are for an isolated Windows lab. Site owners only need `migrate.php`. Run from the repository root with PHP 8.4, PDO MySQL, mysqli, GD, OPcache, MariaDB 11.7, Node.js supporting `fetch` and `getSetCookie`, and PowerShell 7.

Prepare a clean WordPress tree, the official DLE 21 demo containing `upload/install.php` and a built `dist/migrate.php`. Use `-AcceptedDemoAgreement` only after accepting the demo license for this local test.

Set `SLAED_DB_CONFIG` to the local MariaDB configuration. The local user needs permission to create databases and a separate account. Setup creates two databases sharing a random prefix, a role limited to those databases and `benchmark/runtime/wd/wd.json`. Save the printed identifier such as `wd1234567890` for cleanup. Web roots sit below the credential directory. Keep `runtime` private.

Run `php benchmark/generators/media.php` once if shared images and manifests are missing. Setup uses hard links or copies files when hard links are unavailable. Allow space for at least two complete packages and databases.

The first DLE 21 Demo install lacked `engine/cache/system`. Cache cleanup called `readdir(false)` after tables and settings had been written. We created the directory, moved `install.php` outside the web root and verified administrator login and anonymous rejection. For subsequent runs `install.cjs` creates the directory in advance without modifying CMS source code.

```powershell
$g='benchmark/generators/wd'
& "$g/prepare.ps1" -WordPressTree 'D:/test/wordpress' -DleZip 'D:/test/dle.zip' -AcceptedDemoAgreement
php "$g/acl.php"
php "$g/compare.php"
node "$g/export.cjs" wordpress
node "$g/export.cjs" dle
```

## Checks

Both exports can run in separate terminals. Each server allows 128 MiB and 30 seconds per request. The client verifies anonymous rejection, signs in, obtains a token and follows server cursors to completion.

- `tests/package.php` checks the record chain and every file hash.
- `audit.php` compares images, authors, categories, tags, nested comments, moderation status and Unicode with the source and checks that restricted records are absent.
- `acl.php` checks category permissions and large text in temporary MariaDB tables.
- `compare.php` times the same comment selection at cursor 50001 before and after the SQL change without loading the CMS.

Reports go to `benchmark/reports/wd-*.json`. Verified packages appear in `benchmark/runtime/packages`. To recheck a completed file before publication, use `node "$g/export.cjs" dle verify` or substitute `wordpress`. The client preserves existing packages.

## Cleanup

Run `& "$g/clean.ps1" -Lab 'wd1234567890'` with the saved identifier. This stops only the lab servers and removes their temporary sites, test databases and account. Packages, shared media and reports are retained.

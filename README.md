<p align="center">
  <a href="https://slaed.net">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="docs/images/slaed-outline.svg">
      <img src="docs/images/slaed-gradient.svg" width="628" alt="SLAED CMS">
    </picture>
  </a>
</p>

<h3 align="center">SLAED Migration Tool</h3>

<p align="center">
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.4%2B-slateblue.svg" alt="PHP Version"></a>
  <a href="https://mariadb.org/"><img src="https://img.shields.io/badge/MariaDB-10.5.2%2B-1F305F.svg" alt="MariaDB"></a>
  <a href="https://www.mysql.com/"><img src="https://img.shields.io/badge/MySQL-8.0.16%2B-00758F.svg" alt="MySQL"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-green.svg" alt="License"></a>
  <img src="https://img.shields.io/badge/Release-2.0.0-brightgreen.svg" alt="Stable release 2.0.0">
</p>

<p align="center">
  <a href="https://slaed.net">Website</a> ·
  <a href="INSTALL.md">Documentation</a> ·
  <a href="https://github.com/SLAED-CMS/slaed-migration/releases/download/v2.0.0/slaed-migration.zip">Download</a> ·
  <a href="https://slaed.net/forum">Forum</a> ·
  <a href="https://github.com/SLAED-CMS/SLAED/discussions">Discussions</a>
</p>

Move a website from 14 supported platforms to [SLAED CMS 8](https://github.com/SLAED-CMS/SLAED).
One PHP script guides you through the transfer in your browser. You can review the content and user counts before you import anything.

The wizard and the included guide are available in English, German, French, Polish, Russian and Ukrainian.

> [!IMPORTANT]
> Back up your files and database and rehearse the migration on a staging site. SLAED CMS 8 is in open alpha.
> Each SLAED database accepts one completed import per source site URL.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/choose-dark.png">
    <img src="docs/images/choose-light.png" width="49%" alt="Choosing a Squarespace XML export in the browser">
  </picture>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/review-dark.png">
    <img src="docs/images/review-light.png" width="49%" alt="Reviewing the source, destination and item counts before import">
  </picture>
</p>

## Quick Start

1. [Download slaed-migration.zip](https://github.com/SLAED-CMS/slaed-migration/releases/download/v2.0.0/slaed-migration.zip) and extract both files. Open **readme.html** on your computer.
2. **If you have access to the old server**, upload **migrate.php** next to its public `index.php`. Open the script over HTTPS and follow the steps to download a private `.slaed` file. **If you already have a supported XML, CSV or RSS export**, go straight to step 3.
3. Sign in as the main administrator of your new SLAED site. Upload the same **migrate.php** to its `public` directory and open it in your browser.
4. Choose the source and file, check both site addresses and review the counts. Confirm your backup and start the import.
5. Check the site and any drafts, save the reports and clear temporary data in the wizard. Remove the script and any verification file from both hosts.

Keep exports outside the web root. They can contain private information and are unencrypted.

[Migration guide](INSTALL.md) · [Download checksum](https://github.com/SLAED-CMS/slaed-migration/releases/download/v2.0.0/slaed-migration.zip.sha256) · [All releases](https://github.com/SLAED-CMS/slaed-migration/releases)

---

## Supported Platforms

| Source | What to use |
| --- | --- |
| WordPress | Server export for accounts and local images, or WordPress XML (WXR) |
| Joomla 5 and 6, Drupal, DataLife Engine | Server export with CMS administrator access |
| 1C-Bitrix, MODX Revolution, TYPO3, Evolution CMS, October CMS with RainLab Blog, InstantCMS | Server export with a verification file |
| Squarespace | WordPress-compatible XML |
| Tilda, Wix, uCoz | Tilda Feeds CSV, Wix CMS CSV, Wix Blog RSS or uCoz RSS |

[Check the tested versions and transfer limits](INSTALL.md#server-exports) before you choose a method. File imports keep external images as links. Save those images before taking the old site offline.

## System Requirements

- **Destination** — SLAED CMS 8 with PHP 8.4+, DOM, PDO MySQL and mbstring. Use MySQL 8.0.16+ or MariaDB 10.5.2+ with InnoDB. The migration needs `CREATE` and `DROP` for one working table and access to named locks.
- **Source** — For a server export, use 64-bit PHP 7.4 or newer compatible with the installed CMS.
- **Site owner** — A modern browser, HTTPS and a hosting file manager are enough. No SSH or command line is required.

---

## Testing

[Version 2.0.0 checks](benchmark/reports/2.0.0.md) cover date handling, unpublished drafts, browser imports, recovery and large packages.

The [17 beta.4 migration scenarios](benchmark/reports/RESULTS.md) covered 848,000 posts and pages, 50,000 profiles and 310,000 comments. Each of the 11 server runs used the same set of 10,000 JPEG files totaling over 5 GiB.

The file imports used synthetic exports. The October CMS test used the RainLab Blog schema without the licensed core. See the [test setup](benchmark/README.md) and [findings](benchmark/reports/NOTES.md) for details.

## Documentation

| Guide | Contents |
| --- | --- |
| [Migration guide](INSTALL.md) | Access, supported content, file limits and recovery |
| [Changelog](CHANGELOG.md) | Changes in each release |
| [Contributing](CONTRIBUTING.md) | Project structure, local builds and tests |
| [Security policy](SECURITY.md) | Handling private data and reporting vulnerabilities |

---

## Support

- [GitHub Discussions](https://github.com/SLAED-CMS/SLAED/discussions) in English
- [SLAED Forum](https://slaed.net/forum) in Russian
- [Report a bug](https://github.com/SLAED-CMS/slaed-migration/issues/new/choose) using synthetic data

---

## License

[MIT License](LICENSE)

## Author

**Eduard Laas** · [slaed.net](https://slaed.net) · [info@slaed.net](mailto:info@slaed.net)

---

[SLAED CMS](https://slaed.net) © 2005-2026 Eduard Laas. Released under the MIT License.

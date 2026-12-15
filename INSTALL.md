# Moving a website to SLAED CMS 8

[Download the migration tool](https://github.com/SLAED-CMS/slaed-migration/releases/download/v2.0.0/slaed-migration.zip) · [Quick start](README.md#quick-start) · [Security](SECURITY.md)

Open **readme.html** from the ZIP for the step-by-step guide in six languages. Use this page to choose an export method and see what it includes.

## Before you start

- Make a full backup of the database and site files. Test the restore and import on a staging site. Check free space on both hosts and on your computer.
- On the destination, enable the `news` and `content` types. Check the [system requirements](README.md#system-requirements) and check that the database account can read, insert and update records, use named locks and run `CREATE TABLE` and `DROP TABLE` for `<prefix>_wpmove`. This InnoDB working table persists between browser requests until cleanup. The `CREATE TEMPORARY TABLES` privilege alone is insufficient. Test outgoing mail so new users can reset their passwords.
- Collect the full export before importing. Each destination database accepts **one completed import per source site URL**. Both WordPress methods use the same check.
- Review your content as a guest. Check custom access rules, private text embedded in public articles, unusual fields and external storage. The wizard simplifies formatting. Themes, menus, orders, passwords, administrator rights, custom extensions and complete sets of translations are outside its scope.

## Server exports

Place `migrate.php` next to the public `index.php` of the old site. Sign in where required and open the script over HTTPS in the same browser. If the wizard detects several installations, choose the one to export.

| Source tested | Content and access |
| --- | --- |
| WordPress 7.2, single site | Public posts and pages, categories, tags, profiles, standard comments and referenced local images. Use an administrator account. The destination also accepts older `.wp2sl` packages. |
| Joomla 5.4.9 and 6.2.2 | Sign in to `/administrator/` as a Super User. Includes guest-visible `com_content` articles, categories, tags, active profiles, cover images and images under `images`. Excludes comments from extensions. |
| Drupal 11.3.0, Standard profile, SQLite | Guest-visible default revisions of `article` and `page` with a `body` field, categories, tags, active accounts, standard comments and images in public storage. Drupal 10 support has no separate benchmark run. |
| DataLife Engine 21.0 Demo, MariaDB | Sign in on the site as a member of group 1. Includes public news, static pages, categories, tags, profiles, comments and images under `uploads`. Excludes extra fields. |

### Sites that use a verification file

For the six adapters below, create an empty file next to `migrate.php` using the name shown in the wizard. Refresh the page in the same browser. Choose the sections and confirm they may be published. Verification uses a browser cookie and lasts eight hours. Delete the file and script from the source immediately after export.

The script reads database settings from the local configuration. It needs PDO MySQL, access to the configuration and the standard schema. Test custom installations on a copy first.

| Source | Included | Requirements and exclusions |
| --- | --- | --- |
| 1C-Bitrix Site Manager | Selected active information blocks with simple read access for group 2, sections, main element versions, previews, text, covers and images under `upload` | Standard `bitrix/.settings.php` and `b_` tables. Leave product catalogs unselected. Excludes extended permissions, properties, Bitrix24 and orders. |
| MODX Revolution | Published `web` documents without access groups, titles, summaries, content, parent links and images under `assets` | `core/config/config.inc.php` and `core/docs/version.inc.php`. Excludes templates, snippets, template variables and extra contexts. |
| TYPO3 | Selected public trees of standard pages in the default language, headings, text, `textpic`, `textmedia`, `image` and files in local public storage 1 under `fileadmin` | `config/system/settings.php` or `typo3conf/system/settings.php`, `Default` connection, MySQL 8+ or MariaDB with recursive CTE support. Excludes layouts, translations, plugins and custom elements. |
| Evolution CMS | Public documents without access groups, parent links and images under `assets` | Standard `core/config/database/connections/default.php` with environment parameters. Excludes templates and template variables. |
| October CMS | Published RainLab Blog posts, categories and inline images under `storage/app/media` | Standard `.env` and UTC. Excludes Tailor, accounts and other plugins. Tested with the RainLab Blog schema only. |
| InstantCMS | Standard `news`, `articles` and `pages`, visible categories, previews, text, local images and `content_item` covers | `system/config/config.php` and default fields. Excludes groups, private and unapproved content. |

These six adapters omit comments. Except for October CMS, you can optionally include profiles and email addresses. This selects **all eligible accounts in the database**, even from other sections. TYPO3 reads only `fe_users`. Check permission to transfer those accounts before enabling this option. Parent pages appear as links in the text.

### Save the package

Your browser builds a private `.slaed` file. If direct disk access and temporary browser storage are both unavailable, the fallback is limited to 512 MiB. Restart an interrupted export from the beginning. Keep the unencrypted package outside public directories and import only files you trust.

## File imports

If you have an XML, CSV or RSS export, work directly on the SLAED site. The browser converts your files locally and sends the resulting package to SLAED. Keep originals private. External images stay linked, so save them before shutting down the old site.

### WordPress and Squarespace XML

1. In [WordPress](https://wordpress.com/support/export/), choose **Tools → Export**. Unzip the download if necessary. In [Squarespace](https://support.squarespace.com/hc/en-us/articles/206566687-Export-your-site-content), choose **Import & Export → Export → WordPress**. One blog is included per export. You can import the XML without installing WordPress.
2. Select WordPress.com / WordPress.org or Squarespace in the wizard. Select every XML part of one export at once. Check the detected site URL.
3. Review the counts and confirm that the content can be published. Choose **Upload and check**.

Use UTF-8 WXR 1.0–1.2. The combined limits are 100 files, 16 MiB and 50,000 items including checked comments. Keep exports from different sites separate.

The import keeps public posts and pages, text, excerpts, dates, author names, category hierarchy, tags, approved comments and replies. Photos and covers with usable URLs stay linked. Account records, author email fields, commenter IP addresses, passwords and internal fields are excluded. Check the text itself for private information.

Drafts, private, scheduled and password-protected items, pending comments, internal content types and design are skipped. The skip count covers posts, pages and checked comments and excludes supporting attachments.

### Tilda, Wix and uCoz

- [Tilda Feeds](https://help-ru.tilda.cc/feeds) exports a CSV list of posts. Check `Title`, `Text` and the published value of `Visibility`.
- [Wix CMS](https://support.wix.com/en/article/cms-formerly-content-manager-exporting-content-from-your-collection) exports a collection as CSV. Use public text or HTML and avoid nested JSON.
- [Wix Blog](https://support.wix.com/en/article/wix-blog-adding-an-rss-button-to-your-site) provides up to the latest 20 posts via RSS. For uCoz, save a public RSS 2.0 feed. Only items in the file are available. Descriptions stand in for missing full text.

Use a UTF-8 file up to 16 MiB with up to 50,000 rows. CSV limits are 256 columns and 1.5 million cells. Enter the original URL and check column mappings and visibility. If there is no visibility field, preselect only public content.

The import keeps publications, categories and author names where available. Rows need a title and body. Invalid calendar dates and future timestamps cause a skip. A missing date defaults to the import time. Dates before 1970 are supported. Prefer `YYYY-MM-DD` or ISO 8601 with an explicit time zone. The wizard also reads `DD.MM.YYYY`, US-style `MM/DD/YYYY`, common RSS dates and 10- or 13-digit Unix timestamps. Dates without a time zone use UTC. Remote files, contacts and stores are excluded.

## Import and verify

1. Sign in as the main administrator of SLAED CMS 8. Place `migrate.php` in `public` and open it over HTTPS. Select the export. Uploads run in chunks.
2. Check both site addresses and the validated counts before confirming your backup. Start the import. Keep the same tool version throughout.
3. You can resume an interrupted upload or import. Use the same files, names, source URL and settings.
4. Check sample articles, links, images, comments and user access. If an unsupported embed was the only content and there is no usable cover, the item stays in drafts. Review the warnings, restore any missing content and check pending comments before publishing. The imported total includes drafts. The URL map excludes them. Existing accounts keep their ownership. New users must reset their passwords before signing in.
5. Save the reports. The URL map can miss custom routes. Configure redirects separately on your server.
6. Clear temporary data in the wizard. Remove the script and any verification file from both hosts. Store the package and reports securely.

[Release checks](benchmark/reports/2.0.0.md) · [Earlier platform benchmarks](benchmark/reports/RESULTS.md) · [Back to the project](README.md)

# Joomla and Drupal export verification · December 15, 2026

All three packages passed independent checks. Each contains 5,000 authors, 50,000 articles, 2,000 tags and 10,000 unique JPEGs totaling 5,441,355,365 bytes. Joomla has 501 categories including the default category. Drupal has 500 categories, 1,000 additional pages and 100,000 comments including 50,000 replies and 10,000 pending moderation.

| Source | Export (s) | HTTP requests | P95 (ms) | Peak PHP (MiB) | Package bytes |
|---|---:|---:|---:|---:|---:|
| [Joomla 5.4.9](jd-joomla5-full.json) | 938.723 | 4,359 | 608 | 6 | 5,471,299,764 |
| [Joomla 6.2.2](jd-joomla6-full.json) | 895.283 | 4,359 | 577 | 6 | 5,471,299,779 |
| [Drupal 11.3.0](jd-drupal-full.json) | 1,427.328 | 2,902 | 1,121 | 16 | 5,484,019,939 |
| [Joomla 6.2.2, full repeat](jd-joomla6-repeat.json) | 656.377 | 4,359 | 426 | 4 | 5,471,299,779 |

Standard CMS installations ran in isolated directories under PHP 8.4.27 with 128 MiB and 30 seconds per request. Joomla used MariaDB 11.7 and Drupal used SQLite. SQL generated synthetic data. After native login, Node.js sent wizard requests over local HTTP. Timing includes writing the package to disk and excludes remote transfer and SLAED import.

During the first three runs the build changed between requests, after 1,409 requests for Joomla 5, 1,336 for Joomla 6 and 1,553 for Drupal. All resumed from the cursor without a new login. Concurrent tests prevent attributing elapsed time differences solely to the code change.

- [Joomla query plans](jd-plan.json) show identical rows and tags at six starting positions per version. Queries scan the primary key and fetch tags in one batch.
- [Drupal comparisons](jd-drupal-windows.json) check 17 windows against the previous adapter, including data, order, cursor position and continuation flag. Batched relationship loading preserves native access checks. Memory and time bound the additional batches.
- The full Joomla 6 repeat used build `cc5dcd34`. After checking metadata and the SHA-256 chain separately, we compared all records and file contents. The body hash matched the first run. The comparison excluded the manifest creation time and the dependent final line.

[Setup and reproduction](../generators/jd/README.md)

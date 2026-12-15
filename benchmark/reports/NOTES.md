# Load test findings

December 15, 2026 · SLAED CMS 8.0.0 · Migration Tool 2.0.0-beta.4

## Changes tested

- Package validation batches up to 64 small records with a target size of 256 KiB. Large lines are checked individually with a 16 MiB limit. Repeated SQL statements are prepared once per HTTP request. Validation of the same Tilda package took [99 seconds before](import-tilda.json) and [39.6 seconds after](import-tildab.json) the change. Concurrent load differed.
- Each imported account gets a unique random value that prevents login until password recovery. Source passwords stay on the original site. We tested [temporary codes and a new password](recovery.json) without sending email. An email match does not assign posts to an existing account. A [two-site import](existing.json) separately checks previously published data.
- [TYPO3](to-typo3-query.json) checks ancestors of selected pages instead of traversing the entire tree per batch. [InstantCMS](bi-query-instant-cursors.txt) reads content types in a revised order. [1C-Bitrix](bi-query-bitrix.txt) uses a revised join order. [DLE](wd-dle-query.json) uses faster comment and tag queries and adjusts batches for text and media volume. [DLE access rules](wd-dle-acl.json) have separate checks.
- [Joomla and Drupal](jd-summary.md) use fewer lookups for related objects. Joomla checks visibility while scanning consecutive articles. Drupal loads entities in batches through its native API. RSS and CSV now show specific limit messages. [28 boundary cases](cloud-boundary.json) passed.

## Interpreting the numbers

Compare output counts with the fixture plan. Timings include upload, import and checksum verification. For MODX and Evolution CMS, independent verification ran again after a collation fix in the test SQL. The elapsed time includes that check. Content was written once.

Testing ran during development. A [code comparison](build.json) verified equivalent destination code in all 17 main runs after excluding export adapters, line endings and an obsolete JavaScript comment. The beta.3 Tilda baseline is excluded. Source builds varied. The first full Joomla and Drupal exports resumed from saved cursors after optimization. A complete repeat with the updated Joomla 6 adapter produced identical data after excluding the manifest timestamp and its dependent checksum chain. [Browser checks](browser.json), [fault tests](faults.json) and file conversion ran again on the distributed build.

The `errors` count is 1 in the four main runs with an injected transaction rollback — Tilda, uCoz, WordPress server export and MODX. The harness checked saved progress and row counts before retrying. Exclusion counts cover records outside the transfer scope. SLAED places tags under an extra group. Pages without a source author, including TYPO3 pages, remain unassigned.

One transaction publishes all imported drafts at the end. The final request depends on database performance. For large sites, rehearse with actual hosting limits and allow space for the package, extracted images, working tables and backup. The CSV lists URL pairs for configuring redirects yourself.

[Results](RESULTS.md) · [Test instructions](../README.md)

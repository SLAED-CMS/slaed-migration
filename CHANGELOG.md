# Changelog

## 2.0.0 — 2026-12-15

First stable release of the browser migration tool for SLAED CMS 8.

- Keep posts and pages without usable content or a cover in drafts. Hold their comments for review and omit draft URLs from the redirect CSV.
- Show a draft count and warnings in the wizard and TXT report in all six languages.
- Preserve historical dates before 1970 and reject impossible calendar dates in CSV, RSS and WXR imports.
- Document the database permissions required to create and drop the working table.
- Add browser regression checks for publication, comments, reports and offline instructions.

See the [release checks](benchmark/reports/2.0.0.md) and [migration guide](INSTALL.md).

## 2.0.0-beta.4 — 2026-12-15

- Improved large-site queries in the Joomla, Drupal, DLE, 1C-Bitrix, TYPO3 and InstantCMS adapters.
- Batched small package records and reused prepared statements during import.
- New accounts require password recovery before their first login. Existing accounts keep their ownership.
- Improved CSV and RSS limit messages in the browser wizard.
- Added a repeatable [load test suite](benchmark/README.md) with 17 end-to-end scenarios, fault injection and independent verification.

## 2.0.0-beta.3

- Added WordPress XML (WXR) and Squarespace import, including split files, author labels, published comments and replies.

## 2.0.0-beta.2

- Added support for Joomla 6, 1C-Bitrix, MODX Revolution, TYPO3, Evolution CMS, October CMS with RainLab Blog, and InstantCMS.
- Added browser conversion of Tilda and Wix CSV and Wix and uCoz RSS.

## 2.0.0-beta.1

- Combined WordPress, Joomla 5, Drupal and DLE adapters in one browser-based tool with six interface languages.

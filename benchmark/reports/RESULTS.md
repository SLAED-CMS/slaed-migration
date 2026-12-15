# Migration results for 2.0.0-beta.4

| Source and export report | Posts | Pages | Profiles | Comments | JPEGs | Import (min) | Peak PHP (MiB) | P95 (ms) | Max (ms) |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| [WordPress 7.2](wd-wordpress.json) | 50,000 | 1,000 | 5,000 | 100,000 | 10,000 | [26.26](import-wordpress.json) | 8 | 639.6 | 5,761.02 |
| [Joomla 5.4.9](jd-joomla5-full.json) | 50,000 | 0 | 5,000 | 0 | 10,000 | [23.4](import-joomla5.json) | 8 | 1,121.01 | 6,857.01 |
| [Joomla 6.2.2](jd-joomla6-full.json) | 50,000 | 0 | 5,000 | 0 | 10,000 | [23.96](import-joomla6.json) | 8 | 1,128.95 | 5,210.15 |
| [Drupal 11.3.0](jd-drupal-full.json) | 50,000 | 1,000 | 5,000 | 100,000 | 10,000 | [20.73](import-drupal.json) | 8 | 534.82 | 2,491.7 |
| [DLE 21 Demo](wd-dle.json) | 50,000 | 1,000 | 5,000 | 100,000 | 10,000 | [26.57](import-dle.json) | 8 | 669.89 | 5,122.8 |
| [1C-Bitrix Start 26.150.0](bi-bitrix.json) | 51,000 | 0 | 5,000 | 0 | 10,000 | [20.25](import-bitrix.json) | 8 | 859.28 | 4,452.09 |
| [MODX Revolution 3.2.4-pl](me-modx.json) | 0 | 51,000 | 5,000 | 0 | 10,000 | [30.09](import-modx.json) | 8 | 944.81 | 10,640.25 |
| [TYPO3 13.4.42](to-typo3.json) | 0 | 51,000 | 5,000 | 0 | 10,000 | [26.89](import-typo3.json) | 8 | 864.3 | 8,019.05 |
| [Evolution CMS 3.5.12¹](me-evo.json) | 0 | 51,000 | 5,000 | 0 | 10,000 | [30.17](import-evo.json) | 8 | 959.98 | 12,743.91 |
| [RainLab Blog 2.0.2²](to-october.json) | 50,000 | 0 | 0 | 0 | 10,000 | [25.02](import-october.json) | 8 | 865.41 | 12,219.29 |
| [InstantCMS 2.18.3](bi-instant.json) | 50,000 | 1,000 | 5,000 | 0 | 10,000 | [23.68](import-instant.json) | 8 | 853.58 | 13,032.29 |
| [Tilda CSV](cloud-tilda.json) | 50,000 | 0 | 0 | 0 | 0 | [12.27](import-tildab.json) | 12 | 1,035.63 | 18,910.54 |
| [Wix CSV](cloud-wix.json) | 50,000 | 0 | 0 | 0 | 0 | [12.08](import-wix.json) | 12 | 998.76 | 6,666.28 |
| [Wix RSS](cloud-wixrss.json) | 50,000 | 0 | 0 | 0 | 0 | [12.31](import-wixrss.json) | 12 | 1,037.24 | 18,617.14 |
| [uCoz RSS](cloud-ucoz.json) | 50,000 | 0 | 0 | 0 | 0 | [13.24](import-ucoz.json) | 12 | 1,167.08 | 6,521.38 |
| [WordPress WXR](cloud-wxr.json) | 39,000 | 1,000 | 0 | 10,000 | 0 | [11.44](import-wxr.json) | 12 | 994.54 | 13,477.17 |
| [Squarespace WXR](cloud-squarespace.json) | 49,000 | 1,000 | 0 | 0 | 0 | [13.5](import-squarespace.json) | 12 | 1,168.5 | 6,212.8 |

¹ The Evolution CMS archive is labeled 3.5.12. Its installer reports 3.5.11.

² The October CMS test used tables based on RainLab Blog migrations and simulated installation markers. It did not run the licensed core.

Select a source to see its export checks or an import time to see the SLAED report. Import times run from upload through independent verification, including file hashing. P95 and maximum values measure individual PHP requests. Concurrent runs shared the same machine.

The runs covered 848,000 posts and pages, 50,000 profiles, 310,000 comments and 110,000 image copies. Each server scenario used the same 10,000 unique JPEGs. Totals exclude diagnostic runs and repeats.

[Findings](NOTES.md) · [Method and limitations](../README.md) · [Machine-readable results](summary.json)

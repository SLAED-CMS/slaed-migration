# Browser file import load tests

Chromium runs the converters from `templates/wxr.js` and `templates/files.js`. By default the runner first verifies that both sources are embedded in `dist/migrate.php`. Playwright supplies a local form and blocks network requests. The converter reads files from the upload field, maps columns and uses Web Crypto to build a package.

Synthetic data exercises converter limits. The suite uses no provider accounts. A large synthetic Wix feed says nothing about how many posts Wix will supply. Media downloads, PHP import into SLAED and the full wizard are tested separately.

## Run from the project root

Use Node.js, `playwright` and Chromium. The reference run used Node.js 26.14.0 and Playwright 1.65.1. Set `NODE_PATH` to an existing `node_modules` directory or install locally with `npm install --prefix benchmark/generators/cloud --no-save --package-lock=false playwright@1.65.1` followed by `node benchmark/generators/cloud/node_modules/playwright/cli.js install chromium`.

```sh
node benchmark/generators/cloud/run.cjs
```

Choose modes with `node benchmark/generators/cloud/run.cjs wxr squarespace boundary`. To check sources before rebuilding, use `node benchmark/generators/cloud/run.cjs --source boundary`. The default runs all six scenarios and the boundary suite. Run one process per checkout. A nonzero exit indicates failure.

| Mode | Source | Files | Posts | Pages | Comments | Categories | Tags |
|---|---|---:|---:|---:|---:|---:|---:|
| tilda | Tilda CSV | 1 | 50,000 | 0 | 0 | 500 | 0 |
| wix | Wix CSV | 1 | 50,000 | 0 | 0 | 500 | 0 |
| wixrss | Wix RSS | 1 | 50,000 | 0 | 0 | 500 | 0 |
| ucoz | uCoz RSS | 1 | 50,000 | 0 | 0 | 500 | 0 |
| wxr | WordPress WXR | 100 | 39,000 | 1,000 | 10,000 | 500 | 2,000 |
| squarespace | Squarespace WXR | 1 | 49,000 | 1,000 | 0 | 500 | 2,000 |

## Checks

- Node.js reads every line and independently verifies content, IDs, links, dates, categories, tags and parent relationships for pages and comments. CSV fixtures include quotes, line breaks, Cyrillic and a field that must stay out of the package.
- The final record must match the line count and recomputed SHA-256 chain. The report includes a whole-package SHA-256.
- The 28 `boundary` checks cover exactly 16 MiB, one extra byte and 50,001 items for each format. CSV cases use 256 and 257 columns and 1,500,000 and 1,500,050 cells including the header. WXR covers 100 versus 101 files, the combined size of two XML files and two posts with 49,998 or 49,999 comments. Rejection must identify the limit. The report records the message key in `why`.

## Outputs

Temporary inputs in `benchmark/runtime/cloud` are cleared after verification. Packages move to `benchmark/runtime/packages/<mode>.slaed`. A pre-existing package must have an identical hash. A mismatch preserves the original and fails the test. Use separate checkouts to compare builds.

Each run updates `benchmark/reports/cloud-<mode>.json`. The `source` field hashes concatenated sources. The `build` field hashes the distributed script and is `null` with `--source`. Browser parsing and encoding use `parseMs` and `encodeMs`. Node verification uses `verifyMs`. Times exclude file writes and browser startup.

DevTools samples `Runtime.getHeapUsage` about every 125 ms and can miss brief peaks. Reports show peak JS heap and peak combined heap, embedder and backing storage where available. They exclude total Chromium process memory.

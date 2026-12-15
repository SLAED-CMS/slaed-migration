# Working on SLAED Migration Tool

- Keep the distributed tool browser-based. A release ZIP contains only migrate.php and readme.html. PowerShell, Node, SSH and shared databases are not prerequisites for a site owner.
- Edit core/, adapters/, templates/ and lang/. Generate dist/ with php build.php. Never edit generated output as a substitute for source changes.
- Preserve the six locales en, de, fr, pl, ru, uk, matching placeholders and the original English license line.
- Keep each server adapter read-only on the source. Check actual schema, guest visibility, parent visibility, permissions and cursor boundaries. Keep package compatibility, bounded memory and deterministic recovery.
- On the destination maintain the transaction boundary between inserted records, mappings and progress. Never transfer passwords, administrative privileges or ownership based on email alone.
- Use isolated synthetic data. Keep installations, database credentials, packages and session state in benchmark/runtime/ only. Never commit private data, third-party distributions or unreviewed output.
- Run php build.php, php -l dist/migrate.php, php tests/release.php and npm test. For a changed migration path, follow benchmark/README.md and verify actual target records, relationships and image hashes, including rollback and a lost response. State test limits accurately.
- Before a release, update core/package.php, the download link and CHANGELOG.md. The tag must match the source version prefixed with v. Keep prereleases marked as such.

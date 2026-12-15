# Security policy

Report suspected vulnerabilities privately to [info@slaed.net](mailto:info@slaed.net) with “SLAED Migration Tool security” in the subject. Include the release, PHP version, source and destination CMS versions, impact and minimal steps using synthetic data. Reports should concern the latest release or the current main branch.

Keep vulnerabilities out of public issues until a fix is available. Never attach credentials, cookies, database dumps, private URLs, migration packages or identifiable user records.

## Operating the tool

- Use HTTPS and a trusted copy of the release. Test a backup and restore on a staging site first.
- Only import your own trusted exports. Packages can contain private text, email addresses and photos. The checksums detect corruption. They do not authenticate the author or encrypt the data.
- Keep exports and backups outside the web root. Review the content selected for publication.
- Clear temporary migration data in the wizard, remove the proof file and delete `migrate.php` on both hosts.
- Keep the entire development checkout, especially the benchmark laboratory, off public web servers.

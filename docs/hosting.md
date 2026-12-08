# Hosting preparation

Use PHP 8.1 or newer, MariaDB 10.4 or newer (the exported schema uses MariaDB generated columns), and Apache 2.4 with `.htaccess` overrides enabled. Enable PDO MySQL, Fileinfo, Mbstring and OpenSSL. Configure HTTPS, `display_errors=Off`, `log_errors=On`, and upload/post limits above 5 MB.

Build using PowerShell 7: `pwsh -File scripts/build_hosting.ps1`. Upload the contents of `dist/hosting.zip` to the document root. The package excludes development scripts, old documentation, retired features, credentials, cache, and existing uploaded photos. Hidden `.htaccess` files must be uploaded too. Development files remain local.

Copy `config/hosting.example.php` to `config/private/hosting.php` on the server. Fill in the hosting database credentials and set `APP_BASE` to `''` at the domain root or `/your-folder` in a subfolder. Environment variables with the same names are also supported. Use a dedicated database account, never the local root account.

## Move the existing installation

Back up the current database and uploads first. Import a full database export, including records, into an empty hosting database. Do not import `database.sql` over an existing installation. Transfer `uploads/rooms` and `uploads/branding` separately, retaining `.htaccess`. No passwords, renter details, payment records, or images are included in the code package.

The existing email tables are retained in the live database to preserve data; the application no longer reads them or sends email. The fresh schema omits those retired tables. Old location coordinates are retained for compatibility. Audit IDs refer to multiple entity types and intentionally have no single target foreign key. The generated active-renter key is constrained through the actual renter foreign key.

## Fresh installation

Import `database.sql` into an empty database selected in your hosting panel. This creates current tables and default system settings, without a default administrator password or sample renter data. Create an administrator via `scripts/create_admin.php` locally or via SSH with the server configuration available. Never upload development scripts to the public document root.

## Verify before opening to visitors

- Check HTTP redirects to HTTPS and that login, logout and sessions work.
- Confirm `/config/hosting.example.php`, `/includes/app.php`, `/uploads/rooms/` and `/database.sql` return forbidden responses.
- Check the landing page, room images, reservation review, admin room/renter modals, and configured colors.
- Verify a reservation assigns its selected room when accepted and starts a new 30-day billing stay. Use a staging database for payment/refund tests.
- Verify file uploads and private photo delivery; only upload/cache directories should be writable by PHP.
- Schedule encrypted database/upload backups outside the public document root. No email worker is needed.

`docs/database-audit.json` records the latest read-only foreign-key audit. `docs/hosting-schema.sql` is a schema-only snapshot of the existing database, not a data backup. A host/domain has not yet been configured or deployed.

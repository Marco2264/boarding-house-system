# Dormitory Management System — Group 8
PHP modular monolith for Mardia Dorm Nadja. Requires PHP 8.2+ with PDO MySQL, mbstring and fileinfo, Apache and MariaDB (XAMPP is suitable). Serve this folder as boarding-house-system under the document root.
1. Create an empty MariaDB schema and import database.sql. Do not import into a populated database. The installer SQL includes two views and requires CREATE VIEW for a full import.
2. Put a PHP config file outside the web root returning an array with DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD and APP_BASE (e.g. /boarding-house-system). Set APP_CONFIG_FILE to its absolute path for both Apache and the CLI. Grant the app user access only to this schema.
3. Set BOOTSTRAP_USERNAME and BOOTSTRAP_PASSWORD (at least 12 characters) in the process environment, run php scripts/create_admin.php, then clear both variables. No default account or password is included.
4. Open /boarding-house-system/ and sign in through Staff login. Create fictional rooms and boarders before exercising Payments. Set write access for room and profile uploads. Uploaded photos and database records are excluded.
5. Run tests only against a disposable database using the same APP_CONFIG_FILE override. Example: php scripts/test_payment_collection.php. Use node scripts/test_payment_form_url.cjs for the modal confirmation test.
6. Existing deployment: back up your database and apply only missing migrations. Shared-host runtime queries derive billing assignment terms inline. An operator with limited DDL privileges must review view-dependent installation/migration scripts separately.
This Git snapshot was packaged for assessment; its commit is not the original team development history.

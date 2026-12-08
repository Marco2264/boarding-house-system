# Mardia Dorm Nadja | Dormitory Management System

Group 8, BSIT 3A · CSPC1 Milestone 4

A PHP and MariaDB application for room reservations, boarder assignments, shared and individual rent collection, and sales reporting.

## Run locally

1. Use XAMPP with Apache, PHP 8.2+, PDO MySQL, mbstring, fileinfo and MariaDB. Place the checkout in the web root as `boarding-house-system`.
2. Create a new empty database and import `database.sql` once. The installer account needs permission to create views. Use a separate, limited database account for the running application.
3. Use `config/hosting.example.php` as the configuration reference. Keep actual credentials outside the web root and set `APP_CONFIG_FILE` to that absolute path for Apache and PHP CLI.
4. Set `BOOTSTRAP_USERNAME` and `BOOTSTRAP_PASSWORD` in the CLI environment. Use a password of at least 12 characters. Run `php scripts/create_admin.php` and clear both variables.
5. Open http://localhost/boarding-house-system/ and choose **Staff login**. Allow the application to write to its upload directories.

## Find the implementation

| Area | Location |
| --- | --- |
| Public reservations and staff review | booking/ and bookings/ |
| Rooms, assignments and boarders | rooms/, assignments/ and boarders/ |
| Rent collection, balances and receipts | payments/ and includes/payment_ledger.php |
| Billing rules | includes/billing.php |
| Sales overview | dashboard.php |
| Schema | database.sql |
| Hosting and existing installations | [Hosting guide](docs/hosting.md) |

## Test the build

Point the CLI configuration at a disposable database. Some integration scripts create and update fixtures. See [test instructions](TESTING.md) and [manual acceptance cases](SYSTEM_TEST_CASES.md). A representative collection check is `php scripts/test_payment_collection.php`.

The Milestone 4 dossier records four successful suites from twelve commands and 39.6% measured core function-entry coverage. The submission folder holds the raw logs. Git history in this checkout begins with the assessment snapshot.

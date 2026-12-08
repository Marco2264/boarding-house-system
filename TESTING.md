# Validation and XAMPP acceptance checks

UI refresh checked in the browser at desktop and 390px mobile widths: dashboard,
room list and form, boarder list and profile, payment tabs, and public booking.
Mobile navigation opens, receives keyboard focus, and closes with Escape. Verify
forms, horizontal table scrolling, photo dialogs, and room/move-out controls on
the devices used by staff. Domain validation and payment checks remain in the
integration scripts below.

Run `C:\xampp\php\php.exe scripts/test_billing_cycles.php` to check the registration
schedule across leap February, two due dates in one calendar month, repeated visits,
transfers preserving the schedule, updated rent in later cycles, and billing stopping
after move-out. Profile integration checks also verify automatic first bills,
the next billing date, and removal of manual charge generation.

Profile checks include saving separate father names, optional empty mother names,
both parents empty on a reservation, and invalid parent middle initial rejection.
Booking browser checks: first step shows Personal/Contact only; Next validates each
part, Back preserves values, parent inputs can all stay empty, and the final step
shows Submit. Type an occupation in its single field and choose a suggestion.

The profile checks now also verify boarder email persistence and email validation,
categorized public reservation fields, guest access to address catalogs, reservation
email validation, reason length limits, saving with/without a reason, escaping the
reason on staff review, and prefilling a boarder profile from a reservation.

## Boarder profile checks

Run `C:\xampp\php\php.exe scripts/test_boarder_profiles.php` with Apache, MySQL and
internet access enabled. It creates and removes a temporary Staff account/profile.
Verified real API responses for provinces, dependent cities/barangays, NCR cities,
occupation searches, and selected occupation validation. Checked profile creation,
optional middle initial, composed name/address persistence, birthday display,
future birthday rejection, invalid initial rejection, mismatched address rejection,
invalid occupation URI rejection, student occupation handling and birthday-based age.
Browser checks: changing province clears city/barangay; changing city clears barangay;
existing selections restore; Working shows occupation search; Student hides it;
occupation search refreshes choices; Retry recovers failed address requests.

## Room photos and publication checks

Run `C:\xampp\php\php.exe scripts/test_room_media.php` with Apache and MySQL running.
This uses a temporary Staff account and room and removes its fixtures afterward.
Verified against local Apache and MySQL: two-image upload and persistence, default
unpublished state, public listing/photo privacy, direct unpublished booking
rejection, CSRF protection, staff publishing, public photo/details display,
direct upload directory denial, disguised non-image rejection, preserving photos
when editing without new uploads, and unpublishing removing listing/photo access.
PHP syntax and JavaScript syntax checks passed. Browser preview interactions still
require a manual check: choose multiple images in Add Room, inspect thumbnails,
save, and click a saved/public photo to open and close its larger preview.
The same test script also checks room deletion: authentication, POST-only and
CSRF protection, preserving rooms with booking history, deleting an unused
published room and its photo files/records, and preserving the deletion audit.

## Executed checks

- PHP syntax checked using a PHP WebAssembly runtime.
- Default admin password verified against its stored hash.
- Date, currency, payment-state, capacity-input, CSRF and output-escaping checks.
- PHP page/action checks against a test-only SQLite PDO adapter: room and boarder
  creation, duplicate room rejection, assignments, reservation capacity,
  reduction safeguards, single/group check-in, repeated check-in rejection,
  transfers, rent-history preservation, move-out, competing approvals,
  cancellation releasing spaces, monthly generation without duplicates,
  partial/full receipts, overpayment rejection, void history, charge minimum,
  user lifecycle, Admin protection, Staff authorization, inactive-session denial,
  unauthorized mutation denial, and rendering of the main pages.
- Local navigation and archive integrity checked before packaging.

The delivered application uses MySQL PDO, not the SQLite test adapter. The
adapter was used only in a separate verification copy and is excluded here.
Native MySQL/MariaDB import, foreign-key enforcement, concurrent row-lock
behavior, real-browser usability and the 3-second performance target have not
been measured in this workspace. Verify those in XAMPP before submitting.

## XAMPP checklist

1. Fresh import: database.sql creates all tables and Admin123! logs in.
2. Upgrade: on a separate copy of your Part 3 database, run upgrade_to_full.sql
   once. Confirm old accounts and room records remain. Keep an export backup.
3. Create Staff, log in as Staff and open an Admin user URL. Expect 403.
4. Deactivate that Staff account as Admin; the next protected Staff request
   should return to login.
5. Create room 101, capacity 2; add boarders Juan and Maria; assign Juan.
6. Submit a one-person booking, approve it, then try to assign Maria separately.
   Expect capacity rejection. Create/choose Maria's profile and check in via the
   approved booking instead. Expect two occupants and zero approved reservations.
7. Open two browser sessions and approve competing requests for the last space.
   Exactly one should succeed. Repeat with simultaneous assignment/approval
   and capacity edits; occupancy plus approved reservations must stay <= capacity.
8. Try two simultaneous assignments of the same boarder. Only one active
   assignment should exist afterward.
9. Transfer Juan, then move Maria out. Confirm both room counts and history.
10. Generate this month's charges twice. Existing charges should not duplicate.
    Record a partial payment, then the balance; expect Paid. Void one receipt;
    expect remaining balance, retained receipt and named correction history.
11. Set a due/extension date in the past; an unpaid charge should become Overdue.
    Set extension to today; it should remain Unpaid through today.
12. Submit invalid dates, capacity, IDs, amounts and missing CSRF tokens; expect
    readable errors and no saved invalid data. Enter HTML in names/descriptions;
    expect visible text instead of script execution.
13. Open dashboard, rooms, payments and booking pages on desktop and mobile;
    verify navigation/forms and time each record retrieval with realistic data.
14. Verify .sql, config/ and includes/ URLs cannot be downloaded through Apache.

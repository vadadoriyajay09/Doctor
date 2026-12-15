# Doctor Patient Management System

Complete PHP and MySQL medical CRM built with Bootstrap 5, Font Awesome, jQuery, AJAX-style UI interactions, DataTables exports, Chart.js, and a responsive dashboard.

## Installation

1. Create a MySQL or MariaDB database and a user for it.
2. New installation only: import `database/schema.sql`. On shared hosting, first delete its `CREATE DATABASE` and `USE` lines.
3. Import `database/migrations/2026_12_15_future_plan_features.sql`. It is safe to run more than once. Back up first on a live site.
4. Copy `config.example.php` to `config.php` and fill it in. Never commit `config.php`.
5. Upload the files. Leave out `tests/`. Make sure PHP can write to `storage/uploads` and `storage/logs`.
6. Sign in at `superadmin/index.php`, change the default super admin password in the `super_admins` table, then create a hospital and its first doctor.
7. Staff sign in at `login.php`. Patients use `patient_login.php`. Booking links are listed under Clinic Settings.
8. To send real SMS, follow `docs/SMS_SETUP.md`. Until then messages go to `storage/logs/sms.log.php`.

Requires PHP 8.0 or later with pdo_mysql, curl, mbstring and fileinfo.

## Tests

```
php tests/run.php [db_port] [db_user] [db_password]
```

This needs a local MySQL or MariaDB server. It creates and drops its own database, `clinic_e2e_test`, and never reads `config.php`.

## Code layout

- `lib/` shared code: settings and database (`bootstrap.php`), SMS, OTP, queue, prescriptions, bills, documents.
- `includes/` page parts. `includes/print_document.php` prints both prescriptions and receipts.
- `database/migrations/` database changes to import on an existing installation.
- `storage/` uploads and logs, closed to browsers by `.htaccess`.

## Features

- Secure doctor login with password hashing and protected pages.
- Multi-hospital account separation using hospital codes.
- Doctors/admins can create staff and receptionist users.
- Reception staff can add basic patient intake details for today's queue.
- Dashboard statistics, recent patients, upcoming revisit widget, and charts.
- Add, view, edit, and soft-delete patient records.
- Add revisit details to a patient profile and review full revisit history.
- Prepared statements across database writes and filtered reads.
- Frontend and backend validation.
- Auto age and BMI calculation.
- DataTables search, pagination, sorting, Excel/PDF export, and print.
- Gender and revisit filters.
- Toast notifications, dark mode, sticky sidebar, mobile menu, and print-friendly patient profile.
- Daily token queue per doctor with estimated times, for walk-ins and online booking, both with OTP.
- Read-only patient portal with a live token tracker, past visits and prescriptions.
- Prescriptions with letterhead, saved medicines and diagnoses, print and PDF.
- OPD billing with receipts and daily totals by payment mode.
- Lab report and X-ray uploads, viewed inside the patient profile.
- WhatsApp sharing of prescriptions, receipts and revisit reminders.
- Password reset by OTP, and an SMS log with delivery status.

## Who can do what

| Action | Doctor / Admin | Staff |
|---|---|---|
| Add and edit patient details, run the queue, skip an OTP | Yes | Yes |
| Create bills, upload documents, print prescriptions | Yes | Yes |
| Write prescriptions, add or edit revisits | Yes | No |
| Delete patients, remove documents, cancel receipts | Yes | No |
| Clinic settings, staff, saved medicines, SMS log | Yes | No |

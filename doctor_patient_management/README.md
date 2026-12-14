# Doctor Patient Management System

Complete PHP and MySQL medical CRM built with Bootstrap 5, Font Awesome, jQuery, AJAX-style UI interactions, DataTables exports, Chart.js, and a responsive dashboard.

## Folder Structure

```text
doctor_patient_management/
  index.php
  login.php
  logout.php
  create_user.php
  add_patient.php
  view_patients.php
  patient_profile.php
  edit_patient.php
  delete_patient.php
  add_revisit.php
  manage_staff.php
  db.php
  assets/
    css/style.css
    js/script.js
  database/
    schema.sql
    sample_data.sql
  includes/
    header.php
    sidebar.php
    footer.php
    patient_form.php
```

## Installation

1. Copy `doctor_patient_management` into your PHP server root, for example `htdocs` in XAMPP.
2. Create the database by importing `database/schema.sql` in phpMyAdmin or MySQL CLI.
3. Optional: import `database/sample_data.sql` for demo patients.
4. Update database credentials in `db.php` if your MySQL username or password differs from `root` with an empty password.
5. Open `http://localhost/doctor_patient_management/create_user.php` and create a hospital account plus the first doctor user.
6. Delete `create_user.php` after creating the user.
7. Login at `http://localhost/doctor_patient_management/login.php`.

For an older installation, import `database/add_revisit_history_table.sql` once to add the revisit history table.
For an existing single-hospital installation, import `database/multi_hospital_migration.sql` once before creating more hospital accounts.
For an existing multi-hospital installation, import `database/staff_users_migration.sql` once to add staff profile fields.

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

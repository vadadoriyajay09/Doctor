# Future Plan & Feature Roadmap — Doctor Patient Management System

This document is a complete specification of planned features and architectural updates for `doctor_patient_management`. It is written so any developer or AI assistant can immediately understand and implement these features without additional context.

> **Status, 15 December 2026:** all of sections 2 and 3 are built. See `README.md`. Differences from this plan:
> - SMS uses SMS Gateway for Android (your own phone and SIM), not Fast2SMS, Twilio or OpenSMS. See `docs/SMS_SETUP.md`.
> - Staff and doctors can skip a walk-in OTP by giving a reason. Patients cannot.
> - `patient_form_fixed.php` was in use, so it was renamed to `patient_form.php` and replaced the unused older form.

---

## 1. Current System Summary
- **Stack:** PHP 8+, MySQL (PDO), Bootstrap 5, jQuery, DataTables, Chart.js.
- **Multi-tenancy:** `hospital_code` / `hospital_id` isolates each clinic's data (`db.php`, `hospitals`, `users`, `patients`, `patient_revisits`, `super_admins`).
- **Existing Roles:** Super Admin (`superadmin/`), Doctor/Admin, Receptionist/Staff (`manage_staff.php`, `add_to_queue.php`).

---

## 2. Planned Core Features

### A. Smart Live Queue, Token & Estimated Time System
- **No manual time-slot picking:** Patients do not choose custom time slots. Instead, they receive the next sequential **Token Number** for the day and an automatically calculated **Estimated Time** (based on `patients_ahead * avg_consultation_minutes`).
- **Two Entry Points:**
  1. **Online Self-Booking:** Patient opens a public clinic booking link (pre-assigned to a hospital/doctor), enters their mobile number, verifies via **OTP**, and receives their **Token Number** + **Estimated Time**.
  2. **Receptionist Walk-in (`add_to_queue.php`):** When reception adds a patient to today's queue, it also triggers **OTP verification** (to prevent wrong numbers) and assigns a **Token Number** + **Estimated Time**.
- **SMS / WhatsApp Integration:** Required for sending OTPs and initial Token/Estimated Time confirmation (e.g., Fast2SMS, Twilio, or WhatsApp Cloud API).

### B. Patient Portal (Read-Only Login + Live Token Tracker)
- **Authentication:** Patients log in using **Mobile Number + OTP** (read-only access; patients cannot edit or delete clinical records).
- **Patient Dashboard Features:**
  - **Live Token Tracker:** Displays in real time:
    - **Currently Consulting Token** (which token the doctor is currently seeing)
    - **Patient's Own Token Number**
    - **Updated Estimated Time**
    *(This eliminates the need to send repeated SMS updates at every step.)*
  - **Medical History:** View past visits (`patient_revisits`), prescriptions, and upcoming revisit dates.

### C. Digital Prescription (Rx) & Print
- Doctor selects medicines (name, dosage, Morning-Afternoon-Night, duration in days) and prints/exports a clean PDF with the clinic's letterhead.
- **Medicine & Diagnosis Templates:** Save frequently used medicines and diagnoses for 1-click insertion.

### D. OPD Billing & Receipt
- Record consultation fees, lab/procedure charges, discounts, and payment mode (`Cash` / `UPI` / `Card`), and print a patient receipt.

### E. Lab Reports & Document Upload
- Upload patient lab reports, blood tests, and X-rays (PDF/Image) and view them directly inside `patient_profile.php`.

### F. Direct WhatsApp Sharing
- 1-click button (`wa.me` link or API) to share prescriptions, bills, and revisit reminders with the patient on WhatsApp.

---

## 3. Technical & Security Cleanup (Before Production)
- Remove unused/duplicate files (`edit_patient1.php`, `patient_form_fixed.php`, `index.zip`, `html table d`, `seed_patients.php`).
- Move hardcoded database credentials out of `db.php` into an environment/config file.
- Strengthen role-based access control (RBAC) between Doctor/Admin and Receptionist/Staff.
- Complete pending sidebar collapse items in `TODO.md`.

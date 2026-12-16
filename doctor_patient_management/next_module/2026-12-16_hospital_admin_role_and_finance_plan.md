# Next Module Plan: Hospital Admin Role, Custom Roles & Collection/Expense Tracking

**Date:** 2026-12-16  
**Project:** `doctor_patient_management`

> **Status, 16 December 2026:** built, except custom roles. Differences from this plan:
> - Staff do not type in patients or fees. Those figures come from tokens and bills, so nothing is counted twice.
> - `bills.created_by` already records who collected the money, so `collected_by` was not added. `bills.doctor_id` was added.
> - Doctors and staff see only their own figures. The admin sees everything.
> - Custom roles (`hospital_roles`, `custom_role_id`) are left for later.

---

## 1. New Role: `Hospital Admin` (1 per Hospital)

- **Uniqueness:** Each hospital (`hospitals.id`) has **one** primary `admin` user.
- **Admin Capabilities:**
  - Add **Doctors** and **Staff/Receptionists** for their hospital.
  - Change roles of any member within their hospital.
  - Create **custom hospital-specific roles** (e.g., `Nurse`, `Lab Technician`, `Pharmacist`, `Accountant`) with configurable permissions.
  - **Act as Doctor Toggle (`is_also_doctor`):**
    - On the Admin's own profile (`profile.php`), provide a checkbox: **"Add / Act as Doctor"**.
    - If **checked**: the Admin is also treated as a Doctor (appears in doctor lists, can consult patients, write prescriptions, etc.).
    - If **unchecked**: the Admin has administrative/management access only (cannot act as a consulting doctor).
- **Doctor vs Admin:**
  - An **Admin** *can* be a Doctor (via `is_also_doctor`), but a **Doctor** *cannot* be an Admin.

---

## 2. Financial & Activity Tracking (Collections & Expenses)

### A. Admin Dashboard & Reports
- **Doctor-wise Patient Count:** Total patients attended/consulted by each doctor (daily, monthly, custom date range).
- **Staff & Doctor-wise Collections:** Total fees/payments collected by each staff member and by each doctor (if a doctor collects fees directly).
- **Clinic Expenses:** Track all hospital expenses (added by Admin or authorized staff), categorized by date, category, amount, and added-by user.
- **Net Summary:** Total Collections − Total Expenses.

### B. Doctor & Staff Self-Tracking
- Each Doctor and Staff member can view and log their own:
  - Patients attended
  - Fees/payments collected
  - Expenses incurred/recorded

---

## 3. Planned Database Changes

1. **`users` table:**
   - Support `role = 'admin'` (plus custom role reference `custom_role_id`).
   - Add `is_also_doctor TINYINT(1) NOT NULL DEFAULT 0`.
2. **`hospital_roles` table (new):**
   - `id`, `hospital_id`, `role_name`, `permissions_json`, `created_at`.
3. **`expenses` table (new):**
   - `id`, `hospital_id`, `user_id` (who recorded it), `category`, `description`, `amount`, `expense_date`, `created_at`.
4. **`bills` table:**
   - Ensure `collected_by` (`user_id`) is tracked so collections can be grouped per Doctor or Staff member.

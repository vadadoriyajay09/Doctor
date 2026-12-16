-- Migration: hospital admin who can also be a doctor, doctor on bills, and expenses.
-- Import BEFORE uploading the new PHP files. Safe to run more than once.
--
-- AFTERWARDS: sign in as super admin and choose an admin for each hospital under Users > Make admin.
-- Until then nobody in that hospital can open Clinic Settings, Manage Staff or the full reports.

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_also_doctor') = 0,
    'ALTER TABLE users ADD COLUMN is_also_doctor TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bills' AND COLUMN_NAME = 'doctor_id') = 0,
    'ALTER TABLE bills ADD COLUMN doctor_id INT UNSIGNED NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Older bills: use the doctor of the patient's token that day, else the doctor who made the bill.
UPDATE bills b SET b.doctor_id = (
    SELECT q.doctor_id FROM queue_tokens q
    WHERE q.patient_id = b.patient_id AND q.hospital_id = b.hospital_id AND q.token_date = b.bill_date AND q.status <> 'cancelled'
    ORDER BY q.id DESC LIMIT 1
) WHERE b.doctor_id IS NULL;

UPDATE bills b INNER JOIN users u ON u.id = b.created_by AND u.role = 'doctor'
SET b.doctor_id = u.id WHERE b.doctor_id IS NULL;

CREATE TABLE IF NOT EXISTS expenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    category VARCHAR(40) NOT NULL,
    description VARCHAR(255) NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_mode ENUM('Cash', 'UPI', 'Card') NOT NULL,
    expense_date DATE NOT NULL,
    is_cancelled TINYINT(1) NOT NULL DEFAULT 0,
    cancelled_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_expense_date (hospital_id, expense_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

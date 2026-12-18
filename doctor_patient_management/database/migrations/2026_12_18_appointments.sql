-- Migration: appointments that patients book from the patient portal.
-- Import BEFORE uploading the new PHP files. Safe to run more than once.

CREATE TABLE IF NOT EXISTS appointments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    doctor_id INT UNSIGNED NOT NULL,
    appointment_date DATE NOT NULL,
    note VARCHAR(255) NULL,
    status ENUM('booked', 'attended', 'cancelled') NOT NULL DEFAULT 'booked',
    cancelled_by ENUM('patient', 'clinic') NULL,
    token_id INT UNSIGNED NULL,
    booked_mobile VARCHAR(20) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_appointment_day (hospital_id, appointment_date),
    INDEX idx_appointment_patient (patient_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

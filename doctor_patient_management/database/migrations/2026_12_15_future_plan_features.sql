-- Queue, OTP/SMS, patient portal, prescriptions, billing and documents.
--
-- HOW TO RUN
--   1. Back up the database (phpMyAdmin > Export).
--   2. In phpMyAdmin, open YOUR database, choose Import, and pick this file.
--   3. Import it BEFORE uploading the new PHP files.
--
-- It only adds tables and columns, and allows patients.dob to be empty.
-- It deletes no data and can be run more than once.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------- hospitals
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hospitals' AND COLUMN_NAME = 'avg_consultation_minutes') = 0,
    'ALTER TABLE hospitals ADD COLUMN avg_consultation_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hospitals' AND COLUMN_NAME = 'opd_start_time') = 0,
    'ALTER TABLE hospitals ADD COLUMN opd_start_time TIME NOT NULL DEFAULT ''09:00:00''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hospitals' AND COLUMN_NAME = 'opd_end_time') = 0,
    'ALTER TABLE hospitals ADD COLUMN opd_end_time TIME NOT NULL DEFAULT ''21:00:00''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hospitals' AND COLUMN_NAME = 'online_booking') = 0,
    'ALTER TABLE hospitals ADD COLUMN online_booking TINYINT(1) NOT NULL DEFAULT 1', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- -------------------------------------------------------------------- users
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'mobile') = 0,
    'ALTER TABLE users ADD COLUMN mobile VARCHAR(25) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'qualification') = 0,
    'ALTER TABLE users ADD COLUMN qualification VARCHAR(150) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'registration_no') = 0,
    'ALTER TABLE users ADD COLUMN registration_no VARCHAR(60) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- -- patients and patient_revisits: columns the PHP already uses but schema.sql never had
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patients' AND COLUMN_NAME = 'investigation') = 0,
    'ALTER TABLE patients ADD COLUMN investigation TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patients' AND COLUMN_NAME = 'o2_saturation') = 0,
    'ALTER TABLE patients ADD COLUMN o2_saturation VARCHAR(100) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patients' AND COLUMN_NAME = 'blood_sugar') = 0,
    'ALTER TABLE patients ADD COLUMN blood_sugar VARCHAR(255) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patients' AND COLUMN_NAME = 'blood_pressure') = 0,
    'ALTER TABLE patients ADD COLUMN blood_pressure VARCHAR(255) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patients' AND COLUMN_NAME = 'dob') = 'NO',
    'ALTER TABLE patients MODIFY dob DATE NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patient_revisits' AND COLUMN_NAME = 'investigation') = 0,
    'ALTER TABLE patient_revisits ADD COLUMN investigation TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patient_revisits' AND COLUMN_NAME = 'o2_saturation') = 0,
    'ALTER TABLE patient_revisits ADD COLUMN o2_saturation VARCHAR(100) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patient_revisits' AND COLUMN_NAME = 'blood_sugar') = 0,
    'ALTER TABLE patient_revisits ADD COLUMN blood_sugar TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patient_revisits' AND COLUMN_NAME = 'blood_pressure') = 0,
    'ALTER TABLE patient_revisits ADD COLUMN blood_pressure TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- --------------------------------------------------------------- new tables
CREATE TABLE IF NOT EXISTS number_counters (
    hospital_id INT UNSIGNED NOT NULL,
    scope VARCHAR(60) NOT NULL,
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (hospital_id, scope)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS queue_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    doctor_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    token_date DATE NOT NULL,
    token_number INT UNSIGNED NOT NULL,
    source ENUM('online', 'walkin') NOT NULL,
    status ENUM('waiting', 'consulting', 'done', 'skipped', 'cancelled') NOT NULL DEFAULT 'waiting',
    estimated_at DATETIME NOT NULL,
    otp_verified TINYINT(1) NOT NULL DEFAULT 0,
    otp_skip_reason VARCHAR(200) NULL,
    created_by INT UNSIGNED NULL,
    called_at DATETIME NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_token (hospital_id, doctor_id, token_date, token_number),
    INDEX idx_token_patient (patient_id, token_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS otp_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NULL,
    mobile VARCHAR(20) NOT NULL,
    purpose VARCHAR(30) NOT NULL,
    code_hash CHAR(64) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    ip_address VARCHAR(45) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_otp_mobile (mobile, purpose, created_at),
    INDEX idx_otp_ip (ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NULL,
    mobile VARCHAR(20) NOT NULL,
    purpose VARCHAR(30) NOT NULL,
    message TEXT NOT NULL,
    provider VARCHAR(30) NOT NULL,
    provider_message_id VARCHAR(100) NULL,
    status ENUM('pending', 'sent', 'delivered', 'failed') NOT NULL DEFAULT 'pending',
    error VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sms_hospital (hospital_id, created_at),
    INDEX idx_sms_provider (provider_message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prescriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    doctor_id INT UNSIGNED NOT NULL,
    rx_date DATE NOT NULL,
    diagnosis TEXT NULL,
    advice TEXT NULL,
    next_visit_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_rx_patient (hospital_id, patient_id, rx_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prescription_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prescription_id INT UNSIGNED NOT NULL,
    medicine_name VARCHAR(120) NOT NULL,
    dosage VARCHAR(60) NULL,
    morning DECIMAL(5,2) NOT NULL DEFAULT 0,
    afternoon DECIMAL(5,2) NOT NULL DEFAULT 0,
    night DECIMAL(5,2) NOT NULL DEFAULT 0,
    food_timing VARCHAR(10) NOT NULL DEFAULT '',
    duration_days SMALLINT UNSIGNED NULL,
    instructions VARCHAR(255) NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    INDEX idx_rx_item (prescription_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medicine_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    medicine_name VARCHAR(120) NOT NULL,
    dosage VARCHAR(60) NOT NULL DEFAULT '',
    morning DECIMAL(5,2) NOT NULL DEFAULT 0,
    afternoon DECIMAL(5,2) NOT NULL DEFAULT 0,
    night DECIMAL(5,2) NOT NULL DEFAULT 0,
    food_timing VARCHAR(10) NOT NULL DEFAULT '',
    duration_days SMALLINT UNSIGNED NULL,
    instructions VARCHAR(255) NULL,
    UNIQUE KEY uq_medicine (hospital_id, medicine_name, dosage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS diagnosis_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    diagnosis VARCHAR(180) NOT NULL,
    advice TEXT NULL,
    UNIQUE KEY uq_diagnosis (hospital_id, diagnosis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bills (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    bill_number INT UNSIGNED NOT NULL,
    bill_date DATE NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    discount DECIMAL(10,2) NOT NULL DEFAULT 0,
    total DECIMAL(10,2) NOT NULL,
    payment_mode ENUM('Cash', 'UPI', 'Card') NOT NULL,
    notes VARCHAR(255) NULL,
    is_cancelled TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bill_number (hospital_id, bill_number),
    INDEX idx_bill_date (hospital_id, bill_date),
    INDEX idx_bill_patient (patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bill_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bill_id INT UNSIGNED NOT NULL,
    charge_type ENUM('consultation', 'lab', 'procedure', 'other') NOT NULL,
    description VARCHAR(180) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    INDEX idx_bill_item (bill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patient_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    category VARCHAR(30) NOT NULL,
    original_name VARCHAR(200) NOT NULL,
    stored_name VARCHAR(60) NOT NULL,
    mime_type VARCHAR(60) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NOT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_document_patient (hospital_id, patient_id, is_deleted)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

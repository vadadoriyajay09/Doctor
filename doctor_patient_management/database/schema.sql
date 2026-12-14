CREATE DATABASE IF NOT EXISTS doctor_patient_management
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE doctor_patient_management;

CREATE TABLE IF NOT EXISTS hospitals (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    code VARCHAR(60) NOT NULL UNIQUE,
    contact_name VARCHAR(120) NULL,
    contact_mobile VARCHAR(25) NULL,
    address TEXT NULL,
    subscription_plan VARCHAR(40) NOT NULL DEFAULT 'starter',
    subscription_status VARCHAR(20) NOT NULL DEFAULT 'active',
    subscription_expires_at DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NULL,
    mobile VARCHAR(25) NULL,
    email VARCHAR(150) NULL,
    username VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('doctor', 'staff', 'admin') NOT NULL DEFAULT 'doctor',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_hospital
        FOREIGN KEY (hospital_id) REFERENCES hospitals(id)
        ON DELETE CASCADE,
    UNIQUE KEY uq_hospital_username (hospital_id, username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS super_admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO super_admins (username, password_hash, is_active)
VALUES ('admin123', '$2y$10$VIFdXBZjqqOTZ.1xKGfbx.ZFKyE0EKoXWJmufn6fm5FP5oVCj.6nO', 1)
ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), is_active = VALUES(is_active);

CREATE TABLE IF NOT EXISTS patients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    mobile VARCHAR(25) NOT NULL,
    email VARCHAR(150) NULL,
    dob DATE NOT NULL,
    age INT UNSIGNED NULL,
    gender ENUM('Male', 'Female', 'Other') NOT NULL,
    weight DECIMAL(6,2) NULL,
    height DECIMAL(6,2) NULL,
    bmi DECIMAL(5,2) NULL,
    blood_group VARCHAR(5) NULL,
    allergies TEXT NULL,
    existing_conditions TEXT NULL,
    current_medications TEXT NULL,
    medical_history TEXT NULL,
    diagnosis TEXT NULL,
    treatment TEXT NULL,
    prescription TEXT NULL,
    visit_date DATE NOT NULL,
    revisit_date DATE NULL,
    notes TEXT NULL,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_patient_search (full_name, mobile, email),
    INDEX idx_gender (gender),
    INDEX idx_visit_date (visit_date),
    INDEX idx_revisit_date (revisit_date),
    INDEX idx_is_deleted (is_deleted),
    INDEX idx_hospital_id (hospital_id),
    CONSTRAINT fk_patients_hospital
        FOREIGN KEY (hospital_id) REFERENCES hospitals(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS patient_revisits (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hospital_id INT UNSIGNED NOT NULL,
    patient_id INT UNSIGNED NOT NULL,
    visit_date DATE NOT NULL,
    diagnosis TEXT NOT NULL,
    treatment TEXT NULL,
    prescription TEXT NULL,
    next_revisit_date DATE NULL,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_patient_revisits_patient
        FOREIGN KEY (patient_id) REFERENCES patients(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_patient_revisits_hospital
        FOREIGN KEY (hospital_id) REFERENCES hospitals(id)
        ON DELETE CASCADE,
    INDEX idx_hospital_id (hospital_id),
    INDEX idx_patient_id (patient_id),
    INDEX idx_visit_date (visit_date),
    INDEX idx_next_revisit_date (next_revisit_date)
) ENGINE=InnoDB;

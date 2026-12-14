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

INSERT INTO hospitals (name, code)
SELECT 'Default Hospital', 'DEFAULT'
WHERE NOT EXISTS (SELECT 1 FROM hospitals WHERE code = 'DEFAULT');

SET @default_hospital_id := (SELECT id FROM hospitals WHERE code = 'DEFAULT' LIMIT 1);

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS hospital_id INT UNSIGNED NULL AFTER id,
    ADD COLUMN IF NOT EXISTS full_name VARCHAR(150) NULL AFTER hospital_id,
    ADD COLUMN IF NOT EXISTS mobile VARCHAR(25) NULL AFTER full_name,
    ADD COLUMN IF NOT EXISTS email VARCHAR(150) NULL AFTER mobile,
    ADD COLUMN IF NOT EXISTS role ENUM('doctor', 'staff', 'admin') NOT NULL DEFAULT 'doctor' AFTER password;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role;

ALTER TABLE users
    DROP INDEX IF EXISTS username;

UPDATE users SET hospital_id = @default_hospital_id WHERE hospital_id IS NULL;
UPDATE users SET full_name = username WHERE full_name IS NULL OR full_name = '';

ALTER TABLE users
    MODIFY hospital_id INT UNSIGNED NOT NULL;

ALTER TABLE patients
    ADD COLUMN IF NOT EXISTS hospital_id INT UNSIGNED NULL AFTER id;

UPDATE patients SET hospital_id = @default_hospital_id WHERE hospital_id IS NULL;

ALTER TABLE patients
    MODIFY hospital_id INT UNSIGNED NOT NULL;

ALTER TABLE patient_revisits
    ADD COLUMN IF NOT EXISTS hospital_id INT UNSIGNED NULL AFTER id;

UPDATE patient_revisits pr
INNER JOIN patients p ON p.id = pr.patient_id
SET pr.hospital_id = p.hospital_id
WHERE pr.hospital_id IS NULL;

ALTER TABLE patient_revisits
    MODIFY hospital_id INT UNSIGNED NOT NULL;

CREATE INDEX IF NOT EXISTS idx_patients_hospital_id ON patients (hospital_id);
CREATE INDEX IF NOT EXISTS idx_revisits_hospital_id ON patient_revisits (hospital_id);
CREATE INDEX IF NOT EXISTS idx_users_hospital_id ON users (hospital_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_hospital_username ON users (hospital_id, username);

USE doctor_patient_management;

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

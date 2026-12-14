USE doctor_patient_management;

ALTER TABLE hospitals
    ADD COLUMN IF NOT EXISTS subscription_plan VARCHAR(40) NOT NULL DEFAULT 'starter' AFTER address,
    ADD COLUMN IF NOT EXISTS subscription_status VARCHAR(20) NOT NULL DEFAULT 'active' AFTER subscription_plan,
    ADD COLUMN IF NOT EXISTS subscription_expires_at DATE NULL AFTER subscription_status;

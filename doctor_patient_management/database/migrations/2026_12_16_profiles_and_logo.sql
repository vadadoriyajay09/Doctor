-- Migration: Add profile_image, patient email, and hospital logo/email
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) NULL AFTER mobile;

ALTER TABLE patients
    ADD COLUMN IF NOT EXISTS email VARCHAR(120) NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) NULL AFTER email;

ALTER TABLE hospitals
    ADD COLUMN IF NOT EXISTS logo_path VARCHAR(255) NULL AFTER contact_mobile,
    ADD COLUMN IF NOT EXISTS email VARCHAR(120) NULL AFTER logo_path;

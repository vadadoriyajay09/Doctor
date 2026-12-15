-- Migration: Add unique login_token to hospitals for secure hospital-branded login URLs
ALTER TABLE hospitals
    ADD COLUMN IF NOT EXISTS login_token VARCHAR(64) NULL AFTER code;

UPDATE hospitals
SET login_token = REPLACE(UUID(), '-', '')
WHERE login_token IS NULL OR login_token = '';

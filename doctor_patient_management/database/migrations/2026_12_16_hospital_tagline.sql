-- Migration: Add tagline to hospitals with default value
ALTER TABLE hospitals
    ADD COLUMN IF NOT EXISTS tagline VARCHAR(255) NULL AFTER name;

UPDATE hospitals
SET tagline = 'The modern workspace for seamless patient care.'
WHERE tagline IS NULL OR tagline = '';

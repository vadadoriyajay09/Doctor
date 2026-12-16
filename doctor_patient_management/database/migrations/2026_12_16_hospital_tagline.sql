-- Migration: clinic tagline shown on the login page. Safe to run more than once.

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hospitals' AND COLUMN_NAME = 'tagline') = 0,
    'ALTER TABLE hospitals ADD COLUMN tagline VARCHAR(255) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

UPDATE hospitals
SET tagline = 'The modern workspace for seamless patient care.'
WHERE tagline IS NULL OR tagline = '';

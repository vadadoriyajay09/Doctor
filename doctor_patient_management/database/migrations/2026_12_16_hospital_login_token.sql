-- Migration: a login link with its own token for each hospital. Safe to run more than once.

SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hospitals' AND COLUMN_NAME = 'login_token') = 0,
    'ALTER TABLE hospitals ADD COLUMN login_token VARCHAR(64) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

UPDATE hospitals
SET login_token = MD5(CONCAT(UUID(), RAND(), id))
WHERE login_token IS NULL OR login_token = '';

SET @s = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hospitals' AND INDEX_NAME = 'uq_login_token') = 0,
    'ALTER TABLE hospitals ADD UNIQUE KEY uq_login_token (login_token)', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

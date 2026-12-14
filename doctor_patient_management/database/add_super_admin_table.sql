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

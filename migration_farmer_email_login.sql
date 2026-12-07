SET @farmer_portal_email_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_accounts'
      AND COLUMN_NAME = 'email'
);
SET @farmer_portal_sql = IF(
    @farmer_portal_email_exists = 0,
    'ALTER TABLE farmer_portal_accounts ADD COLUMN email VARCHAR(190) NULL AFTER mobile',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

SET @farmer_portal_password_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_accounts'
      AND COLUMN_NAME = 'password_hash'
);
SET @farmer_portal_sql = IF(
    @farmer_portal_password_exists = 0,
    'ALTER TABLE farmer_portal_accounts ADD COLUMN password_hash VARCHAR(255) NULL AFTER email',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

ALTER TABLE farmer_portal_accounts MODIFY COLUMN mobile VARCHAR(20) NULL;

SET @farmer_portal_email_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_accounts'
      AND COLUMN_NAME = 'email'
      AND NON_UNIQUE = 0
);
SET @farmer_portal_sql = IF(
    @farmer_portal_email_index_exists = 0,
    'ALTER TABLE farmer_portal_accounts ADD UNIQUE KEY uq_farmer_portal_account_email (email)',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

CREATE TABLE IF NOT EXISTS farmer_portal_email_otp_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_portal_email_otp_email (email, created_at),
    INDEX idx_farmer_portal_email_otp_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_portal_login_email (email, created_at),
    INDEX idx_farmer_portal_login_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

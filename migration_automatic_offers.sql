-- Adds automatic offer support to existing Offers & Coupons installations.
-- Run once in phpMyAdmin after migration_offers.sql.
SET @auto_apply_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'offers'
      AND COLUMN_NAME = 'auto_apply'
);
SET @auto_apply_sql = IF(
    @auto_apply_exists = 0,
    'ALTER TABLE offers ADD COLUMN auto_apply TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active',
    'SELECT 1'
);
PREPARE auto_apply_stmt FROM @auto_apply_sql;
EXECUTE auto_apply_stmt;
DEALLOCATE PREPARE auto_apply_stmt;

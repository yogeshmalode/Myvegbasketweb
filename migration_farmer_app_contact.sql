SET @farmer_app_contact_mobile_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_app_listings'
      AND COLUMN_NAME = 'contact_mobile'
);
SET @farmer_app_sql = IF(
    @farmer_app_contact_mobile_exists = 0,
    'ALTER TABLE farmer_app_listings ADD COLUMN contact_mobile VARCHAR(20) NULL AFTER district',
    'SELECT 1'
);
PREPARE farmer_app_stmt FROM @farmer_app_sql;
EXECUTE farmer_app_stmt;
DEALLOCATE PREPARE farmer_app_stmt;

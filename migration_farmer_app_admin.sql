SET @farmer_app_owner_type_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_app_listings'
      AND COLUMN_NAME = 'owner_type'
);
SET @farmer_app_sql = IF(
    @farmer_app_owner_type_exists = 0,
    'ALTER TABLE farmer_app_listings ADD COLUMN owner_type ENUM(''farmer'',''admin'') NOT NULL DEFAULT ''farmer'' AFTER farmer_id',
    'SELECT 1'
);
PREPARE farmer_app_stmt FROM @farmer_app_sql;
EXECUTE farmer_app_stmt;
DEALLOCATE PREPARE farmer_app_stmt;

SET @farmer_app_admin_id_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_app_listings'
      AND COLUMN_NAME = 'admin_id'
);
SET @farmer_app_sql = IF(
    @farmer_app_admin_id_exists = 0,
    'ALTER TABLE farmer_app_listings ADD COLUMN admin_id INT NULL AFTER owner_type',
    'SELECT 1'
);
PREPARE farmer_app_stmt FROM @farmer_app_sql;
EXECUTE farmer_app_stmt;
DEALLOCATE PREPARE farmer_app_stmt;

ALTER TABLE farmer_app_listings MODIFY COLUMN farmer_id INT NULL;

SET @farmer_app_listing_fk_exists = (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_app_listings'
      AND CONSTRAINT_NAME = 'fk_farmer_app_listing_farmer'
);
SET @farmer_app_sql = IF(
    @farmer_app_listing_fk_exists = 1,
    'ALTER TABLE farmer_app_listings DROP FOREIGN KEY fk_farmer_app_listing_farmer',
    'SELECT 1'
);
PREPARE farmer_app_stmt FROM @farmer_app_sql;
EXECUTE farmer_app_stmt;
DEALLOCATE PREPARE farmer_app_stmt;

ALTER TABLE farmer_app_listings
    ADD CONSTRAINT fk_farmer_app_listing_farmer
    FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE SET NULL;

SET @farmer_app_labor_mode_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_app_listing_labor'
      AND COLUMN_NAME = 'availability_type'
);
SET @farmer_app_sql = IF(
    @farmer_app_labor_mode_exists = 0,
    'ALTER TABLE farmer_app_listing_labor ADD COLUMN availability_type ENUM(''need'',''available'') NOT NULL DEFAULT ''need'' AFTER listing_id',
    'SELECT 1'
);
PREPARE farmer_app_stmt FROM @farmer_app_sql;
EXECUTE farmer_app_stmt;
DEALLOCATE PREPARE farmer_app_stmt;

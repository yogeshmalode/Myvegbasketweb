SET @farmer_portal_vegetable_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_products'
      AND COLUMN_NAME = 'vegetable_id'
);
SET @farmer_portal_sql = IF(
    @farmer_portal_vegetable_column_exists = 0,
    'ALTER TABLE farmer_portal_products ADD COLUMN vegetable_id INT NULL AFTER id',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

SET @farmer_portal_vegetable_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_products'
      AND COLUMN_NAME = 'vegetable_id'
      AND NON_UNIQUE = 0
);
SET @farmer_portal_sql = IF(
    @farmer_portal_vegetable_index_exists = 0,
    'ALTER TABLE farmer_portal_products ADD UNIQUE KEY uq_farmer_portal_product_vegetable (vegetable_id)',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

SET @farmer_portal_vegetable_fk_exists = (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_products'
      AND CONSTRAINT_NAME = 'fk_farmer_portal_product_vegetable'
);
SET @farmer_portal_sql = IF(
    @farmer_portal_vegetable_fk_exists = 0,
    'ALTER TABLE farmer_portal_products ADD CONSTRAINT fk_farmer_portal_product_vegetable FOREIGN KEY (vegetable_id) REFERENCES vegetables(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

CREATE TABLE IF NOT EXISTS farmer_portal_requirements (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    request_date DATE NOT NULL,
    required_qty DECIMAL(10,3) NOT NULL,
    rate DECIMAL(10,2) NULL,
    cutoff_at DATETIME NOT NULL,
    pickup_at DATETIME NOT NULL,
    pickup_location VARCHAR(190) NOT NULL,
    status ENUM('open','fulfilled','closed') NOT NULL DEFAULT 'open',
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_portal_requirement_date_status (request_date, status),
    INDEX idx_farmer_portal_requirement_product (product_id, request_date),
    CONSTRAINT fk_farmer_portal_requirement_product
        FOREIGN KEY (product_id) REFERENCES farmer_portal_products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_offers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    requirement_id INT NOT NULL,
    farmer_id INT NOT NULL,
    offered_qty DECIMAL(10,3) NOT NULL,
    photo_path VARCHAR(255) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    approved_qty DECIMAL(10,3) NULL,
    admin_note VARCHAR(500) NULL,
    request_item_id INT NULL UNIQUE,
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,
    decided_by INT NULL,
    UNIQUE KEY uq_farmer_portal_offer_farmer (requirement_id, farmer_id),
    INDEX idx_farmer_portal_offer_status (status, submitted_at),
    CONSTRAINT fk_farmer_portal_offer_requirement
        FOREIGN KEY (requirement_id) REFERENCES farmer_portal_requirements(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_portal_offer_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id),
    CONSTRAINT fk_farmer_portal_offer_request_item
        FOREIGN KEY (request_item_id) REFERENCES farmer_portal_request_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE farmer_portal_requirements MODIFY COLUMN rate DECIMAL(10,2) NULL;

SET @farmer_portal_price_status_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_offers'
      AND COLUMN_NAME = 'price_status'
);
SET @farmer_portal_sql = IF(
    @farmer_portal_price_status_exists = 0,
    'ALTER TABLE farmer_portal_offers ADD COLUMN price_status ENUM(''awaiting_admin'',''awaiting_farmer'',''agreed'') NOT NULL DEFAULT ''awaiting_admin'' AFTER status',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

SET @farmer_portal_final_rate_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'farmer_portal_offers'
      AND COLUMN_NAME = 'final_rate'
);
SET @farmer_portal_sql = IF(
    @farmer_portal_final_rate_exists = 0,
    'ALTER TABLE farmer_portal_offers ADD COLUMN final_rate DECIMAL(10,2) NULL AFTER price_status',
    'SELECT 1'
);
PREPARE farmer_portal_stmt FROM @farmer_portal_sql;
EXECUTE farmer_portal_stmt;
DEALLOCATE PREPARE farmer_portal_stmt;

CREATE TABLE IF NOT EXISTS farmer_portal_price_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    offer_id BIGINT UNSIGNED NOT NULL,
    sender_role ENUM('farmer','admin') NOT NULL,
    sender_id INT NOT NULL,
    message_type ENUM('proposal','accepted') NOT NULL DEFAULT 'proposal',
    price DECIMAL(10,2) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_portal_price_message_offer (offer_id, id),
    CONSTRAINT fk_farmer_portal_price_message_offer
        FOREIGN KEY (offer_id) REFERENCES farmer_portal_offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

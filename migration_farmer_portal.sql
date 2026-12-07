CREATE TABLE IF NOT EXISTS farmer_portal_accounts (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL UNIQUE,
    mobile VARCHAR(20) NULL UNIQUE,
    email VARCHAR(190) NULL UNIQUE,
    password_hash VARCHAR(255) NULL,
    upi_id VARCHAR(190) NULL,
    bank_name VARCHAR(120) NULL,
    bank_account VARCHAR(64) NULL,
    bank_ifsc VARCHAR(11) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_farmer_portal_account_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_products (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name_mr VARCHAR(160) NOT NULL,
    name_en VARCHAR(160) NOT NULL,
    unit VARCHAR(24) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_farmer_products (
    farmer_id INT NOT NULL,
    product_id INT NOT NULL,
    PRIMARY KEY (farmer_id, product_id),
    CONSTRAINT fk_farmer_portal_fp_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id),
    CONSTRAINT fk_farmer_portal_fp_product
        FOREIGN KEY (product_id) REFERENCES farmer_portal_products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_requests (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_date DATE NOT NULL,
    cutoff_at DATETIME NOT NULL,
    pickup_at DATETIME NOT NULL,
    pickup_location VARCHAR(190) NOT NULL,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_portal_requests_date (request_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_request_items (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_id INT NOT NULL,
    farmer_id INT NOT NULL,
    product_id INT NOT NULL,
    requested_qty DECIMAL(10,3) NOT NULL,
    rate DECIMAL(10,2) NOT NULL,
    response_status ENUM('pending','confirmed','reduced','declined') NOT NULL DEFAULT 'pending',
    confirmed_qty DECIMAL(10,3) NULL,
    decline_reason VARCHAR(500) NULL,
    responded_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_farmer_portal_request_item (request_id, farmer_id, product_id),
    INDEX idx_farmer_portal_items_farmer (farmer_id, request_id),
    CONSTRAINT fk_farmer_portal_item_request
        FOREIGN KEY (request_id) REFERENCES farmer_portal_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_portal_item_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id),
    CONSTRAINT fk_farmer_portal_item_product
        FOREIGN KEY (product_id) REFERENCES farmer_portal_products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_deliveries (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_item_id INT NOT NULL UNIQUE,
    received_qty DECIMAL(10,3) NOT NULL,
    quality ENUM('accepted','partially_rejected','rejected') NOT NULL,
    reason VARCHAR(500) NULL,
    photo_path VARCHAR(255) NULL,
    recorded_by INT NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_farmer_portal_delivery_item
        FOREIGN KEY (request_item_id) REFERENCES farmer_portal_request_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_payments (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_item_id INT NOT NULL UNIQUE,
    status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
    amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    paid_at DATETIME NULL,
    reference VARCHAR(120) NULL,
    updated_by INT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_farmer_portal_payment_item
        FOREIGN KEY (request_item_id) REFERENCES farmer_portal_request_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_portal_otp_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mobile VARCHAR(20) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_portal_otp_mobile (mobile, created_at),
    INDEX idx_farmer_portal_otp_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

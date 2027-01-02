CREATE TABLE IF NOT EXISTS mandi_rates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    market_name VARCHAR(120) NOT NULL,
    crop_name VARCHAR(150) NOT NULL,
    min_price DECIMAL(12,2) NOT NULL,
    max_price DECIMAL(12,2) NOT NULL,
    modal_price DECIMAL(12,2) NOT NULL,
    unit VARCHAR(30) NOT NULL DEFAULT 'क्विंटल',
    rate_date DATE NOT NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mandi_rates_market_crop_date_unit (market_name, crop_name, rate_date, unit),
    INDEX idx_mandi_rates_date_market (rate_date, market_name),
    INDEX idx_mandi_rates_crop (crop_name),
    CONSTRAINT chk_mandi_rates_prices CHECK (
        min_price >= 0 AND max_price >= min_price
        AND modal_price >= min_price AND modal_price <= max_price
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

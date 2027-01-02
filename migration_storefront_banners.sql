-- Admin-managed storefront offer carousel.
CREATE TABLE IF NOT EXISTS storefront_banners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    eyebrow VARCHAR(80) NOT NULL DEFAULT '',
    title VARCHAR(180) NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    button_text VARCHAR(60) NOT NULL DEFAULT 'Shop now',
    button_url VARCHAR(500) NOT NULL DEFAULT '/offers.php',
    image_path VARCHAR(255) NOT NULL,
    image_alt VARCHAR(180) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_storefront_banners_active_order (is_active, sort_order, id)
) ENGINE=InnoDB;

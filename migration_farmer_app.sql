CREATE TABLE IF NOT EXISTS farmer_app_crop_batches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL,
    crop_name VARCHAR(120) NOT NULL,
    plot_name VARCHAR(120) NOT NULL,
    area DECIMAL(10,3) NOT NULL,
    area_unit ENUM('acre','hectare','guntha') NOT NULL DEFAULT 'acre',
    sowing_date DATE NULL,
    expected_harvest_date DATE NULL,
    actual_harvest_date DATE NULL,
    status ENUM('planned','active','harvested','closed') NOT NULL DEFAULT 'active',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_crop_owner (farmer_id, status, created_at),
    CONSTRAINT fk_farmer_app_crop_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_activities (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL,
    crop_batch_id BIGINT UNSIGNED NOT NULL,
    activity_type ENUM('spray','fertilizer','seed','labor','machinery','irrigation','other') NOT NULL,
    activity_date DATE NOT NULL,
    input_name VARCHAR(160) NULL,
    quantity DECIMAL(12,3) NULL,
    quantity_unit VARCHAR(30) NULL,
    cost DECIMAL(12,2) NOT NULL DEFAULT 0,
    next_reminder_date DATE NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_activity_batch (farmer_id, crop_batch_id, activity_date),
    INDEX idx_farmer_app_activity_reminder (farmer_id, next_reminder_date),
    CONSTRAINT fk_farmer_app_activity_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_activity_crop
        FOREIGN KEY (crop_batch_id) REFERENCES farmer_app_crop_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_crop_sales (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL,
    crop_batch_id BIGINT UNSIGNED NOT NULL,
    harvest_date DATE NOT NULL,
    quantity_harvested DECIMAL(12,3) NOT NULL DEFAULT 0,
    quantity_sold DECIMAL(12,3) NOT NULL DEFAULT 0,
    quantity_unit VARCHAR(30) NOT NULL DEFAULT 'kg',
    buyer_name VARCHAR(160) NULL,
    market_name VARCHAR(160) NULL,
    rate_per_unit DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    amount_received DECIMAL(12,2) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_sales_batch (farmer_id, crop_batch_id, harvest_date),
    CONSTRAINT fk_farmer_app_sale_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_sale_crop
        FOREIGN KEY (crop_batch_id) REFERENCES farmer_app_crop_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_listings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NULL,
    owner_type ENUM('farmer','admin') NOT NULL DEFAULT 'farmer',
    admin_id INT NULL,
    listing_type ENUM('produce','admin_requirement','labor','machinery') NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    village VARCHAR(120) NULL,
    district VARCHAR(120) NULL,
    contact_mobile VARCHAR(20) NULL,
    status ENUM('published','paused','fulfilled','closed') NOT NULL DEFAULT 'published',
    expires_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_listing_feed (listing_type, status, created_at),
    INDEX idx_farmer_app_listing_location (district, village, status),
    CONSTRAINT fk_farmer_app_listing_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_listing_produce (
    listing_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    crop_name VARCHAR(120) NOT NULL,
    quantity DECIMAL(12,3) NOT NULL,
    quantity_unit VARCHAR(30) NOT NULL,
    rate_per_unit DECIMAL(12,2) NOT NULL,
    harvest_date DATE NULL,
    CONSTRAINT fk_farmer_app_produce_listing
        FOREIGN KEY (listing_id) REFERENCES farmer_app_listings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_listing_requirements (
    listing_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    crop_name VARCHAR(120) NOT NULL,
    required_quantity DECIMAL(12,3) NOT NULL,
    quantity_unit VARCHAR(30) NOT NULL,
    offered_rate_per_unit DECIMAL(12,2) NULL,
    delivery_by DATETIME NULL,
    CONSTRAINT fk_farmer_app_requirement_listing
        FOREIGN KEY (listing_id) REFERENCES farmer_app_listings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_listing_labor (
    listing_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    availability_type ENUM('need','available') NOT NULL DEFAULT 'need',
    work_type VARCHAR(120) NOT NULL,
    men_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    women_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    wage_per_worker DECIMAL(12,2) NOT NULL DEFAULT 0,
    work_date DATE NOT NULL,
    duration_days DECIMAL(6,2) NOT NULL DEFAULT 1,
    CONSTRAINT fk_farmer_app_labor_listing
        FOREIGN KEY (listing_id) REFERENCES farmer_app_listings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_listing_machinery (
    listing_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    machine_type VARCHAR(120) NOT NULL,
    rate DECIMAL(12,2) NOT NULL,
    rate_unit ENUM('hour','acre','day','job') NOT NULL,
    available_from DATETIME NULL,
    available_until DATETIME NULL,
    CONSTRAINT fk_farmer_app_machinery_listing
        FOREIGN KEY (listing_id) REFERENCES farmer_app_listings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_listing_bookings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NOT NULL,
    farmer_id INT NOT NULL,
    quantity DECIMAL(12,3) NULL,
    requested_at DATETIME NULL,
    message VARCHAR(500) NULL,
    status ENUM('pending','accepted','rejected','cancelled','completed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_booking_listing (listing_id, status),
    INDEX idx_farmer_app_booking_farmer (farmer_id, created_at),
    CONSTRAINT fk_farmer_app_booking_listing
        FOREIGN KEY (listing_id) REFERENCES farmer_app_listings(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_booking_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_listing_media (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_listing_media (listing_id),
    CONSTRAINT fk_farmer_app_listing_media
        FOREIGN KEY (listing_id) REFERENCES farmer_app_listings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_posts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL,
    category ENUM('crop_disease','spray_schedule','market_rates','success_story','general') NOT NULL DEFAULT 'general',
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_posts_feed (category, created_at),
    CONSTRAINT fk_farmer_app_post_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_post_media (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NOT NULL,
    media_type ENUM('image','video') NOT NULL DEFAULT 'image',
    file_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_post_media (post_id),
    CONSTRAINT fk_farmer_app_post_media
        FOREIGN KEY (post_id) REFERENCES farmer_app_posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_post_reactions (
    post_id BIGINT UNSIGNED NOT NULL,
    farmer_id INT NOT NULL,
    reaction ENUM('like','helpful') NOT NULL DEFAULT 'like',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (post_id, farmer_id, reaction),
    CONSTRAINT fk_farmer_app_reaction_post
        FOREIGN KEY (post_id) REFERENCES farmer_app_posts(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_reaction_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_post_comments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NOT NULL,
    farmer_id INT NOT NULL,
    parent_comment_id BIGINT UNSIGNED NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_comments_post (post_id, created_at),
    CONSTRAINT fk_farmer_app_comment_post
        FOREIGN KEY (post_id) REFERENCES farmer_app_posts(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_comment_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_comment_parent
        FOREIGN KEY (parent_comment_id) REFERENCES farmer_app_post_comments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_comment_media (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    comment_id BIGINT UNSIGNED NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_farmer_app_comment_media
        FOREIGN KEY (comment_id) REFERENCES farmer_app_post_comments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_conversations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NULL,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_conversation_listing (listing_id),
    CONSTRAINT fk_farmer_app_conversation_listing
        FOREIGN KEY (listing_id) REFERENCES farmer_app_listings(id) ON DELETE SET NULL,
    CONSTRAINT fk_farmer_app_conversation_creator
        FOREIGN KEY (created_by) REFERENCES farmers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_conversation_members (
    conversation_id BIGINT UNSIGNED NOT NULL,
    farmer_id INT NOT NULL,
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (conversation_id, farmer_id),
    CONSTRAINT fk_farmer_app_member_conversation
        FOREIGN KEY (conversation_id) REFERENCES farmer_app_conversations(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_member_farmer
        FOREIGN KEY (farmer_id) REFERENCES farmers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT UNSIGNED NOT NULL,
    sender_farmer_id INT NOT NULL,
    message_type ENUM('text','image','voice','system') NOT NULL DEFAULT 'text',
    body TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_farmer_app_messages_conversation (conversation_id, id),
    CONSTRAINT fk_farmer_app_message_conversation
        FOREIGN KEY (conversation_id) REFERENCES farmer_app_conversations(id) ON DELETE CASCADE,
    CONSTRAINT fk_farmer_app_message_sender
        FOREIGN KEY (sender_farmer_id) REFERENCES farmers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farmer_app_message_media (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    message_id BIGINT UNSIGNED NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    duration_seconds SMALLINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_farmer_app_message_media
        FOREIGN KEY (message_id) REFERENCES farmer_app_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

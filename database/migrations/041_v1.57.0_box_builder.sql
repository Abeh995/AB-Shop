-- Migration 041: Custom Sock Box Builder & Free-Shipping Progress (v1.57.0)
-- Safe to re-run (idempotent).

CREATE TABLE IF NOT EXISTS box_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(120) NOT NULL UNIQUE,
    title VARCHAR(180) NOT NULL,
    subtitle VARCHAR(255) DEFAULT NULL,
    description TEXT DEFAULT NULL,
    image VARCHAR(255) DEFAULT NULL,
    slot_count TINYINT UNSIGNED NOT NULL DEFAULT 4,
    pricing_mode ENUM('sum', 'fixed', 'percent_discount', 'fixed_discount') NOT NULL DEFAULT 'sum',
    pricing_value DECIMAL(12,0) NOT NULL DEFAULT 0,
    gift_wrap_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    allow_gift_note TINYINT(1) NOT NULL DEFAULT 1,
    allow_repeats TINYINT(1) NOT NULL DEFAULT 1,
    badge_text VARCHAR(60) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_box_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS box_template_slots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id INT UNSIGNED NOT NULL,
    slot_index TINYINT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    rule_type ENUM('any', 'category', 'tag', 'product') NOT NULL DEFAULT 'any',
    rule_value VARCHAR(191) DEFAULT NULL,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    default_product_id INT UNSIGNED DEFAULT NULL,
    default_variant_id INT UNSIGNED DEFAULT NULL,
    FOREIGN KEY (template_id) REFERENCES box_templates(id) ON DELETE CASCADE,
    FOREIGN KEY (default_product_id) REFERENCES products(id) ON DELETE SET NULL,
    UNIQUE KEY uniq_template_slot (template_id, slot_index)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cart_boxes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    box_uuid VARCHAR(64) NOT NULL,
    template_id INT UNSIGNED NOT NULL,
    selections_json MEDIUMTEXT NOT NULL,
    gift_wrap TINYINT(1) NOT NULL DEFAULT 0,
    gift_note VARCHAR(500) DEFAULT NULL,
    quantity INT NOT NULL DEFAULT 1,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_customer_box_uuid (customer_id, box_uuid),
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (template_id) REFERENCES box_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_boxes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    template_id INT UNSIGNED DEFAULT NULL,
    box_title VARCHAR(180) NOT NULL,
    box_slug VARCHAR(120) DEFAULT NULL,
    slot_count TINYINT UNSIGNED NOT NULL DEFAULT 4,
    pricing_mode VARCHAR(30) NOT NULL DEFAULT 'sum',
    items_subtotal DECIMAL(12,0) NOT NULL DEFAULT 0,
    discount_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    gift_wrap TINYINT(1) NOT NULL DEFAULT 0,
    gift_wrap_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    gift_note VARCHAR(500) DEFAULT NULL,
    unit_box_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    quantity INT NOT NULL DEFAULT 1,
    line_total DECIMAL(12,0) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (template_id) REFERENCES box_templates(id) ON DELETE SET NULL,
    INDEX idx_order_boxes_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Guarded ALTER TABLE for order_items.order_box_id
SET @col_box_id := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'order_items'
      AND COLUMN_NAME = 'order_box_id'
);
SET @ddl_box_id := IF(
    @col_box_id = 0,
    'ALTER TABLE order_items ADD COLUMN order_box_id INT UNSIGNED DEFAULT NULL AFTER order_id',
    'SELECT 1'
);
PREPARE stmt_box_id FROM @ddl_box_id;
EXECUTE stmt_box_id;
DEALLOCATE PREPARE stmt_box_id;

-- Guarded ALTER TABLE for order_items.box_slot_index
SET @col_slot_idx := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'order_items'
      AND COLUMN_NAME = 'box_slot_index'
);
SET @ddl_slot_idx := IF(
    @col_slot_idx = 0,
    'ALTER TABLE order_items ADD COLUMN box_slot_index TINYINT UNSIGNED DEFAULT NULL AFTER order_box_id',
    'SELECT 1'
);
PREPARE stmt_slot_idx FROM @ddl_slot_idx;
EXECUTE stmt_slot_idx;
DEALLOCATE PREPARE stmt_slot_idx;

-- Guarded index for order_items.order_box_id
SET @idx_box_id := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'order_items'
      AND INDEX_NAME = 'idx_order_box'
);
SET @ddl_idx_box := IF(
    @idx_box_id = 0,
    'ALTER TABLE order_items ADD INDEX idx_order_box (order_box_id)',
    'SELECT 1'
);
PREPARE stmt_idx_box FROM @ddl_idx_box;
EXECUTE stmt_idx_box;
DEALLOCATE PREPARE stmt_idx_box;

-- Default settings for free shipping bar & threshold
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('box_free_shipping_min_items', '4'),
('box_free_shipping_bar_enabled', '1');

-- Seed default 4-slot free-choice box template
INSERT IGNORE INTO box_templates (slug, title, subtitle, description, slot_count, pricing_mode, pricing_value, gift_wrap_price, allow_gift_note, allow_repeats, badge_text, is_active, sort_order)
VALUES (
    'custom-4',
    'باکس دلخواه ۴تایی',
    '۴ جفت جوراب به انتخاب خودتان با ارسال رایگان',
    'چهار جفت جوراب دلخواه خود را از بین مدل‌های فروشگاه انتخاب کنید و با بسته‌بندی اختصاصی و ارسال رایگان تحویل بگیرید.',
    4,
    'sum',
    0,
    0,
    1,
    1,
    'ارسال رایگان',
    1,
    1
);

SET @tpl_id := (SELECT id FROM box_templates WHERE slug = 'custom-4' LIMIT 1);

INSERT IGNORE INTO box_template_slots (template_id, slot_index, label, rule_type, rule_value, is_locked)
SELECT @tpl_id, 1, 'جفت اول', 'any', NULL, 0 FROM DUAL WHERE @tpl_id IS NOT NULL
UNION ALL
SELECT @tpl_id, 2, 'جفت دوم', 'any', NULL, 0 FROM DUAL WHERE @tpl_id IS NOT NULL
UNION ALL
SELECT @tpl_id, 3, 'جفت سوم', 'any', NULL, 0 FROM DUAL WHERE @tpl_id IS NOT NULL
UNION ALL
SELECT @tpl_id, 4, 'جفت چهارم', 'any', NULL, 0 FROM DUAL WHERE @tpl_id IS NOT NULL;

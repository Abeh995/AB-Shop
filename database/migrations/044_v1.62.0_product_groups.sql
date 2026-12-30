-- Migration 044: Product Groups & Storefront Newest/Related Controls (v1.62.0)
-- Safe to re-run (idempotent).

-- 1. Create product_groups table
CREATE TABLE IF NOT EXISTS product_groups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Add group_id column to products
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'products'
      AND COLUMN_NAME = 'group_id'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE products ADD COLUMN group_id INT UNSIGNED DEFAULT NULL AFTER category_id',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Add is_group_lead column to products
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'products'
      AND COLUMN_NAME = 'is_group_lead'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE products ADD COLUMN is_group_lead TINYINT(1) NOT NULL DEFAULT 0 AFTER group_id',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 4. Add composite index on (group_id, is_group_lead)
SET @idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'products'
      AND INDEX_NAME = 'idx_product_group'
);
SET @ddl := IF(
    @idx_exists = 0,
    'ALTER TABLE products ADD INDEX idx_product_group (group_id, is_group_lead)',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. Add foreign key fk_products_group
SET @fk_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'products'
      AND CONSTRAINT_NAME = 'fk_products_group'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @ddl := IF(
    @fk_exists = 0,
    'ALTER TABLE products ADD CONSTRAINT fk_products_group FOREIGN KEY (group_id) REFERENCES product_groups(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 6. Default storefront settings for newest pool & PDP group behavior
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('home_newest_pool_size', '15'),
    ('home_newest_order_mode', 'random_pool'),
    ('home_newest_stock_mode', 'prioritize'),
    ('pdp_group_siblings_enabled', '1'),
    ('pdp_related_exclude_group', '1');

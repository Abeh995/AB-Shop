-- Migration 042: Media Library Folders & 30-Day Trash Bin (v1.58.0)
-- Safe to re-run (idempotent).

-- 1. brand_slug column
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND COLUMN_NAME = 'brand_slug'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE media_assets ADD COLUMN brand_slug VARCHAR(80) DEFAULT NULL AFTER folder',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. product_id column
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND COLUMN_NAME = 'product_id'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE media_assets ADD COLUMN product_id INT UNSIGNED DEFAULT NULL AFTER brand_slug',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. product_slug column
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND COLUMN_NAME = 'product_slug'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE media_assets ADD COLUMN product_slug VARCHAR(140) DEFAULT NULL AFTER product_id',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 4. deleted_at column
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND COLUMN_NAME = 'deleted_at'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE media_assets ADD COLUMN deleted_at DATETIME DEFAULT NULL AFTER created_by',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 5. trash_path column
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND COLUMN_NAME = 'trash_path'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE media_assets ADD COLUMN trash_path VARCHAR(255) DEFAULT NULL AFTER deleted_at',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 6. original_relative_path column
SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND COLUMN_NAME = 'original_relative_path'
);
SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE media_assets ADD COLUMN original_relative_path VARCHAR(255) DEFAULT NULL AFTER trash_path',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 7. idx_media_brand index
SET @idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND INDEX_NAME = 'idx_media_brand'
);
SET @ddl := IF(
    @idx_exists = 0,
    'ALTER TABLE media_assets ADD INDEX idx_media_brand (brand_slug)',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 8. idx_media_product index
SET @idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND INDEX_NAME = 'idx_media_product'
);
SET @ddl := IF(
    @idx_exists = 0,
    'ALTER TABLE media_assets ADD INDEX idx_media_product (product_id)',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 9. idx_media_deleted index
SET @idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'media_assets'
      AND INDEX_NAME = 'idx_media_deleted'
);
SET @ddl := IF(
    @idx_exists = 0,
    'ALTER TABLE media_assets ADD INDEX idx_media_deleted (deleted_at)',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

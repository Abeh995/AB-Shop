-- Add stock_restored_at column to orders for idempotent stock/coupon restoration on cancellation or deletion.
-- Also clean up any orphaned cart_items rows referencing deleted product_variants.
-- Note: cart_items.variant_id uses 0 (not NULL) for "no variant" to satisfy UNIQUE KEY uniq_customer_product_variant,
-- so a standard FOREIGN KEY to product_variants(id) cannot be added without breaking no-variant rows.
-- Idempotent / safe to re-run in phpMyAdmin.

SET @col_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'stock_restored_at'
);

SET @ddl := IF(
    @col_exists = 0,
    'ALTER TABLE orders ADD COLUMN stock_restored_at DATETIME NULL DEFAULT NULL AFTER tracking_code',
    'SELECT 1'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Clean up orphan cart_items pointing to variants that no longer exist.
DELETE ci
FROM cart_items ci
LEFT JOIN product_variants pv ON pv.id = ci.variant_id
WHERE ci.variant_id > 0
  AND pv.id IS NULL;

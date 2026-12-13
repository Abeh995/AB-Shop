-- Add lookup indexes on orders.payment_authority (used on every Zarinpal callback)
-- and orders.coupon_id, and clear stray card_to_card_submitted_at timestamps on non-C2C orders.
-- Idempotent / safe to re-run in phpMyAdmin.

SET @idx_pa_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'idx_payment_authority'
);

SET @ddl_pa := IF(
    @idx_pa_exists = 0,
    'ALTER TABLE orders ADD INDEX idx_payment_authority (payment_authority)',
    'SELECT 1'
);

PREPARE stmt FROM @ddl_pa;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @idx_coupon_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'idx_coupon_id'
);

SET @ddl_coupon := IF(
    @idx_coupon_exists = 0,
    'ALTER TABLE orders ADD INDEX idx_coupon_id (coupon_id)',
    'SELECT 1'
);

PREPARE stmt FROM @ddl_coupon;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE orders
SET card_to_card_submitted_at = NULL
WHERE payment_method != 'card_to_card'
  AND card_to_card_receipt IS NULL
  AND card_to_card_submitted_at IS NOT NULL;

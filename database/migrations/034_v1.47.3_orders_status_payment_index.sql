-- Add composite index on orders(status, payment_status) for dashboard and order filtering queries.
-- Idempotent / safe to re-run in phpMyAdmin.

SET @idx_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'idx_status_payment'
);

SET @ddl := IF(
    @idx_exists = 0,
    'ALTER TABLE orders ADD INDEX idx_status_payment (status, payment_status)',
    'SELECT 1'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

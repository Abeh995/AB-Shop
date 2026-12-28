-- Migration 043: Support discount_price & clear_discount in bulk pricing and price_history (v1.59.0)
-- Safe to re-run (idempotent MODIFY COLUMN statements).

ALTER TABLE bulk_price_operations
    MODIFY COLUMN field_changed ENUM('cost_price','sale_price','discount_price') NOT NULL,
    MODIFY COLUMN method ENUM('fixed_amount','percentage','direct_value','clear_discount') NOT NULL;

ALTER TABLE price_history
    MODIFY COLUMN field_changed ENUM('cost_price','sale_price','discount_price') NOT NULL,
    MODIFY COLUMN new_value DECIMAL(12,0) DEFAULT NULL,
    MODIFY COLUMN change_amount DECIMAL(12,0) DEFAULT NULL,
    MODIFY COLUMN method ENUM('fixed_amount','percentage','direct_value','clear_discount') NOT NULL;

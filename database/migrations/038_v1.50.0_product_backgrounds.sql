-- ============================================================
-- Migration 038 (v1.50.0): Dynamic Product Backgrounds & Rules
-- ============================================================
-- Adds studio background presets (solid, gradient, WebP image)
-- and rule-based targeting for transparent WebP product photos.

CREATE TABLE IF NOT EXISTS product_backgrounds (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    type ENUM('solid', 'gradient', 'image') NOT NULL DEFAULT 'solid',
    color_hex VARCHAR(32) NOT NULL DEFAULT '#f6f2eb',
    css_value VARCHAR(512) DEFAULT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_bg_active_default (is_active, is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_background_rules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    background_id INT UNSIGNED NOT NULL,
    scope_type ENUM('product', 'brand', 'category', 'cuff_height', 'pattern', 'gender', 'tag') NOT NULL,
    scope_value VARCHAR(191) NOT NULL,
    priority INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (background_id) REFERENCES product_backgrounds(id) ON DELETE CASCADE,
    INDEX idx_rule_active_scope (is_active, scope_type, scope_value),
    INDEX idx_rule_background (background_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO product_backgrounds (name, type, color_hex, css_value, is_default, is_active)
SELECT 'استودیویی گرم (پیش‌فرض)', 'gradient', '#f6f2eb', 'radial-gradient(circle at 50% 42%, #ffffff 0%, #f4efe6 62%, #e8dfd1 100%)', 1, 1
WHERE NOT EXISTS (SELECT 1 FROM product_backgrounds);

INSERT INTO product_backgrounds (name, type, color_hex, css_value, is_default, is_active)
SELECT 'نور سرد مینیمال', 'gradient', '#f1f5f9', 'radial-gradient(circle at 50% 40%, #ffffff 0%, #eef2f6 65%, #dde5ee 100%)', 0, 1
WHERE (SELECT COUNT(*) FROM product_backgrounds) = 1;

INSERT INTO product_backgrounds (name, type, color_hex, css_value, is_default, is_active)
SELECT 'کرم پاستلی ملایم', 'solid', '#f7f3eb', '#f7f3eb', 0, 1
WHERE (SELECT COUNT(*) FROM product_backgrounds) = 2;

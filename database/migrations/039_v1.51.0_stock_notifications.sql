-- ============================================================
-- Migration 039 (v1.51.0): Back-in-Stock Notifications (Waitlist)
-- ============================================================
-- Adds customer waitlist table for out-of-stock products & variants
-- and default notification/email template settings.

CREATE TABLE IF NOT EXISTS stock_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    variant_id INT UNSIGNED DEFAULT NULL,
    status ENUM('pending', 'notified', 'cancelled') NOT NULL DEFAULT 'pending',
    sms_status ENUM('none', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'none',
    email_status ENUM('none', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'none',
    notified_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
    INDEX idx_sn_product_variant_status (product_id, variant_id, status),
    INDEX idx_sn_customer_status (customer_id, status),
    INDEX idx_sn_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('stock_notify_enabled', '1'),
('stock_notify_sms_enabled', '1'),
('stock_notify_email_enabled', '1'),
('stock_notify_on_order_restore', '0'),
('stock_notify_batch_limit', '20'),
('stock_notify_coupon_code', ''),
('stock_notify_social_proof_min', '3'),
('stock_notify_email_subject', 'موجود شد: {product_name} — {site_title}'),
('stock_notify_email_body', '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;background:#faf8f5;border:1px solid #e7e1d7;border-radius:12px;text-align:right;color:#1f2937;line-height:1.8;"><h2 style="margin:0 0 12px;font-size:18px;color:#111827;">سلام {customer_name} عزیز،</h2><p style="margin:0 0 12px;">محصولی که منتظرش بودید دوباره موجود شد:</p><div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:10px;padding:14px 16px;margin:14px 0;"><div style="font-weight:bold;font-size:16px;color:#111827;">{product_name}</div><div style="font-size:13px;color:#6b7280;margin-top:4px;">گزینه: {variant_label}</div><div style="font-size:14px;font-weight:bold;color:#0f766e;margin-top:6px;">قیمت: {price}</div></div><p style="margin:10px 0;">{coupon_block}</p><p style="margin:18px 0 8px;"><a href="{product_url}" style="display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:10px 22px;border-radius:8px;font-weight:bold;font-size:14px;">مشاهده و خرید محصول</a></p><p style="margin:16px 0 0;font-size:12px;color:#6b7280;">{site_title}</p></div>');

-- ============================================================
-- Sock Shop - Database Schema
-- Engine: InnoDB, Charset: utf8mb4 (full Persian text support)
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- Admins table
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin','admin') NOT NULL DEFAULT 'admin',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    full_name VARCHAR(120) DEFAULT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    last_login_at TIMESTAMP NULL DEFAULT NULL,
    last_login_ip VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Admin audit logs (security trail for administrative operations)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_audit_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    action VARCHAR(50) NOT NULL,
    entity_type VARCHAR(50) DEFAULT NULL,
    entity_id INT UNSIGNED DEFAULT NULL,
    description VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE,
    INDEX idx_admin_action (admin_id, action),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Customer accounts (based on mobile number)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS customers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(20) NOT NULL UNIQUE,
    email VARCHAR(150) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    phone_verified_at TIMESTAMP NULL DEFAULT NULL,
    email_verified_at TIMESTAMP NULL DEFAULT NULL,
    full_name VARCHAR(150) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Verification codes (SMS/email) for customer phone and email verification
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS verification_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    type ENUM('phone','email') NOT NULL,
    code_hash VARCHAR(64) NOT NULL,
    target VARCHAR(150) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    INDEX idx_customer_type (customer_id, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Product tags (many-to-many)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    slug VARCHAR(80) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_tags (
    product_id INT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (product_id, tag_id),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Product categories (parent_id supports subcategories)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED DEFAULT NULL,
    name VARCHAR(120) NOT NULL,
    seo_title VARCHAR(190) DEFAULT NULL,
    slug VARCHAR(140) NOT NULL UNIQUE,
    description TEXT,
    seo_description VARCHAR(255) DEFAULT NULL,
    seo_intro TEXT DEFAULT NULL,
    seo_guide TEXT DEFAULT NULL,
    seo_faq JSON DEFAULT NULL,
    image VARCHAR(255) DEFAULT NULL,
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_active_sort (is_active, sort_order),
    INDEX idx_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Product Groups (colorway / style family grouping in admin)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS product_groups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Products
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    group_id INT UNSIGNED DEFAULT NULL,
    is_group_lead TINYINT(1) NOT NULL DEFAULT 0,
    name VARCHAR(180) NOT NULL,
    seo_title VARCHAR(190) DEFAULT NULL,
    slug VARCHAR(200) NOT NULL UNIQUE,
    description TEXT,
    seo_description VARCHAR(255) DEFAULT NULL,
    canonical_url VARCHAR(255) DEFAULT NULL,
    price DECIMAL(12,0) NOT NULL,              -- تومان، بدون اعشار
    discount_price DECIMAL(12,0) DEFAULT NULL,  -- اگر تخفیف دارد
    cost_price DECIMAL(12,0) DEFAULT NULL,      -- قیمت تمام‌شده؛ مستقل از قیمت فروش
    sku VARCHAR(60) DEFAULT NULL UNIQUE,
    barcode VARCHAR(32) DEFAULT NULL,           -- بارکد بین‌المللی GTIN / EAN-13 / UPC برای گوگل مرچنت سنتر
    mpn VARCHAR(64) DEFAULT NULL,               -- شماره فنی کارگاه یا پارت‌نامبر سازنده (MPN)
    brand_name VARCHAR(120) DEFAULT NULL,       -- نام برند اختصاصی یا کارگاه تولیدی
    gender ENUM('unisex', 'men', 'women', 'kids') NOT NULL DEFAULT 'unisex',
    pattern ENUM('solid', 'striped', 'graphic', 'novelty', 'geometric', 'floral', 'plaid') NOT NULL DEFAULT 'solid',
    cuff_height ENUM('crew', 'ankle', 'no-show', 'knee-high', 'quarter', 'tights') NOT NULL DEFAULT 'crew',
    material_specs JSON DEFAULT NULL,           -- مشخصات ساختاریافته الیاف و مدل مناسب هوش مصنوعی و اسکیما
    stock INT NOT NULL DEFAULT 0,               -- موجودی کلی (وقتی واریانت ندارد)
    use_global_variant_strategy TINYINT(1) NOT NULL DEFAULT 1,
    image VARCHAR(255) DEFAULT NULL,            -- تصویر اصلی
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_products_group FOREIGN KEY (group_id) REFERENCES product_groups(id) ON DELETE SET NULL,
    INDEX idx_active_featured (is_active, is_featured),
    INDEX idx_category (category_id),
    INDEX idx_product_group (group_id, is_group_lead),
    INDEX idx_product_entities (gender, cuff_height, pattern)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Product image gallery (additional images beyond the main image)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS product_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    sort_order INT DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Product variants (sock size/color) - optional at the product level
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS product_variants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    size VARCHAR(40) DEFAULT NULL,     -- مثلا 39-42
    color VARCHAR(40) DEFAULT NULL,
    stock INT NOT NULL DEFAULT 0,
    price_override DECIMAL(12,0) DEFAULT NULL,
    cost_price DECIMAL(12,0) DEFAULT NULL,      -- مستقل از cost_price سطح محصول؛ در صورت NULL، از محصول ارث می‌برد
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Bulk price-change requests. A bulk operation targets an arbitrary
-- product selection (not tied to a category) and is not itself a price
-- record — each affected product still gets its own price_history row.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bulk_price_operations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    field_changed ENUM('cost_price','sale_price','discount_price') NOT NULL,
    method ENUM('fixed_amount','percentage','direct_value','clear_discount') NOT NULL,
    requested_change VARCHAR(40) NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    product_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE RESTRICT,
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Immutable audit trail of every cost/sale price change, at the product or
-- variant level, whether from a single edit or a bulk operation.
-- variant_id is SET NULL (not CASCADE) on variant deletion, and
-- variant_label is stored as a text snapshot, so a history row stays
-- meaningful even after the variant itself is gone — the same pattern
-- order_items already uses for product_name/variant_label.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS price_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    variant_id INT UNSIGNED DEFAULT NULL,
    variant_label VARCHAR(80) DEFAULT NULL,
    field_changed ENUM('cost_price','sale_price','discount_price') NOT NULL,
    previous_value DECIMAL(12,0) DEFAULT NULL,
    new_value DECIMAL(12,0) DEFAULT NULL,
    change_amount DECIMAL(12,0) DEFAULT NULL,
    change_percentage DECIMAL(8,4) DEFAULT NULL,
    method ENUM('fixed_amount','percentage','direct_value','clear_discount') NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    bulk_operation_id INT UNSIGNED DEFAULT NULL,
    admin_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
    FOREIGN KEY (bulk_operation_id) REFERENCES bulk_price_operations(id) ON DELETE SET NULL,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE RESTRICT,
    INDEX idx_product (product_id),
    INDEX idx_bulk (bulk_operation_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Discount coupons
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS coupons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(60) NOT NULL UNIQUE,
    title VARCHAR(150) DEFAULT NULL,
    type ENUM('percent','fixed','free_shipping') NOT NULL DEFAULT 'percent',
    value DECIMAL(12,0) NOT NULL,
    min_order_amount DECIMAL(12,0) DEFAULT 0,
    max_discount_amount DECIMAL(12,0) DEFAULT NULL,
    max_uses INT DEFAULT NULL,
    max_uses_per_customer INT NOT NULL DEFAULT 1,
    category_id INT UNSIGNED DEFAULT NULL,
    used_count INT NOT NULL DEFAULT 0,
    expires_at DATE DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_coupon_lookup (code, is_active),
    INDEX idx_coupon_category (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Gift box / post-order catalog. A single item can be assigned to an order
-- for free by an admin (is_giftable) and/or offered to the customer as a
-- paid checkout add-on (is_post_orderable) — both flags may be set on the
-- same row, so an item's available roles can change without recreating it.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS gift_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    tagline VARCHAR(190) DEFAULT NULL,
    badge_text VARCHAR(50) DEFAULT NULL,
    image VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_giftable TINYINT(1) NOT NULL DEFAULT 1,
    is_post_orderable TINYINT(1) NOT NULL DEFAULT 0,
    cost_price DECIMAL(12,0) NOT NULL,
    post_order_price DECIMAL(12,0) DEFAULT NULL,  -- required (enforced in the app) when is_post_orderable = 1
    min_cart_total DECIMAL(12,0) NOT NULL DEFAULT 0,
    stock INT NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_active (is_active),
    INDEX idx_gift_sort (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Shipping cost rules. A method matches an order either by the customer's
-- (free-text) province containing match_value, or as the 'default'
-- fallback when nothing more specific matched; methods are evaluated in
-- sort_order. free_above_amount, when set, waives the cost once the order
-- subtotal reaches it. match_type is an enum specifically so a value like
-- 'city_contains' or a future weight-based rule can be added later without
-- restructuring this table — provinces/cities are free text today and
-- products carry no weight, so those are the two rule kinds that are
-- actually usable right now.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS shipping_methods (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(255) DEFAULT NULL,
    estimated_delivery VARCHAR(120) DEFAULT NULL,
    match_type ENUM('province_contains','default') NOT NULL DEFAULT 'default',
    match_value VARCHAR(100) DEFAULT NULL,
    cost DECIMAL(12,0) NOT NULL DEFAULT 0,       -- charged to the customer
    actual_cost DECIMAL(12,0) DEFAULT NULL,      -- what the store actually pays a courier/post service; for profit reports
    free_above_amount DECIMAL(12,0) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Orders
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED DEFAULT NULL,
    order_code VARCHAR(20) NOT NULL UNIQUE,
    customer_name VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(150) DEFAULT NULL,
    province VARCHAR(80) NOT NULL,
    city VARCHAR(80) NOT NULL,
    address TEXT NOT NULL,
    postal_code VARCHAR(20) DEFAULT NULL,
    notes TEXT,
    subtotal DECIMAL(12,0) NOT NULL,
    discount_total DECIMAL(12,0) NOT NULL DEFAULT 0,
    shipping_cost DECIMAL(12,0) NOT NULL DEFAULT 0,
    shipping_method_name VARCHAR(100) DEFAULT NULL,  -- snapshot of the method's name at order time
    shipping_actual_cost DECIMAL(12,0) DEFAULT NULL, -- snapshot of the method's actual_cost at order time
    gift_items_total DECIMAL(12,0) NOT NULL DEFAULT 0,  -- paid post-order add-ons; free gifts do not add to this
    total DECIMAL(12,0) NOT NULL,
    payment_method VARCHAR(30) NOT NULL DEFAULT 'zarinpal',
    card_to_card_receipt VARCHAR(255) DEFAULT NULL,
    card_to_card_submitted_at DATETIME DEFAULT NULL,
    coupon_code VARCHAR(60) DEFAULT NULL,
    coupon_id INT UNSIGNED DEFAULT NULL,
    status ENUM('pending','confirmed','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
    payment_status ENUM('unpaid','paid','failed') NOT NULL DEFAULT 'unpaid',
    payment_authority VARCHAR(64) DEFAULT NULL,
    payment_ref_id VARCHAR(64) DEFAULT NULL,
    tracking_code VARCHAR(100) DEFAULT NULL,
    stock_restored_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_status_payment (status, payment_status),
    INDEX idx_payment_authority (payment_authority),
    INDEX idx_customer (customer_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Payment gateway attempts (tracks every authority issued for an order
-- so retrying in another tab never orphans an earlier valid callback)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_payment_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    gateway VARCHAR(30) NOT NULL DEFAULT 'zarinpal',
    authority VARCHAR(64) NOT NULL,
    amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
    ref_id VARCHAR(64) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_gateway_authority (gateway, authority),
    INDEX idx_opa_order (order_id),
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Gift/post-order items attached to an order. Snapshots name/image/cost/
-- price at the moment of attachment, the same way order_items snapshots
-- products, so a later change to a gift item does not rewrite an existing
-- order's financial record. role='gift' rows have unit_selling_price=0 and
-- assigned_by_admin_id set; role='post_order' rows are customer-selected at
-- checkout and have assigned_by_admin_id NULL.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_gift_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    gift_item_id INT UNSIGNED DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    image VARCHAR(255) DEFAULT NULL,
    quantity INT NOT NULL,
    unit_cost_price DECIMAL(12,0) NOT NULL,
    unit_selling_price DECIMAL(12,0) NOT NULL DEFAULT 0,
    role ENUM('gift','post_order') NOT NULL,
    note VARCHAR(255) DEFAULT NULL,
    assigned_by_admin_id INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (gift_item_id) REFERENCES gift_items(id) ON DELETE SET NULL,
    FOREIGN KEY (assigned_by_admin_id) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_order (order_id),
    INDEX idx_gift_item (gift_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Order line items
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    order_box_id INT UNSIGNED DEFAULT NULL,
    box_slot_index TINYINT UNSIGNED DEFAULT NULL,
    product_id INT UNSIGNED DEFAULT NULL,
    variant_id INT UNSIGNED DEFAULT NULL,
    product_name VARCHAR(180) NOT NULL,   -- snapshot در لحظه خرید
    variant_label VARCHAR(80) DEFAULT NULL,
    unit_price DECIMAL(12,0) NOT NULL,
    unit_cost_price DECIMAL(12,0) DEFAULT NULL,  -- snapshot of cost at sale time; NULL when the product had no cost_price set yet
    quantity INT NOT NULL,
    line_total DECIMAL(12,0) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
    INDEX idx_order (order_id),
    INDEX idx_order_box (order_box_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- General expense ledger — for costs not tied to a specific product sale
-- (hosting, packaging, advertising, and so on). reference_type/reference_id
-- optionally point at whatever entity an expense relates to (e.g. a product
-- purchase); this is intentionally not a foreign key, since reference_type
-- can point at more than one table and MySQL has no polymorphic FK support.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS expenses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    amount DECIMAL(12,0) NOT NULL,
    expense_date DATE NOT NULL,
    category VARCHAR(60) NOT NULL,
    payment_source VARCHAR(60) NOT NULL DEFAULT 'کارت اصلی فروشگاه',
    payee VARCHAR(120) DEFAULT NULL,
    expense_nature ENUM('fixed', 'variable', 'capital') NOT NULL DEFAULT 'variable',
    description TEXT DEFAULT NULL,
    receipt_image VARCHAR(255) DEFAULT NULL,
    status ENUM('active','archived') NOT NULL DEFAULT 'active',
    reference_type VARCHAR(40) DEFAULT NULL,
    reference_id INT UNSIGNED DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_status_date (status, expense_date),
    INDEX idx_category (category),
    INDEX idx_payment_source (payment_source),
    INDEX idx_payee (payee),
    INDEX idx_expense_nature (expense_nature)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Persistent cart (for logged-in customers only)
-- variant_id uses 0 instead of NULL for "no variant" so the UNIQUE KEY works correctly
-- (since MySQL doesn't treat multiple NULLs in a UNIQUE KEY as duplicates)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cart_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    variant_id INT UNSIGNED NOT NULL DEFAULT 0,
    quantity INT NOT NULL DEFAULT 1,
    locked_unit_price DECIMAL(12,0) NOT NULL,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_customer_product_variant (customer_id, product_id, variant_id),
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- General store settings (key/value) — includes the cart price guarantee
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO settings (setting_key, setting_value) VALUES
    ('price_guarantee_enabled', '1'),
    ('price_guarantee_days', '7'),
    ('show_product_tags', '1'),
    ('default_variant_strategy', 'highest_stock'),
    ('box_free_shipping_min_items', '4'),
    ('box_free_shipping_bar_enabled', '1'),
    ('seo_indexing_enabled', '0'),
    ('site_logo', ''),
    ('announcement_bar_enabled', '0'),
    ('announcement_bar_text', ''),
    ('announcement_bar_link', ''),
    ('footer_about_teaser_text', ''),
    ('footer_shipping_badge_text', ''),
    ('footer_tagline', ''),
    ('store_email', ''),
    ('store_phone', ''),
    ('store_mobile', ''),
    ('store_address', ''),
    ('store_postal_code', ''),
    ('store_support_hours', ''),
    ('store_start_date', ''),
    ('contact_intro', ''),
    ('about_content', ''),
    ('terms_content', ''),
    ('privacy_content', ''),
    ('payment_zarinpal_enabled', '1'),
    ('card_to_card_number', ''),
    ('card_to_card_holder', ''),
    ('card_to_card_note', ''),
    ('social_instagram_enabled', '0'),
    ('social_instagram_url', ''),
    ('social_telegram_enabled', '0'),
    ('social_telegram_url', ''),
    ('social_bale_enabled', '0'),
    ('social_bale_url', ''),
    ('social_torob_enabled', '0'),
    ('social_torob_url', ''),
    ('enamad_enabled', '0'),
    ('enamad_mode', 'local_button'),
    ('enamad_trust_url', ''),
    ('enamad_show_footer', '1'),
    ('enamad_show_about', '1'),
    ('enamad_show_checkout', '1'),
    ('enamad_embed_code', ''),
    ('search_live_enabled', '1'),
    ('search_suggest_limit', '6'),
    ('search_min_chars', '2'),
    ('search_scope_name', '1'),
    ('search_scope_description', '1'),
    ('search_include_categories', '1'),
    ('home_intro_enabled', '0'),
    ('home_intro_title', 'جوراب‌هایی که هر روزتان را راحت‌تر می‌کنند'),
    ('home_intro_subtitle', 'کیفیت پارچه، دوخت مقاوم و طرح‌های به‌روز؛ مستقیم درِ خانه شما.'),
    ('home_categories_enabled', '0'),
    ('home_categories_title', 'دسته‌بندی‌ها'),
    ('home_featured_enabled', '1'),
    ('home_featured_title', 'پیشنهاد ویژه'),
    ('home_newest_enabled', '1'),
    ('home_newest_title', 'آخرین محصولات'),
    ('home_category_strip_enabled', '1'),
    ('home_category_strip_title', 'دسته‌بندی‌ها را از همین‌جا هم می‌بینید'),
    ('min_order_amount', '0'),
    ('c2c_timeout_hours', '24'),
    ('store_order_status', 'active'),
    ('store_paused_message', 'ثبت سفارش موقتاً به دلیل انبارگردانی یا تعطیلات متوقف شده است.'),
    ('low_stock_threshold', '3'),
    ('store_shaba', ''),
    ('store_bank_name', ''),
    ('store_economic_code', ''),
    ('store_national_id', ''),
    ('invoice_footer_note', 'از خرید و اعتماد شما به جوراب AB سپاسگزاریم.'),
    ('admin_alert_mobile', ''),
    ('tax_enabled', '0'),
    ('tax_percentage', '0'),
    ('hero_banner_enabled', '0'),
    ('hero_banner_image', ''),
    ('hero_banner_badge', 'پیشنهاد ویژه این فصل'),
    ('hero_banner_title', 'کالکشن جدید و خاص جوراب‌های AB'),
    ('hero_banner_subtitle', 'تنوع بی‌نظیر طرح‌ها و رنگ‌ها با الیاف ۱۰۰٪ نخ‌پنبه و بالاترین دوام'),
    ('hero_banner_cta_text', 'مشاهده همه محصولات'),
    ('hero_banner_cta_url', '/categories.php'),
    ('trust_bar_enabled', '1'),
    ('trust_item_1_title', 'ارسال سریع و مطمئن'),
    ('trust_item_1_desc', 'ارسال پستی به سراسر کشور'),
    ('trust_item_2_title', 'ضمانت ۷ روزه کیفیت'),
    ('trust_item_2_desc', 'تعویض بی‌قید و شرط در صورت عدم رضایت'),
    ('trust_item_3_title', 'الیاف طبیعی نخ‌پنبه'),
    ('trust_item_3_desc', 'ضد حساسیت، لطیف و بسیار با دوام'),
    ('trust_item_4_title', 'بسته‌بندی بهداشتی و شیک'),
    ('trust_item_4_desc', 'مناسب برای کادو با بسته‌بندی استاندارد'),
    ('site_favicon', ''),
    ('home_featured_limit', '6'),
    ('home_newest_limit', '6'),
    ('google_site_verification', ''),
    ('bing_site_verification', ''),
    ('return_policy_days', '7'),
    ('shipping_lead_time_days', '2');

-- ------------------------------------------------------------
-- Faraz SMS registered patterns & event mappings
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sms_patterns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pattern_code VARCHAR(64) NOT NULL,
    title VARCHAR(128) NOT NULL,
    event_key VARCHAR(64) NULL,
    pattern_text TEXT NULL,
    description TEXT NULL,
    variables_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
    variables_config JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_event_key (event_key),
    INDEX idx_is_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO sms_patterns (pattern_code, title, event_key, pattern_text, description, variables_count, variables_config, is_active) VALUES
('s3w2n7f1k6', 'کد تایید ورود و ثبت‌نام (OTP)', 'otp', 'کد احراز:\n%code%\nAB Socks-Shop\n@absocks.ir #%code2%', 'ارسال کد یکبار مصرف ورود و ثبت‌نام با دو متغیر code و code2', 2, '[{"name":"code","type":"numeric","max_len":6,"label":"کد تایید","source_token":"code"},{"name":"code2","type":"numeric","max_len":6,"label":"کد تکرار","source_token":"code"}]', 1),
('unset', 'ثبت سفارش جدید برای مشتری', 'order_created', 'سفارش %order_code% برای %name% به مبلغ %amount% تومان ثبت شد.\nبا تشکر از شما', 'اطلاع‌رسانی ثبت موفق سفارش به مشتری', 3, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"name","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"},{"name":"amount","type":"numeric","max_len":20,"label":"مبلغ سفارش (تومان)","source_token":"total_price"}]', 0),
('unset', 'تایید پرداخت سفارش', 'order_paid', 'پرداخت سفارش %order_code% به مبلغ %amount% تومان با شماره پیگیری %ref_id% تایید شد.', 'اطلاع تایید موفقیت‌آمیز پرداخت به مشتری', 4, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"name","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"},{"name":"amount","type":"numeric","max_len":20,"label":"مبلغ پرداخت شده","source_token":"total_price"},{"name":"ref_id","type":"alphanumeric","max_len":40,"label":"شماره پیگیری تراکنش","source_token":"ref_id"}]', 0),
('unset', 'ارسال و تحویل سفارش به پست/پیک', 'order_shipped', 'سفارش %order_code% تحویل پست شد.\nکد رهگیری پستی شما:\n%tracking_code%', 'ارسال کد رهگیری پستی و اطلاع تحویل به پست', 3, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"name","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"},{"name":"tracking_code","type":"alphanumeric","max_len":40,"label":"کد رهگیری پستی","source_token":"tracking_code"}]', 0),
('unset', 'تحویل سفارش به مشتری', 'order_delivered', 'سفارش %order_code% به شما تحویل داده شد. امیدواریم از خرید خود رضایت داشته باشید.', 'اطلاع تحویل نهایی سفارش به مشتری', 2, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"name","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"}]', 0),
('unset', 'لغو سفارش', 'order_cancelled', 'سفارش %order_code% لغو شد. در صورت کسر وجه، مبلغ ظرف ۷۲ ساعت عودت می‌گردد.', 'اطلاع لغو سفارش به مشتری', 2, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"name","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"}]', 0),
('unset', 'دستورالعمل واریز کارت‌به‌کارت برای مشتری', 'c2c_instructions', 'سفارش %order_code% ثبت شد.\nمبلغ: %amount% تومان\nشماره کارت:\n%card_number%\nبه نام %holder%', 'ارسال شماره کارت و مشخصات واریز به خریدار', 4, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"amount","type":"numeric","max_len":20,"label":"مبلغ واریزی","source_token":"total_price"},{"name":"card_number","type":"numeric","max_len":20,"label":"شماره کارت فروشگاه","source_token":"card_number"},{"name":"holder","type":"string","max_len":60,"label":"نام صاحب حساب","source_token":"card_holder"}]', 0),
('unset', 'تایید واریز کارت‌به‌کارت', 'card_to_card_approved', 'فیش واریزی سفارش %order_code% به مبلغ %amount% تومان تایید شد و سفارش در صف پردازش قرار گرفت.', 'اطلاع تایید فیش کارت‌به‌کارت توسط مدیریت', 3, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"name","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"},{"name":"amount","type":"numeric","max_len":20,"label":"مبلغ تایید شده","source_token":"total_price"}]', 0),
('unset', 'رد فیش کارت‌به‌کارت', 'card_to_card_rejected', 'فیش سفارش %order_code% تایید نشد.\nعلت رد: %reason%\nجهت پیگیری با پشتیبانی تماس بگیرید.', 'اطلاع رد فیش بانکی با ذکر دلیل به خریدار', 3, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد پیگیری سفارش","source_token":"order_code"},{"name":"name","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"},{"name":"reason","type":"string","max_len":120,"label":"علت رد فیش","source_token":"rejection_reason"}]', 0),
('unset', 'اطلاع سفارش جدید به مدیر فروشگاه', 'admin_new_order', 'مدیر گرامی، سفارش جدید با کد %order_code% به مبلغ %amount% تومان توسط %customer% (%payment%) ثبت شد.', 'ارسال پیامک هشدار به شماره همراه مدیر در زمان ثبت هر سفارش', 4, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد سفارش جدید","source_token":"order_code"},{"name":"amount","type":"numeric","max_len":20,"label":"مبلغ سفارش","source_token":"total_price"},{"name":"customer","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"},{"name":"payment","type":"string","max_len":30,"label":"روش پرداخت","source_token":"payment_method"}]', 0),
('unset', 'اطلاع ثبت فیش کارت‌به‌کارت به مدیر', 'admin_c2c_receipt', 'مدیر گرامی، فیش کارت‌به‌کارت جدید برای سفارش %order_code% توسط %customer% بارگذاری شد.', 'ارسال پیامک هشدار به مدیر هنگام آپلود فیش کارت‌به‌کارت', 3, '[{"name":"order_code","type":"alphanumeric","max_len":30,"label":"کد سفارش","source_token":"order_code"},{"name":"customer","type":"string","max_len":60,"label":"نام مشتری","source_token":"customer_name"},{"name":"amount","type":"numeric","max_len":20,"label":"مبلغ سفارش","source_token":"total_price"}]', 0);

-- ------------------------------------------------------------
-- Log of sent SMS messages (whether actually sent, or just logged when no SMS service is configured)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sms_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(20) NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'logged',
    debug_info TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Log of sent emails (for troubleshooting email verification)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS email_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'logged',
    debug_info TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Admin-managed domain email mailboxes. Passwords are encrypted at application level.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS email_accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email_address VARCHAR(190) NOT NULL UNIQUE,
    display_name VARCHAR(190) NOT NULL,
    imap_host VARCHAR(190) NOT NULL,
    imap_port SMALLINT UNSIGNED NOT NULL DEFAULT 993,
    imap_encryption VARCHAR(10) NOT NULL DEFAULT 'ssl',
    smtp_host VARCHAR(190) NOT NULL,
    smtp_port SMALLINT UNSIGNED NOT NULL DEFAULT 587,
    smtp_encryption VARCHAR(10) NOT NULL DEFAULT 'tls',
    password_encrypted TEXT NOT NULL,
    signature TEXT DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Admin-managed storefront themes. `theme_tokens` is a generic
-- (token_group, token_key, token_value) store so token types beyond color
-- (typography, spacing, radius, shadows, ...) can be added later without a
-- schema change. Exactly one theme has is_active = 1 at a time.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS themes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS theme_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    theme_id INT UNSIGNED NOT NULL,
    token_group VARCHAR(40) NOT NULL DEFAULT 'color',
    token_key VARCHAR(60) NOT NULL,
    token_value VARCHAR(255) NOT NULL,
    FOREIGN KEY (theme_id) REFERENCES themes(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_theme_token (theme_id, token_group, token_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Initial seed data
-- Note: the admins table is intentionally left empty. After uploading the
-- project to your host, visit /install.php once to securely create the
-- first admin account with your own password (no CLI needed). That page
-- locks itself after use.
-- ------------------------------------------------------------

INSERT INTO shipping_methods (name, description, match_type, match_value, cost, actual_cost, is_active, sort_order) VALUES
    ('پیک تهران', 'ارسال با پیک موتوری برای سفارش‌های داخل تهران', 'province_contains', 'تهران', 0, 0, 1, 1),
    ('پست سایر شهرها', 'ارسال با پست پیشتاز برای بقیه شهرها', 'default', NULL, 0, 0, 1, 2);

INSERT INTO categories (name, slug, description, sort_order, is_active) VALUES
('جوراب مردانه', 'mardane', 'انواع جوراب مردانه، ساقدار و ساقکوتاه', 1, 1),
('جوراب زنانه', 'zanane', 'جوراب‌های زنانه شیک و راحت', 2, 1),
('جوراب بچگانه', 'bachegane', 'جوراب‌های رنگارنگ کودک', 3, 1),
('جوراب ورزشی', 'varzeshi', 'مناسب فعالیت و ورزش', 4, 1);

INSERT INTO themes (id, name, is_active) VALUES
(1, 'پیش‌فرض', 1), (2, 'هم‌رنگ لوگو', 0), (3, 'صورتی ملایم', 0), (4, 'کنتراست بالا', 0);

INSERT INTO theme_tokens (theme_id, token_group, token_key, token_value) VALUES
(1, 'color', 'bg', '#F9E9DA'), (1, 'color', 'surface', '#F5E5D6'), (1, 'color', 'text', '#7D5141'),
(1, 'color', 'muted', '#875F4F'), (1, 'color', 'border', '#E7D2BF'), (1, 'color', 'primary', '#582B1C'),
(1, 'color', 'primary-dark', '#3E1D12'), (1, 'color', 'primary-light', '#EAD6C7'), (1, 'color', 'accent', '#B89180'),
(2, 'color', 'bg', '#F3E4D6'), (2, 'color', 'surface', '#FFFFFF'), (2, 'color', 'text', '#6B4130'),
(2, 'color', 'muted', '#845F4E'), (2, 'color', 'border', '#E6D3C2'), (2, 'color', 'primary', '#4A2A1D'),
(2, 'color', 'primary-dark', '#331C12'), (2, 'color', 'primary-light', '#EFDDD0'), (2, 'color', 'accent', '#A97C68'),
(3, 'color', 'bg', '#FBF1EC'), (3, 'color', 'surface', '#FFFFFF'), (3, 'color', 'text', '#6B4A47'),
(3, 'color', 'muted', '#866865'), (3, 'color', 'border', '#EDDAD3'), (3, 'color', 'primary', '#4A302E'),
(3, 'color', 'primary-dark', '#331F1D'), (3, 'color', 'primary-light', '#F1DFDA'), (3, 'color', 'accent', '#C9A29A'),
(4, 'color', 'bg', '#F7EAE0'), (4, 'color', 'surface', '#FFFFFF'), (4, 'color', 'text', '#5C3A2E'),
(4, 'color', 'muted', '#846456'), (4, 'color', 'border', '#E2CFC0'), (4, 'color', 'primary', '#331C12'),
(4, 'color', 'primary-dark', '#1F110B'), (4, 'color', 'primary-light', '#E8D5C7'), (4, 'color', 'accent', '#8B5E4A');

-- ------------------------------------------------------------
-- Landing Studio (v1.37.0) — published snapshot + working draft
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS landing_config (
    id TINYINT UNSIGNED NOT NULL,
    published_json LONGTEXT NULL,
    draft_json LONGTEXT NULL,
    published_at DATETIME NULL DEFAULT NULL,
    published_by INT UNSIGNED NULL DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS landing_config_revisions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    config_json LONGTEXT NOT NULL,
    note VARCHAR(190) NULL DEFAULT NULL,
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_landing_revisions_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO landing_config (id) VALUES (1);

-- ------------------------------------------------------------
-- URL Redirects (v1.40.0) — 301/302 redirects for slug changes & legacy paths
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS url_redirects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_url VARCHAR(255) NOT NULL,
    target_url VARCHAR(255) NOT NULL,
    status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    last_hit_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_source (source_url),
    INDEX idx_source (source_url)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Technical Product Specification Presets & Taxonomy (v1.41.0)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS product_spec_presets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    spec_key VARCHAR(64) NOT NULL,
    spec_value VARCHAR(191) NOT NULL,
    label VARCHAR(191) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_spec_key_active_sort (spec_key, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Dynamic Product Backgrounds & Rules (v1.50.0)
-- ------------------------------------------------------------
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

-- ------------------------------------------------------------
-- Back-in-Stock Notifications (v1.51.0)
-- ------------------------------------------------------------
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

-- ------------------------------------------------------------
-- Central Media Library & AI Image Studio (v1.56.0)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS media_assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folder VARCHAR(64) NOT NULL DEFAULT 'products',
    brand_slug VARCHAR(80) DEFAULT NULL,
    product_id INT UNSIGNED DEFAULT NULL,
    product_slug VARCHAR(140) DEFAULT NULL,
    filename VARCHAR(255) NOT NULL,
    relative_path VARCHAR(255) NOT NULL UNIQUE,
    mime_type VARCHAR(64) NOT NULL DEFAULT 'image/webp',
    file_size INT UNSIGNED NOT NULL DEFAULT 0,
    width SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    height SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    has_alpha TINYINT(1) NOT NULL DEFAULT 0,
    dominant_color CHAR(7) DEFAULT NULL,
    color_family VARCHAR(24) DEFAULT NULL,
    title VARCHAR(191) DEFAULT NULL,
    alt_text VARCHAR(255) DEFAULT NULL,
    tags VARCHAR(255) DEFAULT NULL,
    source_asset_id INT UNSIGNED DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    deleted_at DATETIME DEFAULT NULL,
    trash_path VARCHAR(255) DEFAULT NULL,
    original_relative_path VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_media_folder (folder),
    INDEX idx_media_brand (brand_slug),
    INDEX idx_media_product (product_id),
    INDEX idx_media_color (color_family),
    INDEX idx_media_alpha (has_alpha),
    INDEX idx_media_deleted (deleted_at),
    INDEX idx_media_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Custom Sock Box Builder (v1.57.0)
-- ------------------------------------------------------------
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



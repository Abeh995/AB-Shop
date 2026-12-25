-- Migration 040: Central Media Library & AI Image Studio (v1.56.0)
-- Safe to re-run (idempotent).

CREATE TABLE IF NOT EXISTS media_assets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folder VARCHAR(64) NOT NULL DEFAULT 'products',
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
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_media_folder (folder),
    INDEX idx_media_color (color_family),
    INDEX idx_media_alpha (has_alpha),
    INDEX idx_media_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('gemini_image_model', 'gemini-2.5-flash-image');

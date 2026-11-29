-- ============================================================
-- Migration 032 — v1.45.0
-- Local Fast eNamad Trust Badge & Per-Page Visibility Settings
-- Compatible with MySQL 8.x, DirectAdmin phpMyAdmin, and MariaDB.
-- ============================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('enamad_mode', 'local_button'),
    ('enamad_trust_url', ''),
    ('enamad_show_footer', '1'),
    ('enamad_show_about', '1'),
    ('enamad_show_checkout', '1');

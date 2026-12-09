-- ============================================================
-- Migration 033 — v1.47.1
-- Improve muted storefront text contrast in the four seeded palettes.
--
-- Updates only the exact original seed values. Any merchant-customized muted
-- token is preserved and must be audited separately in the theme editor.
-- Compatible with MySQL 8.x, DirectAdmin phpMyAdmin, and MariaDB.
-- ============================================================

SET NAMES utf8mb4;

UPDATE theme_tokens
   SET token_value = '#875F4F'
 WHERE theme_id = 1
   AND token_group = 'color'
   AND token_key = 'muted'
   AND token_value = '#9C7C6C';

UPDATE theme_tokens
   SET token_value = '#845F4E'
 WHERE theme_id = 2
   AND token_group = 'color'
   AND token_key = 'muted'
   AND token_value = '#9A7A68';

UPDATE theme_tokens
   SET token_value = '#866865'
 WHERE theme_id = 3
   AND token_group = 'color'
   AND token_key = 'muted'
   AND token_value = '#9C807C';

UPDATE theme_tokens
   SET token_value = '#846456'
 WHERE theme_id = 4
   AND token_group = 'color'
   AND token_key = 'muted'
   AND token_value = '#8A6B5C';

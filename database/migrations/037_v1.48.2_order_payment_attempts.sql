-- Migration 037 (v1.48.2): Track all payment gateway authority tokens per order
-- Fixes multi-tab retry race where overwriting orders.payment_authority lost earlier valid payments.
-- Safe to re-run on shared hosting via phpMyAdmin.

CREATE TABLE IF NOT EXISTS `order_payment_attempts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(10) unsigned NOT NULL,
  `gateway` varchar(30) NOT NULL DEFAULT 'zarinpal',
  `authority` varchar(64) NOT NULL,
  `amount` decimal(12,0) NOT NULL DEFAULT 0,
  `status` enum('pending','paid','failed') NOT NULL DEFAULT 'pending',
  `ref_id` varchar(64) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_gateway_authority` (`gateway`, `authority`),
  KEY `idx_opa_order` (`order_id`),
  CONSTRAINT `order_payment_attempts_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

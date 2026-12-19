-- Base pre-migration schema for automated tests and CI
-- Note: weekly_pizza_votes, weekly_pizza_creatives, and store_orders attribution columns
-- are intentionally omitted here so migrations/migrate.php applies 001..004 cleanly.

CREATE TABLE IF NOT EXISTS `admins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(64) NOT NULL,
  `password` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `business_hours` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `day_of_week` varchar(24) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `display_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `menu_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(180) NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `secondary_price` decimal(10,2) DEFAULT NULL,
  `category_id` int(11) NOT NULL,
  `image_url` varchar(500) DEFAULT '',
  `image_alt` varchar(220) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_visible` tinyint(1) NOT NULL DEFAULT 1,
  `has_vegan_option` tinyint(1) NOT NULL DEFAULT 0,
  `requires_pizza` tinyint(1) NOT NULL DEFAULT 0,
  `is_weekly_special` tinyint(1) NOT NULL DEFAULT 0,
  `weekly_special_text` varchar(120) DEFAULT NULL,
  `visible_start_time` time DEFAULT NULL,
  `visible_end_time` time DEFAULT NULL,
  `visible_days` text DEFAULT NULL,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `required_selections` int(11) DEFAULT NULL,
  `is_secret_menu` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `menu_item_variants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `name` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `display_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `menu_item_subproducts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_item_id` int(11) NOT NULL,
  `sub_item_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `ip` varchar(45) NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `first_attempt` int(11) NOT NULL,
  PRIMARY KEY (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key` varchar(64) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `shipping_rates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `max_km` decimal(6,2) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `label` varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `shipping_quote_cache` (
  `addr_hash` char(64) NOT NULL,
  `normalized_query` varchar(255) NOT NULL,
  `formatted_address` varchar(255) NOT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(10,7) NOT NULL,
  `distance_meters` int(11) NOT NULL,
  `duration_seconds` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`addr_hash`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `store_orders` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `reference` varchar(48) NOT NULL,
  `customer_name` varchar(140) NOT NULL,
  `customer_email` varchar(160) NOT NULL,
  `customer_phone` varchar(48) NOT NULL,
  `delivery_type` varchar(16) NOT NULL DEFAULT 'retiro',
  `address` varchar(255) DEFAULT NULL,
  `shipping_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total` decimal(10,2) NOT NULL,
  `items_json` text NOT NULL,
  `mp_preference_id` varchar(96) DEFAULT NULL,
  `mp_payment_id` varchar(64) DEFAULT NULL,
  `mp_status_detail` varchar(64) DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending',
  `stock_deducted` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference` (`reference`),
  KEY `idx_created` (`created_at`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `carta_mp_orders` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `reference` varchar(24) NOT NULL,
  `customer_name` varchar(140) NOT NULL,
  `customer_phone` varchar(48) NOT NULL,
  `delivery_type` varchar(16) NOT NULL DEFAULT 'retiro',
  `address` varchar(255) DEFAULT NULL,
  `pickup_time` varchar(48) DEFAULT NULL,
  `extra_comments` text DEFAULT NULL,
  `items_json` text NOT NULL,
  `wa_message` text NOT NULL,
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `shipping_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `surcharge` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total` decimal(10,2) NOT NULL,
  `mp_preference_id` varchar(96) DEFAULT NULL,
  `mp_payment_id` varchar(64) DEFAULT NULL,
  `mp_status_detail` varchar(64) DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending',
  `pizzalog_synced` tinyint(1) NOT NULL DEFAULT 0,
  `session_id` varchar(40) DEFAULT NULL,
  `utm_source` varchar(64) DEFAULT NULL,
  `utm_campaign` varchar(96) DEFAULT NULL,
  `ip_hash` char(64) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference` (`reference`),
  KEY `idx_created` (`created_at`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `site_visits` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL,
  `source` varchar(16) NOT NULL DEFAULT 'carta',
  `path` varchar(255) DEFAULT NULL,
  `referrer` varchar(255) DEFAULT NULL,
  `ua` varchar(255) DEFAULT NULL,
  `ip_hash` char(64) DEFAULT NULL,
  `session_id` varchar(40) DEFAULT NULL,
  `utm_source` varchar(64) DEFAULT NULL,
  `utm_medium` varchar(64) DEFAULT NULL,
  `utm_campaign` varchar(96) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_iphash` (`ip_hash`),
  KEY `idx_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `funnel_events` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL,
  `source` varchar(16) NOT NULL DEFAULT 'carta',
  `step` varchar(32) NOT NULL,
  `session_id` varchar(40) DEFAULT NULL,
  `ip_hash` char(64) DEFAULT NULL,
  `item_name` varchar(160) DEFAULT NULL,
  `value` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created_step` (`created_at`,`step`),
  KEY `idx_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `order_events` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL,
  `source` varchar(16) NOT NULL DEFAULT 'carta',
  `order_code` varchar(24) DEFAULT NULL,
  `delivery_type` varchar(16) DEFAULT NULL,
  `payment_method` varchar(32) DEFAULT NULL,
  `total` decimal(10,2) DEFAULT NULL,
  `pickup_time` varchar(32) DEFAULT NULL,
  `item_count` int(11) DEFAULT NULL,
  `items_json` text DEFAULT NULL,
  `ip_hash` char(64) DEFAULT NULL,
  `phone_hash` char(64) DEFAULT NULL,
  `session_id` varchar(40) DEFAULT NULL,
  `is_preorder` tinyint(1) NOT NULL DEFAULT 0,
  `utm_source` varchar(64) DEFAULT NULL,
  `utm_campaign` varchar(96) DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'confirmed',
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_phonehash` (`phone_hash`),
  KEY `idx_ordercode` (`order_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Minimal seed data for CI
INSERT IGNORE INTO `admins` (`id`, `username`, `password`)
VALUES (1, 'ci_admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

INSERT IGNORE INTO `categories` (`id`, `name`, `display_order`)
VALUES (1, 'Pizzas', 1), (2, 'Tienda', 2);

INSERT IGNORE INTO `menu_items` (`id`, `name`, `price`, `secondary_price`, `category_id`, `description`, `is_visible`, `display_order`)
VALUES
  (1, 'Pizza Margherita CI', 12000.00, NULL, 1, 'Salsa de tomate, muzzarella y albahaca.', 1, 1),
  (2, 'Remera Arrabbiata CI', 22000.00, 15.00, 2, 'Remera oficial algodón peinado.', 1, 1);

INSERT IGNORE INTO `business_hours` (`id`, `day_of_week`, `start_time`, `end_time`)
VALUES
  (1, 'Jueves', '20:00:00', '23:30:00'),
  (2, 'Viernes', '20:00:00', '23:30:00'),
  (3, 'Sábado', '20:00:00', '23:30:00'),
  (4, 'Domingo', '20:00:00', '23:30:00');

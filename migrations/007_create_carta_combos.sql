-- 007_create_carta_combos.sql — Tabla de combos promocionales de la Carta con descuento y auto-sync semanal.
CREATE TABLE IF NOT EXISTS carta_combos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(120) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    badge_text VARCHAR(60) NULL,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    items_json TEXT NOT NULL,
    image_url VARCHAR(500) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    auto_sync_weekly TINYINT(1) NOT NULL DEFAULT 0,
    show_in_cart_upsell TINYINT(1) NOT NULL DEFAULT 1,
    source VARCHAR(24) NOT NULL DEFAULT 'manual',
    ai_reason VARCHAR(255) NULL,
    display_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_active_order (is_active, display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

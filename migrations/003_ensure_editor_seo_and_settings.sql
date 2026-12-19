-- 003_ensure_editor_seo_and_settings.sql
-- Tablas base administradas por el editor (site_settings, envíos por distancia)
-- y valores iniciales idempotentes. La columna menu_items.image_alt se agrega
-- de forma idempotente desde migrations/migrate.php cuando menu_items existe.

CREATE TABLE IF NOT EXISTS site_settings (
    setting_key VARCHAR(64) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
    ('transfer_alias', 'RRBBPIZZA'),
    ('transfer_holder', 'Ezequiel Urquidi'),
    ('gtm_id', 'GTM-5JWLLKC7'),
    ('meta_pixel_id', '313442609878673'),
    ('ga4_id', ''),
    ('store_shipping_cost', '0');

CREATE TABLE IF NOT EXISTS shipping_rates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    max_km DECIMAL(6,2) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    label VARCHAR(100) NULL,
    UNIQUE KEY uq_max_km (max_km)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shipping_quote_cache (
    addr_hash CHAR(64) PRIMARY KEY,
    normalized_query VARCHAR(255) NOT NULL,
    formatted_address VARCHAR(255) NOT NULL,
    lat DECIMAL(10,7) NOT NULL,
    lng DECIMAL(10,7) NOT NULL,
    distance_meters INT NOT NULL,
    duration_seconds INT NOT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

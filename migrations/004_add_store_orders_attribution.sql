-- 004_add_store_orders_attribution.sql
-- Asegura existencia de store_orders y habilita campos de atribución comercial
-- (las columnas faltantes en instalaciones previas se agregan en migrate.php).

CREATE TABLE IF NOT EXISTS store_orders (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(48) NOT NULL UNIQUE,
    customer_name VARCHAR(140) NOT NULL,
    customer_email VARCHAR(160) NOT NULL,
    customer_phone VARCHAR(48) NOT NULL,
    delivery_type VARCHAR(16) NOT NULL DEFAULT 'retiro',
    address VARCHAR(255) NULL,
    shipping_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(10,2) NOT NULL,
    items_json TEXT NOT NULL,
    mp_preference_id VARCHAR(96) NULL,
    mp_payment_id VARCHAR(64) NULL,
    mp_status_detail VARCHAR(64) NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'pending',
    stock_deducted TINYINT(1) NOT NULL DEFAULT 0,
    session_id VARCHAR(40) NULL,
    utm_source VARCHAR(64) NULL,
    utm_medium VARCHAR(64) NULL,
    utm_campaign VARCHAR(96) NULL,
    click_id VARCHAR(120) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_created (created_at),
    INDEX idx_status (status),
    INDEX idx_session_id (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

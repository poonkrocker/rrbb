-- 002_create_weekly_pizza_creatives.sql
-- Tabla de piezas guardadas del generador de Instagram para Pizzas de la semana.
-- Compatible con MySQL 5.7+/8.0+ y MariaDB 10.3+.

CREATE TABLE IF NOT EXISTS weekly_pizza_creatives (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    entry_key VARCHAR(120) NOT NULL,
    source_year SMALLINT NOT NULL,
    source_week_start DATE NOT NULL,
    source_name VARCHAR(200) NOT NULL,
    template_id VARCHAR(64) NOT NULL,
    format VARCHAR(20) NOT NULL,
    config_json LONGTEXT NOT NULL,
    source_photo_path VARCHAR(500) NOT NULL DEFAULT '',
    output_path VARCHAR(500) NOT NULL DEFAULT '',
    output_mime VARCHAR(50) NOT NULL DEFAULT 'image/png',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_wpc_entry_key (entry_key),
    INDEX idx_wpc_year_week (source_year, source_week_start),
    INDEX idx_wpc_source_photo (source_photo_path(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 001_create_weekly_pizza_votes.sql
-- Tabla de puntuaciones públicas (1–5 estrellas) para /archivo.
-- Compatible con MySQL 5.7+/8.0+ y MariaDB 10.3+.

CREATE TABLE IF NOT EXISTS weekly_pizza_votes (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    pizza_key VARCHAR(96) NOT NULL,
    db_item_id INT NULL,
    voter_hash CHAR(64) NOT NULL,
    ip_ua_hash CHAR(64) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_pizza_voter (pizza_key, voter_hash),
    UNIQUE KEY uq_pizza_ipua (pizza_key, ip_ua_hash),
    INDEX idx_pizza_key (pizza_key),
    INDEX idx_pizza_ip (pizza_key, ip_hash),
    INDEX idx_ip_created (ip_hash, created_at),
    INDEX idx_voter_created (voter_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

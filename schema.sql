-- Schema for order-sync-api
-- MySQL 5.7+ / MariaDB 10.2+

CREATE TABLE IF NOT EXISTS order_sequence (
    id            TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    current_value BIGINT UNSIGNED  NOT NULL DEFAULT 0
) ENGINE = InnoDB;

-- Single shared counter row.
INSERT INTO order_sequence (id, current_value)
VALUES (1, 0)
ON DUPLICATE KEY UPDATE id = id;

CREATE TABLE IF NOT EXISTS order_allocations (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_number    BIGINT UNSIGNED NOT NULL,
    site            VARCHAR(32)     NOT NULL,
    idempotency_key VARCHAR(128)    NOT NULL,
    created_at      DATETIME        NOT NULL,
    UNIQUE KEY uq_idempotency (idempotency_key),
    UNIQUE KEY uq_order_number (order_number),
    KEY idx_site_created (site, created_at)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS `product_variants` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `label` VARCHAR(80) NOT NULL,
    `weight` VARCHAR(50) NOT NULL,
    `flavour` VARCHAR(80) DEFAULT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `discount_price` DECIMAL(10,2) DEFAULT NULL,
    `stock` INT NOT NULL DEFAULT 0,
    `sku` VARCHAR(64) DEFAULT NULL,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (`product_id`),
    CONSTRAINT `fk_pv_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE order_items ADD COLUMN IF NOT EXISTS variant_id INT DEFAULT NULL, ADD COLUMN IF NOT EXISTS variant_label VARCHAR(160) DEFAULT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS ux_bc_order_checkout ON orders(idempotency_key);
CREATE INDEX IF NOT EXISTS ix_bc_order_lookup ON orders(user_id,created_at);
CREATE INDEX IF NOT EXISTS ix_bc_catalog_reviews ON reviews(product_id,status,created_at);
ALTER TABLE products ADD COLUMN IF NOT EXISTS eggless_verified TINYINT(1) NOT NULL DEFAULT 0;
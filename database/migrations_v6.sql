CREATE TABLE IF NOT EXISTS bc_payment_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id INT NOT NULL,
 kind ENUM('Collection','Refund','Settlement') NOT NULL,
 amount DECIMAL(10,2) NOT NULL,
 receipt VARCHAR(80) NOT NULL,
 memo VARCHAR(255) NOT NULL,
 actor INT NOT NULL,
 request_id BIGINT DEFAULT NULL,
 token CHAR(32) NOT NULL UNIQUE,
 recorded_at DATETIME NOT NULL,
 UNIQUE KEY unique_receipt(kind,receipt),
 UNIQUE KEY one_refund_per_request(request_id),
 INDEX by_order(order_id,kind),
 INDEX by_time(recorded_at),
 FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
 CHECK (amount>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- XAMPP MariaDB 10.4+, ButterCrunch v7 only. DDL commits separately.
DELIMITER //
BEGIN NOT ATOMIC
 DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
 IF COALESCE((SELECT MAX(version) FROM bc_versions),0) NOT IN (7,8)
    OR NOT EXISTS (SELECT 1 FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name='bc_upi_hold_v7') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Expected ButterCrunch v7 with UPI protection';
 END IF;
 IF EXISTS (SELECT order_id FROM bc_payment_events WHERE kind='Collection' GROUP BY order_id HAVING COUNT(*)>1) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Review duplicate receipts first';
 END IF;
 ALTER TABLE bc_payment_events
   ADD COLUMN IF NOT EXISTS collection_order_id INT AS (CASE WHEN kind='Collection' THEN order_id ELSE NULL END) PERSISTENT,
   ADD UNIQUE INDEX IF NOT EXISTS bc_one_collection (collection_order_id);
 IF NOT EXISTS (SELECT 1 FROM information_schema.key_column_usage
    WHERE table_schema=DATABASE() AND table_name='bc_people' AND column_name='user_id'
      AND referenced_table_name='users' AND referenced_column_name='id') THEN
    ALTER TABLE bc_people ADD CONSTRAINT bc_people_user_fk FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE RESTRICT;
 END IF;
 CREATE INDEX IF NOT EXISTS bc_payment_queue ON orders(payment_method,payment_status,order_status,created_at);
 CREATE INDEX IF NOT EXISTS bc_loyalty_order ON bc_loyalty_points(order_id,type);
 CREATE INDEX IF NOT EXISTS bc_request_queue ON bc_order_requests(status,id);
 CREATE INDEX IF NOT EXISTS bc_notifications_feed ON bc_notifications(user_id,id);
 CREATE INDEX IF NOT EXISTS bc_upi_review_queue ON bc_upi_claims(state,id);
 CREATE INDEX IF NOT EXISTS bc_upi_order_log ON bc_upi_audit(order_id,id);
 CREATE INDEX IF NOT EXISTS bc_variant_default ON product_variants(product_id,is_default,id);
 CREATE INDEX IF NOT EXISTS bc_user_orders ON orders(user_id,id);
 START TRANSACTION;
 INSERT INTO bc_people(user_id) SELECT u.id FROM users u LEFT JOIN bc_people p ON p.user_id=u.id WHERE p.user_id IS NULL;
 INSERT INTO bc_customer(user_id) SELECT u.id FROM users u LEFT JOIN bc_customer p ON p.user_id=u.id WHERE p.user_id IS NULL;
 INSERT INTO bc_user_preferences(user_id) SELECT u.id FROM users u LEFT JOIN bc_user_preferences p ON p.user_id=u.id WHERE p.user_id IS NULL;
 INSERT INTO bc_versions(version) SELECT 8 WHERE NOT EXISTS (SELECT 1 FROM bc_versions WHERE version=8);
 COMMIT;
END//
DELIMITER ;

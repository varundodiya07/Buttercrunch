<?php
/**
 * ButterCrunch Backward-Compatible Automatic Database Migration Engine
 */
if (!defined('BC_MIGRATED_VERSION')) {
    define('BC_MIGRATED_VERSION', 9);
}

function bc_col_exists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare(
        "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1"
    );
    $stmt->execute([$table, $column]);
    return (bool)$stmt->fetchColumn();
}

function bc_add_col(PDO $pdo, string $table, string $column, string $definition): void {
    if (!bc_col_exists($pdo, $table, $column)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function bc_run_migrations(PDO $pdo): void {
    if (session_status() === PHP_SESSION_ACTIVE && (int)($_SESSION['bc_schema_ok'] ?? 0) >= BC_MIGRATED_VERSION) {
        return;
    }
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS `bc_versions` (`version` INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $current = (int)($pdo->query("SELECT COALESCE(MAX(version), 0) FROM bc_versions")->fetchColumn() ?: 0);
        $needsAuthSchema = ($current < 9)
            || !bc_col_exists($pdo, 'admins', 'session_timeout_minutes')
            || !bc_col_exists($pdo, 'users', 'terms_accepted_at');
        if (!$needsAuthSchema && $current >= BC_MIGRATED_VERSION) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['bc_schema_ok'] = BC_MIGRATED_VERSION;
            }
            return;
        }

                if ($current < 2) {
        // Run base DDL file
        $sqlPath = __DIR__ . '/../database/migrations_v2.sql';
        if (is_file($sqlPath)) {
            $sql = preg_replace("/^\s*--[^\n]*/m", "", file_get_contents($sqlPath));
            $statements = array_filter(array_map('trim', preg_split('/;\s*[\r\n]+/', $sql)));
            foreach ($statements as $stmt) {
                if ($stmt !== '' && !str_starts_with($stmt, '--')) {
                    $pdo->exec($stmt);
                }
            }
        }

        // 1. Add non-destructive columns to products
        bc_add_col($pdo, 'products', 'sku', "VARCHAR(64) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'flavour', "VARCHAR(80) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'is_eggless', "TINYINT(1) NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'products', 'is_sugar_free', "TINYINT(1) NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'products', 'is_gluten_free', "TINYINT(1) NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'products', 'is_combo', "TINYINT(1) NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'products', 'is_family_pack', "TINYINT(1) NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'products', 'is_gift_hamper', "TINYINT(1) NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'products', 'allergens', "VARCHAR(255) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'storage_instructions', "VARCHAR(255) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'shelf_life', "VARCHAR(100) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'mfg_info', "VARCHAR(255) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'expiry_info', "VARCHAR(150) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'fssai_no', "VARCHAR(60) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'calories_kcal', "VARCHAR(40) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'protein_g', "VARCHAR(40) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'sugar_g', "VARCHAR(40) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'fat_g', "VARCHAR(40) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'carbs_g', "VARCHAR(40) DEFAULT NULL");
        bc_add_col($pdo, 'products', 'views_count', "INT NOT NULL DEFAULT 0");

        // Backfill missing SKUs safely
        $pdo->exec("UPDATE products SET sku = CONCAT('BC-CK-', LPAD(id, 4, '0')) WHERE sku IS NULL OR sku = ''");

        // 2. Add non-destructive columns to orders & bc_order_events
        bc_add_col($pdo, 'orders', 'delivery_type', "VARCHAR(30) DEFAULT 'standard'");
        bc_add_col($pdo, 'orders', 'shipping_fee', "DECIMAL(10,2) NOT NULL DEFAULT 0.00");
        bc_add_col($pdo, 'orders', 'gift_wrap_fee', "DECIMAL(10,2) NOT NULL DEFAULT 0.00");
        bc_add_col($pdo, 'orders', 'gift_message', "VARCHAR(255) DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'order_notes', "TEXT DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'coupon_code', "VARCHAR(50) DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'payment_status', "VARCHAR(30) NOT NULL DEFAULT 'Pending'");
        bc_add_col($pdo, 'orders', 'payment_reference', "VARCHAR(120) DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'tracking_number', "VARCHAR(80) DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'courier_name', "VARCHAR(80) DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'estimated_delivery', "DATE DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'cancel_reason', "VARCHAR(255) DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'idempotency_key', "VARCHAR(64) DEFAULT NULL");
        bc_add_col($pdo, 'orders', 'fulfillment_stage', "VARCHAR(40) DEFAULT 'Order Placed'");

        bc_add_col($pdo, 'bc_order_events', 'note', "VARCHAR(255) DEFAULT NULL");
        bc_add_col($pdo, 'bc_order_events', 'actor_type', "VARCHAR(20) DEFAULT 'system'");

        // 3. Add non-destructive columns to bc_addresses
        bc_add_col($pdo, 'bc_addresses', 'landmark', "VARCHAR(150) DEFAULT NULL");
        bc_add_col($pdo, 'bc_addresses', 'state', "VARCHAR(80) DEFAULT NULL");

        // 4. Add non-destructive columns to reviews
        bc_add_col($pdo, 'reviews', 'title', "VARCHAR(150) DEFAULT NULL");
        bc_add_col($pdo, 'reviews', 'photo', "VARCHAR(255) DEFAULT NULL");
        bc_add_col($pdo, 'reviews', 'verified_purchase', "TINYINT(1) NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'reviews', 'helpful_count', "INT NOT NULL DEFAULT 0");
        bc_add_col($pdo, 'reviews', 'admin_reply', "TEXT DEFAULT NULL");
        bc_add_col($pdo, 'reviews', 'admin_replied_at', "DATETIME DEFAULT NULL");
        bc_add_col($pdo, 'reviews', 'status', "ENUM('approved','hidden','flagged') NOT NULL DEFAULT 'approved'");
        bc_add_col($pdo, 'reviews', 'updated_at', "TIMESTAMP NULL DEFAULT NULL");

        // 5. Add non-destructive columns to bc_tickets
        bc_add_col($pdo, 'bc_tickets', 'ticket_number', "VARCHAR(32) DEFAULT NULL");
        bc_add_col($pdo, 'bc_tickets', 'order_id', "INT DEFAULT NULL");
        bc_add_col($pdo, 'bc_tickets', 'attachment', "VARCHAR(255) DEFAULT NULL");

        // 6. Seed default Store Settings (only if missing)
        $defaults = [
            'free_delivery_threshold' => '499',
            'standard_shipping_fee'   => '49',
            'express_shipping_enabled'=> '1',
            'express_shipping_fee'    => '99',
            'gift_wrap_fee'           => '35',
            'announcement_text'       => 'Free fresh delivery across India on orders ₹499+ · Baked in small batches with 100% creamery butter',
            'flash_sale_enabled'      => '0',
            'flash_sale_title'        => 'Golden Oven Flash Offer',
            'flash_sale_end'          => '',
            'payment_gateway_enabled' => '0',
            'payment_gateway_provider'=> 'razorpay',
            'payment_gateway_key_id'  => '',
            'monetary_rewards_enabled'=> '0',
            'points_per_100_inr'      => '5',
            'bakery_fssai'            => '',
            'bakery_whatsapp'         => '919725358466',
            'bakery_phone'            => '+91 9725358466',
            'bakery_email'            => 'support@buttercrunch.com',
            'bakery_address'          => 'Amrutkunj & Opera Place Society, Surat, Gujarat 394190',
            'section_visibility'      => json_encode([
                'hero' => 1, 'categories' => 1, 'flavours' => 1, 'budget' => 1,
                'bestsellers' => 1, 'trending' => 1, 'new_arrivals' => 1, 'featured' => 1,
                'offers' => 1, 'combos' => 1, 'family_packs' => 1, 'gift_hampers' => 1,
                'sugar_free' => 1, 'recently_viewed' => 1, 'recommended' => 1,
                'reviews' => 1, 'story' => 1, 'ingredients' => 1, 'faq' => 1, 'newsletter' => 1
            ])
        ];
        $setStmt = $pdo->prepare("INSERT IGNORE INTO bc_store_settings (setting_key, setting_value) VALUES (?, ?)");
        foreach ($defaults as $k => $v) {
            $setStmt->execute([$k, $v]);
        }

        // 7. Seed default Loyalty Tiers (Bronze -> Diamond) if empty
        if ((int)$pdo->query("SELECT COUNT(*) FROM bc_loyalty_tiers")->fetchColumn() === 0) {
            $tiers = [
                ['Bronze',   0,    5,  50,  'Earn 5 points per ₹100 spent & early access to seasonal batches.', '#B96B32', 1],
                ['Silver',   500,  7,  100, 'Earn 7 points per ₹100 + priority oven-fresh dispatch.', '#8D99AE', 2],
                ['Gold',     1500, 10, 200, 'Earn 10 points per ₹100 + birthday gift box eligibility.', '#F4B942', 3],
                ['Platinum', 3500, 12, 350, 'Earn 12 points per ₹100 + complimentary gift wrapping on request.', '#6C757D', 4],
                ['Diamond',  7000, 15, 500, 'Earn 15 points per ₹100 + concierge support & exclusive tasting tins.', '#321B14', 5],
            ];
            $tStmt = $pdo->prepare("INSERT INTO bc_loyalty_tiers (name, min_points, points_per_100, birthday_bonus, perks_text, badge_color, sort_order) VALUES (?,?,?,?,?,?,?)");
            foreach ($tiers as $t) {
                $tStmt->execute($t);
            }
        }

        // 8. Seed initial Hero Banners from existing uploaded images if empty
        if ((int)$pdo->query("SELECT COUNT(*) FROM bc_banners")->fetchColumn() === 0) {
            $bStmt = $pdo->prepare("INSERT INTO bc_banners (title, subtitle, badge_text, cta_text, cta_link, secondary_cta_text, secondary_cta_link, image, theme, sort_order, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,1)");
            $bStmt->execute([
                'Artisan Butter Biscuits, Baked to Golden Perfection.',
                'Crafted in small batches with pure creamery butter, slow-roasted nuts, and rich couverture chocolate.',
                'FRESH FROM THE OVEN',
                'Shop Now',
                'products.php',
                'Explore Collection',
                'products.php?featured=1',
                'prod_1786423271_110.webp',
                'warm',
                1
            ]);
            $bStmt->execute([
                'Velvety Dark Cocoa & Roasted Crunch.',
                'Discover our bestseller chocolate chip and classic golden cookies sealed in aroma-lock tins.',
                'SIGNATURE SERIES',
                'Shop Bestsellers',
                'products.php?best_seller=1',
                'View All Flavours',
                'products.php',
                'prod_1786422567_567.webp',
                'dark',
                2
            ]);
        }

        // 9. Seed serviceable Indian PIN codes if empty
        if ((int)$pdo->query("SELECT COUNT(*) FROM bc_pincodes")->fetchColumn() === 0) {
            $pins = [
                ['394190', 'Surat', 'Gujarat', 1, 1, 1, 1],
                ['395007', 'Surat', 'Gujarat', 1, 1, 1, 1],
                ['395001', 'Surat', 'Gujarat', 1, 1, 1, 1],
                ['380001', 'Ahmedabad', 'Gujarat', 2, 1, 1, 1],
                ['390001', 'Vadodara', 'Gujarat', 2, 1, 1, 1],
                ['400001', 'Mumbai', 'Maharashtra', 2, 1, 1, 1],
                ['411001', 'Pune', 'Maharashtra', 2, 1, 1, 1],
                ['110001', 'New Delhi', 'Delhi', 3, 1, 1, 1],
                ['560001', 'Bengaluru', 'Karnataka', 3, 1, 1, 1],
                ['600001', 'Chennai', 'Tamil Nadu', 4, 0, 1, 1],
                ['500001', 'Hyderabad', 'Telangana', 3, 1, 1, 1],
                ['700001', 'Kolkata', 'West Bengal', 4, 0, 1, 1],
                ['302001', 'Jaipur', 'Rajasthan', 3, 0, 1, 1],
            ];
            $pStmt = $pdo->prepare("INSERT IGNORE INTO bc_pincodes (pincode, city, state, delivery_days, express_available, cod_available, is_serviceable) VALUES (?,?,?,?,?,?,?)");
            foreach ($pins as $pin) {
                $pStmt->execute($pin);
            }
        }

        // 10. Ensure existing users have referral codes in bc_user_preferences
        $usersWithoutPrefs = $pdo->query("SELECT id, name FROM users WHERE id NOT IN (SELECT user_id FROM bc_user_preferences)")->fetchAll(PDO::FETCH_ASSOC);
        $prefStmt = $pdo->prepare("INSERT IGNORE INTO bc_user_preferences (user_id, referral_code) VALUES (?, ?)");
        foreach ($usersWithoutPrefs as $u) {
            $prefix = strtoupper(preg_replace('/[^A-Z]/', '', strtoupper($u['name'])));
            $prefix = substr($prefix ?: 'BC', 0, 4);
            $code = $prefix . str_pad((string)$u['id'], 3, '0', STR_PAD_LEFT) . strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
            $prefStmt->execute([$u['id'], $code]);
        }

        // 11. Backfill bc_order_events for historical orders that have no timeline events yet
        $ordersNoEvt = $pdo->query("SELECT id, order_status, created_at FROM orders WHERE id NOT IN (SELECT DISTINCT order_id FROM bc_order_events)")->fetchAll(PDO::FETCH_ASSOC);
        $evtStmt = $pdo->prepare("INSERT INTO bc_order_events (order_id, status, note, actor_type, created_at) VALUES (?, ?, ?, 'system', ?)");
        foreach ($ordersNoEvt as $ord) {
            $evtStmt->execute([$ord['id'], 'Order Placed', 'Order received by ButterCrunch Bakery', $ord['created_at']]);
            if ($ord['order_status'] !== 'Pending') {
                $evtStmt->execute([$ord['id'], $ord['order_status'], 'Recorded status: ' . $ord['order_status'], $ord['created_at']]);
            }
            $pdo->prepare("UPDATE orders SET fulfillment_stage = ? WHERE id = ?")->execute([
                $ord['order_status'] === 'Pending' ? 'Order Placed' : $ord['order_status'],
                $ord['id']
            ]);
        }

                }
        if ($current < 4) {
        $migration = file_get_contents(__DIR__.'/../database/migrations_v4.sql');
        if (!$migration) throw new RuntimeException('Missing store migration');
        foreach(explode(';',$migration) as $statement){
            if(trim($statement)!=='') $pdo->exec($statement);
        }
        }
        foreach (['standard_fee','express_fee','min_order','cod_limit'] as $field) {
            bc_add_col($pdo,'bc_pincodes',$field,'DECIMAL(10,2) DEFAULT NULL');
        }
        if ($current<6) {
            $sql=file_get_contents(__DIR__.'/../database/migrations_v6.sql');
            if (!$sql) throw new RuntimeException('Missing payment migration');
            $pdo->exec($sql);
        }
        if ($current < 9 || !bc_col_exists($pdo, 'admins', 'session_timeout_minutes') || !bc_col_exists($pdo, 'users', 'terms_accepted_at')) {
            $v8Statements = [
                "CREATE TABLE IF NOT EXISTS `bc_customer_remember_tokens` (
                    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT NOT NULL,
                    `selector` CHAR(24) NOT NULL,
                    `validator_hash` CHAR(64) NOT NULL,
                    `user_agent` VARCHAR(255) DEFAULT NULL,
                    `expires_at` DATETIME NOT NULL,
                    `last_used_at` DATETIME DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_crt_selector` (`selector`),
                    INDEX `ix_crt_user` (`user_id`, `expires_at`),
                    CONSTRAINT `fk_crt_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `bc_admin_identities` (
                    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT NOT NULL,
                    `provider` VARCHAR(30) NOT NULL DEFAULT 'google',
                    `provider_subject` VARCHAR(128) NOT NULL,
                    `provider_email` VARCHAR(160) DEFAULT NULL,
                    `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
                    `connected_at` DATETIME NOT NULL,
                    `last_login_at` DATETIME DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_admin_provider_subject` (`provider`, `provider_subject`),
                    UNIQUE KEY `uq_admin_one_provider` (`admin_id`, `provider`),
                    CONSTRAINT `fk_ai_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `bc_admin_sessions` (
                    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT NOT NULL,
                    `session_token_hash` CHAR(64) NOT NULL,
                    `auth_method` VARCHAR(32) NOT NULL DEFAULT 'password',
                    `device_id` BIGINT DEFAULT NULL,
                    `device_type` VARCHAR(30) NOT NULL DEFAULT 'Desktop',
                    `browser` VARCHAR(60) NOT NULL DEFAULT 'Unknown',
                    `os` VARCHAR(60) NOT NULL DEFAULT 'Unknown',
                    `ip_masked` VARCHAR(64) DEFAULT NULL,
                    `location_label` VARCHAR(120) DEFAULT NULL,
                    `user_agent` VARCHAR(255) DEFAULT NULL,
                    `logged_in_at` DATETIME NOT NULL,
                    `last_activity` DATETIME NOT NULL,
                    `revoked_at` DATETIME DEFAULT NULL,
                    `revoked_reason` VARCHAR(120) DEFAULT NULL,
                    UNIQUE KEY `uq_as_token` (`session_token_hash`),
                    INDEX `ix_as_admin` (`admin_id`, `revoked_at`, `last_activity`),
                    CONSTRAINT `fk_as_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `bc_admin_trusted_devices` (
                    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT NOT NULL,
                    `device_token_hash` CHAR(64) NOT NULL,
                    `nickname` VARCHAR(80) NOT NULL,
                    `device_type` VARCHAR(30) NOT NULL DEFAULT 'Desktop',
                    `browser` VARCHAR(60) NOT NULL DEFAULT 'Unknown',
                    `os` VARCHAR(60) NOT NULL DEFAULT 'Unknown',
                    `ip_masked` VARCHAR(64) DEFAULT NULL,
                    `first_seen_at` DATETIME NOT NULL,
                    `last_seen_at` DATETIME NOT NULL,
                    `revoked_at` DATETIME DEFAULT NULL,
                    UNIQUE KEY `uq_td_token` (`device_token_hash`),
                    INDEX `ix_td_admin` (`admin_id`, `revoked_at`),
                    CONSTRAINT `fk_td_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `bc_admin_security_events` (
                    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT DEFAULT NULL,
                    `event_type` VARCHAR(50) NOT NULL,
                    `auth_method` VARCHAR(32) DEFAULT NULL,
                    `status` ENUM('success','failure','info') NOT NULL DEFAULT 'info',
                    `ip_masked` VARCHAR(64) DEFAULT NULL,
                    `device_label` VARCHAR(120) DEFAULT NULL,
                    `details` VARCHAR(500) NOT NULL DEFAULT '',
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX `ix_ase_admin_time` (`admin_id`, `created_at`),
                    INDEX `ix_ase_type_status` (`event_type`, `status`, `created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `bc_admin_email_changes` (
                    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT NOT NULL,
                    `old_email` VARCHAR(160) NOT NULL,
                    `new_email` VARCHAR(160) NOT NULL,
                    `token_hash` CHAR(64) NOT NULL,
                    `expires_at` DATETIME NOT NULL,
                    `verified_at` DATETIME DEFAULT NULL,
                    `cancelled_at` DATETIME DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_aec_token` (`token_hash`),
                    INDEX `ix_aec_admin` (`admin_id`, `verified_at`, `expires_at`),
                    CONSTRAINT `fk_aec_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `bc_admin_password_resets` (
                    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                    `admin_id` INT NOT NULL,
                    `token_hash` CHAR(64) NOT NULL,
                    `expires_at` DATETIME NOT NULL,
                    `used_at` DATETIME DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_apr_token` (`token_hash`),
                    CONSTRAINT `fk_apr_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            ];
            foreach ($v8Statements as $stmt) {
                $pdo->exec($stmt);
            }
            bc_add_col($pdo, 'users', 'terms_accepted_at', "DATETIME DEFAULT NULL");
            bc_add_col($pdo, 'users', 'privacy_accepted_at', "DATETIME DEFAULT NULL");
            bc_add_col($pdo, 'users', 'email_verified', "TINYINT(1) NOT NULL DEFAULT 0");
            bc_add_col($pdo, 'users', 'email_verified_at', "DATETIME DEFAULT NULL");

            bc_add_col($pdo, 'admins', 'display_name', "VARCHAR(100) DEFAULT NULL");
            bc_add_col($pdo, 'admins', 'phone', "VARCHAR(25) DEFAULT NULL");
            bc_add_col($pdo, 'admins', 'job_title', "VARCHAR(100) DEFAULT NULL");
            bc_add_col($pdo, 'admins', 'timezone', "VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata'");
            bc_add_col($pdo, 'admins', 'email_verified', "TINYINT(1) NOT NULL DEFAULT 0");
            bc_add_col($pdo, 'admins', 'email_verified_at', "DATETIME DEFAULT NULL");
            bc_add_col($pdo, 'admins', 'password_changed_at', "DATETIME DEFAULT NULL");
            bc_add_col($pdo, 'admins', 'recovery_email', "VARCHAR(150) DEFAULT NULL");
            bc_add_col($pdo, 'admins', 'notify_new_device', "TINYINT(1) NOT NULL DEFAULT 1");
            bc_add_col($pdo, 'admins', 'notify_failed_logins', "TINYINT(1) NOT NULL DEFAULT 1");
            bc_add_col($pdo, 'admins', 'notify_security_changes', "TINYINT(1) NOT NULL DEFAULT 1");
            bc_add_col($pdo, 'admins', 'session_timeout_minutes', "INT NOT NULL DEFAULT 480");
            bc_add_col($pdo, 'admins', 'status', "VARCHAR(20) NOT NULL DEFAULT 'active'");
        }
        if(!bc_col_exists($pdo,'product_variants','stock') || !bc_col_exists($pdo,'order_items','variant_id')) throw new RuntimeException('Incomplete schema');
        $pdo->prepare("INSERT IGNORE INTO bc_versions (version) VALUES (?)")->execute([BC_MIGRATED_VERSION]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['bc_schema_ok'] = BC_MIGRATED_VERSION;
        }
    } catch (Throwable $e) {
        error_log("ButterCrunch migration failed: ".$e->getMessage()); http_response_code(503); exit("Store maintenance in progress.");
    }
}

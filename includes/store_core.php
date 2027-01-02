<?php
/**
 * ButterCrunch Customer Storefront Core Engine
 * Real DB-backed settings, cart sync, pricing, delivery PIN lookup, loyalty & tracking helpers.
 */

function bc_settings_all(): array {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    try {
        foreach (bcq("SELECT setting_key, setting_value FROM bc_store_settings")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {}
    return $cache;
}

function bc_setting(string $key, $default = '') {
    $all = bc_settings_all();
    return array_key_exists($key, $all) ? $all[$key] : $default;
}

function bc_section_visible(string $section): bool {
    static $vis = null;
    if ($vis === null) {
        $raw = bc_setting('section_visibility', '{}');
        $decoded = json_decode((string)$raw, true);
        $vis = is_array($decoded) ? $decoded : [];
    }
    if (!array_key_exists($section, $vis)) {
        return true;
    }
    return (bool)$vis[$section];
}

function bc_effective_price(array $p): float {
    $reg = (float)($p['price'] ?? 0);
    $disc = (float)($p['discount_price'] ?? 0);
    return ($disc > 0 && $disc < $reg) ? $disc : $reg;
}

function bc_discount_pct(array $p): int {
    $reg = (float)($p['price'] ?? 0);
    $eff = bc_effective_price($p);
    if ($reg <= 0 || $eff >= $reg) return 0;
    return (int)round((($reg - $eff) / $reg) * 100);
}

function bc_inr(float $amount): string {
    return (defined('CURRENCY') ? CURRENCY : '₹') . number_format($amount, 2);
}

function bc_image_url(?string $filename, string $fallback = 'assets/placeholder.svg'): string {
    static $cache = [];
    $key = (string)$filename . '|' . $fallback;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $file = basename((string)$filename);
    if ($file && $file !== 'default.jpg' && $file !== 'default-category.jpg' && $file !== 'default-avatar.png') {
        $path = __DIR__ . '/../uploads/' . $file;
        if (is_file($path)) {
            return $cache[$key] = 'uploads/' . rawurlencode($file);
        }
    }
    return $cache[$key] = $fallback;
}

function bc_is_video_file(?string $filename): bool {
    $ext = strtolower(pathinfo((string)$filename, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogv', 'ogg'], true);
}

function bc_gallery_list(array $product): array {
    $media = [];
    $primary = !empty($product['image']) ? $product['image'] : '';
    if ($primary) {
        $url = bc_image_url($primary);
        $media[] = ['type' => 'image', 'src' => $url, 'thumb' => $url];
    }
    if (!empty($product['gallery'])) {
        $raw = trim((string)$product['gallery']);
        $items = (str_starts_with($raw, '[') && str_ends_with($raw, ']'))
            ? (json_decode($raw, true) ?: [])
            : array_map('trim', explode(',', $raw));
        foreach ($items as $g) {
            if (!$g || $g === $primary) continue;
            $ext = strtolower(pathinfo($g, PATHINFO_EXTENSION));
            $url = bc_image_url($g);
            if (in_array($ext, ['mp4', 'webm', 'ogg', 'mov'], true)) {
                $media[] = ['type' => 'video', 'src' => $url, 'thumb' => bc_image_url($primary)];
            } else {
                $media[] = ['type' => 'image', 'src' => $url, 'thumb' => $url];
            }
        }
    }
    // Check product_images table as well
    try {
        foreach (bcq("SELECT image_url FROM product_images WHERE product_id = ?", [(int)$product['id']])->fetchAll(PDO::FETCH_COLUMN) as $pi) {
            $url = bc_image_url($pi);
            if ($url !== 'assets/placeholder.svg') {
                $media[] = ['type' => 'image', 'src' => $url, 'thumb' => $url];
            }
        }
    } catch (Throwable $e) {}

    if (!empty($product['video'])) {
        $v = trim((string)$product['video']);
        $ext = strtolower(pathinfo($v, PATHINFO_EXTENSION));
        if (in_array($ext, ['mp4', 'webm', 'ogg', 'mov'], true)) {
            $vSrc = str_starts_with($v, 'http') ? $v : bc_image_url($v);
            $media[] = ['type' => 'video', 'src' => $vSrc, 'thumb' => bc_image_url($primary)];
        } elseif (str_contains($v, 'youtube.com') || str_contains($v, 'youtu.be')) {
            if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $v, $m)) {
                $media[] = [
                    'type' => 'iframe',
                    'src' => 'https://www.youtube.com/embed/' . $m[1] . '?autoplay=1&rel=0',
                    'thumb' => 'https://img.youtube.com/vi/' . $m[1] . '/mqdefault.jpg'
                ];
            }
        }
    }
    if (!$media) {
        $media[] = ['type' => 'image', 'src' => 'assets/placeholder.svg', 'thumb' => 'assets/placeholder.svg'];
    }
    return $media;
}

/**
 * Check Indian PIN code serviceability & ETA from bc_pincodes
 */
function bc_check_pincode(string $pin): array {
    $pin = trim($pin);
    if (!preg_match('/^[1-9][0-9]{5}$/', $pin)) {
        return ['valid' => false, 'serviceable' => false, 'message' => 'Enter a valid 6-digit Indian PIN code.'];
    }
    try {
        $row = bcq("SELECT * FROM bc_pincodes WHERE pincode = ? LIMIT 1", [$pin])->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if (!(int)$row['is_serviceable']) {
                return ['valid' => true, 'serviceable' => false, 'pincode' => $pin, 'message' => "Sorry, delivery to {$pin} ({$row['city']}) is currently paused."];
            }
            $days = max(1, (int)$row['delivery_days']);
            $eta = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->modify("+{$days} days")->format('D, d M Y');
            return [
                'valid' => true,
                'serviceable' => true,
                'pincode' => $pin,
                'city' => $row['city'],
                'state' => $row['state'],
                'delivery_days' => $days,
                'standard_fee'=>$row['standard_fee']??null,
                'express_fee'=>$row['express_fee']??null,
                'min_order'=>$row['min_order']??null,
                'cod_limit'=>$row['cod_limit']??null,
                'eta' => $eta,
                'express_available' => (bool)$row['express_available'],
                'cod_available' => (bool)$row['cod_available'],
                'message' => "Delivers to {$row['city']}, {$row['state']} by {$eta}"
            ];
        }
    } catch (Throwable $e) {}

    return ["valid"=>true,"serviceable"=>false,"pincode"=>$pin,"message"=>"Delivery for this PIN is not confirmed. Contact the store."];
}

/**
 * Persistent Cart Sync & Guest Cart Merging
 */
function bc_cart_key(int $productId, int $variantId = 0): string {
    return $variantId > 0 ? "{$productId}:{$variantId}" : (string)$productId;
}

function bc_parse_cart_key($key): array {
    $parts = explode(':', (string)$key);
    return [(int)($parts[0] ?? 0), (int)($parts[1] ?? 0)];
}

function bc_cart_load_from_db(int $userId): void {
    if ($userId <= 0) return;
    try {
        $rows = bcq("SELECT ci.*, p.name, p.image, p.weight, p.price, p.discount_price, p.stock
                     FROM bc_cart_items ci
                     JOIN products p ON p.id = ci.product_id
                     WHERE ci.user_id = ?", [$userId])->fetchAll(PDO::FETCH_ASSOC);
        $cart = [];
        foreach ($rows as $r) {
            $pid = (int)$r['product_id'];
            $vid = (int)$r['variant_id'];
            $price = bc_effective_price($r);
            $weight = $r['weight'];
            $variantLabel = '';
            $stock = (int)$r['stock'];
            if ($vid > 0) {
                $v = bcq("SELECT * FROM product_variants WHERE id = ? AND product_id = ?", [$vid, $pid])->fetch(PDO::FETCH_ASSOC);
                if ($v) {
                    $price = bc_effective_price($v);
                    $weight = $v['weight'];
                    $variantLabel = $v['label'];
                    $stock = (int)$v['stock'];
                }
            }
            $k = bc_cart_key($pid, $vid);
            $cart[$k] = [
                'id' => $pid,
                'variant_id' => $vid,
                'variant_label' => $variantLabel,
                'name' => $r['name'],
                'price' => $price,
                'mrp' => (float)$r['price'],
                'weight' => $weight,
                'image' => $r['image'],
                'quantity' => min(max(1, (int)$r['quantity']), max(1, $stock)),
                'selected' => (bool)$r['selected'],
                'unit_price_at_add' => (float)$r['unit_price'],
                'gift_wrap' => (bool)$r['gift_wrap'],
                'gift_message' => $r['gift_message'] ?? ''
            ];
        }
        $_SESSION['cart'] = $cart;
    } catch (Throwable $e) {}
}

function bc_cart_merge_on_login(int $userId): void {
    if ($userId <= 0) return;
    $guestCart = $_SESSION['cart'] ?? [];
    try {
        foreach ($guestCart as $key => $item) {
            [$pid, $vid] = bc_parse_cart_key($key);
            if ($pid <= 0) $pid = (int)($item['id'] ?? 0);
            $vid = (int)($item['variant_id'] ?? $vid);
            if ($pid <= 0) continue;
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $price = (float)($item['price'] ?? 0);
            $prod = bcq("SELECT stock, price, discount_price FROM products WHERE id = ?", [$pid])->fetch(PDO::FETCH_ASSOC);
            if (!$prod || (int)$prod['stock'] <= 0) continue;
            $currPrice = bc_effective_price($prod);
            $existing = bcq("SELECT id, quantity FROM bc_cart_items WHERE user_id = ? AND product_id = ? AND variant_id = ?", [$userId, $pid, $vid])->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $newQty = min((int)$prod['stock'], (int)$existing['quantity'] + $qty);
                bcq("UPDATE bc_cart_items SET quantity = ?, selected = 1 WHERE id = ?", [$newQty, $existing['id']]);
            } else {
                bcq("INSERT INTO bc_cart_items (user_id, product_id, variant_id, quantity, selected, unit_price) VALUES (?,?,?,?,1,?)", [
                    $userId, $pid, $vid, min((int)$prod['stock'], $qty), $price ?: $currPrice
                ]);
            }
        }
        bc_cart_load_from_db($userId);
    } catch (Throwable $e) {}
}

function bc_cart_persist_item(int $userId, int $pid, int $vid, int $qty, float $price, bool $selected = true): void {
    global $pdo;
    if ($userId <= 0) return;
    try {
        bcq("INSERT INTO bc_cart_items (user_id, product_id, variant_id, quantity, selected, unit_price)
             VALUES (?,?,?,?,?,?)
             " . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? 'ON CONFLICT (user_id, product_id, variant_id) DO UPDATE SET quantity=EXCLUDED.quantity, selected=EXCLUDED.selected' : 'ON DUPLICATE KEY UPDATE quantity=VALUES(quantity), selected=VALUES(selected)'),
            [$userId, $pid, $vid, $qty, $selected ? 1 : 0, $price]
        );
    } catch (Throwable $e) {}
}

function bc_cart_remove_item(int $userId, int $pid, int $vid = 0): void {
    if ($userId <= 0) return;
    try {
        bcq("DELETE FROM bc_cart_items WHERE user_id = ? AND product_id = ? AND variant_id = ?", [$userId, $pid, $vid]);
    } catch (Throwable $e) {}
}

/**
 * Full server-side cart calculation with live DB prices, stock, price-change detection, coupons & shipping
 */
function bc_delivery_error(array $area,array $bag,string $type): string {
    if (!$area['serviceable']) return $area['message'];
    if (!$area['cod_available']) return 'Cash on delivery is unavailable for this PIN.';
    if ($type==='express' && (!$area['express_available'] || !$bag['express_enabled'])) return 'Please choose standard delivery for this PIN.';
    if ($bag['subtotal'] < (float)$area['min_order']) return 'Minimum item subtotal for this PIN is ₹'.number_format($area['min_order'],2).'.';
    if ($area['cod_limit']!==null && $bag['grand_total'] > (float)$area['cod_limit']) return 'COD maximum for this PIN is ₹'.number_format($area['cod_limit'],2).' including fees.';
    return '';
}

function bc_cart_details(string $deliveryType = 'standard', ?array $area=null): array {
    $area ??= bc_check_pincode($_SESSION['delivery_pincode']['pincode']??'');
    $rawCart = $_SESSION['cart'] ?? [];
    $items = [];
    $selectedSubtotal = 0.0;
    $mrpTotal = 0.0;
    $totalCount = 0;
    $selectedCount = 0;
    $priceChanges = [];
    $stockAlerts = [];
    $giftWrap = !empty($_SESSION['cart_gift_wrap']);

    foreach ($rawCart as $key => $entry) {
        [$pid, $vid] = bc_parse_cart_key($key);
        if ($pid <= 0) $pid = (int)($entry['id'] ?? 0);
        $vid = (int)($entry['variant_id'] ?? $vid);
        if ($pid <= 0) continue;

        $p = bcq("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ? LIMIT 1", [$pid])->fetch(PDO::FETCH_ASSOC);
        if (!$p) {
            unset($_SESSION['cart'][$key]);
            continue;
        }
        $livePrice = bc_effective_price($p);
        $liveMrp = (float)$p['price'];
        $liveStock = (int)$p['stock'];
        $weight = $p['weight'];
        $variantLabel = '';

        if ($vid > 0) {
            $v = bcq("SELECT * FROM product_variants WHERE id = ? AND product_id = ? LIMIT 1", [$vid, $pid])->fetch(PDO::FETCH_ASSOC);
            if ($v) {
                $livePrice = bc_effective_price($v);
                $liveMrp = (float)$v['price'];
                $liveStock = min($liveStock,(int)$v["stock"]);
                $weight = $v['weight'];
                $variantLabel = $v['label'];
            }
        }

        $liveStock = ($vid > 0 && !$v) ? 0 : $liveStock;
        $oldPrice = (float)($entry['price'] ?? $livePrice);
        if (abs($oldPrice - $livePrice) > 0.01) {
            $priceChanges[] = [
                'name' => $p['name'],
                'old' => $oldPrice,
                'new' => $livePrice
            ];
            $_SESSION['cart'][$key]['price'] = $livePrice;
        }

        $qty = max(1, (int)($entry['quantity'] ?? 1));
        if ($liveStock <= 0) {
            $stockAlerts[] = "{$p['name']} is currently out of stock.";
        } elseif ($qty > $liveStock) {
            $qty = $liveStock;
            $_SESSION['cart'][$key]['quantity'] = $qty;
            $stockAlerts[] = "Quantity for {$p['name']} adjusted to available stock ({$liveStock}).";
        }

        $selected = !isset($entry['selected']) || (bool)$entry['selected'];
        $lineTotal = $livePrice * $qty;
        $lineMrp = $liveMrp * $qty;

        $totalCount += $qty;
        if ($selected && $liveStock > 0) {
            $selectedSubtotal += $lineTotal;
            $mrpTotal += $lineMrp;
            $selectedCount += $qty;
        }

        $items[$key] = [
            'key' => $key,
            'id' => $pid,
            'variant_id' => $vid,
            'variant_label' => $variantLabel,
            'name' => $p['name'],
            'slug' => $p['slug'],
            'category_name' => $p['category_name'] ?? 'Cookies',
            'image' => $p['image'],
            'weight' => $weight,
            'mrp' => $liveMrp,
            'price' => $livePrice,
            'stock' => $liveStock,
            'quantity' => $qty,
            'selected' => $selected,
            'line_total' => $lineTotal,
            'line_savings' => max(0, $lineMrp - $lineTotal),
        ];
    }

    $freeThreshold = (float)bc_setting('free_delivery_threshold', 499);
    $stdFee = (float)($area['standard_fee']??bc_setting('standard_shipping_fee', 49));
    $expFee = (float)($area['express_fee']??bc_setting('express_shipping_fee', 99));
    $expEnabled = (bool)(int)bc_setting('express_shipping_enabled', 1);
    $giftFeeUnit = (float)bc_setting('gift_wrap_fee', 35);

    // Coupon validation
    $discount = 0.0;
    $couponCode = $_SESSION['coupon_code'] ?? '';
    $couponInfo = null;
    if ($couponCode !== '' && $selectedSubtotal > 0) {
        $coupon = bcq("SELECT * FROM coupons WHERE code = ? AND status = 'active' AND expiry_date >= CURRENT_DATE LIMIT 1", [$couponCode])->fetch(PDO::FETCH_ASSOC);
        if ($coupon && $selectedSubtotal >= (float)$coupon['min_order_amount']) {
            $pct = min(100, max(0, (float)$coupon['discount_percentage']));
            $discount = round(($selectedSubtotal * $pct) / 100, 2);
            $_SESSION['coupon_discount'] = $discount;
            $couponInfo = $coupon;
        } else {
            unset($_SESSION['coupon_code'], $_SESSION['coupon_discount']);
            $couponCode = '';
        }
    }

    $shippingFee = 0.0;
    if ($selectedSubtotal > 0) {
        if ($deliveryType === 'express' && $expEnabled) {
            $shippingFee = $expFee;
        } else {
            $shippingFee = ($selectedSubtotal >= $freeThreshold) ? 0.0 : $stdFee;
        }
    }

    $giftWrapFee = ($giftWrap && $selectedCount > 0) ? $giftFeeUnit : 0.0;
    $grandTotal = max(0, round($selectedSubtotal - $discount + $shippingFee + $giftWrapFee, 2));
    $productSavings = max(0, round($mrpTotal - $selectedSubtotal, 2));
    $totalSavings = round($productSavings + $discount + ($selectedSubtotal >= $freeThreshold && $deliveryType === 'standard' ? $stdFee : 0), 2);

    // Find best eligible coupon suggestion
    $bestCoupon = null;
    try {
        $activeCoupons = bcq("SELECT * FROM coupons WHERE status='active' AND expiry_date >= CURRENT_DATE ORDER BY discount_percentage DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($activeCoupons as $c) {
            if ($selectedSubtotal >= (float)$c['min_order_amount']) {
                $potDisc = round(($selectedSubtotal * (float)$c['discount_percentage']) / 100, 2);
                if (!$bestCoupon || $potDisc > $bestCoupon['potential_discount']) {
                    $c['potential_discount'] = $potDisc;
                    $bestCoupon = $c;
                }
            }
        }
    } catch (Throwable $e) {}

    return [
        'items' => $items,
        'total_count' => $totalCount,
        'selected_count' => $selectedCount,
        'subtotal' => round($selectedSubtotal, 2),
        'mrp_total' => round($mrpTotal, 2),
        'product_savings' => $productSavings,
        'discount' => $discount,
        'coupon_code' => $couponCode,
        'coupon' => $couponInfo,
        'best_coupon' => $bestCoupon,
        'free_threshold' => $freeThreshold,
        'remaining_for_free' => max(0, round($freeThreshold - $selectedSubtotal, 2)),
        'free_progress' => $freeThreshold > 0 ? min(100, round(($selectedSubtotal / $freeThreshold) * 100)) : 100,
        'standard_fee' => $stdFee,
        'express_fee' => $expFee,
        'express_enabled' => $expEnabled,
        'shipping_fee' => $shippingFee,
        'gift_wrap' => $giftWrap,
        'gift_wrap_fee' => $giftWrapFee,
        'gift_message' => $_SESSION['cart_gift_message'] ?? '',
        'grand_total' => $grandTotal,
        'total_savings' => $totalSavings,
        'price_changes' => $priceChanges,
        'stock_alerts' => $stockAlerts,
    ];
}

/**
 * Recently viewed tracking (DB + Session)
 */
function bc_track_recent_view(int $productId): void {
    if ($productId <= 0) return;
    $recent = $_SESSION['recent_products'] ?? [];
    $recent = array_values(array_unique(array_merge([$productId], array_map('intval', $recent))));
    $_SESSION['recent_products'] = array_slice($recent, 0, 12);

    try {
        bcq("UPDATE products SET views_count = views_count + 1 WHERE id = ?", [$productId]);
        $uid = is_logged_in() ? (int)$_SESSION['user_id'] : null;
        $sid = session_id() ?: 'guest';
        bcq("DELETE FROM bc_recently_viewed WHERE product_id = ? AND ((user_id IS NOT NULL AND user_id = ?) OR session_id = ?)", [$productId, $uid ?? 0, $sid]);
        bcq("INSERT INTO bc_recently_viewed (user_id, session_id, product_id) VALUES (?, ?, ?)", [$uid, $sid, $productId]);
    } catch (Throwable $e) {}
}

function bc_get_recent_products(int $limit = 6, int $excludeId = 0): array {
    $ids = array_map('intval', $_SESSION['recent_products'] ?? []);
    if (is_logged_in()) {
        try {
            $dbIds = bcq("SELECT product_id FROM bc_recently_viewed WHERE user_id = ? ORDER BY viewed_at DESC LIMIT 12", [(int)$_SESSION['user_id']])->fetchAll(PDO::FETCH_COLUMN);
            $ids = array_values(array_unique(array_merge($ids, array_map('intval', $dbIds))));
        } catch (Throwable $e) {}
    }
    $ids = array_values(array_filter($ids, fn($id) => $id > 0 && $id !== $excludeId));
    $ids = array_slice($ids, 0, $limit);
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $orderField = 'CASE p.id ' . implode(' ', array_map(fn($id, $index) => 'WHEN ' . $id . ' THEN ' . $index, $ids, array_keys($ids))) . ' END';
    return bcq("SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
                (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
                FROM products p LEFT JOIN categories c ON c.id=p.category_id
                WHERE p.id IN ($ph) ORDER BY $orderField", $ids)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Loyalty & Membership status for a customer
 */
function bc_user_loyalty(int $userId): array {
    try {
        $totalPoints = (int)bcq("SELECT COALESCE(SUM(points), 0) FROM bc_loyalty_points WHERE user_id = ? AND (expires_at IS NULL OR expires_at >= CURRENT_DATE)", [$userId])->fetchColumn();
        $tiers = bcq("SELECT * FROM bc_loyalty_tiers ORDER BY min_points ASC")->fetchAll(PDO::FETCH_ASSOC);
        $current = $tiers[0] ?? ['name' => 'Bronze', 'min_points' => 0, 'points_per_100' => 5, 'perks_text' => '', 'badge_color' => '#B96B32'];
        $next = null;
        foreach ($tiers as $t) {
            if ($totalPoints >= (int)$t['min_points']) {
                $current = $t;
            } elseif ($next === null) {
                $next = $t;
            }
        }
        $progress = 100;
        $pointsToNext = 0;
        if ($next) {
            $span = max(1, (int)$next['min_points'] - (int)$current['min_points']);
            $progress = min(100, max(0, (int)round((($totalPoints - (int)$current['min_points']) / $span) * 100)));
            $pointsToNext = max(0, (int)$next['min_points'] - $totalPoints);
        }
        return [
            'points' => max(0, $totalPoints),
            'tier' => $current,
            'next_tier' => $next,
            'progress' => $progress,
            'points_to_next' => $pointsToNext,
            'all_tiers' => $tiers,
            'monetary_enabled' => (bool)(int)bc_setting('monetary_rewards_enabled', 0),
        ];
    } catch (Throwable $e) {
        return ['points' => 0, 'tier' => ['name' => 'Bronze', 'min_points' => 0, 'points_per_100' => 5, 'perks_text' => '', 'badge_color' => '#B96B32'], 'next_tier' => null, 'progress' => 100, 'points_to_next' => 0, 'all_tiers' => [], 'monetary_enabled' => false];
    }
}

/**
 * Push notification to customer
 */
function bc_notify_user(int $userId, string $title, string $body, string $link = 'account.php'): void {
    try {
        bcq("INSERT INTO bc_notifications (user_id, title, body, link) VALUES (?,?,?,?)", [$userId, $title, $body, $link]);
    } catch (Throwable $e) {}
}

/**
 * Record active session for logged-in customer
 */
function bc_record_session(int $userId): void {
    global $pdo;
    if ($userId <= 0) return;
    try {
        $sid = session_id();
        if (!$sid) return;
        if (($_SESSION["active_bc_sid"] ?? null) === $sid) {
            if ((int)($_SESSION['bc_sess_ping'] ?? 0) > time() - 60) {
                return;
            }
            if (!bcq("SELECT id FROM bc_user_sessions WHERE user_id=? AND session_id=?", [$userId, $sid])->fetchColumn()) {
                unset($_SESSION["user_id"], $_SESSION["user_name"], $_SESSION["user_email"], $_SESSION["cart"], $_SESSION["bc_cart_synced"], $_SESSION["active_bc_sid"], $_SESSION["bc_sess_ping"], $_SESSION["checkout_idempotency"], $_SESSION["bc_rev"]);
                session_regenerate_id(true);
                return;
            }
        }
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Browser'), 0, 250);
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 60);
        bcq("INSERT INTO bc_user_sessions (user_id, session_id, user_agent, ip_address, last_active)
             VALUES (?,?,?,?,NOW())
             " . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' ON CONFLICT (user_id, session_id) DO UPDATE SET user_agent=EXCLUDED.user_agent, ip_address=EXCLUDED.ip_address, last_active=NOW()' : ' ON DUPLICATE KEY UPDATE user_agent=VALUES(user_agent), ip_address=VALUES(ip_address), last_active=NOW()'),
            [$userId, $sid, $ua, $ip]
        );
        $_SESSION["active_bc_sid"] = $sid;
        $_SESSION['bc_sess_ping'] = time();
    } catch (Throwable $e) {}
}

/**
 * Render a unified, rich ButterCrunch product card
 */
function bc_render_product_card(array $p, array $wishlistIds = []): void {
    $id = (int)$p['id'];
    $url = 'product-details.php?id=' . $id;
    $eff = bc_effective_price($p);
    $reg = (float)$p['price'];
    $pct = bc_discount_pct($p);
    $stock = (int)$p['stock'];
    $img = bc_image_url($p['image'] ?? '');
    $hoverImg = '';
    if (!empty($p['gallery'])) {
        $raw = trim((string)$p['gallery']);
        $gal = (str_starts_with($raw, '[')) ? (json_decode($raw, true) ?: []) : array_map('trim', explode(',', $raw));
        foreach ($gal as $g) {
            $ext = strtolower(pathinfo((string)$g, PATHINFO_EXTENSION));
            if ($g && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $candidate = bc_image_url($g);
                if ($candidate !== 'assets/placeholder.svg' && $candidate !== $img) {
                    $hoverImg = $candidate;
                    break;
                }
            }
        }
    }
    $avgRating = isset($p['avg_rating']) ? (float)$p['avg_rating'] : (isset($p['stars']) ? (float)$p['stars'] : 0);
    $revCount = (int)($p['review_count'] ?? 0);
    $saved = in_array($id, $wishlistIds, true);
    ?>
    <article class="bc-card" data-product-id="<?= $id ?>">
        <div class="bc-card-media">
            <a href="<?= $url ?>" class="bc-card-img-link" aria-label="<?= sanitize($p['name']) ?>">
                <img loading="lazy" decoding="async" src="<?= $img ?>" alt="<?= sanitize($p['name']) ?>" class="bc-img-primary">
                <?php if ($hoverImg): ?>
                    <img loading="lazy" decoding="async" src="<?= $hoverImg ?>" alt="<?= sanitize($p['name']) ?> alternate view" class="bc-img-hover">
                <?php endif; ?>
            </a>

            <div class="bc-card-badges">
                <?php if ($pct > 0): ?>
                    <span class="bc-badge bc-badge-sale">-<?= $pct ?>%</span>
                <?php endif; ?>
                <?php if (!empty($p['best_seller'])): ?>
                    <span class="bc-badge bc-badge-gold">Bestseller</span>
                <?php elseif (!empty($p['featured'])): ?>
                    <span class="bc-badge bc-badge-dark">Chef's Pick</span>
                <?php endif; ?>
                <?php if (!empty($p['is_sugar_free'])): ?>
                    <span class="bc-badge bc-badge-green">Sugar-Free</span>
                <?php endif; ?>
            </div>

            <div class="bc-card-actions-top">
                <button type="button"
                        class="bc-icon-pill bc-wish-btn <?= $saved ? 'is-saved' : '' ?>"
                        data-wish-id="<?= $id ?>"
                        onclick="bcToggleWishlist(<?= $id ?>, this)"
                        aria-label="<?= $saved ? 'Remove from wishlist' : 'Add to wishlist' ?>"
                        aria-pressed="<?= $saved ? 'true' : 'false' ?>"
                        title="<?= $saved ? 'Saved in Wishlist' : 'Save to Wishlist' ?>">
                    <i class="<?= $saved ? 'fas' : 'far' ?> fa-heart"></i>
                </button>
                <button type="button"
                        class="bc-icon-pill bc-qv-btn"
                        onclick="bcQuickView(<?= $id ?>)"
                        aria-label="Quick view <?= sanitize($p['name']) ?>"
                        title="Quick View">
                    <i class="far fa-eye"></i>
                </button>
                <button type="button"
                        class="bc-icon-pill bc-cmp-btn"
                        onclick="bcToggleCompare(<?= $id ?>, '<?= sanitize(addslashes($p['name'])) ?>')"
                        aria-label="Compare <?= sanitize($p['name']) ?>"
                        title="Compare">
                    <i class="fas fa-scale-balanced"></i>
                </button>
            </div>

            <?php if ($stock <= 0): ?>
                <div class="bc-soldout-ribbon">Out of Stock</div>
            <?php elseif ($stock <= 5): ?>
                <div class="bc-lowstock-pill">Only <?= $stock ?> left</div>
            <?php endif; ?>
        </div>

        <div class="bc-card-body">
            <div class="bc-card-meta">
                <span class="bc-cat-tag"><?= sanitize($p['category_name'] ?? 'Artisan Cookie') ?></span>
                <span class="bc-weight-tag"><?= sanitize($p['weight'] ?? '250g') ?></span>
            </div>

            <h3 class="bc-card-title">
                <a href="<?= $url ?>"><?= sanitize($p['name']) ?></a>
            </h3>

            <?php if (!empty($p['flavour'])): ?>
                <div class="bc-flavour-line"><?= sanitize($p['flavour']) ?></div>
            <?php endif; ?>

            <div class="bc-card-rating">
                <?php if ($revCount > 0): ?>
                    <span class="bc-stars"><i class="fas fa-star"></i> <?= number_format($avgRating, 1) ?></span>
                    <span class="bc-rev-cnt">(<?= $revCount ?>)</span>
                <?php else: ?>
                    <span class="bc-diet-dot"><?= !empty($p["eggless_verified"]) && !empty($p["is_eggless"]) ? "Eggless" : "No reviews yet" ?></span>
                <?php endif; ?>
            </div>

            <div class="bc-card-footer">
                <div class="bc-price-wrap">
                    <span class="bc-price-now"><?= CURRENCY . number_format($eff, 2) ?></span>
                    <?php if ($pct > 0): ?>
                        <span class="bc-price-mrp"><?= CURRENCY . number_format($reg, 2) ?></span>
                    <?php endif; ?>
                </div>
                <div class="bc-card-cta-group">
                    <?php if ($stock > 0): ?>
                        <button type="button" class="bc-btn-add" onclick="bcAddToCart(<?= $id ?>, 1, 0, this)">
                            <i class="fas fa-bag-shopping"></i> <span>Add</span>
                        </button>
                        <button type="button" class="bc-btn-buynow" onclick="bcBuyNow(<?= $id ?>)" title="Buy Now">
                            <i class="fas fa-bolt"></i>
                        </button>
                    <?php else: ?>
                        <button type="button" class="bc-btn-add" disabled>Sold Out</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </article>
    <?php
}

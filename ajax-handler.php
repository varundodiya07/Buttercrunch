<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/store.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_REQUEST['action'] ?? '';
$uid = is_logged_in() ? (int)$_SESSION['user_id'] : 0;

function ajax_require_csrf(): void {
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($_SERVER["REQUEST_METHOD"]!=="POST" || !is_string($token) || !verify_csrf($token)) {
        echo json_encode(['status' => 'error', 'message' => 'Session expired. Please refresh the page.']);
        exit;
    }
}

switch ($action) {

    case 'search_suggestions':
        $trending = [];
        try {
            $trending = bcq("SELECT query FROM bc_search_logs WHERE results_count > 0 GROUP BY query ORDER BY COUNT(*) DESC LIMIT 6")->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {}
        if (count($trending) < 4) {
            $fallback = bcq("SELECT name FROM products WHERE stock > 0 ORDER BY best_seller DESC, views_count DESC LIMIT 6")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($fallback as $fn) {
                if (!in_array($fn, $trending, true)) $trending[] = $fn;
            }
        }
        echo json_encode(['status' => 'success', 'trending' => array_slice($trending, 0, 6)]);
        exit;

    case 'search_products':
    case 'search':
        $rawQuery = trim((string)($_GET['q'] ?? ''));
        if ($rawQuery === '') {
            echo json_encode(['status' => 'success', 'products' => [], 'results' => [], 'count' => 0]);
            exit;
        }
        try {
            $term = '%' . mb_strtolower($rawQuery) . '%';
            $lower = mb_strtolower($rawQuery);
            $stmt = $pdo->prepare("
                SELECT p.id, p.name, p.slug, p.price, p.discount_price, p.image, p.weight, p.stock, c.name AS category
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE LOWER(p.name) LIKE ?
                   OR LOWER(COALESCE(p.description, '')) LIKE ?
                   OR LOWER(COALESCE(p.ingredients, '')) LIKE ?
                   OR LOWER(COALESCE(p.flavour, '')) LIKE ?
                   OR LOWER(COALESCE(c.name, '')) LIKE ?
                ORDER BY
                  CASE
                    WHEN LOWER(p.name) = ? THEN 1
                    WHEN LOWER(p.name) LIKE ? THEN 2
                    WHEN LOWER(p.name) LIKE ? THEN 3
                    ELSE 4
                  END,
                  p.best_seller DESC, p.id DESC
                LIMIT 8
            ");
            $stmt->execute([$term, $term, $term, $term, $term, $lower, $lower . '%', '%' . $lower . '%']);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($results as &$r) {
                $r['final_price'] = bc_effective_price($r);
                $r['price'] = $r['final_price'];
                $r['image_url'] = bc_image_url($r['image']);
            }
            unset($r);

            // Log search for real trending analytics
            if (mb_strlen($rawQuery) >= 3) {
                try {
                    bcq("INSERT INTO bc_search_logs (query, results_count, user_id) VALUES (?,?,?)", [
                        substr($rawQuery, 0, 100), count($results), $uid ?: null
                    ]);
                } catch (Throwable $e) {}
            }

            // Typo suggestion using Levenshtein on real product names if no exact matches
            $didYouMean = null;
            if (!$results && mb_strlen($rawQuery) >= 3) {
                $names = bcq("SELECT name FROM products")->fetchAll(PDO::FETCH_COLUMN);
                $bestDist = 999;
                foreach ($names as $cand) {
                    $words = preg_split('/\s+/', mb_strtolower($cand));
                    foreach (array_merge([mb_strtolower($cand)], $words) as $w) {
                        if (strlen($w) < 3) continue;
                        $d = levenshtein($lower, $w);
                        if ($d > 0 && $d <= 3 && $d < $bestDist) {
                            $bestDist = $d;
                            $didYouMean = $cand;
                        }
                    }
                }
            }

            echo json_encode([
                'status' => 'success',
                'query' => $rawQuery,
                'count' => count($results),
                'results' => $results,
                'products' => $results,
                'did_you_mean' => $didYouMean
            ]);
        } catch (Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => 'Search failed.']);
        }
        exit;

    case 'filter_catalog':
        try {
            $q = trim((string)($_GET['search'] ?? ''));
            $category = trim((string)($_GET['category'] ?? ''));
            $flavour = trim((string)($_GET['flavour'] ?? ''));
            $weight = trim((string)($_GET['weight'] ?? ''));
            $ingredient = trim((string)($_GET['ingredient'] ?? ''));
            $sort = $_GET['sort'] ?? 'popularity';
            $min = filter_var($_GET['min'] ?? '', FILTER_VALIDATE_FLOAT);
            $max = filter_var($_GET['max'] ?? '', FILTER_VALIDATE_FLOAT);
            $minRating = filter_var($_GET['rating'] ?? '', FILTER_VALIDATE_FLOAT);
            $minDisc = filter_var($_GET['discount'] ?? '', FILTER_VALIDATE_INT);
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = 12;
            $offset = ($page - 1) * $perPage;

            $where = ['1=1'];
            $args = [];

            if ($q !== '') {
                $where[] = "(p.name LIKE ? OR p.description LIKE ? OR p.ingredients LIKE ? OR COALESCE(p.flavour,'') LIKE ? OR c.name LIKE ?)";
                array_push($args, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
            }
            if ($category !== '') {
                $where[] = "c.slug = ?";
                $args[] = $category;
            }
            if ($flavour !== '') {
                $where[] = "(COALESCE(p.flavour,'') LIKE ? OR p.name LIKE ? OR c.name LIKE ?)";
                array_push($args, "%$flavour%", "%$flavour%", "%$flavour%");
            }
            if ($weight !== '') {
                $where[] = "p.weight = ?";
                $args[] = $weight;
            }
            if ($ingredient !== '') {
                $where[] = "p.ingredients LIKE ?";
                $args[] = "%$ingredient%";
            }
            if ($min !== false && $min > 0) {
                $where[] = "COALESCE(NULLIF(p.discount_price,0),p.price) >= ?";
                $args[] = $min;
            }
            if ($max !== false && $max > 0) {
                $where[] = "COALESCE(NULLIF(p.discount_price,0),p.price) <= ?";
                $args[] = $max;
            }
            if (!empty($_GET['stock'])) $where[] = "p.stock > 0";
            if (!empty($_GET['featured'])) $where[] = "p.featured = 1";
            if (!empty($_GET['best_seller'])) $where[] = "p.best_seller = 1";
            if (!empty($_GET['sale'])) $where[] = "p.discount_price > 0 AND p.discount_price < p.price";
            if (!empty($_GET['eggless'])) $where[] = "p.eggless_verified = 1 AND p.is_eggless = 1";
            if (!empty($_GET['sugar_free'])) $where[] = "p.is_sugar_free = 1";
            if (!empty($_GET['gluten_free'])) $where[] = "p.is_gluten_free = 1";
            if (!empty($_GET['combo'])) $where[] = "p.is_combo = 1";
            if (!empty($_GET['family_pack'])) $where[] = "p.is_family_pack = 1";
            if (!empty($_GET['gift_hamper'])) $where[] = "p.is_gift_hamper = 1";
            if ($minDisc !== false && $minDisc > 0) {
                $where[] = "p.discount_price > 0 AND ((p.price - p.discount_price) / p.price * 100) >= ?";
                $args[] = $minDisc;
            }
            if ($minRating !== false && $minRating > 0) {
                $where[] = "COALESCE((SELECT AVG(rating) FROM reviews WHERE product_id=p.id AND status='approved'), 0) >= ?";
                $args[] = $minRating;
            }

            $orderSql = match ($sort) {
                'best_selling'     => "sold_units DESC, p.best_seller DESC, p.id DESC",
                'price_low'        => "effective ASC, p.id DESC",
                'price_high'       => "effective DESC, p.id DESC",
                'rating'           => "avg_rating DESC, review_count DESC, p.id DESC",
                'newest'           => "p.id DESC",
                'highest_discount' => "disc_pct DESC, p.id DESC",
                'alphabetical'     => "p.name ASC",
                default            => "(p.views_count + sold_units * 3 + p.best_seller * 10) DESC, p.id DESC"
            };

            $whereStr = implode(' AND ', $where);
            $total = (int)bcq("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE $whereStr", $args)->fetchColumn();

            $sql = "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    COALESCE(NULLIF(p.discount_price,0),p.price) AS effective,
                    CASE WHEN p.discount_price>0 AND p.discount_price<p.price THEN ((p.price-p.discount_price)/p.price*100) ELSE 0 END AS disc_pct,
                    COALESCE((SELECT SUM(oi.quantity) FROM order_items oi WHERE oi.product_id=p.id), 0) AS sold_units,
                    (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
                    (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
                    FROM products p
                    LEFT JOIN categories c ON c.id=p.category_id
                    WHERE $whereStr
                    ORDER BY $orderSql
                    LIMIT $perPage OFFSET $offset";
            $rows = bcq($sql, $args)->fetchAll(PDO::FETCH_ASSOC);

            $wishIds = $uid ? array_map('intval', bcq('SELECT product_id FROM wishlist WHERE user_id=?', [$uid])->fetchAll(PDO::FETCH_COLUMN)) : [];

            ob_start();
            foreach ($rows as $row) {
                bc_render_product_card($row, $wishIds);
            }
            $cardsHtml = ob_get_clean();

            echo json_encode([
                'status' => 'success',
                'total' => $total,
                'page' => $page,
                'has_more' => ($offset + count($rows)) < $total,
                'html' => $cardsHtml
            ]);
        } catch (Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => 'Could not filter products.']);
        }
        exit;

    case 'quick_view':
        $id = (int)($_GET['id'] ?? 0);
        $p = bcq("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.id=? LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$p) {
            echo json_encode(['status' => 'error', 'message' => 'Product not found.']);
            exit;
        }
        $p['effective_price'] = bc_effective_price($p);
        $p['discount_pct'] = bc_discount_pct($p);
        $p['image_url'] = bc_image_url($p['image']);
        $p['short_desc'] = mb_substr(strip_tags((string)$p['description']), 0, 180) . (mb_strlen((string)$p['description']) > 180 ? '…' : '');
        echo json_encode(['status' => 'success', 'product' => $p]);
        exit;

    case 'compare_products':
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))), 0, 4);
        if (!$ids) {
            echo json_encode(['status' => 'success', 'products' => []]);
            exit;
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = bcq("SELECT p.*,
                     (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
                     (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
                     FROM products p WHERE p.id IN ($ph)", $ids)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['effective_price'] = bc_effective_price($r);
            $r['image_url'] = bc_image_url($r['image']);
        }
        echo json_encode(['status' => 'success', 'products' => $rows]);
        exit;

    case 'add_to_cart':
        ajax_require_csrf();
        $product_id = filter_var($_POST['product_id'] ?? 0, FILTER_VALIDATE_INT);
        $variant_id = max(0, (int)($_POST['variant_id'] ?? 0));
        $qty = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT);
        if (!$product_id || $qty < 1) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid product or quantity.']);
            exit;
        }
        $product = bcq("SELECT * FROM products WHERE id = ? LIMIT 1", [$product_id])->fetch(PDO::FETCH_ASSOC);
        if (!$product) {
            echo json_encode(['status' => 'error', 'message' => 'Product unavailable.']);
            exit;
        }
        $stock = (int)$product['stock'];
        $price = bc_effective_price($product);
        $weight = $product['weight'];
        $variantLabel = '';

        if ($variant_id > 0) {
            $v = bcq("SELECT * FROM product_variants WHERE id=? AND product_id=? LIMIT 1", [$variant_id, $product_id])->fetch(PDO::FETCH_ASSOC);
            if ($v) {
                $stock = min($stock,(int)$v['stock']);
                $price = bc_effective_price($v);
                $weight = $v['weight'];
                $variantLabel = $v['label'];
            } else {
                exit(json_encode(["status"=>"error","message"=>"Pack no longer available."]));
            }
        }

        if ($stock < $qty) {
            echo json_encode(['status' => 'error', 'message' => 'Product out of stock or insufficient quantity.']);
            exit;
        }

        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) $_SESSION['cart'] = [];
        $key = bc_cart_key($product_id, $variant_id);
        $existingQty = (int)($_SESSION['cart'][$key]['quantity'] ?? 0);
        $newQty = $existingQty + $qty;
        if ($newQty > $stock) {
            echo json_encode(['status' => 'error', 'message' => "Only {$stock} packs available in stock."]);
            exit;
        }

        $_SESSION['cart'][$key] = [
            'id' => (int)$product['id'],
            'variant_id' => $variant_id,
            'variant_label' => $variantLabel,
            'name' => $product['name'],
            'price' => $price,
            'weight' => $weight,
            'image' => $product['image'],
            'quantity' => $newQty,
            'selected' => true
        ];
        if ($uid > 0) {
            bc_cart_persist_item($uid, (int)$product['id'], $variant_id, $newQty, $price, true);
        }
        $details = bc_cart_details();
        echo json_encode([
            'status' => 'success',
            'message' => 'Added to your bakery bag!',
            'cart_count' => $details['total_count']
        ]);
        exit;

    case 'update_cart_item':
        ajax_require_csrf();
        $key = (string)($_POST['key'] ?? '');
        $qty = (int)($_POST['quantity'] ?? 0);
        [$pid, $vid] = bc_parse_cart_key($key);
        if ($pid <= 0 || !isset($_SESSION['cart'][$key])) {
            echo json_encode(['status' => 'error', 'message' => 'Cart item not found.']);
            exit;
        }
        if ($qty <= 0) {
            unset($_SESSION['cart'][$key]);
            if ($uid > 0) bc_cart_remove_item($uid, $pid, $vid);
        } else {
            $stock = (int)bcq("SELECT stock FROM products WHERE id=?", [$pid])->fetchColumn();
            if ($vid > 0) {
                $vStock = bcq("SELECT stock FROM product_variants WHERE id=? AND product_id=?", [$vid, $pid])->fetchColumn();
                if ($vStock !== false) $stock = (int)$vStock;
            }
            $finalQty = min($qty, max(1, $stock));
            $_SESSION['cart'][$key]['quantity'] = $finalQty;
            if ($uid > 0) bc_cart_persist_item($uid, $pid, $vid, $finalQty, (float)$_SESSION['cart'][$key]['price'], !empty($_SESSION['cart'][$key]['selected']));
        }
        $details = bc_cart_details();
        echo json_encode(['status' => 'success', 'cart' => $details]);
        exit;

    case 'get_mini_cart':
        $details = bc_cart_details();
        foreach ($details['items'] as &$it) {
            $it['image_url'] = bc_image_url($it['image']);
        }
        $details['items'] = array_values($details['items']);
        echo json_encode($details);
        exit;

    case 'apply_coupon': ajax_require_csrf();
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        if ($code === '') {
            echo json_encode(['status' => 'error', 'message' => 'Please enter a coupon code.']);
            exit;
        }
        $coupon = bcq("SELECT * FROM coupons WHERE code = ? AND status = 'active' AND expiry_date >= CURRENT_DATE LIMIT 1", [$code])->fetch(PDO::FETCH_ASSOC);
        if (!$coupon) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid or expired coupon code.']);
            exit;
        }
        $details = bc_cart_details();
        if ($details['subtotal'] < (float)$coupon['min_order_amount']) {
            echo json_encode(['status' => 'error', 'message' => 'Minimum order amount is ₹' . number_format((float)$coupon['min_order_amount'], 2)]);
            exit;
        }
        $discountAmount = round(($details['subtotal'] * (float)$coupon['discount_percentage']) / 100, 2);
        $_SESSION['coupon_code'] = $coupon['code'];
        $_SESSION['coupon_discount'] = $discountAmount;
        echo json_encode(['status' => 'success', 'message' => "Coupon {$coupon['code']} applied!", 'discount' => $discountAmount]);
        exit;

    case 'toggle_wishlist':
        ajax_require_csrf();
        if (!$uid) {
            echo json_encode(['status' => 'auth_required', 'message' => 'Please sign in first.']);
            exit;
        }
        $pid = (int)($_POST['product_id'] ?? 0);
        if (!$pid || !bcq("SELECT id FROM products WHERE id=?", [$pid])->fetchColumn()) {
            echo json_encode(['status' => 'error', 'message' => 'Product unavailable.']);
            exit;
        }
        $exists = bcq("SELECT 1 FROM wishlist WHERE user_id=? AND product_id=?", [$uid, $pid])->fetchColumn();
        if ($exists) {
            bcq("DELETE FROM wishlist WHERE user_id=? AND product_id=?", [$uid, $pid]);
            $saved = false;
        } else {
            bcq("INSERT INTO wishlist (user_id, product_id) VALUES (?,?)", [$uid, $pid]);
            $saved = true;
        }
        $count = (int)bcq("SELECT COUNT(*) FROM wishlist WHERE user_id=?", [$uid])->fetchColumn();
        echo json_encode(['status' => 'success', 'saved' => $saved, 'wishlist_count' => $count]);
        exit;

    case 'check_pincode':
        $pin = trim((string)($_POST['pincode'] ?? ($_GET['pincode'] ?? '')));
        $res = bc_check_pincode($pin);
        if ($res['serviceable']) {
            $_SESSION['delivery_pincode'] = $res;
        }
        echo json_encode($res);
        exit;

    case 'subscribe_newsletter': ajax_require_csrf();
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']);
            exit;
        }
        bcq($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? "INSERT INTO bc_newsletter (email, status) VALUES (?, 'subscribed') ON CONFLICT (email) DO UPDATE SET status='subscribed'" : "INSERT INTO bc_newsletter (email, status) VALUES (?, 'subscribed') ON DUPLICATE KEY UPDATE status='subscribed'", [$email]);
        echo json_encode(['status' => 'success', 'message' => 'Subscribed! Welcome to the ButterCrunch Bakery Club.']);
        exit;

    case 'mark_notifications_read': ajax_require_csrf();
        if ($uid > 0) {
            bcq("UPDATE bc_notifications SET is_read = 1 WHERE user_id = ?", [$uid]);
        }
        echo json_encode(['status' => 'success']);
        exit;

    case 'helpful_review': ajax_require_csrf();
        if (!$uid) {
            echo json_encode(['status' => 'error', 'message' => 'Sign in to vote on reviews.']);
            exit;
        }
        $rid = (int)($_POST['review_id'] ?? 0);
        if ($rid > 0) {
            $voted = bcq("SELECT 1 FROM bc_review_votes WHERE review_id=? AND user_id=?", [$rid, $uid])->fetchColumn();
            if (!$voted) {
                bcq("INSERT INTO bc_review_votes (review_id, user_id) VALUES (?,?)", [$rid, $uid]);
                bcq("UPDATE reviews SET helpful_count = helpful_count + 1 WHERE id=?", [$rid]);
            }
            $cnt = (int)bcq("SELECT helpful_count FROM reviews WHERE id=?", [$rid])->fetchColumn();
            echo json_encode(['status' => 'success', 'helpful_count' => $cnt]);
            exit;
        }
        echo json_encode(['status' => 'error']);
        exit;

    case 'report_review': ajax_require_csrf();
        if (!$uid) {
            echo json_encode(['status' => 'error', 'message' => 'Sign in to report a review.']);
            exit;
        }
        $rid = (int)($_POST['review_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? 'Inappropriate content'));
        if ($rid > 0 && $reason !== '') {
            bcq($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? "INSERT INTO bc_review_reports (review_id, user_id, reason) VALUES (?,?,?) ON CONFLICT (review_id, user_id) DO NOTHING" : "INSERT IGNORE INTO bc_review_reports (review_id, user_id, reason) VALUES (?,?,?)", [$rid, $uid, substr($reason, 0, 250)]);
            echo json_encode(['status' => 'success', 'message' => 'Review reported for moderation.']);
            exit;
        }
        echo json_encode(['status' => 'error', 'message' => 'Invalid report request.']);
        exit;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
        exit;
}

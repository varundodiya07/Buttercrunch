<?php
/**
 * ButterCrunch Core Helper & Security Functions
 */

// -------------------------------------------------------------
// 1. DATA SANITIZATION & SECURITY
// -------------------------------------------------------------

/**
 * Sanitize raw string, array, or numeric input to prevent XSS.
 * PHP 8+ safe handling for null values.
 */
function sanitize($data) {
    if (is_null($data)) {
        return '';
    }
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate CSRF security token if not set
 */
function get_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF security token
 */
function verify_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}

// -------------------------------------------------------------
// 2. AUTHENTICATION GUARDS
// -------------------------------------------------------------

/**
 * Check if a regular customer is logged in (never true inside admin context)
 */
function is_logged_in() {
    if (defined('BC_ADMIN_CONTEXT') && BC_ADMIN_CONTEXT) {
        return false;
    }
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Require customer login guard
 */
function require_login() {
    if (!is_logged_in()) {
        $login_url = defined('BASE_URL') ? BASE_URL . "login.php" : "login.php";
        header("Location: " . $login_url);
        exit();
    }
}

/**
 * Check if an administrator is logged in with an active server-side admin session
 */
function is_admin() {
    global $pdo;
    if (!defined('BC_ADMIN_CONTEXT') || !BC_ADMIN_CONTEXT) {
        return false;
    }
    if (empty($_SESSION['bc_admin_auth']['admin_id']) || empty($_SESSION['admin_id'])) {
        return false;
    }
    if (isset($pdo) && function_exists('bc_admin_validate_session')) {
        return bc_admin_validate_session($pdo);
    }
    return true;
}

/**
 * Require administrator login guard
 */
function require_admin() {
    if (!is_admin()) {
        $admin_login_url = defined('BASE_URL') ? BASE_URL . "admin/login.php?session_expired=1" : "login.php?session_expired=1";
        header("Location: " . $admin_login_url);
        exit();
    }
}

// -------------------------------------------------------------
// 3. SHOPPING CART CALCULATIONS
// -------------------------------------------------------------

/**
 * Calculate shopping cart counts, subtotals, discounts, and final totals.
 * Returns both raw floats (for math operations) and formatted strings.
 */
function get_cart_summary() {
    $count = 0;
    $subtotal = 0.00;

    if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $item) {
            $qty = isset($item['quantity']) ? (int)$item['quantity'] : 1;
            $price = isset($item['price']) ? (float)$item['price'] : 0.00;
            
            if ($qty > 0 && $price >= 0) {
                $subtotal += ($price * $qty);
                $count += $qty;
            }
        }
    }

    $discount = 0.0;
    if (isset($_SESSION['coupon_code'])) {
        $coupon = bcq("SELECT discount_percentage FROM coupons WHERE code=? AND status='active' AND expiry_date >= CURRENT_DATE AND min_order_amount<=?", [$_SESSION['coupon_code'],$subtotal])->fetchColumn();
        if ($coupon!==false) {
            $discount = round($subtotal * min(100,max(0,(float)$coupon))/100,2);
            $_SESSION['coupon_discount']=$discount;
        } else {
            unset($_SESSION['coupon_discount'],$_SESSION['coupon_code']);
        }
    }
    $total = max(0, $subtotal - $discount);

    return [
        'count'            => $count,
        'subtotal'         => $subtotal,
        'discount'         => $discount,
        'total'            => $total,
        'formatted_subtotal' => number_format($subtotal, 2),
        'formatted_discount' => number_format($discount, 2),
        'formatted_total'    => number_format($total, 2)
    ];
}

// -------------------------------------------------------------
// 4. URL & STRING HELPERS
// -------------------------------------------------------------

/**
 * Generate clean URL slug from string
 */
function generate_slug($string) {
    $string = str_replace(['&amp;', '&'], 'and', $string);
    $string = preg_replace('/[^a-zA-Z0-9\s-]/', '', $string);
    $string = preg_replace('/[\s-]+/', '-', $string);
    return strtolower(trim($string, '-'));
}
?>

<?php
require_once __DIR__ . '/../config/config.php';
bcGuard();

function shopPrice($p) {
    return bc_effective_price($p);
}

function shopImage($name) {
    return bc_image_url((string)$name);
}

function shopAddressBook() {
    if (!is_logged_in()) return [];
    return bcq('SELECT * FROM bc_addresses WHERE user_id=? ORDER BY is_default DESC, id DESC', [$_SESSION['user_id']])->fetchAll();
}

function shopRefresh() {
    foreach ($_SESSION['cart'] ?? [] as $key => $item) {
        [$pid, $vid] = bc_parse_cart_key($key);
        if ($pid <= 0) $pid = (int)($item['id'] ?? 0);
        $p = bcq('SELECT price, discount_price FROM products WHERE id=?', [$pid])->fetch();
        if ($p) $_SESSION['cart'][$key]['price'] = bc_effective_price($p);
    }
}

function shopCards($rows) {
    if (!$rows) {
        echo '<div class="bc-empty-state"><i class="fa-solid fa-cookie-bite"></i><p>No delicacies match right now.</p><a class="bc-btn bc-btn-primary" href="products.php">Browse All Cookies</a></div>';
        return;
    }
    $wishIds = [];
    if (is_logged_in()) {
        $wishIds = bcq('SELECT product_id FROM wishlist WHERE user_id=?', [$_SESSION['user_id']])->fetchAll(PDO::FETCH_COLUMN);
        $wishIds = array_map('intval', $wishIds);
    }
    echo '<div class="bc-product-grid">';
    foreach ($rows as $p) {
        bc_render_product_card($p, $wishIds);
    }
    echo '</div>';
}

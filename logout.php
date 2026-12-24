<?php
require_once __DIR__ . '/config/config.php';

if (!empty($_SESSION['user_id'])) {
    try {
        bcq("DELETE FROM bc_user_sessions WHERE user_id=? AND session_id=?", [(int)$_SESSION['user_id'], session_id()]);
    } catch (Throwable $e) {}
}

unset($_SESSION["active_bc_sid"],$_SESSION["checkout_idempotency"],
    $_SESSION['user_id'],
    $_SESSION['user_name'],
    $_SESSION['user_email'],
    $_SESSION['bc_rev'],
    $_SESSION['cart'],
    $_SESSION['bc_cart_synced'],
    $_SESSION['coupon_code'],
    $_SESSION['coupon_discount']
);

if (!is_admin()) {
    session_unset($_SESSION["active_bc_sid"],$_SESSION["checkout_idempotency"],);
    session_destroy();
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
}

header("Location: login.php?logged_out=1");
exit();

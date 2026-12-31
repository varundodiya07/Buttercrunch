<?php
require_once __DIR__ . '/config/config.php';

$uid = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
if ($uid > 0) {
    try {
        bcq("DELETE FROM bc_user_sessions WHERE user_id=? AND session_id=?", [$uid, session_id()]);
    } catch (Throwable $e) {}
}

$selector = null;
if (!empty($_COOKIE['BC_REMEMBER']) && is_string($_COOKIE['BC_REMEMBER'])) {
    $parts = explode(':', $_COOKIE['BC_REMEMBER'], 2);
    if (count($parts) === 2 && preg_match('/^[a-f0-9]{24}$/', $parts[0])) {
        $selector = $parts[0];
    }
}
bc_customer_clear_remember_cookie($pdo ?? null, 0, $selector);

$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"] ?? '', $params["secure"], $params["httponly"]);
    }
    session_destroy();
}

header("Location: login.php?logged_out=1");
exit();

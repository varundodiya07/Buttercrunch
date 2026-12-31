<?php
require_once __DIR__ . '/../config/config.php';

$auth = $_SESSION['bc_admin_auth'] ?? null;
if (is_array($auth) && !empty($auth['admin_id']) && !empty($auth['sid_token'])) {
    $aid = (int)$auth['admin_id'];
    $sidHash = hash('sha256', (string)$auth['sid_token']);
    try {
        bcq("UPDATE bc_admin_sessions SET revoked_at=UTC_TIMESTAMP(), revoked_reason='Administrator signed out' WHERE admin_id=? AND session_token_hash=? AND revoked_at IS NULL", [$aid, $sidHash]);
        bc_admin_log_event($pdo, $aid, 'logout', (string)($auth['auth_method'] ?? 'session'), 'info', 'Administrator signed out safely.');
    } catch (Throwable $e) {}
}

bc_admin_clear_session_state();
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

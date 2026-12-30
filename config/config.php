<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.use_strict_mode","1");
    ini_set("session.gc_maxlifetime","86400");
    session_name('BCSESSID');
    $bcBaseUrl = getenv('BC_BASE_URL');
    $bcBasePath = $bcBaseUrl ? parse_url($bcBaseUrl, PHP_URL_PATH) : '/buttercrunch/';
    $bcBasePath = is_string($bcBasePath) ? trim($bcBasePath, '/') : '';
    $bcCookiePath = ($bcBaseUrl && $bcBasePath !== '') ? '/' . $bcBasePath . '/' : '/';
    $bcHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($bcBaseUrl && strtolower((string) parse_url($bcBaseUrl, PHP_URL_SCHEME)) === 'https');
    session_set_cookie_params(['httponly' => true, 'secure' => $bcHttps, 'samesite' => 'Lax', 'path' => $bcCookiePath]);
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

define('SHOP_FREE', 499);
define('SHOP_SHIPPING', 49);
define('SITE_NAME', 'ButterCrunch');
define('SITE_TAGLINE', 'Every Bite, Pure Delight.');
define('BASE_URL', rtrim(getenv('BC_BASE_URL') ?: 'http://localhost/buttercrunch','/').'/');
define('CURRENCY', '₹');

// CSRF Token Generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/people.php';
require_once __DIR__ . '/../includes/migrate.php';

require_once __DIR__ . "/../includes/fulfilment.php";
if (isset($pdo)) {
    bc_run_migrations($pdo);
}

require_once __DIR__ . '/../includes/i18n.php';
require_once __DIR__ . '/../includes/store_core.php';

if (isset($pdo) && is_logged_in()) {
    bcGuard();
}
if (isset($pdo) && is_logged_in()) {
    bc_record_session((int)$_SESSION['user_id']);
    if (is_logged_in() && !isset($_SESSION['bc_cart_synced'])) {
        bc_cart_load_from_db((int)$_SESSION['user_id']);
        $_SESSION['bc_cart_synced'] = true;
    }
}
?>

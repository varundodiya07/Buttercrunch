<?php

// Website URL
$baseUrl = getenv('APP_URL') ?: getenv('BC_BASE_URL')
    ?: 'http://localhost/buttercrunch';

define('BASE_URL', rtrim($baseUrl, '/') . '/');

require_once __DIR__ . '/../includes/auth_separation.php';
require_once __DIR__ . '/../includes/mailer.php';

// Strict Customer vs Administrator context isolation
$bcScriptFile = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
$bcScriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$bcAdminDir = str_replace('\\', '/', realpath(__DIR__ . '/../admin') ?: (__DIR__ . '/../admin'));
if (!defined('BC_ADMIN_CONTEXT')) {
    define(
        'BC_ADMIN_CONTEXT',
        str_starts_with($bcScriptFile, rtrim($bcAdminDir, '/') . '/') ||
        preg_match('#(?:^|/)admin/[^/]+\.php$#', $bcScriptName) === 1
    );
}

$bcBasePath = parse_url($baseUrl, PHP_URL_PATH);
$bcBasePath = is_string($bcBasePath)
    ? trim($bcBasePath, '/')
    : '';

$bcCookiePath = $bcBasePath !== ''
    ? '/' . $bcBasePath . '/'
    : '/';
$bcAdminCookiePath = rtrim($bcCookiePath, '/') . '/admin/';

if (!defined('BC_BASE_COOKIE_PATH')) define('BC_BASE_COOKIE_PATH', $bcCookiePath);
if (!defined('BC_ADMIN_COOKIE_PATH')) define('BC_ADMIN_COOKIE_PATH', $bcAdminCookiePath);

// Isolated Session settings
if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '86400');

    session_name(BC_ADMIN_CONTEXT ? 'BCADMINSID' : 'BCSESSID');

    $bcHttps = strtolower((string)parse_url($baseUrl, PHP_URL_SCHEME)) === 'https' || bc_is_https_request();

    session_set_cookie_params([
        'httponly' => true,
        'secure' => $bcHttps,
        'samesite' => 'Lax',
        'path' => BC_ADMIN_CONTEXT ? $bcAdminCookiePath : $bcCookiePath
    ]);

    session_start();
}

// Prevent any cross-namespace session contamination
if (BC_ADMIN_CONTEXT) {
    unset(
        $_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'],
        $_SESSION['bc_customer_auth'], $_SESSION['bc_rev'], $_SESSION['cart'],
        $_SESSION['bc_cart_synced'], $_SESSION['coupon_code'], $_SESSION['coupon_discount'],
        $_SESSION['active_bc_sid'], $_SESSION['checkout_idempotency']
    );
} else {
    unset(
        $_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'],
        $_SESSION['bc_admin_auth'], $_SESSION['bc_admin_reauth'], $_SESSION['bc_admin_oauth']
    );
}

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Store settings
define('SHOP_FREE', 499);
define('SHOP_SHIPPING', 49);
define('SITE_NAME', 'ButterCrunch');
define('SITE_TAGLINE', 'Every Bite, Pure Delight.');
define('CURRENCY', '₹');

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Database connection
require_once __DIR__ . '/database.php';

// Project functions
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/people.php';
require_once __DIR__ . '/../includes/migrate.php';
require_once __DIR__ . '/../includes/fulfilment.php';

// Existing database migrations
if (isset($pdo)) {
    bc_run_migrations($pdo);
}

require_once __DIR__ . '/../includes/customer_auth.php';
require_once __DIR__ . '/../includes/admin_auth.php';

// Language and store core
require_once __DIR__ . '/../includes/i18n.php';
require_once __DIR__ . '/../includes/store_core.php';

// Validate active Admin session against server-side session registry
if (isset($pdo) && BC_ADMIN_CONTEXT && !empty($_SESSION['bc_admin_auth']['admin_id'])) {
    bc_admin_validate_session($pdo);
}

// Customer security & persistent session resumption (strictly customer context only)
if (isset($pdo) && !BC_ADMIN_CONTEXT) {
    if (!is_logged_in()) {
        bc_customer_resume_remembered($pdo);
    }
    if (is_logged_in()) {
        bcGuard();
    }
    if (is_logged_in()) {
        bc_record_session((int)$_SESSION['user_id']);
        if (!isset($_SESSION['bc_cart_synced'])) {
            bc_cart_load_from_db((int)$_SESSION['user_id']);
            $_SESSION['bc_cart_synced'] = true;
        }
    }
}
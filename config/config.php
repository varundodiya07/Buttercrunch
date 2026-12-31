<?php

// Website URL
$baseUrl = getenv('APP_URL') ?: getenv('BC_BASE_URL')
    ?: 'http://localhost/buttercrunch';

define('BASE_URL', rtrim($baseUrl, '/') . '/');

// Session settings
if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '86400');

    session_name('BCSESSID');

    $bcHttps = strtolower(
        (string)parse_url($baseUrl, PHP_URL_SCHEME)
    ) === 'https';

    $bcBasePath = parse_url($baseUrl, PHP_URL_PATH);
    $bcBasePath = is_string($bcBasePath)
        ? trim($bcBasePath, '/')
        : '';

    $bcCookiePath = $bcBasePath !== ''
        ? '/' . $bcBasePath . '/'
        : '/';

    session_set_cookie_params([
        'httponly' => true,
        'secure' => $bcHttps,
        'samesite' => 'Lax',
        'path' => $bcCookiePath
    ]);

    session_start();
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

// Language and store core
require_once __DIR__ . '/../includes/i18n.php';
require_once __DIR__ . '/../includes/store_core.php';

// User security
if (isset($pdo) && is_logged_in()) {
    bcGuard();
}

// User session and cart
if (isset($pdo) && is_logged_in()) {

    bc_record_session((int)$_SESSION['user_id']);

    if (
        is_logged_in() &&
        !isset($_SESSION['bc_cart_synced'])
    ) {
        bc_cart_load_from_db((int)$_SESSION['user_id']);
        $_SESSION['bc_cart_synced'] = true;
    }
}
<?php
// Standard deployment variables take precedence. BC_DB_* still works on XAMPP.
$bcEnv = static function (string $key, string $fallback = ''): string {
    $value = getenv($key);
    if ($value === false) $value = getenv('BC_' . $key);
    return $value === false ? $fallback : $value;
};
$bcHosted = getenv('VERCEL') === '1' || getenv('VERCEL_ENV') || getenv('DB_HOST') || getenv('BC_DB_HOST') || getenv('APP_URL') === 'https://buttercrunch.vercel.app';
define('DB_HOST', trim($bcEnv('DB_HOST', $bcHosted ? '' : 'localhost')));
define('DB_USER', trim($bcEnv('DB_USER', $bcHosted ? '' : 'root')));
define('DB_PASS', $bcEnv('DB_PASS'));
define('DB_NAME', trim($bcEnv('DB_NAME', 'buttercrunch_db')));
$bcTiDB = str_ends_with(strtolower(DB_HOST), '.tidbcloud.com');
define('DB_PORT', trim($bcEnv('DB_PORT', $bcTiDB ? '4000' : '3306')));
try {
    if (DB_HOST === '' || DB_USER === '' || DB_NAME === '' || !ctype_digit(DB_PORT) ||
        ($bcTiDB && DB_PASS === '') || strpbrk(DB_HOST . DB_NAME, ";\r\n") !== false) {
        throw new RuntimeException('Database configuration incomplete');
    }
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 10
    ];
    $ca = $bcEnv('DB_SSL_CA') ?: $bcEnv('DB_SSLROOTCERT');
    if ($bcTiDB || $ca !== '' || $bcEnv('DB_SSL') === '1' || $bcEnv('DB_TLS') === '1') {
        $ca = $ca ?: (ini_get('openssl.cafile') ?: '/etc/ssl/certs/ca-certificates.crt');
        if (!is_readable($ca)) throw new RuntimeException('Missing database CA bundle');
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $options);
} catch (Throwable $e) {
    error_log('Database connection failed: ' . ($e instanceof PDOException ? ($e->errorInfo[1] ?? $e->getCode()) : get_class($e)));
    http_response_code(503);
    exit('Store temporarily unavailable.');
}

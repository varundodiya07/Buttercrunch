<?php
define('DB_HOST', getenv('BC_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('BC_DB_USER') ?: 'root');
define('DB_PASS', getenv('BC_DB_PASS') !== false ? getenv('BC_DB_PASS') : '');
define('DB_NAME', getenv('BC_DB_NAME') ?: 'buttercrunch_db');
define('DB_PORT', getenv('BC_DB_PORT') ?: '3306');

try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ];
    $sslCert = getenv('BC_DB_SSLROOTCERT') ?: '';
    if ($sslCert !== '' && is_file($sslCert)) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCert;
    } elseif (stripos(DB_HOST, 'tidbcloud.com') !== false || getenv('BC_DB_SSL') === '1') {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
    }

    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        $options
    );
} catch (PDOException $e) {
    error_log('Database connection failed (code ' . $e->getCode() . ')');
    http_response_code(503);
    exit("Store temporarily unavailable.");
}
?>

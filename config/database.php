<?php

$isVercel = getenv('VERCEL') === '1';

define('DB_HOST', getenv('DB_HOST') ?: 'gateway01.ap-southeast-1.prod.aws.tidbcloud.com');
define('DB_PORT', getenv('DB_PORT') ?: '4000');
define('DB_NAME', getenv('DB_NAME') ?: 'buttercrunch_db');
define('DB_USER', getenv('DB_USER') ?: '2dLaPjEWPY36eT9.root');

$password = getenv('DB_PASS');
define('DB_PASS', $password === false ? '' : $password);

if (DB_PASS === '') {
    error_log('Missing TiDB password.');
    http_response_code(503);
    exit('Store temporarily unavailable.');
}

try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 10
    ];

    // Secure TiDB Cloud connection
    $ca = getenv('DB_SSL_CA')
        ?: '/etc/ssl/certs/ca-certificates.crt';

    if (!is_readable($ca)) {
        throw new RuntimeException('TLS CA bundle unavailable.');
    }

    $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;

    $dsn = 'mysql:host=' . DB_HOST
        . ';port=' . DB_PORT
        . ';dbname=' . DB_NAME
        . ';charset=utf8mb4';

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

} catch (Throwable $e) {
    error_log('Database connection failed. Code: ' . $e->getCode());
    http_response_code(503);
    exit('Store temporarily unavailable.');
}
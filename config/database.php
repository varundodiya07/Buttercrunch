<?php

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'buttercrunch_db');
define('DB_USER', getenv('DB_USER') ?: 'root');

$password = getenv('DB_PASS');
define('DB_PASS', $password === false ? '' : $password);

try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ];

    if (getenv('DB_HOST')) {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;

        if ($ca = getenv('DB_SSL_CA')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        } else {
            $options[PDO::MYSQL_ATTR_SSL_CA] =
                '/etc/ssl/certs/ca-certificates.crt';
        }
    }

    $pdo = new PDO(
        "mysql:host=" . DB_HOST .
        ";port=" . DB_PORT .
        ";dbname=" . DB_NAME .
        ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        $options
    );

} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getCode());
    http_response_code(503);
    exit('Store temporarily unavailable.');
}
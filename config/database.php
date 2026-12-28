<?php
define('DB_HOST', getenv('BC_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('BC_DB_USER') ?: 'root');
define('DB_PASS', getenv('BC_DB_PASS') !== false ? getenv('BC_DB_PASS') : '');
define('DB_NAME', getenv('BC_DB_NAME') ?: 'buttercrunch_db');

try {
    // PostgreSQL is experimental until queries, sessions and storage are ported.
    $bcDriver = getenv('BC_DB_DRIVER') ?: 'mysql';
    $bcPort = getenv('BC_DB_PORT');
    $bcPort = ($bcPort === false || $bcPort === '') ? '5432' : $bcPort;
    $bcRoot = getenv('BC_DB_SSLROOTCERT') ?: '';
    if ($bcDriver !== 'mysql' && $bcDriver !== 'pgsql') throw new PDOException('Unsupported database driver');
    if ($bcDriver === 'pgsql' && getenv('BC_PG_EXPERIMENTAL') !== '1') throw new PDOException('PostgreSQL support is not ready');
    if ($bcDriver === 'pgsql' && (!getenv('BC_DB_HOST') || !getenv('BC_DB_USER') || getenv('BC_DB_PASS') === false || DB_PASS === '' || !getenv('BC_DB_NAME'))) throw new PDOException('PostgreSQL configuration incomplete');
    if ($bcDriver === 'pgsql' && (!preg_match('/\A[A-Za-z0-9.-]+\z/', DB_HOST) || !preg_match('/\A[A-Za-z0-9_]+\z/', DB_NAME) || !ctype_digit($bcPort) || (int)$bcPort < 1 || (int)$bcPort > 65535)) throw new PDOException('PostgreSQL configuration invalid');
    if ($bcDriver === 'pgsql' && strpbrk($bcRoot, ";\r\n\0") !== false) throw new PDOException('Invalid certificate path');
    $bcDsn = $bcDriver === 'pgsql' ? 'pgsql:host=' . DB_HOST . ';port=' . $bcPort . ';dbname=' . DB_NAME . ';sslmode=verify-full' . ($bcRoot !== '' ? ';sslrootcert=' . $bcRoot : '') : "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";

    $pdo = new PDO($bcDsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    error_log('Database connection failed (code ' . $e->getCode() . ')'); http_response_code(503); exit("Store temporarily unavailable.");
}
?>
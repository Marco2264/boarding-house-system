<?php
require_once __DIR__.'/runtime.php';
$hosting = appRuntimeConfig();
$host = $hosting['DB_HOST'] ?? (getenv('DB_HOST') ?: 'localhost');
$dbname = $hosting['DB_NAME'] ?? (getenv('DB_NAME') ?: 'boarding_house_db');
$loopback = in_array($host, ['localhost','127.0.0.1','::1'], true) && (
    PHP_SAPI === 'cli' || (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1','::ffff:127.0.0.1'], true)
        && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? ''))
);
$username = $hosting['DB_USER'] ?? (getenv('DB_USER') ?: ($loopback ? 'root' : ''));
$password = $hosting['DB_PASSWORD'] ?? (getenv('DB_PASSWORD') ?: '');
$port = (int)($hosting['DB_PORT'] ?? (getenv('DB_PORT') ?: 3306));
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    if ($username === '' || (!$loopback && strcasecmp($username, 'root') === 0)) {
        throw new PDOException('Application database user is missing or has administrative privileges.');
    }
    $pdo = new PDO($dsn, $username, $password, $options);
    // Shared hosts may use a different server timezone than the property.
    $pdo->exec("SET SESSION time_zone = '+08:00'");
    // Capacity checks must see commits made before a room lock is acquired.
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
} catch (PDOException $e) {
    http_response_code(500);
    error_log('Database connection unavailable: '.$e->getCode());
    exit('The service is temporarily unavailable. Please try again later.');
}

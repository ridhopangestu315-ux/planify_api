<?php
declare(strict_types=1);
require_once __DIR__ . '/environment.php';

function database_connection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME');
$isLocal = (getenv('APP_ENV') ?: 'production') === 'local';
if ($isLocal) {
    if ($name === false || trim($name) === '' || $name !== 'planify_test_db') {
        throw new RuntimeException('Database configuration rejected.');
    }
} else {
    $name = $name ?: 'planify_db';
}
    $user = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASSWORD') ?: '';
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 3]);
    return $pdo;
}

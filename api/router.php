<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = '/planify_api';
if (str_starts_with($path, $base)) $path = substr($path, strlen($base)) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$key = $method . ' ' . rtrim($path, '/');

$routes = [
    'POST /api/auth/register' => '/../auth/register.php',
    'POST /api/auth/login' => '/../auth/login.php',
    'POST /api/auth/logout' => '/../auth/logout.php',
    'POST /api/auth/forgot-password' => '/../auth/forgot_password.php',
    'POST /api/auth/verify-otp' => '/../auth/verify_otp.php',
    'POST /api/auth/reset-password' => '/../auth/reset_password.php',
    'GET /api/health' => '/health.php',
    'GET /api/me' => '/../auth/me.php',
    'PUT /api/me' => '/../profil/profil.php',
    'GET /api/catatan' => '/../catatan/catatan.php',
    'POST /api/catatan' => '/../catatan/catatan.php',
    'GET /api/kegiatan' => '/../kegiatan/kegiatan.php',
    'POST /api/kegiatan' => '/../kegiatan/kegiatan.php',
    'GET /api/jadwal' => '/../jadwal/jadwal.php',
    'POST /api/jadwal' => '/../jadwal/jadwal.php',
];

if (isset($routes[$key])) {
    require __DIR__ . $routes[$key];
}

$resources = [
    'catatan' => '/../catatan/catatan.php',
    'kegiatan' => '/../kegiatan/kegiatan.php',
    'jadwal' => '/../jadwal/jadwal.php',
];
if (in_array($method, ['GET', 'PUT', 'DELETE'], true) &&
    preg_match('~^/api/(catatan|kegiatan|jadwal)/([1-9][0-9]*)$~', rtrim($path, '/'), $match)) {
    $_GET['resource_id'] = $match[2];
    require __DIR__ . $resources[$match[1]];
}
error_response(404, 'not_found', 'Endpoint tidak ditemukan.');

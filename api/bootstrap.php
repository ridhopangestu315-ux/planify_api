<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/environment.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/../config/database.php';

$origins = array_filter(array_map('trim', explode(',', getenv('APP_ALLOWED_ORIGINS') ?: '')));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    if (!in_array($origin, $origins, true)) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') error_response(403, 'cors_origin_denied', 'Origin tidak diizinkan.');
    } else {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
    }
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

set_exception_handler(static function (Throwable $e): void {
    $local = (getenv('APP_ENV') ?: 'production') === 'local';
    if ($local) {
        error_log('Planify API error ' . get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    } else {
        error_log('Planify API internal error');
    }
    error_response(500, 'internal_error', 'Terjadi kesalahan internal.');
});

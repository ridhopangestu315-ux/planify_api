<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    error_response(405, 'method_not_allowed', 'Gunakan GET.');
}

$databaseStatus = 'unavailable';
try {
    database_connection();
    $databaseStatus = 'connected';
} catch (Throwable $e) {
    error_log('Planify health check: database unavailable');
}

$healthy = $databaseStatus === 'connected';
json_response($healthy ? 200 : 503, [
    'success' => $healthy,
    'application' => 'Planify API',
    'status' => $healthy ? 'healthy' : 'degraded',
    'database' => $databaseStatus,
]);

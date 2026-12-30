<?php
declare(strict_types=1);

/**
 * Lightweight Production Health Check Endpoint for Railway.
 * Returns HTTP 200 JSON when the PHP app, storage, and database are healthy.
 * Never exposes credentials, hosts, stack traces, or internal paths.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/config/database.php';

$checks = [
    'app'      => 'ok',
    'storage'  => 'ok',
    'database' => 'ok',
];
$healthy = true;

$galleryDir = gallery_storage_dir();
if (!is_dir($galleryDir) || !is_writable($galleryDir)) {
    $checks['storage'] = 'unavailable';
    $healthy = false;
}

try {
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 3,
    ]);
    $pdo->query('SELECT 1')->fetchColumn();
} catch (Throwable $e) {
    error_log('[LEM HEALTHCHECK DB ERROR] ' . $e->getMessage());
    $checks['database'] = 'unavailable';
    $healthy = false;
}

http_response_code($healthy ? 200 : 503);
echo json_encode([
    'status' => $healthy ? 'healthy' : 'unhealthy',
    'checks' => $checks,
    'time'   => gmdate('c'),
], JSON_UNESCAPED_SLASHES);
exit;

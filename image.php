<?php
declare(strict_types=1);

/**
 * Secure Media Controller (SRS F41).
 * Serves published gallery images to anyone; draft images to active admins only.
 */
require_once __DIR__ . '/includes/init.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(404);
    exit('Not found');
}

$stmt = db()->prepare('SELECT id, path, published_at FROM gallery_images WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$img = $stmt->fetch();

if (!$img) {
    http_response_code(404);
    exit('Not found');
}

// Draft images are private to administrators
if ($img['published_at'] === null && !is_admin()) {
    http_response_code(403);
    exit('Forbidden');
}

$safeName = basename((string)$img['path']);
$fullPath = __DIR__ . '/storage/gallery/' . $safeName;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('File missing');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($fullPath) ?: 'application/octet-stream';
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(415);
    exit('Unsupported media type');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($img['published_at'] !== null ? 'public, max-age=3600' : 'private, no-store'));
readfile($fullPath);
exit;

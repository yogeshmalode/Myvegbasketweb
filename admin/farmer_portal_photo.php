<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
if (is_tenant_request()) {
    http_response_code(404);
    exit('Photo not found.');
}

$itemId = filter_var($_GET['item_id'] ?? null, FILTER_VALIDATE_INT);
if (!$itemId) {
    http_response_code(404);
    exit('Photo not found.');
}
$stmt = $pdo->prepare('SELECT photo_path FROM farmer_portal_deliveries WHERE request_item_id = ?');
$stmt->execute([(int) $itemId]);
$filename = $stmt->fetchColumn();
if (!$filename || basename((string) $filename) !== $filename) {
    http_response_code(404);
    exit('Photo not found.');
}
$path = dirname(__DIR__, 2) . '/farmer_portal_private_uploads/' . $filename;
if (!is_file($path)) {
    http_response_code(404);
    exit('Photo not found.');
}
$imageInfo = getimagesize($path);
$mime = $imageInfo['mime'] ?? '';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(415);
    exit('Unsupported photo type.');
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);

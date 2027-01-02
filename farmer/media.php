<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/media.php';
farmer_require_login();

$mediaId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$type = (string) ($_GET['type'] ?? '');
if (!$mediaId || !in_array($type, ['listing', 'post', 'comment', 'message'], true)) {
    http_response_code(404);
    exit('Media not found.');
}
$farmerId = (int) $_SESSION['farmer_id'];
if ($type === 'listing') {
    $stmt = $pdo->prepare(
        "SELECT m.file_path, m.mime_type FROM farmer_app_listing_media m
         JOIN farmer_app_listings l ON l.id = m.listing_id
         WHERE m.id = ? AND (l.status = 'published' OR l.farmer_id = ?)"
    );
    $stmt->execute([(int) $mediaId, $farmerId]);
} elseif ($type === 'post') {
    $stmt = $pdo->prepare(
        'SELECT file_path, mime_type FROM farmer_app_post_media WHERE id = ?'
    );
    $stmt->execute([(int) $mediaId]);
} elseif ($type === 'comment') {
    $stmt = $pdo->prepare(
        'SELECT m.file_path, m.mime_type
         FROM farmer_app_comment_media m
         JOIN farmer_app_post_comments c ON c.id = m.comment_id
         WHERE m.id = ?'
    );
    $stmt->execute([(int) $mediaId]);
} else {
    $stmt = $pdo->prepare(
        'SELECT m.file_path, m.mime_type
         FROM farmer_app_message_media m
         JOIN farmer_app_messages msg ON msg.id = m.message_id
         JOIN farmer_app_conversation_members cm ON cm.conversation_id = msg.conversation_id
         WHERE m.id = ? AND cm.farmer_id = ?'
    );
    $stmt->execute([(int) $mediaId, $farmerId]);
}
$media = $stmt->fetch();
$allowedMimes = [
    'image/jpeg', 'image/png', 'image/webp',
    'video/mp4', 'video/webm',
    'audio/webm', 'audio/ogg', 'audio/mp4',
];
if (!$media || !in_array($media['mime_type'], $allowedMimes, true)
    || !preg_match('/^[a-f0-9]{40}\.(jpg|png|webp|mp4|webm|ogg|m4a)$/', $media['file_path'])) {
    http_response_code(404);
    exit('Media not found.');
}
$path = farmer_media_directory() . DIRECTORY_SEPARATOR . $media['file_path'];
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit('Media not found.');
}
header('Content-Type: ' . $media['mime_type']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: inline; filename="' . basename($media['file_path']) . '"');
readfile($path);

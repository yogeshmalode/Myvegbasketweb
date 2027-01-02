<?php
function farmer_media_directory(): string
{
    return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'farmer_app_private_uploads';
}

function farmer_media_store(array $file, string $kind): ?array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('Choose a valid upload and try again.');
    }
    $rules = [
        'listing' => [
            'max' => 5 * 1024 * 1024,
            'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
        ],
        'post' => [
            'max' => 20 * 1024 * 1024,
            'types' => [
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                'video/mp4' => 'mp4', 'video/webm' => 'webm',
            ],
        ],
        'image' => [
            'max' => 5 * 1024 * 1024,
            'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'],
        ],
        'message' => [
            'max' => 12 * 1024 * 1024,
            'types' => [
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                'audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a',
            ],
        ],
    ];
    if (!isset($rules[$kind])) {
        throw new LogicException('Unsupported upload category.');
    }
    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > $rules[$kind]['max']) {
        throw new InvalidArgumentException('The selected file is empty or too large.');
    }
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fileInfo->file($file['tmp_name']);
    if (!is_string($mime) || !isset($rules[$kind]['types'][$mime])) {
        throw new InvalidArgumentException('This file type is not allowed.');
    }
    if (strpos($mime, 'image/') === 0 && !getimagesize($file['tmp_name'])) {
        throw new InvalidArgumentException('The image file is invalid.');
    }
    $directory = farmer_media_directory();
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Private upload storage could not be created.');
    }
    if (!chmod($directory, 0700)) {
        throw new RuntimeException('Private upload storage permissions could not be restricted.');
    }
    $name = bin2hex(random_bytes(20)) . '.' . $rules[$kind]['types'][$mime];
    $destination = $directory . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('The upload could not be saved.');
    }
    if (!chmod($destination, 0600)) {
        unlink($destination);
        throw new RuntimeException('The uploaded file permissions could not be restricted.');
    }
    return ['path' => $name, 'mime' => $mime];
}

function farmer_media_delete(?array $media): void
{
    if (!$media || !isset($media['path']) || !preg_match('/^[a-f0-9]{40}\.(jpg|png|webp|mp4|webm|ogg|m4a)$/', $media['path'])) {
        return;
    }
    $path = farmer_media_directory() . DIRECTORY_SEPARATOR . $media['path'];
    if (is_file($path) && !unlink($path)) {
        error_log('Farmer app could not remove an abandoned upload.');
    }
}

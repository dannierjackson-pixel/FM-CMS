<?php
/**
 * Family Market CMS - Upload one image from the content editor
 * Saves the file to the media library and returns its URL as JSON.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_admin_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Not signed in.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

if (!verify_csrf()) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid request. Reload the page and try again.']);
    exit;
}

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No image file was received.']);
    exit;
}

$file = $_FILES['file'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Upload failed (error code ' . (int) ($file['error'] ?? 0) . ').']);
    exit;
}

if ((int) ($file['size'] ?? 0) > cms_max_upload_bytes()) {
    http_response_code(400);
    echo json_encode(['error' => 'The image is too large. Maximum size is 5 MB.']);
    exit;
}

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
];

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
if ($finfo) {
    finfo_close($finfo);
}

if (!isset($allowed[$mime])) {
    http_response_code(400);
    echo json_encode(['error' => 'Only image files are allowed (jpg, png, gif, webp).']);
    exit;
}

$uploadDir = UPLOADS_DIR;
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    http_response_code(500);
    echo json_encode(['error' => 'Upload folder is not available.']);
    exit;
}

$safeName = bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
$dest = $uploadDir . '/' . $safeName;

if (!cms_store_uploaded_image($file['tmp_name'], $dest, $mime)) {
    http_response_code(500);
    echo json_encode(['error' => 'Could not save the uploaded file.']);
    exit;
}

$db = get_db();
ensure_media_alt_column();
$altText = trim((string) ($_POST['alt_text'] ?? ''));
$storedSize = (int) (filesize($dest) ?: ($file['size'] ?? 0));
$stmt = $db->prepare('INSERT INTO media (filename, original_name, mime_type, size, alt_text) VALUES (?,?,?,?,?)');
$stmt->execute([$safeName, (string) ($file['name'] ?? $safeName), $mime, $storedSize, $altText]);

echo json_encode([
    'url'      => rtrim(UPLOADS_URL, '/') . '/' . $safeName,
    'filename' => $safeName,
    'alt'      => $altText,
]);

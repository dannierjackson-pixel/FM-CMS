<?php
/**
 * Family Market CMS - Client Ad Server
 * Delete one ad: the ad row, its impression / click history and the media file.
 * The ad owner or an admin can do this.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user    = requireLogin($pdo);
$isAdmin = ($user['role'] ?? '') === 'admin';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the delete button on the ad page.');
}

if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Invalid request token.');
}

$adId = filter_input(INPUT_POST, 'ad_id', FILTER_VALIDATE_INT);

if (!$adId || $adId < 1) {
    http_response_code(400);
    exit('Invalid request.');
}

$stmt = $pdo->prepare(
    'SELECT id, owner_user_id, image_path, video_path FROM ads WHERE id = :id LIMIT 1'
);
$stmt->execute(['id' => $adId]);
$ad = $stmt->fetch();

if (!$ad) {
    http_response_code(404);
    exit('Ad not found.');
}

if (!$isAdmin && (int) $ad['owner_user_id'] !== (int) $user['id']) {
    http_response_code(403);
    exit('You can only delete your own ads.');
}

try {
    $pdo->beginTransaction();

    // Child tables have RESTRICT foreign keys: remove them first.
    foreach (['ad_alerts', 'ad_daily_stats', 'ad_events'] as $table) {
        $child = $pdo->prepare("DELETE FROM {$table} WHERE ad_id = :id");
        $child->execute(['id' => $adId]);
    }

    $delete = $pdo->prepare('DELETE FROM ads WHERE id = :id');
    $delete->execute(['id' => $adId]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Ad delete failed: ' . $e->getMessage());
    http_response_code(500);
    exit('The ad could not be deleted.');
}

if ((string) $ad['image_path'] !== '') {
    adsDeleteImageFile((string) $ad['image_path']);
}
if ((string) $ad['video_path'] !== '') {
    adsDeleteImageFile((string) $ad['video_path']);
}

header('Location: ads.php?deleted=1');
exit;

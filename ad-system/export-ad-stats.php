<?php
/**
 * Family Market CMS - Client Ad Server
 * Download the daily impression and click counts of one ad as a CSV file.
 * The ad owner or an admin can do this.
 *
 * Usage: export-ad-stats.php?id=123
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user    = requireLogin($pdo);
$isAdmin = ($user['role'] ?? '') === 'admin';
$adId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$adId || $adId < 1) {
    http_response_code(404);
    exit('Ad not found.');
}

$stmt = $pdo->prepare('SELECT id, owner_user_id FROM ads WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $adId]);
$ad = $stmt->fetch();

if (!$ad || (!$isAdmin && (int) $ad['owner_user_id'] !== (int) $user['id'])) {
    http_response_code(404);
    exit('Ad not found.');
}

$dailyStmt = $pdo->prepare(
    'SELECT stat_date, impressions, clicks
     FROM ad_daily_stats
     WHERE ad_id = :id
     ORDER BY stat_date ASC'
);
$dailyStmt->execute(['id' => $adId]);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="ad-' . $adId . '-daily-stats.csv"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');
fputcsv($out, ['date', 'impressions', 'clicks']);
foreach ($dailyStmt->fetchAll() as $row) {
    fputcsv($out, [
        (string) $row['stat_date'],
        (int) $row['impressions'],
        (int) $row['clicks'],
    ]);
}
fclose($out);
exit;

<?php
/**
 * Family Market CMS - Client Ad Server
 * Record a click and redirect to the ad destination URL.
 *
 * Usage: click-ad.php?id=123
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib.php';

$adId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$adId || $adId < 1) {
    http_response_code(404);
    exit('Ad not found.');
}

$stmt = $pdo->prepare(
    "SELECT a.destination_url, a.owner_user_id
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.id = :id AND a.status = 'active' AND u.status = 'active'
     LIMIT 1"
);
$stmt->execute(['id' => $adId]);
$ad = $stmt->fetch();

if (!$ad) {
    http_response_code(404);
    exit('Ad not found.');
}

$destination = (string) $ad['destination_url'];

if (!isValidHttpUrl($destination)) {
    http_response_code(400);
    exit('Invalid destination.');
}

try {
    $event = $pdo->prepare(
        "INSERT INTO ad_events (ad_id, event_type)
         VALUES (:ad_id, 'click')"
    );
    $event->execute(['ad_id' => $adId]);
} catch (Throwable $e) {
    error_log('Ad click tracking failed: ' . $e->getMessage());
    // Still redirect; do not block the user because of a tracking failure.
}

$pricing  = adsPricing($pdo);
$cpcCents = max(0, (int) $pricing['cpc_cents']);

if ($cpcCents > 0) {
    try {
        adsChargeWallet($pdo, (int) $ad['owner_user_id'], $cpcCents, 'Click on ad #' . $adId);
    } catch (Throwable $e) {
        error_log('Click charge failed: ' . $e->getMessage());
    }
}

header('Location: ' . $destination, true, 302);
exit;

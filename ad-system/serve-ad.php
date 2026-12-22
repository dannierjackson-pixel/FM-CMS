<?php
/**
 * Family Market CMS - Client Ad Server
 * Select and display one active ad for a zone (intended for use inside an iframe).
 *
 * Usage: serve-ad.php?zone=sidebar
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib.php';

$zone = (string) ($_GET['zone'] ?? '');

if (!in_array($zone, adsZones(), true)) {
    http_response_code(400);
    exit('Invalid zone.');
}

$pricing   = adsPricing($pdo);
$freeLimit = max(0, (int) $pricing['free_impressions']);
$cpmCents  = max(0, (int) $pricing['cpm_cents']);
$hasPrices = ($cpmCents > 0 || (int) $pricing['cpc_cents'] > 0);

$stmt = $pdo->prepare(
    "SELECT a.id, a.owner_user_id, a.image_path, a.alt_text,
            (SELECT COUNT(*) FROM ad_events AS e
              WHERE e.ad_id = a.id AND e.event_type = 'impression') AS impression_count,
            COALESCE((SELECT SUM(w.amount_cents) FROM wallet_transactions AS w
                       WHERE w.user_id = a.owner_user_id), 0) AS balance_cents
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.zone = :zone
       AND a.status = 'active'
       AND u.status = 'active'"
);
$stmt->execute(['zone' => $zone]);
$rows = $stmt->fetchAll();

// A paid ad runs while it has free impressions left or money in the wallet.
$eligible = [];
foreach ($rows as $row) {
    if ($hasPrices
        && (int) $row['impression_count'] >= $freeLimit
        && (int) $row['balance_cents'] <= 0
    ) {
        continue;
    }
    $eligible[] = $row;
}

if ($eligible === []) {
    // No ad can be shown in this zone – an empty response is fine for an iframe.
    http_response_code(204);
    exit;
}

$ad = $eligible[random_int(0, count($eligible) - 1)];

try {
    $event = $pdo->prepare(
        "INSERT INTO ad_events (ad_id, event_type)
         VALUES (:ad_id, 'impression')"
    );
    $event->execute(['ad_id' => $ad['id']]);
} catch (Throwable $e) {
    error_log('Ad impression tracking failed: ' . $e->getMessage());
    // Still show the ad; tracking failure should not blank the slot.
}

// Charge the price of 1,000 impressions once that many billed views are reached.
if ($cpmCents > 0) {
    $billable = (int) $ad['impression_count'] + 1 - $freeLimit;

    if ($billable > 0 && $billable % 1000 === 0) {
        try {
            adsChargeWallet(
                $pdo,
                (int) $ad['owner_user_id'],
                $cpmCents,
                '1,000 impressions on ad #' . (int) $ad['id']
            );
        } catch (Throwable $e) {
            error_log('Impression charge failed: ' . $e->getMessage());
        }
    }
}

$imageUrl = adImageUrl((string) $ad['image_path']);
$clickUrl = adClickUrl((int) $ad['id']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Advertisement</title>
    <style>
        html, body { margin: 0; padding: 0; background: transparent; }
        a { display: block; }
        img { display: block; max-width: 100%; height: auto; border: 0; }
    </style>
</head>
<body>
    <a href="<?= h($clickUrl) ?>"
       target="_blank" rel="noopener noreferrer nofollow">
        <img src="<?= h($imageUrl) ?>"
             alt="<?= h((string) $ad['alt_text']) ?>"
             loading="lazy">
    </a>
</body>
</html>

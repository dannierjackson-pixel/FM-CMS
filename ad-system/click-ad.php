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

$today = date('Y-m-d');
$stmt = $pdo->prepare(
    "SELECT a.destination_url, a.owner_user_id, a.ad_type,
            a.daily_budget_cents, a.total_budget_cents,
            COALESCE((SELECT SUM(s.spend_cents) FROM ad_daily_stats AS s
                       WHERE s.ad_id = a.id), 0) AS total_spent_cents,
            COALESCE((SELECT s.spend_cents FROM ad_daily_stats AS s
                       WHERE s.ad_id = a.id AND s.stat_date = :today LIMIT 1), 0) AS today_spent_cents
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.id = :id AND a.status = 'active' AND u.status = 'active'
       AND (a.expires_at IS NULL OR a.expires_at >= :today2)
     LIMIT 1"
);
$stmt->execute(['id' => $adId, 'today' => $today, 'today2' => $today]);
$ad = $stmt->fetch();

if (!$ad) {
    http_response_code(404);
    exit('Ad not found.');
}

$destination = (string) $ad['destination_url'];

if (adsDestinationUrlError($destination) !== null) {
    http_response_code(400);
    exit('Invalid destination.');
}

// Click protection: count one click per visitor and ad in the time window.
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$clickKey = (string) $adId;
$lastClick = isset($_SESSION['fmads_ad_clicks'][$clickKey]) ? (int) $_SESSION['fmads_ad_clicks'][$clickKey] : 0;
$window = defined('ADS_CLICK_DEDUPE_SECONDS') ? ADS_CLICK_DEDUPE_SECONDS : 86400;

if (!adsIsBot() && ($lastClick <= 0 || (time() - $lastClick) >= $window) && adsVisitorClickAllowed()) {
    $_SESSION['fmads_ad_clicks'][$clickKey] = time();

    try {
        adsRecordAdEvent($pdo, $adId, 'click');
    } catch (Throwable $e) {
        error_log('Ad click tracking failed: ' . $e->getMessage());
    }

    $pricing = adsPricing($pdo);
    $rates = adsAdRates($pricing, (string) ($ad['ad_type'] ?? 'image'));
    $cpcCents = (int) $rates['cpc_cents'];

    $dailyBudget = max(0, (int) ($ad['daily_budget_cents'] ?? 0));
    $totalBudget = max(0, (int) ($ad['total_budget_cents'] ?? 0));
    $budgetReached = ($dailyBudget > 0 && (int) $ad['today_spent_cents'] >= $dailyBudget)
        || ($totalBudget > 0 && (int) $ad['total_spent_cents'] >= $totalBudget);

    if ($cpcCents > 0 && !$budgetReached) {
        try {
            adsChargeAdWallet(
                $pdo,
                (int) $ad['owner_user_id'],
                (int) $adId,
                $cpcCents,
                ((string) ($ad['ad_type'] ?? 'image') === 'video' ? 'Video: ' : '')
                    . 'Click on ad #' . $adId
            );
        } catch (Throwable $e) {
            error_log('Click charge failed: ' . $e->getMessage());
        }
    }
}

header('Location: ' . $destination, true, 302);
exit;

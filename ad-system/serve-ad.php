<?php
/**
 * Family Market CMS - Client Ad Server
 * Select and display one active ad for a zone (intended for use inside an iframe).
 *
 * Usage: serve-ad.php?zone=sidebar
 *        serve-ad.php?zone=video&overlay=1
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib.php';

$zone = (string) ($_GET['zone'] ?? '');
$isOverlay = ($zone === 'video' && (string) ($_GET['overlay'] ?? '') === '1');

if (!in_array($zone, adsZones(), true)) {
    http_response_code(400);
    exit('Invalid zone.');
}

$isVideoZone = ($zone === 'video');

if ($isOverlay) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
}

$pricing   = adsPricing($pdo);
$freeLimit = max(0, (int) $pricing['free_impressions']);
$today     = date('Y-m-d');

$targetStatesSelect = adsColumnExists($pdo, 'ads', 'target_states') ? 'a.target_states' : "'' AS target_states";

$stmt = $pdo->prepare(
    "SELECT a.id, a.owner_user_id, a.ad_type, a.image_path, a.video_path,
            a.duration_seconds, a.alt_text,
            a.daily_budget_cents, a.total_budget_cents, " . $targetStatesSelect . ",
            (SELECT COUNT(*) FROM ad_events AS e
              WHERE e.ad_id = a.id AND e.event_type = 'impression') AS impression_count,
            COALESCE((SELECT SUM(w.amount_cents) FROM wallet_transactions AS w
                       WHERE w.user_id = a.owner_user_id), 0) AS balance_cents,
            COALESCE((SELECT SUM(s.spend_cents) FROM ad_daily_stats AS s
                       WHERE s.ad_id = a.id), 0) AS total_spent_cents,
            COALESCE((SELECT s.spend_cents FROM ad_daily_stats AS s
                       WHERE s.ad_id = a.id AND s.stat_date = :today LIMIT 1), 0) AS today_spent_cents
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.zone = :zone
       AND a.status = 'active'
       AND u.status = 'active'
       AND (a.expires_at IS NULL OR a.expires_at >= :today2)"
);
$stmt->execute(['zone' => $zone, 'today' => $today, 'today2' => $today]);
$rows = $stmt->fetchAll();

$eligible = [];
$visitorRegion = null;
$geoChecked = false;
foreach ($rows as $row) {
    $adType = (string) ($row['ad_type'] ?? 'image');
    if ($isVideoZone) {
        if ($adType !== 'video' || (string) $row['video_path'] === '') {
            continue;
        }
    } else {
        if ($adType !== 'image' || (string) $row['image_path'] === '') {
            continue;
        }
    }

    $rates = adsAdRates($pricing, $adType);
    $hasPrices = ($rates['cpm_cents'] > 0 || $rates['cpc_cents'] > 0);

    // State and province targeting. Ads with no target show everywhere.
    $targetStates = trim((string) ($row['target_states'] ?? ''));
    if ($targetStates !== '') {
        if (!$geoChecked) {
            $visitorRegion = adsVisitorRegion();
            $geoChecked = true;
        }
        if (!adsAdMatchesRegion($targetStates, $visitorRegion)) {
            continue;
        }
    }

    // Stop serving when the daily or total budget is reached.
    $dailyBudget = max(0, (int) ($row['daily_budget_cents'] ?? 0));
    $totalBudget = max(0, (int) ($row['total_budget_cents'] ?? 0));
    if (($dailyBudget > 0 && (int) $row['today_spent_cents'] >= $dailyBudget)
        || ($totalBudget > 0 && (int) $row['total_spent_cents'] >= $totalBudget)
    ) {
        continue;
    }

    if ($hasPrices
        && (int) $row['impression_count'] >= $freeLimit
        && (int) $row['balance_cents'] <= 0
    ) {
        continue;
    }

    $row['rates'] = $rates;
    $eligible[] = $row;
}

if ($eligible === []) {
    if ($isOverlay) {
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Advertisement</title></head>
<body style="margin:0;background:transparent;">
<script>
(function () {
    var frame = null;
    try {
        frame = window.frameElement;
    } catch (e) {}
    var slot = null;
    try {
        slot = frame && frame.closest ? frame.closest('.fmads-video-ad-slot') : null;
    } catch (e) {}
    if (slot && slot.parentNode)
        slot.parentNode.removeChild(slot);
    try {
        if (window.parent && window.parent !== window)
            window.parent.postMessage({ type: 'fmads-video-ad-close' }, '*');
    } catch (e) {}
})();
</script>
</body>
</html>
<?php
        exit;
    }

    // No ad can be shown in this zone – an empty response is fine for an iframe.
    http_response_code(204);
    exit;
}

$ad = $eligible[random_int(0, count($eligible) - 1)];
$adType = (string) $ad['ad_type'];
$rates = $ad['rates'];
$cpmCents = (int) $rates['cpm_cents'];

// Bots are filtered out. Each visitor also has a daily impression cap per ad.
// Extra views still show the ad, but they are not counted or billed.
$countImpression = !adsIsBot() && adsVisitorImpressionAllowed((int) $ad['id']);

if ($countImpression) {
    $adId = (int) $ad['id'];

    try {
        $pdo->beginTransaction();

        // Lock the ad row so only one request can count and bill an impression at a time.
        $lock = $pdo->prepare('SELECT id FROM ads WHERE id = :id FOR UPDATE');
        $lock->execute(['id' => $adId]);
        if ($lock->fetchColumn() === false) {
            $pdo->rollBack();
            $countImpression = false;
        } else {
            adsRecordAdEvent($pdo, $adId, 'impression');

            $countStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM ad_events
                 WHERE ad_id = :id AND event_type = 'impression'"
            );
            $countStmt->execute(['id' => $adId]);
            $impressionNumber = (int) $countStmt->fetchColumn();

            // Charge the price of 1,000 impressions once that many billed views are reached.
            if (adsImpressionChargeDue($impressionNumber, $freeLimit, $cpmCents)) {
                adsChargeAdWallet(
                    $pdo,
                    (int) $ad['owner_user_id'],
                    $adId,
                    $cpmCents,
                    ($adType === 'video' ? 'Video: ' : '')
                        . '1,000 impressions on ad #' . $adId
                );
            }

            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $countImpression = false;
        error_log('Ad impression tracking failed: ' . $e->getMessage());
        // Still show the ad; tracking failure should not blank the slot.
    }
}

$clickUrl = adClickUrl((int) $ad['id']);

if ($adType === 'video') {
    $videoUrl = adImageUrl((string) $ad['video_path']);
    header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Video advertisement</title>
    <style>
        html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: transparent; overflow: hidden; }
        .fmads-video-overlay { position: relative; width: 100%; height: 100%; background: #000; }
        .fmads-video-link { display: block; width: 100%; height: 100%; }
        .fmads-video-link video { display: block; width: 100%; height: 100%; object-fit: contain; background: #000; cursor: pointer; }
        .fmads-video-skip { position: absolute; top: 8px; right: 8px; z-index: 3; padding: 4px 10px; border: 1px solid rgba(255,255,255,.7); border-radius: 4px; background: rgba(0,0,0,.6); color: #fff; font: 12px/1.4 Arial, sans-serif; cursor: pointer; }
        .fmads-video-tag { position: absolute; left: 8px; bottom: 8px; z-index: 3; padding: 2px 6px; border-radius: 3px; background: rgba(0,0,0,.6); color: #fff; font: 11px/1.4 Arial, sans-serif; pointer-events: none; }
    </style>
</head>
<body>
    <div class="fmads-video-overlay">
        <a class="fmads-video-link" href="<?= h($clickUrl) ?>"
           target="_blank" rel="noopener noreferrer nofollow">
            <video id="fmads-video" autoplay muted playsinline preload="auto"
                   data-duration="<?= (int) $ad['duration_seconds'] ?>">
                <source src="<?= h($videoUrl) ?>" type="<?= str_ends_with(strtolower($videoUrl), '.webm') ? 'video/webm' : 'video/mp4' ?>">
            </video>
        </a>
        <span class="fmads-video-tag">Ad</span>
        <button type="button" class="fmads-video-skip" id="fmads-skip">Skip</button>
    </div>
    <script>
    (function () {
        var frame = null;
        try {
            frame = window.frameElement;
        } catch (e) {}
        var slot = null;
        try {
            slot = frame && frame.closest ? frame.closest('.fmads-video-ad-slot') : null;
        } catch (e) {}

        function closeSlot() {
            if (slot && slot.parentNode) {
                slot.parentNode.removeChild(slot);
            } else if (frame && frame.style) {
                try {
                    frame.style.display = 'none';
                } catch (e) {}
            }
            try {
                if (window.parent && window.parent !== window)
                    window.parent.postMessage({ type: 'fmads-video-ad-close' }, '*');
            } catch (e) {}
        }

        var video = document.getElementById('fmads-video');
        var skip = document.getElementById('fmads-skip');

        if (skip)
            skip.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); closeSlot(); });

        if (video) {
            video.addEventListener('ended', closeSlot);
            video.addEventListener('error', closeSlot);

            function start() {
                if (typeof video.play !== 'function')
                    return;
                var play = video.play();
                if (play && typeof play.catch === 'function')
                    play.catch(function () { /* Browser blocked autoplay: show first frame. */ });
            }

            if (video.readyState >= 2)
                start();
            else
                video.addEventListener('loadeddata', start);

            var source = video.querySelector('source');
            if (source)
                source.addEventListener('error', closeSlot);
        }
    })();
    </script>
</body>
</html>
<?php
    exit;
}

$imageUrl = adImageUrl((string) $ad['image_path']);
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

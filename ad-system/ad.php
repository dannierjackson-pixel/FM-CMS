<?php
/**
 * Family Market CMS - Client Ad Server
 * One ad in detail: media preview, destination, stats, budgets and actions.
 * The owner can edit or delete it. An admin can delete it.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user     = requireLogin($pdo);
$isAdmin  = ($user['role'] ?? '') === 'admin';
$viewerId = (int) $user['id'];

$adId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$adId || $adId < 1) {
    http_response_code(404);
    exit('Ad not found.');
}

$stmt = $pdo->prepare(
    "SELECT a.id, a.owner_user_id, a.zone, a.name, a.ad_type, a.destination_url,
            a.image_path, a.video_path, a.duration_seconds,
            a.daily_budget_cents, a.total_budget_cents, a.expires_at, a.pause_reason,
            a.alt_text, a.status, a.created_at, a.updated_at,
            u.display_name, u.email, u.status AS owner_status,
            (SELECT COUNT(*) FROM ad_events AS e
              WHERE e.ad_id = a.id AND e.event_type = 'impression') AS impressions,
            (SELECT COUNT(*) FROM ad_events AS e
              WHERE e.ad_id = a.id AND e.event_type = 'click') AS clicks
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.id = :id
     LIMIT 1"
);
$stmt->execute(['id' => $adId]);
$ad = $stmt->fetch();

$isOwner = $ad !== false && (int) $ad['owner_user_id'] === $viewerId;

if (!$ad || (!$isAdmin && !$isOwner)) {
    http_response_code(404);
    exit('Ad not found.');
}

$message    = '';
$statusNote = '';

if (($_GET['saved'] ?? '') === '1') {
    $message = 'Your ad was saved. It is waiting for review and will not show until it is approved.';
}

if ($ad['status'] === 'pending') {
    $statusNote = 'This ad is waiting for review, so it does not show on the site yet.';
} elseif ($ad['status'] === 'rejected') {
    $statusNote = 'This ad was rejected. Change the ad or the media and send it for review again.';
} elseif ($ad['status'] === 'paused') {
    $statusNote = adsPauseReasonText((string) $ad['pause_reason']);
} elseif ($ad['owner_status'] !== 'active') {
    $statusNote = 'The advertiser account is suspended, so this ad does not show on the site.';
}

$adType   = ($ad['ad_type'] ?? 'image') === 'video' ? 'video' : 'image';
$imageUrl = $adType === 'image' ? adImageUrl((string) $ad['image_path']) : '';
$videoUrl = $adType === 'video' ? adImageUrl((string) $ad['video_path']) : '';
$dailyStats = adsAdDailyStats($pdo, (int) $ad['id'], 14);

$pricing = adsPricing($pdo);
$dailyBudget = max(0, (int) ($ad['daily_budget_cents'] ?? 0));
$totalBudget = max(0, (int) ($ad['total_budget_cents'] ?? 0));
$todaySpent  = adsAdSpendCents($pdo, (int) $ad['id'], true);
$totalSpent  = adsAdSpendCents($pdo, (int) $ad['id'], false);
[$alertState, $alertItems] = adsAdAlertItems($pricing, $ad, $totalSpent, $todaySpent);
$bShowTopUpLink = ($ad['status'] === 'paused' && (string) $ad['pause_reason'] === 'wallet');

if ($statusNote === '' && $ad['status'] === 'active') {
    $ownerBalance = walletBalanceCents($pdo, (int) $ad['owner_user_id']);
    $rates = adsAdRates($pricing, $adType);
    $hasPrices = ($rates['cpm_cents'] > 0 || $rates['cpc_cents'] > 0);

    if ($alertState['expired']) {
        $statusNote = 'This ad passed its end date, so it does not show on the site.';
    } elseif ($alertState['total_reached']) {
        $statusNote = 'This ad reached its total budget, so it does not show on the site.';
    } elseif ($alertState['daily_reached']) {
        $statusNote = 'This ad reached its daily budget today, so it does not show again until tomorrow.';
    } elseif ($hasPrices && (int) $ad['impressions'] >= max(0, (int) $pricing['free_impressions'])
        && $ownerBalance <= 0
    ) {
        $statusNote = 'This ad is not showing because the wallet is empty. Add funds to start it again.';
        $bShowTopUpLink = true;
    }
}

if ($ad['status'] === 'active' || ($ad['status'] === 'paused' && $ad['pause_reason'] === 'daily_budget')) {
    foreach ($alertItems as $item) {
        $statusNote = trim($statusNote . ' ' . $item['message']);
        if (!empty($item['top_up'])) {
            $bShowTopUpLink = true;
        }
    }
}

$pageTitle  = 'Ad: ' . (string) $ad['name'];
$activePage = 'ads.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1><?= h((string) $ad['name']) ?></h1>
    <p class="note">
        <?= $isAdmin
            ? h((string) ($ad['display_name'] ?: $ad['email'])) . ' (' . h((string) $ad['email']) . ')'
            : 'Your ad' ?>
        · Status:
        <span class="status-<?= h((string) $ad['status']) ?>"><?= h(ucfirst((string) $ad['status'])) ?></span>
    </p>

    <?php if ($message !== ''): ?>
        <p class="ok"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($statusNote !== ''): ?>
        <p class="wait"><?= h($statusNote) ?>
            <?php if ($bShowTopUpLink): ?>
                <a href="top-up.php">Add funds</a>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <h2>Preview</h2>
    <p>
        <?php if ($adType === 'video'): ?>
            <video class="ad-preview" controls muted playsinline preload="metadata"
                   src="<?= h($videoUrl) ?>"></video>
        <?php else: ?>
            <a href="<?= h($imageUrl) ?>" target="_blank" rel="noopener noreferrer">
                <img class="ad-preview" src="<?= h($imageUrl) ?>"
                     alt="<?= h((string) $ad['alt_text']) ?>">
            </a>
        <?php endif; ?>
    </p>
    <p class="note">
        <?php if ($adType === 'video'): ?>
            <a href="<?= h($videoUrl) ?>" target="_blank" rel="noopener noreferrer">Open the video file</a>
        <?php else: ?>
            <a href="<?= h($imageUrl) ?>" target="_blank" rel="noopener noreferrer">Open the image at full size</a>
        <?php endif; ?>
    </p>

    <h2>Details</h2>
    <div class="card">
        <dl>
            <dt>Ad name</dt>
            <dd><?= h((string) $ad['name']) ?></dd>

            <dt>Ad type</dt>
            <dd><?= $adType === 'video' ? 'Video' : 'Image' ?></dd>

            <?php if ($adType === 'video'): ?>
                <dt>Video length</dt>
                <dd><?= (int) $ad['duration_seconds'] ?> seconds</dd>
            <?php endif; ?>

            <dt>Zone</dt>
            <dd><?= h((string) $ad['zone']) ?></dd>

            <dt>Destination URL</dt>
            <dd>
                <a href="<?= h((string) $ad['destination_url']) ?>" target="_blank"
                   rel="noopener noreferrer"><?= h((string) $ad['destination_url']) ?></a>
            </dd>

            <dt>Alt text</dt>
            <dd>
                <?= $ad['alt_text'] !== ''
                    ? h((string) $ad['alt_text'])
                    : '<span class="note">Not set</span>' ?>
            </dd>

            <?php if ($isAdmin): ?>
                <dt>Advertiser</dt>
                <dd>
                    <a href="admin-user.php?id=<?= (int) $ad['owner_user_id'] ?>">
                        <?= h((string) $ad['display_name']) ?>
                    </a>
                    <div class="note">
                        <?= h((string) $ad['email']) ?>
                        · <?= $ad['owner_status'] === 'active' ? 'Active account' : 'Suspended account' ?>
                    </div>
                </dd>
            <?php endif; ?>

            <dt>Impressions</dt>
            <dd><?= (int) $ad['impressions'] ?></dd>

            <dt>Clicks</dt>
            <dd><?= (int) $ad['clicks'] ?></dd>

            <dt>Daily budget</dt>
            <dd>
                <?php if ($dailyBudget > 0): ?>
                    $<?= h(dollarsFromCents($dailyBudget)) ?> <?= h(ADS_CURRENCY) ?>
                    <span class="note">· spent today: $<?= h(dollarsFromCents($todaySpent)) ?></span>
                <?php else: ?>
                    <span class="note">No limit</span>
                <?php endif; ?>
            </dd>

            <dt>Total budget</dt>
            <dd>
                <?php if ($totalBudget > 0): ?>
                    $<?= h(dollarsFromCents($totalBudget)) ?> <?= h(ADS_CURRENCY) ?>
                    <span class="note">· spent so far: $<?= h(dollarsFromCents($totalSpent)) ?></span>
                <?php else: ?>
                    <span class="note">No limit</span>
                <?php endif; ?>
            </dd>

            <dt>End date</dt>
            <dd>
                <?php if ($alertState['expires_at'] !== ''): ?>
                    <?= h((string) $alertState['expires_at']) ?>
                <?php else: ?>
                    <span class="note">No end date</span>
                <?php endif; ?>
            </dd>

            <dt>Created</dt>
            <dd><?= h((string) $ad['created_at']) ?></dd>

            <dt>Last changed</dt>
            <dd><?= h((string) $ad['updated_at']) ?></dd>
        </dl>
    </div>

    <h2>Daily stats</h2>
    <p class="note">Impressions and clicks for each of the last 14 days.
        Hover a bar to see the day and the count.</p>
    <?= adsDailyChartHtml($dailyStats, 'impressions', 'Impressions per day', 'impressions') ?>
    <?= adsDailyChartHtml($dailyStats, 'clicks', 'Clicks per day', 'clicks') ?>
    <p><a href="export-ad-stats.php?id=<?= (int) $ad['id'] ?>">Download all daily stats as CSV</a></p>

    <h2>Safety checks</h2>
    <div class="card">
        <ul>
            <?php foreach (adsAdSafetyChecklist($ad) as $check): ?>
                <li><?= $check['ok'] ? 'OK' : 'CHECK' ?> — <?= h($check['label']) ?>: <?= h($check['detail']) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <h2>Actions</h2>

    <div class="nav">
        <?php if ($isOwner): ?>
            <a href="edit-ad.php?id=<?= (int) $ad['id'] ?>">Edit this ad</a>
        <?php endif; ?>

        <a href="ads.php">Back to <?= $isAdmin ? 'all ads' : 'my ads' ?></a>
    </div>

    <h2>Delete</h2>
    <p class="note">
        Deleting removes the ad, its media file and its impression / click history.
        This cannot be undone.
    </p>

    <form method="post" action="delete-ad.php">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="ad_id" value="<?= (int) $ad['id'] ?>">
        <button type="submit"
            onclick="return confirm('Delete this ad and its media? This cannot be undone.');">
            Delete this ad
        </button>
    </form>

<?php require __DIR__ . '/footer.php'; ?>

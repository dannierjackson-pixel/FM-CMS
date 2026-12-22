<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser dashboard: own ads, stats summary, wallet balance, and alerts.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user = requireLogin($pdo);

$stmt = $pdo->prepare(
    "SELECT
         a.id,
         a.name,
         a.ad_type,
         a.zone,
         a.status,
         a.pause_reason,
         a.daily_budget_cents,
         a.total_budget_cents,
         a.expires_at,
         a.created_at,
         COALESCE(SUM(CASE WHEN e.event_type = 'impression' THEN 1 ELSE 0 END), 0)
             AS impressions,
         COALESCE(SUM(CASE WHEN e.event_type = 'click' THEN 1 ELSE 0 END), 0)
             AS clicks
     FROM ads AS a
     LEFT JOIN ad_events AS e ON e.ad_id = a.id
     WHERE a.owner_user_id = :owner_id
     GROUP BY a.id, a.name, a.ad_type, a.zone, a.status, a.pause_reason,
              a.daily_budget_cents, a.total_budget_cents, a.expires_at, a.created_at
     ORDER BY a.created_at DESC"
);
$stmt->execute(['owner_id' => $user['id']]);
$ads = $stmt->fetchAll();

$totalImpressions = 0;
$totalClicks = 0;
$pricing = adsPricing($pdo);
$userAlerts = [];

foreach ($ads as $ad) {
    $totalImpressions += (int) $ad['impressions'];
    $totalClicks += (int) $ad['clicks'];

    $todaySpent = adsAdSpendCents($pdo, (int) $ad['id'], true);
    $totalSpent = adsAdSpendCents($pdo, (int) $ad['id'], false);
    [$alertState, $alertItems] = adsAdAlertItems($pricing, $ad, $totalSpent, $todaySpent);

    if ($ad['status'] === 'paused' && $ad['pause_reason'] === 'wallet') {
        $userAlerts[] = [
            'id' => (int) $ad['id'],
            'name' => (string) $ad['name'],
            'message' => 'This ad is paused because your wallet is empty. Add funds to start it again.',
            'top_up' => true,
        ];
    } elseif ($ad['status'] === 'active' || ($ad['status'] === 'paused' && $ad['pause_reason'] === 'daily_budget')) {
        foreach ($alertItems as $item) {
            $userAlerts[] = [
                'id' => (int) $ad['id'],
                'name' => (string) $ad['name'],
                'message' => (string) $item['message'],
                'top_up' => !empty($item['top_up']),
            ];
        }
    }
}

$isAdmin = ($user['role'] ?? '') === 'admin';
$balance = walletBalanceCents($pdo, (int) $user['id']);

$pageTitle  = 'Advertiser dashboard';
$activePage = 'dashboard.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1>Advertiser dashboard</h1>
    <p>Signed in as <?= h((string) $user['email']) ?>
        <?php if ($isAdmin): ?>
            <span>(admin)</span>
        <?php endif; ?>
    </p>

    <div class="summary">
        <p>Wallet balance: <strong>$<?= h(dollarsFromCents($balance)) ?></strong>
            <?= h(ADS_CURRENCY) ?></p>
        <p>Total impressions: <strong><?= $totalImpressions ?></strong></p>
        <p>Total clicks: <strong><?= $totalClicks ?></strong></p>
    </div>

    <?php if ($userAlerts): ?>
        <div class="wait">
            <p><strong>Ad alerts</strong></p>
            <ul>
                <?php foreach ($userAlerts as $alert): ?>
                    <li>
                        <a href="ad.php?id=<?= (int) $alert['id'] ?>"><?= h((string) $alert['name']) ?></a>:
                        <?= h((string) $alert['message']) ?>
                        <?php if (!empty($alert['top_up'])): ?>
                            <a href="top-up.php">Add funds</a>
                        <?php endif; ?>
                        <a href="edit-ad.php?id=<?= (int) $alert['id'] ?>">Edit ad</a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="note">Edit the ad to add budget or change the end date. A paused ad starts
                again after an admin approves the change. A daily budget pause starts again tomorrow.
                A wallet pause starts again after a top-up.</p>
        </div>
    <?php endif; ?>

    <h2>Your ads</h2>
    <p class="note"><a href="ads.php">Search your ads, open one full size, or change it</a></p>
    <p class="note"><?= h(adsPricingSummary($pricing)) ?></p>

    <?php if (!$ads): ?>
        <p>You haven’t created any ads yet. <a href="create-ad.php">Create your first ad</a>.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Zone</th>
                    <th>Status</th>
                    <th>Impressions</th>
                    <th>Clicks</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ads as $ad): ?>
                    <tr>
                        <td><?= h((string) $ad['name']) ?></td>
                        <td><?= ($ad['ad_type'] ?? 'image') === 'video' ? 'Video' : 'Image' ?></td>
                        <td><?= h((string) $ad['zone']) ?></td>
                        <td class="status-<?= h((string) $ad['status']) ?>">
                            <?= h((string) $ad['status']) ?>
                            <?php if ($ad['status'] === 'paused' && (string) $ad['pause_reason'] !== ''): ?>
                                <div class="note"><?= h(adsPauseReasonShort((string) $ad['pause_reason'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $ad['impressions'] ?></td>
                        <td class="num"><?= (int) $ad['clicks'] ?></td>
                        <td class="note"><?= h((string) $ad['created_at']) ?></td>
                        <td>
                            <div class="row-actions">
                                <a href="ad.php?id=<?= (int) $ad['id'] ?>">View</a>
                                <a href="edit-ad.php?id=<?= (int) $ad['id'] ?>">Edit</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

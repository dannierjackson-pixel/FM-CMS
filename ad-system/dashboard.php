<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser dashboard: own ads, stats summary, wallet balance.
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
         a.zone,
         a.status,
         a.created_at,
         COALESCE(SUM(CASE WHEN e.event_type = 'impression' THEN 1 ELSE 0 END), 0)
             AS impressions,
         COALESCE(SUM(CASE WHEN e.event_type = 'click' THEN 1 ELSE 0 END), 0)
             AS clicks
     FROM ads AS a
     LEFT JOIN ad_events AS e ON e.ad_id = a.id
     WHERE a.owner_user_id = :owner_id
     GROUP BY a.id, a.name, a.zone, a.status, a.created_at
     ORDER BY a.created_at DESC"
);
$stmt->execute(['owner_id' => $user['id']]);
$ads = $stmt->fetchAll();

$totalImpressions = 0;
$totalClicks = 0;

foreach ($ads as $ad) {
    $totalImpressions += (int) $ad['impressions'];
    $totalClicks += (int) $ad['clicks'];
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

    <h2>Your ads</h2>
    <p class="note"><a href="ads.php">Search your ads, open one full size, or change it</a></p>
    <p class="note"><?= h(adsPricingSummary(adsPricing($pdo))) ?></p>

    <?php if (!$ads): ?>
        <p>You haven’t created any ads yet. <a href="create-ad.php">Create your first ad</a>.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Name</th>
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
                        <td><?= h((string) $ad['zone']) ?></td>
                        <td class="status-<?= h((string) $ad['status']) ?>">
                            <?= h((string) $ad['status']) ?>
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

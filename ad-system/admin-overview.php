<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin overview: aggregate activity, wallet figures and items that need attention.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);

$eventStmt = $pdo->query(
    "SELECT
         COALESCE(SUM(event_type = 'impression'), 0) AS impressions,
         COALESCE(SUM(event_type = 'click'), 0) AS clicks
     FROM ad_events"
);
$events = $eventStmt->fetch();

$adStmt = $pdo->query(
    "SELECT
         COUNT(*) AS total_ads,
         COALESCE(SUM(status = 'pending'), 0) AS pending_ads,
         COALESCE(SUM(status = 'active'), 0) AS active_ads,
         COALESCE(SUM(status = 'rejected'), 0) AS rejected_ads
     FROM ads"
);
$adCounts = $adStmt->fetch();

$walletStmt = $pdo->query(
    "SELECT
         COALESCE(SUM(CASE WHEN transaction_type = 'top_up'
                           THEN amount_cents ELSE 0 END), 0) AS topups_cents,
         COALESCE(SUM(CASE WHEN transaction_type = 'ad_charge'
                           THEN ABS(amount_cents) ELSE 0 END), 0) AS ad_charges_cents
     FROM wallet_transactions"
);
$wallet = $walletStmt->fetch();

$userStmt = $pdo->query(
    "SELECT
         COUNT(*) AS total_users,
         COALESCE(SUM(role = 'advertiser'), 0) AS advertisers
     FROM users
     WHERE status = 'active'"
);
$users = $userStmt->fetch();

$pricing = adsPricing($pdo);

$pendingListStmt = $pdo->query(
    "SELECT a.id, a.name, a.created_at, u.email, u.display_name
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.status = 'pending'
     ORDER BY a.created_at ASC
     LIMIT 10"
);
$pendingList = $pendingListStmt->fetchAll();

$pausedListStmt = $pdo->query(
    "SELECT a.id, a.name, a.pause_reason, u.email, u.display_name
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.status = 'paused'
       AND a.pause_reason IN ('total_budget', 'daily_budget', 'expiry', 'wallet')
     ORDER BY a.updated_at DESC
     LIMIT 20"
);
$pausedList = $pausedListStmt->fetchAll();

$endingSoon = [];
$expiryDays = max(0, min(365, (int) ($pricing['expiry_alert_days'] ?? 3)));
if ($expiryDays > 0) {
    $soonStmt = $pdo->prepare(
        "SELECT a.id, a.name, a.expires_at, u.email, u.display_name
         FROM ads AS a
         JOIN users AS u ON u.id = a.owner_user_id
         WHERE a.status = 'active'
           AND a.expires_at IS NOT NULL
           AND a.expires_at >= :today
           AND a.expires_at <= :until
         ORDER BY a.expires_at ASC
         LIMIT 20"
    );
    $soonStmt->execute([
        'today' => date('Y-m-d'),
        'until' => date('Y-m-d', strtotime('today +' . $expiryDays . ' days')),
    ]);
    $endingSoon = $soonStmt->fetchAll();
}

$lowWallets = [];
$lowWalletCents = max(0, (int) ($pricing['wallet_low_alert_cents'] ?? 500));
if ($lowWalletCents > 0) {
    $lowStmt = $pdo->prepare(
        "SELECT t.id, t.display_name, t.email, t.balance_cents, t.relevant_ads
         FROM (
             SELECT u.id, u.display_name, u.email,
                    COALESCE((SELECT SUM(w.amount_cents)
                              FROM wallet_transactions AS w
                              WHERE w.user_id = u.id), 0) AS balance_cents,
                    (SELECT COUNT(*)
                     FROM ads AS a
                     WHERE a.owner_user_id = u.id
                       AND (a.status = 'active'
                            OR (a.status = 'paused' AND a.pause_reason = 'wallet'))) AS relevant_ads
             FROM users AS u
             WHERE u.status = 'active'
         ) AS t
         WHERE t.balance_cents <= :threshold
           AND t.relevant_ads > 0
         ORDER BY t.balance_cents ASC
         LIMIT 20"
    );
    $lowStmt->execute(['threshold' => $lowWalletCents]);
    $lowWallets = $lowStmt->fetchAll();
}

$pageTitle  = 'Admin overview';
$activePage = 'admin-overview.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Admin overview</h1>

    <h2>Needs attention</h2>
    <?php if (!$pendingList && !$pausedList && !$lowWallets && !$endingSoon): ?>
        <p>No items need attention now.</p>
    <?php endif; ?>

    <?php if ($pendingList): ?>
        <h3>Pending ads (<?= (int) $adCounts['pending_ads'] ?>)</h3>
        <ul>
            <?php foreach ($pendingList as $item): ?>
                <li>
                    <a href="ad.php?id=<?= (int) $item['id'] ?>"><?= h((string) $item['name']) ?></a>
                    · <?= h((string) ($item['display_name'] ?: $item['email'])) ?>
                    · <?= h((string) $item['created_at']) ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p><a href="admin-ads.php">Review pending ads</a></p>
    <?php endif; ?>

    <?php if ($pausedList): ?>
        <h3>Paused ads</h3>
        <ul>
            <?php foreach ($pausedList as $item): ?>
                <li>
                    <a href="ad.php?id=<?= (int) $item['id'] ?>"><?= h((string) $item['name']) ?></a>
                    · <?= h((string) ($item['display_name'] ?: $item['email'])) ?>
                    · <?= h(adsPauseReasonShort((string) $item['pause_reason'])) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($lowWallets): ?>
        <h3>Low wallets</h3>
        <ul>
            <?php foreach ($lowWallets as $item): ?>
                <li>
                    <a href="admin-user.php?id=<?= (int) $item['id'] ?>"><?= h((string) ($item['display_name'] ?: $item['email'])) ?></a>
                    · balance $<?= h(dollarsFromCents((int) $item['balance_cents'])) ?>
                    · <?= (int) $item['relevant_ads'] ?> active or wallet-paused ad(s)
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($endingSoon): ?>
        <h3>Ads ending soon</h3>
        <ul>
            <?php foreach ($endingSoon as $item): ?>
                <li>
                    <a href="ad.php?id=<?= (int) $item['id'] ?>"><?= h((string) $item['name']) ?></a>
                    · <?= h((string) ($item['display_name'] ?: $item['email'])) ?>
                    · ends <?= h((string) $item['expires_at']) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h2>Wallet ledger (<?= h(ADS_CURRENCY) ?>)</h2>
    <p>Recorded top-ups: $<?= h(dollarsFromCents($wallet['topups_cents'])) ?></p>
    <p>Recorded ad charges: $<?= h(dollarsFromCents($wallet['ad_charges_cents'])) ?></p>

    <h2>Ad prices</h2>
    <p><?= h(adsPricingSummary(adsPricing($pdo))) ?></p>
    <p><a href="admin-pricing.php">Set the prices, the free impression limit and alert levels</a></p>

    <h2>Accounts</h2>
    <p>Active users: <?= (int) $users['total_users'] ?>
       (advertisers: <?= (int) $users['advertisers'] ?>)</p>

    <h2>Ad activity</h2>
    <p>Total impressions: <strong><?= (int) $events['impressions'] ?></strong></p>
    <p>Total clicks: <strong><?= (int) $events['clicks'] ?></strong></p>

    <h2>Ads</h2>
    <p>Total ads: <?= (int) $adCounts['total_ads'] ?></p>
    <p>Pending review: <?= (int) $adCounts['pending_ads'] ?></p>
    <p>Active: <?= (int) $adCounts['active_ads'] ?></p>
    <p>Rejected: <?= (int) $adCounts['rejected_ads'] ?></p>

<?php require __DIR__ . '/footer.php'; ?>

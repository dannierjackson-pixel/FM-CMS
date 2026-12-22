<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin overview: aggregate activity and wallet figures.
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


$pageTitle  = 'Admin overview';
$activePage = 'admin-overview.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Admin overview</h1>

    <h2>Wallet ledger (<?= h(ADS_CURRENCY) ?>)</h2>
    <p>Recorded top-ups: $<?= h(dollarsFromCents($wallet['topups_cents'])) ?></p>
    <p>Recorded ad charges: $<?= h(dollarsFromCents($wallet['ad_charges_cents'])) ?></p>

    <h2>Ad prices</h2>
    <p><?= h(adsPricingSummary(adsPricing($pdo))) ?></p>
    <p><a href="admin-pricing.php">Set the prices and the free impression limit</a></p>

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

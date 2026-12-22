<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: set ad prices, alert thresholds and wallet warning level.
 *
 * - Price per click and per 1,000 impressions for image ads and video ads.
 * - Free impressions for each ad (a limit, so free ads do not run forever).
 * - Low budget alert percent, expiry alert days and low wallet alert.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);

$pricing = adsPricing($pdo);
$error   = '';
$message = ($_GET['saved'] ?? '') === '1' ? 'Prices saved.' : '';

$cpcText      = dollarsFromCents($pricing['cpc_cents']);
$cpmText      = dollarsFromCents($pricing['cpm_cents']);
$videoCpcText = dollarsFromCents($pricing['video_cpc_cents']);
$videoCpmText = dollarsFromCents($pricing['video_cpm_cents']);
$freeText     = (string) (int) $pricing['free_impressions'];
$lowBudgetPercentText = (string) (int) $pricing['low_budget_alert_percent'];
$expiryAlertDaysText  = (string) (int) $pricing['expiry_alert_days'];
$walletLowAlertText   = dollarsFromCents($pricing['wallet_low_alert_cents'] ?? 500);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } else {
        $cpcText      = trim((string) ($_POST['cpc'] ?? ''));
        $cpmText      = trim((string) ($_POST['cpm'] ?? ''));
        $videoCpcText = trim((string) ($_POST['video_cpc'] ?? ''));
        $videoCpmText = trim((string) ($_POST['video_cpm'] ?? ''));
        $freeText     = trim((string) ($_POST['free_impressions'] ?? ''));
        $lowBudgetPercentText = trim((string) ($_POST['low_budget_alert_percent'] ?? ''));
        $expiryAlertDaysText  = trim((string) ($_POST['expiry_alert_days'] ?? ''));
        $walletLowAlertText   = trim((string) ($_POST['wallet_low_alert'] ?? ''));

        $cpcCents      = dollarsToCents($cpcText);
        $cpmCents      = dollarsToCents($cpmText);
        $videoCpcCents = dollarsToCents($videoCpcText);
        $videoCpmCents = dollarsToCents($videoCpmText);
        $freeCount = filter_var(
            $freeText,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 1000000]]
        );
        $lowBudgetPercent = filter_var(
            $lowBudgetPercentText,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 100]]
        );
        $expiryAlertDays = filter_var(
            $expiryAlertDaysText,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 365]]
        );
        $walletLowCents = dollarsToCents($walletLowAlertText);

        if ($cpcCents === null) {
            $error = 'Enter an image click price from 0.00 to 1000.00.';
        } elseif ($cpmCents === null) {
            $error = 'Enter an image impressions price from 0.00 to 1000.00.';
        } elseif ($videoCpcCents === null) {
            $error = 'Enter a video click price from 0.00 to 1000.00.';
        } elseif ($videoCpmCents === null) {
            $error = 'Enter a video impressions price from 0.00 to 1000.00.';
        } elseif ($freeCount === false) {
            $error = 'Enter a free impression number from 0 to 1000000.';
        } elseif ($lowBudgetPercent === false) {
            $error = 'Enter a low budget alert percent from 0 to 100.';
        } elseif ($expiryAlertDays === false) {
            $error = 'Enter an expiry alert days value from 0 to 365.';
        } elseif ($walletLowCents === null) {
            $error = 'Enter a low wallet alert balance from 0.00 to 1000.00.';
        } else {
            try {
                adsSavePricing(
                    $pdo,
                    $cpcCents,
                    $cpmCents,
                    (int) $freeCount,
                    $videoCpcCents,
                    $videoCpmCents,
                    (int) $lowBudgetPercent,
                    (int) $expiryAlertDays,
                    (int) $walletLowCents
                );
                adsAuditLog($pdo, 'pricing_update', 'Updated ad prices and alert levels.', (int) $admin['id']);

                header('Location: admin-pricing.php?saved=1');
                exit;
            } catch (Throwable $e) {
                error_log('Saving ad prices failed: ' . $e->getMessage());
                $error = 'The prices could not be saved. Run ad-system/update-adserver.sql first.';
            }
        }
    }
}

$pageTitle  = 'Ad prices';
$activePage = 'admin-pricing.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Ad prices</h1>
    <p class="note">
        Set 0.00 to give that part away free. Prices are charged to the advertiser wallet.
        Image ads and video ads have separate prices.
    </p>

    <?php if ($message !== ''): ?>
        <p class="ok"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <p><strong>Advertisers see this:</strong> <?= h(adsPricingSummary(adsPricing($pdo))) ?></p>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

        <label for="free_impressions">Free impressions for each ad</label>
        <input id="free_impressions" type="number" name="free_impressions"
               min="0" max="1000000" step="1" required
               value="<?= h($freeText) ?>">
        <p class="note">After this many views, a paid ad starts to cost money.
            Use a limit so free impressions do not run forever.</p>

        <h2>Image ads</h2>

        <label for="cpm">Price for 1,000 impressions ($)</label>
        <input id="cpm" type="text" name="cpm" inputmode="decimal" required
               value="<?= h($cpmText) ?>">
        <p class="note">Charged once for every 1,000 views after the free allowance.
            0.00 means impressions are free.</p>

        <label for="cpc">Price for each click ($)</label>
        <input id="cpc" type="text" name="cpc" inputmode="decimal" required
               value="<?= h($cpcText) ?>">
        <p class="note">0.00 means clicks are free.</p>

        <h2>Video ads</h2>

        <label for="video_cpm">Price for 1,000 impressions ($)</label>
        <input id="video_cpm" type="text" name="video_cpm" inputmode="decimal" required
               value="<?= h($videoCpmText) ?>">
        <p class="note">Video ads use the video zone. Their impressions
            can have a different price from image ads.</p>

        <label for="video_cpc">Price for each click ($)</label>
        <input id="video_cpc" type="text" name="video_cpc" inputmode="decimal" required
               value="<?= h($videoCpcText) ?>">
        <p class="note">0.00 means video clicks are free.</p>

        <h2>Budget and expiry alerts</h2>
        <p class="note">Run ad-system/cron.php every 5 minutes. It sends a warning before
            a budget runs out or an end date passes, and then it pauses the ad.</p>

        <label for="low_budget_alert_percent">Low budget alert threshold (%)</label>
        <input id="low_budget_alert_percent" type="number" name="low_budget_alert_percent"
               min="0" max="100" step="1" required
               value="<?= h($lowBudgetPercentText) ?>">
        <p class="note">Send a low budget warning when less than this percent of the daily
            or total budget is left. 20 means warn at 20% left. 0 turns off low budget alerts.</p>

        <label for="expiry_alert_days">Expiry alert days</label>
        <input id="expiry_alert_days" type="number" name="expiry_alert_days"
               min="0" max="365" step="1" required
               value="<?= h($expiryAlertDaysText) ?>">
        <p class="note">Send an ending-soon warning this many days before the ad end date.
            0 turns off expiry alerts. Expired ads are still paused.</p>

        <h2>Wallet alerts and automatic top-up</h2>

        <label for="wallet_low_alert">Low wallet balance alert ($)</label>
        <input id="wallet_low_alert" type="text" name="wallet_low_alert" inputmode="decimal" required
               value="<?= h($walletLowAlertText) ?>">
        <p class="note">Send a warning when a wallet with active ads has this much or less.
            Automatic top-up also runs at this balance. 0.00 turns off low wallet emails;
            automatic top-up then runs only when the balance is $0.00.</p>

        <button type="submit">Save prices</button>
    </form>

    <h2>How the wallet works</h2>
    <p>Each charge is added to the advertiser wallet as a debit. An ad pauses
        when its free impressions are used and the wallet is empty. A top-up or
        automatic reload starts it again.</p>

    <p><a href="admin-overview.php">Back to the admin overview</a></p>

<?php require __DIR__ . '/footer.php'; ?>

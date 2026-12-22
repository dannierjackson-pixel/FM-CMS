<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: set the ad prices.
 *
 * - Price per click.
 * - Price per 1,000 impressions.
 * - Free impressions for each ad (a limit, so free ads do not run forever).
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

$cpcText  = dollarsFromCents($pricing['cpc_cents']);
$cpmText  = dollarsFromCents($pricing['cpm_cents']);
$freeText = (string) (int) $pricing['free_impressions'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } else {
        $cpcText  = trim((string) ($_POST['cpc'] ?? ''));
        $cpmText  = trim((string) ($_POST['cpm'] ?? ''));
        $freeText = trim((string) ($_POST['free_impressions'] ?? ''));

        $cpcCents  = dollarsToCents($cpcText);
        $cpmCents  = dollarsToCents($cpmText);
        $freeCount = filter_var(
            $freeText,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 1000000]]
        );

        if ($cpcCents === null) {
            $error = 'Enter a click price from 0.00 to 1000.00.';
        } elseif ($cpmCents === null) {
            $error = 'Enter an impressions price from 0.00 to 1000.00.';
        } elseif ($freeCount === false) {
            $error = 'Enter a free impression number from 0 to 1000000.';
        } else {
            try {
                adsSavePricing($pdo, $cpcCents, $cpmCents, (int) $freeCount);

                header('Location: admin-pricing.php?saved=1');
                exit;
            } catch (Throwable $e) {
                error_log('Saving ad prices failed: ' . $e->getMessage());
                $error = 'The prices could not be saved. Add the settings table first: run ad-system/migrate-pricing.sql.';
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

        <label for="cpm">Price for 1,000 impressions ($)</label>
        <input id="cpm" type="text" name="cpm" inputmode="decimal" required
               value="<?= h($cpmText) ?>">
        <p class="note">Charged once for every 1,000 views after the free allowance.
            0.00 means impressions are free.</p>

        <label for="cpc">Price for each click ($)</label>
        <input id="cpc" type="text" name="cpc" inputmode="decimal" required
               value="<?= h($cpcText) ?>">
        <p class="note">0.00 means clicks are free.</p>

        <button type="submit">Save prices</button>
    </form>

    <h2>How the wallet works</h2>
    <p>Each charge is added to the advertiser wallet as a debit. An ad stops
        showing when its free impressions are used and the wallet is empty.
        A top-up makes it show again.</p>

    <p><a href="admin-overview.php">Back to the admin overview</a></p>

<?php require __DIR__ . '/footer.php'; ?>

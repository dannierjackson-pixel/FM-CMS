<?php
/**
 * Family Market CMS - Client Ad Server
 * Page shell, top part: doctype, head, site header and app navigation.
 *
 * Set these before you include this file:
 *   $pageTitle  string       browser tab title
 *   $pageUser   array|null   signed-in user row, or null on a signed-out page
 *   $activePage string       file name of this page, for the current link
 *
 * The page content goes between this file and footer.php, inside <main>.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

$layoutTitle   = isset($pageTitle) ? trim((string) $pageTitle) : 'FM Ad Server';
$layoutUser    = $pageUser ?? null;
$layoutActive  = isset($activePage) ? (string) $activePage : '';
$layoutIsAdmin = is_array($layoutUser) && (($layoutUser['role'] ?? '') === 'admin');

// Relative to this folder, so the link works in a subfolder and at the site root.
$layoutCss = 'assets/css/style.css';

$layoutHome = $layoutUser !== null ? 'dashboard.php' : 'login.php';

if ($layoutUser !== null) {
    $layoutLinks = [
        'dashboard.php'      => 'Dashboard',
        'ads.php'            => $layoutIsAdmin ? 'All ads' : 'My ads',
        'create-ad.php'      => 'Create an ad',
        'top-up.php'         => 'Add funds',
        'account.php'        => 'My account',
        'reports.php'        => 'Reports',
    ];
    if ($layoutIsAdmin) {
        $layoutLinks['admin-ads.php']      = 'Review ads';
        $layoutLinks['admin-users.php']    = 'Advertisers';
        $layoutLinks['admin-overview.php'] = 'Admin overview';
        $layoutLinks['admin-billing.php']  = 'Billing';
        $layoutLinks['admin-health.php']   = 'Health';
        $layoutLinks['admin-audit.php']    = 'Audit log';
    }
} else {
    $layoutLinks = [
        'login.php'    => 'Sign in',
        'register.php' => 'Create account',
    ];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($layoutTitle) ?> - FM Ad Server</title>
    <link rel="icon" type="image/png" href="<?= h(rtrim(dirname((string) ADS_BASE_PATH), '/') . '/assets/img/family-market-logo.png') ?>">
    <meta name="description" content="FM Ad Server">
    <link rel="stylesheet" href="<?= h($layoutCss) ?>">
</head>
<body>
    <header>
        <h1><a href="<?= h($layoutHome) ?>">FM Ad Server</a></h1>
        <nav>
            <ul>
                <?php foreach ($layoutLinks as $href => $label): ?>
                    <li>
                        <a href="<?= h($href) ?>"<?= $href === $layoutActive ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
                    </li>
                <?php endforeach; ?>
                <?php if ($layoutUser !== null && function_exists('csrfToken')): ?>
                    <li>
                        <form method="post" action="logout.php">
                            <input type="hidden" name="csrf" value="<?= h((string) csrfToken()) ?>">
                            <button type="submit">Sign out</button>
                        </form>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
    </header>

    <div class="content-layout">
        <main>
            <?php if ($layoutIsAdmin && isset($pdo) && $pdo instanceof PDO): ?>
                <?php foreach (adsPreflightIssues($pdo) as $issue): ?>
                    <p class="err" role="alert"><strong>Ad server database check:</strong> <?= h($issue) ?></p>
                <?php endforeach; ?>
                <?php try { adsCronWatchdogCheck($pdo); } catch (Throwable $e) { error_log('Cron watchdog failed: ' . $e->getMessage()); } ?>
            <?php endif; ?>

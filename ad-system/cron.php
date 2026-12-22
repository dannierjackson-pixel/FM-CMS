<?php
/**
 * Family Market CMS - Client Ad Server
 * Scheduled job: checks ads for budget, expiry and wallet problems, runs
 * automatic top-ups, and sends weekly summaries on Mondays.
 *
 * Run from the command line:
 *   php cron.php
 * Or from a browser with the key set in ads-config.php:
 *   /ad-system/cron.php?key=YOUR_KEY
 * Run it every 5 minutes. Weekly summaries are sent only once per ISO week.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/ads-config.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    $key = (string) ($_GET['key'] ?? '');
    if (ADS_CRON_KEY === '' || $key === '' || !hash_equals(ADS_CRON_KEY, $key)) {
        http_response_code(403);
        exit("Forbidden\n");
    }
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib.php';

$started = microtime(true);
$alerts = 0;
$reloads = 0;
$summaries = 0;
$errors = [];

try {
    $alerts = adsProcessAdAlerts($pdo);
} catch (Throwable $e) {
    $errors[] = 'Ad alerts: ' . $e->getMessage();
    error_log('Cron ad alerts failed: ' . $e->getMessage());
}

try {
    $reloads = adsProcessAutoReloads($pdo);
} catch (Throwable $e) {
    $errors[] = 'Auto-reloads: ' . $e->getMessage();
    error_log('Cron auto-reloads failed: ' . $e->getMessage());
}

try {
    // Weekly summary: one run each Monday, and the alert key stops repeats.
    if (date('N') === '1') {
        $summaries = adsSendWeeklySummaries($pdo);
    }
} catch (Throwable $e) {
    $errors[] = 'Weekly summaries: ' . $e->getMessage();
    error_log('Cron weekly summaries failed: ' . $e->getMessage());
}

try {
    adsCronStatusWrite([
        'last_run' => time(),
        'status' => $errors === [] ? 'ok' : 'error',
        'last_error' => $errors === [] ? '' : implode(' | ', $errors),
        'alerts' => $alerts,
        'reloads' => $reloads,
        'summaries' => $summaries,
        'duration_ms' => (int) round((microtime(true) - $started) * 1000),
    ]);
} catch (Throwable $e) {
    error_log('Cron status write failed: ' . $e->getMessage());
}

echo 'Ad alerts sent: ' . $alerts . "\n";
echo 'Automatic top-ups charged: ' . $reloads . "\n";
echo 'Weekly summaries sent: ' . $summaries . "\n";
if ($errors !== []) {
    echo 'Errors: ' . implode(' | ', $errors) . "\n";
}

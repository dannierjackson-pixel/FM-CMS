<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: health checks, cron status and test email.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);
$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_email') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } else {
        $admins = adsAdminEmails($pdo);
        if ($admins === []) {
            $error = 'No admin email is set. Set ADS_ADMIN_EMAIL or add an active admin account.';
        } else {
            $sent = 0;
            foreach ($admins as $to) {
                try {
                    if (adsSendAlertEmail(
                        $to,
                        'FM Ad Server test email',
                        '<p>This is a test email from the FM Ad Server health page.</p>'
                        . '<p>Time: ' . h(date('Y-m-d H:i:s')) . '</p>'
                    )) {
                        $sent++;
                    }
                } catch (Throwable $e) {
                    error_log('Test email failed: ' . $e->getMessage());
                }
            }
            adsAuditLog($pdo, 'health_test_email', 'Sent test email to ' . $sent . ' of ' . count($admins) . ' admin address(es).', (int) $admin['id']);
            if ($sent > 0) {
                $message = 'Test email sent to ' . $sent . ' address(es). Check the inbox and spam folder.';
            } else {
                $error = 'The test email could not be sent. Check the SMTP settings and server mail log.';
            }
        }
    }
}

try {
    $checks = adsHealthChecks($pdo);
} catch (Throwable $e) {
    $checks = [['label' => 'Health checks', 'ok' => false, 'detail' => 'Checks could not run: ' . $e->getMessage()]];
}
$cron = adsCronStatusSummary();
$cronSummary = $cron['summary'];

$pageTitle  = 'Health';
$activePage = 'admin-health.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Ad server health</h1>

    <?php if ($message !== ''): ?>
        <p class="note"><?= h($message) ?></p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <div class="card">
        <h2>Checks</h2>
        <table>
            <thead>
                <tr><th>Check</th><th>Status</th><th>Details</th></tr>
            </thead>
            <tbody>
                <?php foreach ($checks as $check): ?>
                    <tr>
                        <td><?= h($check['label']) ?></td>
                        <td><?= $check['ok'] ? 'OK' : '<strong class="err">Needs attention</strong>' ?></td>
                        <td><?= h($check['detail']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="note">Need to update the database? <a href="install.php">Open the installer / updater</a>.</p>
    </div>

    <div class="card">
        <h2>Cron job</h2>
        <p>
            <?= $cron['last_run'] > 0
                ? 'Last run: ' . h(date('Y-m-d H:i:s', $cron['last_run']))
                    . ' (' . (int) floor(((int) $cron['age']) / 60) . ' minutes ago), status: ' . h($cron['status']) . '.'
                : 'Cron has not recorded a run yet.' ?>
        </p>
        <?php if (!empty($cronSummary['last_error'])): ?>
            <p class="err">Last error: <?= h((string) $cronSummary['last_error']) ?></p>
        <?php endif; ?>
        <p class="note">Run <code>php ad-system/cron.php</code> every 5 minutes (or use the cron key URL). If the cron fails or is more than 15 minutes late, the server emails the admin address.</p>
    </div>

    <div class="card">
        <h2>Test email</h2>
        <p class="note">Send a test message to: <?= h(implode(', ', adsAdminEmails($pdo)) ?: 'no admin email set') ?></p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="test_email">
            <button type="submit">Send test email</button>
        </form>
    </div>

<?php require __DIR__ . '/footer.php'; ?>

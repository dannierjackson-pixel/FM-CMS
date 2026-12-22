<?php
/**
 * Family Market CMS - Client Ad Server
 * Reset password page (one-time token).
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$reset = adsPasswordResetLookup($pdo, $token);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reset !== null) {
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } elseif (strlen($password) < 12) {
        $error = 'Use a password with at least 12 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The passwords do not match.';
    } elseif (adsConsumePasswordReset($pdo, (int) $reset['id'], (int) $reset['user_id'], $password)) {
        adsRateLimitClear('login-acct:' . sha1(strtolower((string) $reset['email'])));
        header('Location: login.php?reset=1');
        exit;
    } else {
        $error = 'The reset link is no longer valid. Ask for a new link.';
        $reset = null;
    }
}

$pageTitle  = 'Reset password';
$activePage = 'reset-password.php';
$pageUser   = null;
require __DIR__ . '/header.php';
?>
    <h1>Reset password</h1>

    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <?php if ($reset === null): ?>
        <p class="err">This reset link is invalid, used, or expired.</p>
        <p><a href="forgot-password.php">Ask for a new reset link</a> · <a href="login.php">Sign in</a></p>
    <?php else: ?>
        <p class="note">Set a new password for <strong><?= h((string) $reset['email']) ?></strong>.</p>
        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="token" value="<?= h($token) ?>">
            <label>
                New password (at least 12 characters)
                <input type="password" name="password" required minlength="12" autocomplete="new-password">
            </label>
            <label>
                Confirm new password
                <input type="password" name="confirm_password" required minlength="12" autocomplete="new-password">
            </label>
            <button type="submit">Set new password</button>
        </form>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

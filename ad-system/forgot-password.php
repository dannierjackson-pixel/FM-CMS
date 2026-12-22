<?php
/**
 * Family Market CMS - Client Ad Server
 * Forgot password request page.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$error = '';
$sent = false;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $token = $_POST['csrf'] ?? null;

    if (!verifyCsrfToken($token)) {
        $error = 'Please reload the page and try again.';
    } else {
        $ip = adsClientIp();
        $waitIp = adsRateLimitBlockedFor('forgot-ip:' . sha1($ip), 5, 3600);
        $waitEmail = adsRateLimitBlockedFor('forgot-email:' . sha1($email), 3, 3600);
        if ($waitIp > 0 || $waitEmail > 0) {
            $minutes = max(1, (int) ceil(max($waitIp, $waitEmail) / 60));
            $error = 'Too many reset requests. Try again in ' . $minutes . ' minutes.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } else {
            adsRateLimitRecord('forgot-ip:' . sha1($ip), 3600);
            adsRateLimitRecord('forgot-email:' . sha1($email), 3600);
            try {
                $stmt = $pdo->prepare(
                    "SELECT id, email, display_name FROM users WHERE email = :email AND status = 'active' LIMIT 1"
                );
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();
                if ($user) {
                    $resetToken = adsCreatePasswordReset($pdo, (int) $user['id']);
                    $link = adsPublicUrl('reset-password.php?token=' . $resetToken);
                    $body = '<p>Hello ' . h((string) $user['display_name']) . ',</p>'
                        . '<p>Use this link to set a new password for your FM Ad Server account. The link works once and expires in 1 hour.</p>'
                        . '<p><a href="' . h($link) . '">' . h($link) . '</a></p>'
                        . '<p>If you did not ask for this, you can ignore this email.</p>';
                    adsSendAlertEmail((string) $user['email'], 'Reset your FM Ad Server password', $body);
                }
            } catch (Throwable $e) {
                error_log('Password reset request failed: ' . $e->getMessage());
            }
            $sent = true;
        }
    }
}

$pageTitle  = 'Forgot password';
$activePage = 'forgot-password.php';
$pageUser   = null;
require __DIR__ . '/header.php';
?>
    <h1>Forgot password</h1>

    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <?php if ($sent): ?>
        <p class="note">If that email has an active account, we sent a reset link. Check your inbox and spam folder. The link expires in 1 hour.</p>
        <p><a href="login.php">Back to sign in</a></p>
    <?php else: ?>
        <p class="note">Enter your account email. We will send you a link to set a new password.</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <label>
                Email
                <input type="email" name="email" required autocomplete="email" value="<?= h($email) ?>">
            </label>
            <button type="submit">Send reset link</button>
        </form>
        <p><a href="login.php">Back to sign in</a></p>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

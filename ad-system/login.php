<?php
/**
 * Family Market CMS
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$error = '';
$email = '';
$notice = isset($_GET['reset']) && $_GET['reset'] === '1' ? 'Your password was changed. Sign in with the new password.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $token = $_POST['csrf'] ?? null;

    if (!verifyCsrfToken($token)) {
        $error = 'Please reload the page and try again.';
    } else {
        $ip = adsClientIp();
        $ipBucket = 'login-ip:' . sha1($ip);
        $acctBucket = 'login-acct:' . sha1($email);
        $waitIp = adsRateLimitBlockedFor($ipBucket, 10, 900);
        $waitAcct = adsRateLimitBlockedFor($acctBucket, 5, 900);

        if ($waitIp > 0 || $waitAcct > 0) {
            $minutes = max(1, (int) ceil(max($waitIp, $waitAcct) / 60));
            $error = 'Too many sign-in attempts. Try again in ' . $minutes . ' minutes.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, password_hash, status
                 FROM users WHERE email = :email LIMIT 1'
            );
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if (
                $user
                && $user['status'] === 'active'
                && password_verify($password, $user['password_hash'])
            ) {
                adsRateLimitClear($ipBucket);
                adsRateLimitClear($acctBucket);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                unset($_SESSION['csrf']);

                header('Location: dashboard.php');
                exit;
            }

            adsRateLimitRecord($ipBucket, 900);
            adsRateLimitRecord($acctBucket, 900);
            $error = 'Email or password is incorrect.';
        }
    }
}


$pageTitle  = 'Sign in';
$activePage = 'login.php';
$pageUser   = null;
require __DIR__ . '/header.php';
?>
    <h1>Sign in</h1>

    <?php if ($notice !== ''): ?>
        <p class="note"><?= h($notice) ?></p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="err"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf"
               value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

        <label>
            Email
            <input type="email" name="email" required autocomplete="email"
                   value="<?= htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        </label>

        <label>
            Password
            <input type="password" name="password" required autocomplete="current-password">
        </label>

        <button type="submit">Sign in</button>
    </form>

    <p><a href="forgot-password.php">Forgot password?</a> · <a href="register.php">Create an account</a></p>

<?php require __DIR__ . '/footer.php'; ?>

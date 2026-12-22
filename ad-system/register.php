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
$displayName = '';
$email = '';
$websiteUrl = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $displayName = trim((string) ($_POST['display_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $websiteUrl = trim((string) ($_POST['website_url'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    $token = $_POST['csrf'] ?? null;

    if (!verifyCsrfToken($token)) {
        $error = 'Please reload the page and try again.';
    } elseif ($displayName === '' || mb_strlen($displayName) > 100) {
        $error = 'Enter a name of up to 100 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (
        $websiteUrl !== ''
        && filter_var($websiteUrl, FILTER_VALIDATE_URL) === false
    ) {
        $error = 'Enter a valid website URL, including https://.';
    } elseif (strlen($password) < 12) {
        $error = 'Use a password with at least 12 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The passwords do not match.';
    } else {
        $regIp = adsClientIp();
        $regBucket = 'register-ip:' . sha1($regIp);
        $waitReg = adsRateLimitBlockedFor($regBucket, 5, 3600);
        if ($waitReg > 0) {
            $minutes = max(1, (int) ceil($waitReg / 60));
            $error = 'Too many accounts were created from this connection. Try again in ' . $minutes . ' minutes.';
        } else {
        adsRateLimitRecord($regBucket, 3600);
        $registrationIp = $regIp !== '' ? $regIp : null;

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users
                    (display_name, email, password_hash, role, website_url, registration_ip)
                 VALUES
                    (:display_name, :email, :password_hash, 'advertiser', :website_url, :registration_ip)"
            );

            $stmt->execute([
                'display_name' => $displayName,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'website_url' => $websiteUrl !== '' ? $websiteUrl : null,
                'registration_ip' => $registrationIp,
            ]);

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $pdo->lastInsertId();
            unset($_SESSION['csrf']);

            try {
                adsNotifyAdmin('New advertiser account', '<p>A new advertiser account was created.</p>'
                    . '<p><b>Name:</b> ' . h($displayName) . '<br>'
                    . '<b>Email:</b> ' . h($email) . '<br>'
                    . '<b>Website:</b> ' . h($websiteUrl !== '' ? $websiteUrl : 'not set') . '<br>'
                    . '<b>IP:</b> ' . h((string) $registrationIp) . '</p>');
            } catch (Throwable $e) {
                error_log('New account notice failed: ' . $e->getMessage());
            }

            header('Location: dashboard.php');
            exit;
        } catch (PDOException $e) {
            // Log details on the server; don't show database errors to visitors.
            error_log('Registration failed: ' . $e->getMessage());
            $error = 'That account could not be created. The email may already be registered.';
        }
        }
    }
}


$pageTitle  = 'Create account';
$activePage = 'register.php';
$pageUser   = null;
require __DIR__ . '/header.php';
?>
    <h1>Create advertiser account</h1>

    <?php if ($error !== ''): ?>
        <p class="err"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf"
               value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

        <label>
            Name
            <input type="text" name="display_name" required maxlength="100"
                   autocomplete="name"
                   value="<?= htmlspecialchars($displayName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        </label>

        <label>
            Email
            <input type="email" name="email" required autocomplete="email"
                   value="<?= htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        </label>

        <label>
            Website URL
            <input type="url" name="website_url" maxlength="2048"
                   placeholder="https://example.com" autocomplete="url"
                   value="<?= htmlspecialchars($websiteUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        </label>

        <label>
            Password (at least 12 characters)
            <input type="password" name="password" required minlength="12"
                   autocomplete="new-password">
        </label>

        <label>
            Confirm password
            <input type="password" name="confirm_password" required minlength="12"
                   autocomplete="new-password">
        </label>

        <p class="note">By creating an account you agree to the <a href="terms.php" target="_blank" rel="noopener">Terms of Service</a> and the <a href="privacy.php" target="_blank" rel="noopener">Privacy Policy</a>.</p>

        <button type="submit">Create account</button>
    </form>

    <p><a href="login.php">Already have an account? Sign in</a></p>

<?php require __DIR__ . '/footer.php'; ?>

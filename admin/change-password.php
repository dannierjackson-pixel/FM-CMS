<?php
/**
 * Family Market CMS - Admin password change
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$db = get_db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Invalid request. Reload the page and try again.';
    } else {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) ($_SESSION['admin_id'] ?? 0)]);
        $row = $stmt->fetch();
        $hash = (string) ($row['password_hash'] ?? '');

        if ($hash === '' || !password_verify($current, $hash)) {
            $error = 'Your current password is not correct.';
        } elseif (strlen($new) < 12) {
            $error = 'Use a new password with at least 12 characters.';
        } elseif ($new !== $confirm) {
            $error = 'The new passwords do not match.';
        } elseif ($new === $current) {
            $error = 'Choose a password that differs from your current one.';
        } else {
            $newHash = password_hash($new, PASSWORD_DEFAULT);
            $update = $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $update->execute([$newHash, (int) $_SESSION['admin_id']]);
            session_regenerate_id(true);
            firewall_sync_admin_credentials(['username' => (string) ($_SESSION['admin_username'] ?? ''), 'password_hash' => $newHash]);
            firewall_set_admin_bypass_cookie();
            cms_audit_log('password_change', 'CMS admin password was changed.');
            set_flash('success', 'Password changed.');
            redirect('/admin/change-password.php');
        }
    }
}

$pageTitle = 'Change password';
require __DIR__ . '/admin-header.php';
?>
<h1>Change admin password</h1>

<?php if ($error !== ''): ?>
    <div class="flash flash-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="card" style="max-width:520px;">
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <label for="current_password">Current password</label>
        <input type="password" id="current_password" name="current_password" required autocomplete="current-password">

        <label for="new_password">New password (at least 12 characters)</label>
        <input type="password" id="new_password" name="new_password" required minlength="12" autocomplete="new-password">

        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" required minlength="12" autocomplete="new-password">

        <button type="submit" class="btn">Change password</button>
    </form>
    <p class="help" style="margin-top:12px;">This changes the CMS admin login. It does not change your ad server account password.</p>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

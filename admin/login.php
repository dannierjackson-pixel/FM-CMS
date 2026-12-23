<?php
/**
 * Family Market CMS - Admin Login
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

// Send visitors to the installer when the site is not set up yet.
$cmsConfigFile = __DIR__ . '/../includes/config.php';
$cmsDbFile = __DIR__ . '/../data/cms.sqlite';
$cmsInstalled = false;
if (is_file($cmsConfigFile) && is_file($cmsDbFile) && filesize($cmsDbFile) > 0) {
    try {
        $checkDb = new PDO('sqlite:' . $cmsDbFile);
        $checkDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $tables = $checkDb->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('users', 'settings')")->fetchAll(PDO::FETCH_COLUMN);
        $cmsInstalled = count(array_unique($tables)) === 2;
    } catch (Throwable $e) {
        $cmsInstalled = false;
    }
}
if (!$cmsInstalled) {
    header('Location: ../install.php');
    exit;
}

require_once $cmsConfigFile;
require_once __DIR__ . '/../includes/auth.php';

// Already logged in?
if (is_admin_logged_in()) {
    redirect('/admin/');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $blocked = login_throttle_blocked_for();
    if ($blocked > 0) {
        $error = 'Too many failed attempts. Try again in ' . (int) ceil($blocked / 60) . ' minute(s).';
    } elseif (!verify_csrf()) {
        $error = 'Your session expired. Reload the page and try again.';
    } else {
        $user = trim($_POST['username'] ?? '');
        $pass = $_POST['password'] ?? '';

        if (attempt_login($user, $pass)) {
            login_throttle_clear();
            redirect('/admin/');
        } else {
            login_throttle_record_fail();
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login – Family Market CMS</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f0f0f0; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .card { background: #fff; padding: 36px; border-radius: 10px; box-shadow: 0 4px 24px rgba(0,0,0,0.1); width: 100%; max-width: 380px; }
        h1 { font-size: 1.3rem; margin-bottom: 6px; color: #8B0000; }
        .sub { color: #666; font-size: 0.9rem; margin-bottom: 24px; }
        label { display: block; font-weight: 500; margin-bottom: 6px; font-size: 0.9rem; }
        input { width: 100%; padding: 10px 12px; border: 1px solid #ccc; border-radius: 6px; font-size: 1rem; margin-bottom: 16px; }
        input:focus { outline: none; border-color: #8B0000; }
        .btn { width: 100%; background: #8B0000; color: #fff; border: none; padding: 12px; border-radius: 6px; font-size: 1rem; font-weight: 600; cursor: pointer; }
        .btn:hover { background: #6d0000; }
        .error { background: #fde8e8; color: #9b1c1c; padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; font-size: 0.9rem; }
    </style>
</head>
<body>
<div class="card">
    <h1>Family Market CMS</h1>
    <p class="sub">Administrator login</p>
    <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <label for="username">Username</label>
        <input type="text" id="username" name="username" required autofocus autocomplete="username">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required autocomplete="current-password">
        <button type="submit" class="btn">Log In</button>
    </form>
</div>
</body>
</html>

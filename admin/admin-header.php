<?php
/**
 * Family Market CMS

 * Shared admin header / navigation
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
if (!isset($pageTitle)) $pageTitle = 'Admin';
$current = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> – Family Market CMS</title>
    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f5f5f5; color: #333; line-height: 1.5; }
        .admin-top { background: #8B0000; color: #fff; padding: 12px 20px; display: flex; justify-content: space-between; align-items: center; }
        .admin-top a { color: #fff; text-decoration: none; font-weight: 500; }
        .admin-top .brand { font-weight: 600; }
        .admin-nav { background: #fff; border-bottom: 1px solid #ddd; padding: 0 20px; display: flex; gap: 4px; flex-wrap: wrap; }
        .admin-nav a { display: inline-block; padding: 12px 14px; color: #444; text-decoration: none; font-size: 0.9rem; border-bottom: 3px solid transparent; }
        .admin-nav a:hover, .admin-nav a.active { color: #8B0000; border-bottom-color: #8B0000; }
        .admin-wrap { max-width: 1100px; margin: 24px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,0.08); padding: 24px; margin-bottom: 20px; }
        h1 { font-size: 1.4rem; margin-bottom: 16px; }
        h2 { font-size: 1.15rem; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #eee; font-size: 0.9rem; }
        th { background: #fafafa; font-weight: 600; }
        .btn { display: inline-block; background: #8B0000; color: #fff; border: none; padding: 8px 16px; border-radius: 5px; font-size: 0.9rem; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #6d0000; }
        .btn-secondary { background: #666; }
        .btn-secondary:hover { background: #555; }
        .btn-sm { padding: 5px 10px; font-size: 0.8rem; }
        .btn-danger { background: #c0392b; }
        .flash { padding: 12px 16px; border-radius: 6px; margin-bottom: 18px; }
        .flash-success { background: #e6f4ea; color: #137333; }
        .flash-error { background: #fde8e8; color: #9b1c1c; }
        label { display: block; font-weight: 500; margin-bottom: 4px; font-size: 0.9rem; }
        input[type="text"], input[type="url"], input[type="color"], input[type="password"], textarea, select {
            width: 100%; padding: 8px 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 0.95rem; margin-bottom: 14px;
        }
        textarea { min-height: 100px; font-family: inherit; }
        .form-row { display: flex; gap: 16px; flex-wrap: wrap; }
        .form-row > div { flex: 1; min-width: 180px; }
        .help { font-size: 0.8rem; color: #777; margin-top: -8px; margin-bottom: 12px; }
        #editor { min-height: 280px; background: #fff; margin-bottom: 16px; }
        .actions { margin-top: 16px; display: flex; gap: 10px; flex-wrap: wrap; }
    </style>
</head>
<body>
<div class="admin-top">
    <a href="<?= e(url('admin/')) ?>" class="brand">Family Market CMS</a>
    <div>
        <a href="<?= e(url('')) ?>" target="_blank">View Site</a>
        &nbsp;|&nbsp;
        <a href="<?= e(url('admin/logout.php')) ?>">Logout (<?= htmlspecialchars($_SESSION['admin_username'] ?? '') ?>)</a>
    </div>
</div>
<nav class="admin-nav">
    <a href="<?= e(url('admin/')) ?>" class="<?= $current === 'index.php' ? 'active' : '' ?>">Dashboard</a>
    <a href="<?= e(url('admin/pages.php')) ?>" class="<?= $current === 'pages.php' || $current === 'edit-page.php' ? 'active' : '' ?>">Pages & Posts</a>
    <a href="<?= e(url('admin/messages.php')) ?>" class="<?= $current === 'messages.php' ? 'active' : '' ?>">Messages</a>
    <a href="<?= e(url('admin/honeypot.php')) ?>" class="<?= $current === 'honeypot.php' ? 'active' : '' ?>">Honeypot</a>
    <a href="<?= e(url('admin/firewall.php')) ?>" class="<?= $current === 'firewall.php' ? 'active' : '' ?>">Firewall</a>
    <a href="<?= e(url('admin/categories.php')) ?>" class="<?= $current === 'categories.php' ? 'active' : '' ?>">Categories</a>
    <a href="<?= e(url('admin/media.php')) ?>" class="<?= $current === 'media.php' ? 'active' : '' ?>">Media</a>
    <a href="<?= e(url('admin/menu.php')) ?>" class="<?= $current === 'menu.php' ? 'active' : '' ?>">Menu</a>
    <a href="<?= e(url('admin/settings.php')) ?>" class="<?= $current === 'settings.php' ? 'active' : '' ?>">Settings</a>
    <a href="<?= e(url('admin/backup.php')) ?>" class="<?= $current === 'backup.php' ? 'active' : '' ?>">Backup</a>
    <a href="<?= e(url('admin/pwa.php')) ?>" class="<?= $current === 'pwa.php' ? 'active' : '' ?>">PWA</a>
    <a href="<?= e(url('admin/change-password.php')) ?>" class="<?= $current === 'change-password.php' ? 'active' : '' ?>">Password</a>
    <a href="<?= e(url('admin/audit.php')) ?>" class="<?= $current === 'audit.php' ? 'active' : '' ?>">Audit log</a>
    <a href="<?= e(url('ad-system/dashboard.php')) ?>" class="<?= $current === 'ad-server.php' || $current === 'server.html' ? 'active' : '' ?>">Ad Server</a>
</nav>
<div class="admin-wrap">
<?php
$flash = get_flash();
if ($flash):
?>
    <div class="flash flash-<?= htmlspecialchars($flash['type']) ?>">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

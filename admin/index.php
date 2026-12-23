<?php
/**
 * Family Market CMS
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/path-honeypot.php';
require_admin();

$db = get_db();
$pageCount = $db->query("SELECT COUNT(*) FROM content WHERE type='page'")->fetchColumn();
$postCount = $db->query("SELECT COUNT(*) FROM content WHERE type='post'")->fetchColumn();
$mediaCount = $db->query("SELECT COUNT(*) FROM media")->fetchColumn();
$published = $db->query("SELECT COUNT(*) FROM content WHERE status='published'")->fetchColumn();
$honeypotStats = PathHoneypot::stats();

$pageTitle = 'Dashboard';
require __DIR__ . '/admin-header.php';
?>
<h1>Dashboard</h1>

<div class="card">
    <h2>Overview</h2>
    <p style="margin-bottom:12px;">Welcome back, <strong><?= htmlspecialchars($_SESSION['admin_username']) ?></strong>.</p>
    <table>
        <tr><th>Pages</th><td><?= (int)$pageCount ?></td></tr>
        <tr><th>Blog Posts</th><td><?= (int)$postCount ?></td></tr>
        <tr><th>Published</th><td><?= (int)$published ?></td></tr>
        <tr><th>Media files</th><td><?= (int)$mediaCount ?></td></tr>
    </table>
</div>


<div class="card">
    <h2>Path honeypot</h2>
    <table>
        <tr><th>Recorded probe events</th><td><?= (int) $honeypotStats['events'] ?></td></tr>
        <tr><th>Canary records</th><td><?= (int) $honeypotStats['canaries'] ?></td></tr>
        <tr>
            <th>Last hit</th>
            <td>
                <?php if (is_array($honeypotStats['last'])): ?>
                    <?= e((string) ($honeypotStats['last']['time'] ?? '')) ?>
                    — <?= e((string) ($honeypotStats['last']['ip'] ?? '')) ?>
                    — <code><?= e((string) ($honeypotStats['last']['path'] ?? '')) ?></code>
                <?php else: ?>
                    No hits yet.
                <?php endif; ?>
            </td>
        </tr>
    </table>
    <div class="actions" style="margin-top:12px;">
        <a href="<?= e(url('admin/honeypot.php')) ?>" class="btn btn-secondary">View honeypot log</a>
    </div>
</div>
<div class="card">
    <h2>Firewall</h2>
    <p style="margin-bottom:12px;">Configure the local GPL firewall, whitelist your administrator IP, and install the .htaccess or .user.ini loader.</p>
    <div class="actions">
        <a href="<?= e(url('admin/firewall.php')) ?>" class="btn">Open Firewall Settings</a>
    </div>
</div>

<div class="card">
    <h2>Quick Actions</h2>
    <div class="actions">
        <a href="<?= e(url('admin/edit-page.php?type=page')) ?>" class="btn">New Page</a>
        <a href="<?= e(url('admin/edit-page.php?type=post')) ?>" class="btn">New Blog Post</a>
        <a href="<?= e(url('admin/media.php')) ?>" class="btn btn-secondary">Upload Media</a>
        <a href="<?= e(url('admin/settings.php')) ?>" class="btn btn-secondary">Settings</a>
    </div>
</div>

<div class="card">
    <h2>Getting Started</h2>
    <ol style="padding-left:20px; line-height:1.8;">
        <li>Edit the <strong>Home</strong> page content under Pages & Posts.</li>
        <li>Upload a logo and set colors in Settings.</li>
        <li>Add more pages or blog posts and control the menu.</li>
        <li>Optionally enable the ad iframe slots for affiliate links.</li>
    </ol>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

<?php
/**
 * Family Market CMS - Admin audit log
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

cms_ensure_audit_table();
$db = get_db();
$rows = $db->query(
    "SELECT l.id, l.admin_id, l.action, l.details, l.created_at, u.username
     FROM admin_audit_log AS l
     LEFT JOIN users AS u ON u.id = l.admin_id
     ORDER BY l.id DESC
     LIMIT 250"
)->fetchAll();

$pageTitle = 'Audit log';
require __DIR__ . '/admin-header.php';
?>
<h1>Admin audit log</h1>
<p class="help" style="margin-bottom:16px;">Security and access actions for the CMS admin. Newest first. Shows the last 250 entries.</p>

<div class="card">
    <?php if (empty($rows)): ?>
        <p>No admin actions are recorded yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Time</th><th>Admin</th><th>Action</th><th>Details</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= e((string) $row['created_at']) ?></td>
                        <td><?= e((string) ($row['username'] ?? ('Admin #' . (int) $row['admin_id']))) ?></td>
                        <td><code><?= e((string) $row['action']) ?></code></td>
                        <td><?= e((string) $row['details']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

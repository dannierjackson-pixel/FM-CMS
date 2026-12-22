<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: security and billing audit log.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);
adsEnsureAuditTable($pdo);

$rows = [];
try {
    $stmt = $pdo->query(
        "SELECT l.id, l.action, l.details, l.created_at, l.admin_user_id,
                u.display_name, u.email
         FROM ad_admin_audit AS l
         LEFT JOIN users AS u ON u.id = l.admin_user_id
         ORDER BY l.id DESC
         LIMIT 250"
    );
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('Audit log read failed: ' . $e->getMessage());
}

$pageTitle  = 'Audit log';
$activePage = 'admin-audit.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Admin audit log</h1>
    <p class="note">Recent security, ad review, pricing and wallet actions. Newest first. Shows the last 250 entries.</p>

    <?php if (!$rows): ?>
        <p>No admin actions are recorded yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Admin</th>
                    <th>Action</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= h((string) $row['created_at']) ?></td>
                        <td>
                            <?= h((string) (($row['display_name'] ?? '') ?: ($row['email'] ?? 'Admin #' . (int) $row['admin_user_id']))) ?>
                        </td>
                        <td><code><?= h((string) $row['action']) ?></code></td>
                        <td><?= h((string) $row['details']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

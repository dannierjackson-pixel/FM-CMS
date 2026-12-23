<?php
/**
 * Family Market CMS
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$db = get_db();
ensure_permanent_menu_items();

// Handle delete
if (isset($_GET['delete']) && verify_csrf()) {
    // CSRF via GET is weak; we'll use POST in real form, but for simplicity:
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/pages.php');
    }
    $id = (int)$_POST['delete_id'];
    $permanent = $db->prepare('SELECT 1 FROM menu_items WHERE content_id = ? AND is_permanent = 1 LIMIT 1');
    $permanent->execute([$id]);
    if ($permanent->fetchColumn()) {
        set_flash('error', 'This page has a permanent menu link and cannot be deleted.');
        redirect('/admin/pages.php');
    }
    $stmt = $db->prepare('DELETE FROM content WHERE id = ?');
    $stmt->execute([$id]);
    // Also remove non-permanent auto menu items
    $db->prepare('DELETE FROM menu_items WHERE content_id = ? AND is_permanent = 0')->execute([$id]);
    set_flash('success', 'Content deleted.');
    redirect('/admin/pages.php');
}

$filter = $_GET['type'] ?? 'all';
$sql = 'SELECT * FROM content';
$params = [];
if ($filter === 'page' || $filter === 'post') {
    $sql .= ' WHERE type = ?';
    $params[] = $filter;
}
$sql .= ' ORDER BY updated_at DESC';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();
$permanentContentIds = array_flip(array_map('intval', $db->query('SELECT content_id FROM menu_items WHERE is_permanent = 1 AND content_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)));

$pageTitle = 'Pages & Posts';
require __DIR__ . '/admin-header.php';
?>
<h1>Pages & Posts</h1>

<div class="actions" style="margin-bottom:16px;">
    <a href="<?= e(url('admin/edit-page.php?type=page')) ?>" class="btn">New Page</a>
    <a href="<?= e(url('admin/edit-page.php?type=post')) ?>" class="btn">New Blog Post</a>
    <a href="?type=all" class="btn btn-secondary btn-sm">All</a>
    <a href="?type=page" class="btn btn-secondary btn-sm">Pages</a>
    <a href="?type=post" class="btn btn-secondary btn-sm">Posts</a>
</div>

<div class="card">
    <?php if (empty($items)): ?>
        <p>No content yet. Create your first page or post.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Title</th>
                <th>Type</th>
                <th>Status</th>
                <th>Updated</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td>
                    <strong><?= e($item['title']) ?></strong><br>
                    <small style="color:#888;">/<?= e($item['slug']) ?></small>
                </td>
                <td><?= e(ucfirst($item['type'])) ?></td>
                <td><?= e($item['status']) ?></td>
                <td><?= date('Y-m-d', strtotime($item['updated_at'])) ?></td>
                <td>
                    <a href="<?= e(url('admin/edit-page.php?id=' . (int)$item['id'])) ?>" class="btn btn-sm">Edit</a>
                    <?php if ($item['status'] === 'published'): ?>
                        <a href="<?= e(url($item['slug'])) ?>" target="_blank" class="btn btn-sm btn-secondary">View</a>
                    <?php endif; ?>
                    <?php if (isset($permanentContentIds[(int)$item['id']])): ?>
                        <span class="help">Permanent</span>
                    <?php else: ?>
                        <form method="post" style="display:inline;" onsubmit="return confirm('Delete this item?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="delete_id" value="<?= (int)$item['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

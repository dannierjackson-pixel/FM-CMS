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

// Save order / visibility / labels
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/menu.php');
    }

    // Update existing
    if (isset($_POST['items']) && is_array($_POST['items'])) {
        foreach ($_POST['items'] as $id => $data) {
            $id = (int)$id;
            $label = trim($data['label'] ?? '');
            $url   = trim($data['url'] ?? '');
            $order = (int)($data['sort_order'] ?? 0);
            $vis   = isset($data['is_visible']) ? 1 : 0;
            if ($label !== '') {
                $stmt = $db->prepare('UPDATE menu_items SET label=?, url=?, sort_order=?, is_visible=? WHERE id=?');
                $stmt->execute([$label, $url, $order, $vis, $id]);
            }
        }
    }

    // Add new custom link
    if (!empty($_POST['new_label']) && !empty($_POST['new_url'])) {
        $max = $db->query('SELECT COALESCE(MAX(sort_order),0) FROM menu_items')->fetchColumn();
        $stmt = $db->prepare('INSERT INTO menu_items (label, url, sort_order, is_visible, is_auto) VALUES (?,?,?,1,0)');
        $stmt->execute([trim($_POST['new_label']), trim($_POST['new_url']), $max + 1]);
    }

    // Delete
    if (!empty($_POST['delete_id'])) {
        $db->prepare('DELETE FROM menu_items WHERE id = ?')->execute([(int)$_POST['delete_id']]);
    }

    set_flash('success', 'Menu updated.');
    redirect('/admin/menu.php');
}

$items = $db->query('SELECT * FROM menu_items ORDER BY sort_order ASC, id ASC')->fetchAll();

$pageTitle = 'Menu Manager';
require __DIR__ . '/admin-header.php';
?>
<h1>Header Menu</h1>

<div class="card">
    <p class="help" style="margin-bottom:16px;">Drag is not implemented – use the Sort Order numbers. Lower numbers appear first. Pages can be auto-added when created (see Settings).</p>

    <form method="post">
        <?= csrf_field() ?>
        <table>
            <thead>
                <tr>
                    <th>Label</th>
                    <th>URL</th>
                    <th>Order</th>
                    <th>Visible</th>
                    <th>Auto?</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><input type="text" name="items[<?= $item['id'] ?>][label]" value="<?= e($item['label']) ?>"></td>
                    <td><input type="text" name="items[<?= $item['id'] ?>][url]" value="<?= e($item['url']) ?>"></td>
                    <td style="width:70px;"><input type="number" name="items[<?= $item['id'] ?>][sort_order]" value="<?= (int)$item['sort_order'] ?>" style="width:60px;"></td>
                    <td style="text-align:center;">
                        <input type="checkbox" name="items[<?= $item['id'] ?>][is_visible]" value="1" <?= $item['is_visible'] ? 'checked' : '' ?>>
                    </td>
                    <td><?= $item['is_auto'] ? 'Yes' : 'No' ?></td>
                    <td>
                        <button type="submit" name="delete_id" value="<?= $item['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Remove this menu item?')">×</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2 style="margin-top:24px;">Add Custom Link</h2>
        <div class="form-row">
            <div>
                <label>Label</label>
                <input type="text" name="new_label" placeholder="e.g. Contact">
            </div>
            <div>
                <label>URL</label>
                <input type="text" name="new_url" placeholder="/contact or https://…">
            </div>
        </div>

        <div class="actions">
            <button type="submit" class="btn">Save Menu</button>
        </div>
    </form>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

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

// Save order / visibility / labels
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/menu.php');
    }

    // Permanent links can never be changed or hidden.
    $permanentIds = array_flip(array_map('intval', $db->query('SELECT id FROM menu_items WHERE is_permanent = 1')->fetchAll(PDO::FETCH_COLUMN)));

    // Update existing
    if (isset($_POST['items']) && is_array($_POST['items'])) {
        foreach ($_POST['items'] as $id => $data) {
            $id = (int)$id;
            if (isset($permanentIds[$id])) {
                continue;
            }
            $label = trim($data['label'] ?? '');
            $url   = trim($data['url'] ?? '');
            $order = max(3, (int)($data['sort_order'] ?? 3));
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
        $deleteId = (int)$_POST['delete_id'];
        if (isset($permanentIds[$deleteId])) {
            set_flash('error', 'Permanent menu links cannot be deleted.');
            redirect('/admin/menu.php');
        }
        $db->prepare('DELETE FROM menu_items WHERE id = ?')->execute([$deleteId]);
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
    <p class="help" style="margin-bottom:16px;">Drag is not implemented – use the Sort Order numbers. Lower numbers appear first. Pages can be auto-added when created (see Settings). Home, Recent Posts, and Categories are permanent and stay locked in the first three positions.</p>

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
                    <th>Permanent</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <?php if ($item['is_permanent']): ?>
                <tr>
                    <td><strong><?= e($item['label']) ?></strong></td>
                    <td><code><?= e($item['url']) ?></code></td>
                    <td style="width:70px;"><?= (int)$item['sort_order'] ?></td>
                    <td style="text-align:center;">Yes</td>
                    <td><?= $item['is_auto'] ? 'Yes' : 'No' ?></td>
                    <td><strong>Yes</strong> (locked)</td>
                    <td><span class="help">Locked</span></td>
                </tr>
                <?php else: ?>
                <tr>
                    <td><input type="text" name="items[<?= $item['id'] ?>][label]" value="<?= e($item['label']) ?>"></td>
                    <td><input type="text" name="items[<?= $item['id'] ?>][url]" value="<?= e($item['url']) ?>"></td>
                    <td style="width:70px;"><input type="number" min="3" name="items[<?= $item['id'] ?>][sort_order]" value="<?= max(3, (int)$item['sort_order']) ?>" style="width:60px;"></td>
                    <td style="text-align:center;">
                        <input type="checkbox" name="items[<?= $item['id'] ?>][is_visible]" value="1" <?= $item['is_visible'] ? 'checked' : '' ?>>
                    </td>
                    <td><?= $item['is_auto'] ? 'Yes' : 'No' ?></td>
                    <td>No</td>
                    <td>
                        <button type="submit" name="delete_id" value="<?= $item['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Remove this menu item?')">×</button>
                    </td>
                </tr>
                <?php endif; ?>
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

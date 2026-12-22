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

// Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/categories.php');
    }
    $id = (int)$_POST['delete_id'];
    $db->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
    // Junction rows are removed by CASCADE
    set_flash('success', 'Category deleted.');
    redirect('/admin/categories.php');
}

// Add / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['name'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/categories.php');
    }

    $id   = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $slug = trim($_POST['slug'] ?? '');
    $desc = trim($_POST['description'] ?? '');

    if ($name === '') {
        set_flash('error', 'Name is required.');
        redirect('/admin/categories.php');
    }

    if ($slug === '') $slug = slugify($name);
    else $slug = slugify($slug);

    // Ensure unique slug
    $check = $db->prepare('SELECT id FROM categories WHERE slug = ? AND id != ?');
    $check->execute([$slug, $id]);
    if ($check->fetch()) {
        $slug .= '-' . time();
    }

    if ($id > 0) {
        $stmt = $db->prepare('UPDATE categories SET name=?, slug=?, description=? WHERE id=?');
        $stmt->execute([$name, $slug, $desc, $id]);
        set_flash('success', 'Category updated.');
    } else {
        $stmt = $db->prepare('INSERT INTO categories (name, slug, description) VALUES (?,?,?)');
        $stmt->execute([$name, $slug, $desc]);
        set_flash('success', 'Category created.');
    }
    redirect('/admin/categories.php');
}

// Edit mode
$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare('SELECT * FROM categories WHERE id = ?');
    $stmt->execute([(int)$_GET['edit']]);
    $edit = $stmt->fetch();
}

$categories = get_all_categories();

$pageTitle = 'Categories';
require __DIR__ . '/admin-header.php';
?>
<h1>Categories</h1>

<div class="card">
    <h2><?= $edit ? 'Edit Category' : 'Add New Category' ?></h2>
    <form method="post">
        <?= csrf_field() ?>
        <?php if ($edit): ?>
            <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <?php endif; ?>

        <div class="form-row">
            <div>
                <label for="name">Name *</label>
                <input type="text" id="name" name="name" value="<?= e($edit['name'] ?? '') ?>" required>
            </div>
            <div>
                <label for="slug">Slug</label>
                <input type="text" id="slug" name="slug" value="<?= e($edit['slug'] ?? '') ?>" placeholder="auto-generated">
            </div>
        </div>

        <label for="description">Description (optional)</label>
        <textarea id="description" name="description" rows="2"><?= e($edit['description'] ?? '') ?></textarea>

        <div class="actions">
            <button type="submit" class="btn"><?= $edit ? 'Update' : 'Add Category' ?></button>
            <?php if ($edit): ?>
                <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-secondary">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <h2>All Categories</h2>
    <?php if (empty($categories)): ?>
        <p>No categories yet. Add your first one above.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th>Slug</th>
                <th>Posts/Pages</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($categories as $cat): ?>
            <tr>
                <td><strong><?= e($cat['name']) ?></strong></td>
                <td><code>/category/<?= e($cat['slug']) ?></code></td>
                <td><?= count_category_content((int)$cat['id']) ?></td>
                <td>
                    <a href="?edit=<?= (int)$cat['id'] ?>" class="btn btn-sm">Edit</a>
                    <a href="<?= e(url('category/' . $cat['slug'])) ?>" target="_blank" class="btn btn-sm btn-secondary">View</a>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete this category? Posts will keep their content but lose this category assignment.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="delete_id" value="<?= (int)$cat['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

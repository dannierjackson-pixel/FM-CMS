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
ensure_media_alt_column();
$uploadDir = UPLOADS_DIR;
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
];

// Handle upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/media.php');
    }

    $file = $_FILES['file'];
    if ($file['error'] === UPLOAD_ERR_OK) {
        if ((int) $file['size'] > cms_max_upload_bytes()) {
            set_flash('error', 'The image is too large. Maximum size is 5 MB.');
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
            if ($finfo) finfo_close($finfo);

            if (!isset($allowedTypes[$mime])) {
                set_flash('error', 'Only image files are allowed (jpg, png, gif, webp).');
            } else {
                $safeName = bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mime];
                $dest = $uploadDir . '/' . $safeName;
                $altText = trim((string) ($_POST['alt_text'] ?? ''));

                if (cms_store_uploaded_image($file['tmp_name'], $dest, $mime)) {
                    $storedSize = (int) (filesize($dest) ?: $file['size']);
                    $stmt = $db->prepare('INSERT INTO media (filename, original_name, mime_type, size, alt_text) VALUES (?,?,?,?,?)');
                    $stmt->execute([$safeName, $file['name'], $mime, $storedSize, $altText]);
                    set_flash('success', 'File uploaded: ' . $safeName);
                } else {
                    set_flash('error', 'Failed to move uploaded file.');
                }
            }
        }
    } else {
        set_flash('error', 'Upload error code: ' . $file['error']);
    }
    redirect('/admin/media.php');
}

// Update alt text
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_alt_id'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/media.php');
    }
    $id = (int) $_POST['update_alt_id'];
    $altText = trim((string) ($_POST['alt_text'] ?? ''));
    $stmt = $db->prepare('UPDATE media SET alt_text = ? WHERE id = ?');
    $stmt->execute([$altText, $id]);
    set_flash('success', 'Alt text saved.');
    redirect('/admin/media.php');
}

// Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/media.php');
    }
    $id = (int)$_POST['delete_id'];
    $stmt = $db->prepare('SELECT filename FROM media WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $path = $uploadDir . '/' . $row['filename'];
        if (file_exists($path)) @unlink($path);
        $db->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
        set_flash('success', 'Media deleted.');
    }
    redirect('/admin/media.php');
}

$media = $db->query('SELECT * FROM media ORDER BY created_at DESC')->fetchAll();

$pageTitle = 'Media Library';
require __DIR__ . '/admin-header.php';
?>
<h1>Media Library</h1>

<div class="card">
    <h2>Upload Image</h2>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label for="media_file">Image file (jpg, png, gif, webp, max 5 MB)</label>
        <input type="file" id="media_file" name="file" accept="image/jpeg,image/png,image/gif,image/webp" required>
        <label for="media_alt" style="margin-top:10px;">Alt text (optional, for SEO)</label>
        <input type="text" id="media_alt" name="alt_text" placeholder="Describe the image">
        <p class="help">You can also upload images directly from the image dialog in the content editor.</p>
        <button type="submit" class="btn">Upload</button>
    </form>
</div>

<div class="card">
    <h2>Uploaded Files</h2>
    <?php if (empty($media)): ?>
        <p>No media yet.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Preview</th>
                <th>Filename</th>
                <th>Original</th>
                <th>Size</th>
                <th>Alt text</th>
                <th>URL (copy this)</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($media as $m):
                $url = rtrim(UPLOADS_URL, '/') . '/' . $m['filename'];
            ?>
            <tr>
                <td>
                    <?php if (str_starts_with((string) $m['mime_type'], 'image/')): ?>
                        <img src="<?= e($url) ?>" alt="<?= e($m['alt_text'] ?? '') ?>" style="max-height:50px; max-width:80px;">
                    <?php endif; ?>
                </td>
                <td><?= e($m['filename']) ?></td>
                <td><?= e($m['original_name']) ?></td>
                <td><?= round($m['size']/1024, 1) ?> KB</td>
                <td>
                    <form method="post" style="display:flex; gap:6px; align-items:center;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="update_alt_id" value="<?= (int)$m['id'] ?>">
                        <input type="text" name="alt_text" value="<?= e($m['alt_text'] ?? '') ?>" placeholder="Alt text" style="min-width:140px; margin:0; padding:6px 8px;">
                        <button type="submit" class="btn btn-sm">Save</button>
                    </form>
                </td>
                <td><code style="font-size:0.8rem;"><?= e($url) ?></code></td>
                <td>
                    <form method="post" onsubmit="return confirm('Delete this file?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="delete_id" value="<?= (int)$m['id'] ?>">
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

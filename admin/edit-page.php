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
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$type = $_GET['type'] ?? 'page';
if (!in_array($type, ['page', 'post'])) $type = 'page';

$item = null;
if ($id) {
    $stmt = $db->prepare('SELECT * FROM content WHERE id = ?');
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    if (!$item) {
        set_flash('error', 'Content not found.');
        redirect('/admin/pages.php');
    }
    $type = $item['type'];
}

// Save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request (CSRF).');
        redirect('/admin/pages.php');
    }

    $title   = trim($_POST['title'] ?? '');
    $slug    = trim($_POST['slug'] ?? '');
    $status  = $_POST['status'] ?? 'draft';
    $content = $_POST['content'] ?? '';
    $excerpt = trim($_POST['excerpt'] ?? '');
    $metaTitle = trim($_POST['meta_title'] ?? '');
    $metaDesc  = trim($_POST['meta_description'] ?? '');
    $metaKeys  = trim($_POST['meta_keywords'] ?? '');
    $ogImage   = trim($_POST['og_image'] ?? '');
    $type      = $_POST['type'] ?? $type;

    $isPermanentPage = false;
    if ($id) {
        $permStmt = $db->prepare('SELECT 1 FROM menu_items WHERE content_id = ? AND is_permanent = 1 LIMIT 1');
        $permStmt->execute([$id]);
        $isPermanentPage = (bool)$permStmt->fetchColumn();
    }
    if ($isPermanentPage) {
        // Keep permanent page links working: do not let the slug or status change.
        $slug = (string)$item['slug'];
        $status = 'published';
        $type = (string)$item['type'];
    }

    if ($title === '') {
        set_flash('error', 'Title is required.');
    } else {
        if ($slug === '') $slug = slugify($title);
        else $slug = slugify($slug);

        // Ensure unique slug
        $check = $db->prepare('SELECT id FROM content WHERE slug = ? AND id != ?');
        $check->execute([$slug, $id]);
        if ($check->fetch()) {
            $slug .= '-' . time();
        }

        if ($id) {
            $stmt = $db->prepare('UPDATE content SET title=?, slug=?, type=?, status=?, content=?, excerpt=?,
                meta_title=?, meta_description=?, meta_keywords=?, og_image=?, updated_at=CURRENT_TIMESTAMP WHERE id=?');
            $stmt->execute([$title, $slug, $type, $status, $content, $excerpt, $metaTitle, $metaDesc, $metaKeys, $ogImage, $id]);
            set_flash('success', 'Updated successfully.');
        } else {
            $stmt = $db->prepare('INSERT INTO content (title, slug, type, status, content, excerpt, meta_title, meta_description, meta_keywords, og_image)
                VALUES (?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$title, $slug, $type, $status, $content, $excerpt, $metaTitle, $metaDesc, $metaKeys, $ogImage]);
            $id = (int)$db->lastInsertId();
            set_flash('success', 'Created successfully.');

            // Auto-add to menu if setting enabled and it's a page
            if ($type === 'page' && get_setting('auto_add_pages') === '1') {
                $maxOrder = $db->query('SELECT COALESCE(MAX(sort_order),0) FROM menu_items')->fetchColumn();
                $ins = $db->prepare('INSERT INTO menu_items (label, url, sort_order, is_visible, is_auto, content_id) VALUES (?,?,?,?,1,?)');
                $ins->execute([$title, '/' . $slug, $maxOrder + 1, $id]);
            }
        }

        // Save categories (multiple)
        $selectedCats = $_POST['categories'] ?? [];
        if (!is_array($selectedCats)) $selectedCats = [];
        set_content_categories($id, $selectedCats);

        redirect('/admin/edit-page.php?id=' . $id);
    }
}

// Load categories for the form
$allCategories = get_all_categories();
$selectedCategoryIds = $id ? array_column(get_content_categories($id), 'id') : [];

$pickMedia = [];
try {
    ensure_media_alt_column();
    $pickMedia = $db->query('SELECT filename, original_name, alt_text FROM media ORDER BY created_at DESC')->fetchAll();
} catch (Throwable $e) {
    $pickMedia = [];
}

$pageTitle = $item ? 'Edit: ' . $item['title'] : 'New ' . ucfirst($type);
require __DIR__ . '/admin-header.php';
?>
<h1><?= $item ? 'Edit Content' : 'New ' . ucfirst($type) ?></h1>

<form method="post" id="content-form">
    <?= csrf_field() ?>
    <input type="hidden" name="type" value="<?= e($type) ?>">

    <div class="card">
        <div class="form-row">
            <div>
                <label for="title">Title *</label>
                <input type="text" id="title" name="title" value="<?= e($item['title'] ?? '') ?>" required>
            </div>
            <div>
                <label for="slug">Slug (URL)</label>
                <input type="text" id="slug" name="slug" value="<?= e($item['slug'] ?? '') ?>" placeholder="auto-generated">
            </div>
        </div>

        <div class="form-row">
            <div>
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="draft" <?= ($item['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                    <option value="published" <?= ($item['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>Published</option>
                </select>
            </div>
            <div>
                <label>Type</label>
                <input type="text" value="<?= e(ucfirst($type)) ?>" disabled>
            </div>
        </div>

        <?php if (!empty($allCategories)): ?>
        <div style="margin-bottom:16px;">
            <label>Categories</label>
            <div style="display:flex; flex-wrap:wrap; gap:12px 20px; margin-top:6px;">
                <?php foreach ($allCategories as $cat): ?>
                    <label style="font-weight:normal; display:flex; align-items:center; gap:6px;">
                        <input type="checkbox" name="categories[]" value="<?= (int)$cat['id'] ?>"
                            <?= in_array($cat['id'], $selectedCategoryIds) ? 'checked' : '' ?>>
                        <?= e($cat['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="help">Select one or more categories. <a href="<?= e(url('admin/categories.php')) ?>">Manage categories</a></p>
        </div>
        <?php else: ?>
            <p class="help" style="margin-bottom:16px;">No categories yet. <a href="<?= e(url('admin/categories.php')) ?>">Create categories</a> first.</p>
        <?php endif; ?>

        <label>Content</label>
        <div style="margin-bottom:8px;">
            <button type="button" id="btn-wysiwyg" class="btn btn-sm" style="background:#8B0000;">Visual Editor</button>
            <button type="button" id="btn-html" class="btn btn-sm btn-secondary">HTML Source</button>
        </div>
        <style>
.ql-toolbar button.ql-videoAd, .ql-toolbar button.ql-ad { width: auto; padding: 0 8px; }
.ql-toolbar button.ql-videoAd::after { content: 'Video Ad'; font-size: 12px; font-weight: 600; }
.ql-toolbar button.ql-ad::after { content: 'Article Ad'; font-size: 12px; font-weight: 600; }
.fm-image-modal { display: none; position: fixed; inset: 0; z-index: 2000; align-items: center; justify-content: center; background: rgba(0,0,0,.45); }
.fm-image-modal.open { display: flex; }
.fm-image-box { width: min(480px, 92vw); max-height: 90vh; overflow: auto; background: #fff; border-radius: 8px; padding: 20px; box-shadow: 0 8px 30px rgba(0,0,0,.25); }
.fm-image-box h3 { margin-bottom: 14px; }
.fm-image-box label { margin-top: 10px; }
.fm-image-box input[type="file"] { display: block; margin-bottom: 4px; }
.fm-image-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 12px; }
.fm-image-status { color: #c0392b; font-size: 0.85rem; margin: 2px 0 6px; min-height: 1.2em; }
</style>
<div id="editor-wrap">
            <div id="editor"><?= $item['content'] ?? '' ?></div>
        </div>
        <textarea id="html-source" style="display:none; width:100%; min-height:320px; font-family:monospace; font-size:13px; padding:12px; border:1px solid #ccc; border-radius:5px; margin-bottom:16px;"></textarea>
        <input type="hidden" name="content" id="content-input">
        <p class="help">A video ad also starts automatically over the first embedded video on a page or post. To place a video ad manually, click <strong>Video Ad</strong> in the editor toolbar, or type <code>[video-ad]</code> on its own line in HTML Source. Click <strong>Article Ad</strong> to place an article ad box inside the text.</p>

        <label for="excerpt">Excerpt (optional, used in lists & search)</label>
        <textarea id="excerpt" name="excerpt" rows="2"><?= e($item['excerpt'] ?? '') ?></textarea>
    </div>

    <div class="card">
        <h2>SEO / Head</h2>
        <label for="meta_title">Meta Title</label>
        <input type="text" id="meta_title" name="meta_title" value="<?= e($item['meta_title'] ?? '') ?>">

        <label for="meta_description">Meta Description</label>
        <textarea id="meta_description" name="meta_description" rows="2"><?= e($item['meta_description'] ?? '') ?></textarea>

        <label for="meta_keywords">Meta Keywords</label>
        <input type="text" id="meta_keywords" name="meta_keywords" value="<?= e($item['meta_keywords'] ?? '') ?>">

        <label for="og_image">OG / Twitter Image URL</label>
        <input type="url" id="og_image" name="og_image" value="<?= e($item['og_image'] ?? '') ?>" placeholder="https://… or /uploads/…">
    </div>

    <div class="actions">
        <button type="submit" class="btn">Save</button>
        <a href="<?= e(url('admin/pages.php')) ?>" class="btn btn-secondary">Cancel</a>
        <?php if ($item && $item['status'] === 'published'): ?>
            <a href="<?= e(url($item['slug'])) ?>" target="_blank" class="btn btn-secondary">View</a>
        <?php endif; ?>
    </div>
</form>

<div id="image-dialog" class="fm-image-modal" role="dialog" aria-modal="true" aria-labelledby="image-dialog-title">
    <div class="fm-image-box">
        <h3 id="image-dialog-title">Add Image</h3>
        <label for="image-media">Pick from Media Library</label>
        <select id="image-media">
            <option value="">— Choose an image —</option>
            <?php foreach ($pickMedia as $pm): $pmUrl = rtrim(UPLOADS_URL, '/') . '/' . $pm['filename']; ?>
                <option value="<?= e($pmUrl) ?>" data-alt="<?= e($pm['alt_text'] ?? '') ?>"><?= e($pm['original_name'] ?: $pm['filename']) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="image-file">Upload image (saved to the Media Library)</label>
        <input type="file" id="image-file" accept="image/*">
        <label for="image-url">Or image URL</label>
        <input type="text" id="image-url" placeholder="https://... or /FM-CMS/uploads/...">
        <label for="image-alt">Alt text (for SEO)</label>
        <input type="text" id="image-alt" placeholder="Describe the image">
        <p class="fm-image-status" id="image-status"></p>
        <div class="fm-image-actions">
            <button type="button" class="btn btn-secondary" id="image-cancel">Cancel</button>
            <button type="button" class="btn" id="image-insert">Insert Image</button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
<script>
const BlockEmbed = Quill.import('blots/block/embed');

// Keep every attribute from an iframe that comes from HTML Source.
function iframeAttrs(node) {
  const attrs = {};
  for (let i = 0; i < node.attributes.length; i++) {
    attrs[node.attributes[i].name] = node.attributes[i].value;
  }
  return attrs;
}

function applyIframeAttrs(node, value) {
  if (value && typeof value === 'object') {
    const attrs = value.attrs && typeof value.attrs === 'object' ? value.attrs : {};
    Object.keys(attrs).forEach(function (name) {
      node.setAttribute(name, attrs[name]);
    });
    if (value.src && !node.getAttribute('src')) {
      node.setAttribute('src', value.src);
    }
  }
  return node;
}

class IframeBlot extends BlockEmbed {
  static blotName = 'iframe';
  static tagName = 'IFRAME';

  static create(value) {
    const node = super.create();
    if (typeof value === 'string') {
      // Toolbar "Article Ad" insert uses the articles zone defaults.
      node.setAttribute('src', value);
      node.setAttribute('zone', 'articles');
      node.setAttribute('title', 'Advertisement');
      node.setAttribute('loading', 'lazy');
      node.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation');
      node.setAttribute('allowfullscreen', '');
      node.style.width = '100%';
      node.style.height = '400px';
      node.style.border = '0';
      return node;
    }
    return applyIframeAttrs(node, value);
  }

  static value(node) {
    return { src: node.getAttribute('src') || '', attrs: iframeAttrs(node) };
  }
}

Quill.register(IframeBlot);

// Replace the built-in video blot so ql-video iframes keep allow, size and all other attributes.
class VideoIframeBlot extends IframeBlot {
  static blotName = 'video';
  static tagName = 'IFRAME';
  static className = 'ql-video';

  static create(value) {
    const node = super.create();
    if (typeof value === 'string') {
      node.setAttribute('class', 'ql-video');
      node.setAttribute('frameborder', '0');
      node.setAttribute('allowfullscreen', 'true');
      node.setAttribute('src', value);
      return node;
    }
    return applyIframeAttrs(node, value);
  }
}

Quill.register(VideoIframeBlot, true);

// Keep the "cta-button" link style when HTML Source is switched to the Visual Editor.
const LinkFormat = Quill.import('formats/link');
class CtaButtonBlot extends LinkFormat {
  static blotName = 'ctaButton';
  static tagName = 'A';
  static className = 'cta-button';

  static create(value) {
    const node = super.create(value);
    node.classList.add('cta-button');
    return node;
  }
}

Quill.register(CtaButtonBlot, true);

const BaseImage = Quill.import('formats/image');
class AltImageBlot extends BaseImage {
  static create(value) {
    let src = value;
    let alt = '';
    if (value && typeof value === 'object') {
      src = value.src || '';
      alt = value.alt || '';
    }
    const node = super.create(src);
    if (alt) {
      node.setAttribute('alt', alt);
    } else {
      node.setAttribute('alt', '');
    }
    return node;
  }

  static value(node) {
    const src = node.getAttribute('src') || '';
    const alt = node.getAttribute('alt') || '';
    return alt ? { src, alt } : src;
  }
}

Quill.register(AltImageBlot, true);

const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const IMAGE_UPLOAD_URL = <?= json_encode(url('admin/upload-media.php')) ?>;

const ARTICLE_AD_URL = <?= json_encode(url('ad-system/serve-ad.php?zone=articles')) ?>;

// Quill with text size support
const quill = new Quill('#editor', {
    theme: 'snow',
    modules: {
        toolbar: {
            container: [
                [{ header: [1, 2, 3, false] }],
                [{ size: ['small', false, 'large', 'huge'] }],   // ← text size
                ['bold', 'italic', 'underline', 'strike'],
                [{ color: [] }, { background: [] }],
                [{ list: 'ordered' }, { list: 'bullet' }],
                [{ align: [] }],
                ['link', 'image', 'ad', 'videoAd'],
                ['clean']
            ],
            handlers: {
                // Video ad insert helper (shortcode expanded on the public page)
                videoAd() {
                    const range = this.quill.getSelection(true) || { index: Math.max(0, this.quill.getLength() - 1) };
                    this.quill.insertText(range.index, '[video-ad]', 'user');
                    this.quill.setSelection(range.index + 10, 0, 'silent');
                },
                // Article ad insert helper (iframe to the articles zone)
                ad() {
                    const range = this.quill.getSelection(true) || { index: Math.max(0, this.quill.getLength() - 1) };
                    this.quill.insertEmbed(range.index, 'iframe', ARTICLE_AD_URL, 'user');
                    this.quill.setSelection(range.index + 1, 0, 'silent');
                }
            }
        }
    }
});

// Image insert helper: upload a file to the Media Library, or enter a URL, with alt text
let imageDialogRange = null;
const imageDialog = document.getElementById('image-dialog');
const imageFileInput = document.getElementById('image-file');
const imageUrlInput = document.getElementById('image-url');
const imageAltInput = document.getElementById('image-alt');
const imageMediaSelect = document.getElementById('image-media');
const imageStatus = document.getElementById('image-status');

function setImageStatus(message, isError) {
    imageStatus.textContent = message || '';
    imageStatus.style.color = isError ? '#c0392b' : '#555';
}

function openImageDialog() {
    imageDialogRange = quill.getSelection(true) || { index: Math.max(0, quill.getLength() - 1) };
    imageFileInput.value = '';
    imageUrlInput.value = '';
    imageAltInput.value = '';
    if (imageMediaSelect) { imageMediaSelect.value = ''; }
    setImageStatus('', false);
    imageDialog.classList.add('open');
    imageUrlInput.focus();
}

function closeImageDialog() {
    imageDialog.classList.remove('open');
    setImageStatus('', false);
}

quill.getModule('toolbar').addHandler('image', openImageDialog);

document.getElementById('image-cancel').addEventListener('click', closeImageDialog);

if (imageMediaSelect) {
    imageMediaSelect.addEventListener('change', function () {
        if (!this.value) return;
        imageUrlInput.value = this.value;
        const selected = this.options[this.selectedIndex];
        const mediaAlt = selected.getAttribute('data-alt') || '';
        imageAltInput.value = mediaAlt;
    });
}
imageDialog.addEventListener('click', function (event) {
    if (event.target === imageDialog) {
        closeImageDialog();
    }
});

document.getElementById('image-insert').addEventListener('click', async function () {
    const insertButton = this;
    let url = imageUrlInput.value.trim();
    const alt = imageAltInput.value.trim();

    if (imageFileInput.files && imageFileInput.files[0]) {
        setImageStatus('Uploading...', false);
        insertButton.disabled = true;
        try {
            const formData = new FormData();
            formData.append('file', imageFileInput.files[0]);
            formData.append('csrf_token', CSRF_TOKEN);
            formData.append('alt_text', alt);
            const response = await fetch(IMAGE_UPLOAD_URL, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await response.json().catch(function () { return {}; });
            if (!response.ok || !data.url) {
                throw new Error(data.error || 'Upload failed.');
            }
            url = data.url;
            imageFileInput.value = '';
            imageUrlInput.value = url;
        } catch (error) {
            insertButton.disabled = false;
            setImageStatus(error.message || 'Upload failed.', true);
            return;
        }
        insertButton.disabled = false;
    }

    if (!url) {
        setImageStatus('Choose an image file or enter an image URL.', true);
        return;
    }

    const range = imageDialogRange || quill.getSelection(true) || { index: Math.max(0, quill.getLength() - 1) };
    const imageValue = alt ? { src: url, alt: alt } : url;
    quill.insertEmbed(range.index, 'image', imageValue, 'user');
    quill.setSelection(range.index + 1, 0, 'silent');
    closeImageDialog();
});
// ----- Visual ↔ HTML Source toggle -----
const editorWrap   = document.getElementById('editor-wrap');
const htmlSource   = document.getElementById('html-source');
const btnWysiwyg   = document.getElementById('btn-wysiwyg');
const btnHtml      = document.getElementById('btn-html');
let isHtmlMode     = false;

btnHtml.addEventListener('click', function () {
    if (isHtmlMode) return;
    // Switch to HTML
    htmlSource.value = quill.root.innerHTML;
    editorWrap.style.display = 'none';
    htmlSource.style.display = 'block';
    btnHtml.style.background = '#8B0000';
    btnHtml.style.color = '#fff';
    btnWysiwyg.style.background = '#666';
    isHtmlMode = true;
});

btnWysiwyg.addEventListener('click', function () {
    if (!isHtmlMode) return;
    // Switch back to Visual – push HTML through Quill's parser so blots stay valid
    quill.setContents([{ insert: '\n' }], 'silent');
    quill.clipboard.dangerouslyPasteHTML(htmlSource.value, 'user');
    htmlSource.style.display = 'none';
    editorWrap.style.display = 'block';
    btnWysiwyg.style.background = '#8B0000';
    btnWysiwyg.style.color = '#fff';
    btnHtml.style.background = '#666';
    isHtmlMode = false;
});

// On form submit, always take the current content (whichever mode is active)
document.getElementById('content-form').addEventListener('submit', function () {
    if (isHtmlMode) {
        document.getElementById('content-input').value = htmlSource.value;
    } else {
        document.getElementById('content-input').value = quill.root.innerHTML;
    }
});
</script>
<?php require __DIR__ . '/admin-footer.php'; ?>

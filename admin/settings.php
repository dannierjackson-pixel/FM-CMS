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
$uploadDir = UPLOADS_DIR;
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/settings.php');
    }

    // Text settings
    $keys = [
        'site_name', 'footer_text', 'sidebar_html',
        'header_bg', 'header_text', 'header_link', 'footer_bg',
        'ad_top_code', 'ad_sidebar_code', 'ad_sidebar_before', 'ad_sidebar_after',
        'meta_description', 'contact_email', 'mail_from_email', 'mail_from_name',
        'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user'
    ];
    foreach ($keys as $k) {
        if (isset($_POST[$k])) {
            set_setting($k, $_POST[$k]);
        }
    }

    // Checkboxes
    set_setting('ad_top_enabled', isset($_POST['ad_top_enabled']) ? '1' : '0');
    set_setting('ad_sidebar_enabled', isset($_POST['ad_sidebar_enabled']) ? '1' : '0');
    set_setting('auto_add_pages', isset($_POST['auto_add_pages']) ? '1' : '0');
    set_setting('behind_cloudflare', isset($_POST['behind_cloudflare']) ? '1' : '0');

    // Logo upload
    if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['logo'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (in_array($mime, $allowed)) {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $safeName = 'logo-' . bin2hex(random_bytes(4)) . '.' . strtolower($ext);
            if (move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $safeName)) {
                // Remove old logo if exists
                $old = get_setting('logo_path');
                if ($old && str_starts_with($old, UPLOADS_URL)) {
                    $oldFile = $uploadDir . '/' . basename($old);
                    if (file_exists($oldFile)) @unlink($oldFile);
                }
                set_setting('logo_path', UPLOADS_URL . '/' . $safeName);
            }
        }
    }

    // Remove logo
    if (isset($_POST['remove_logo'])) {
        $old = get_setting('logo_path');
        if ($old && str_starts_with($old, UPLOADS_URL)) {
            $oldFile = $uploadDir . '/' . basename($old);
            if (file_exists($oldFile)) @unlink($oldFile);
        }
        set_setting('logo_path', '');
    }

    cms_audit_log('settings_update', 'Saved site settings.');
    set_flash('success', 'Settings saved.');
    redirect('/admin/settings.php');
}

$pageTitle = 'Settings';
require __DIR__ . '/admin-header.php';
?>
<h1>Settings & Appearance</h1>

<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="card">
        <h2>General</h2>
        <label for="site_name">Site Name</label>
        <input type="text" id="site_name" name="site_name" value="<?= e(get_setting('site_name')) ?>">

        <label for="meta_description">Default Meta Description</label>
        <textarea id="meta_description" name="meta_description" rows="2"><?= e(get_setting('meta_description')) ?></textarea>

        <label>
            <input type="checkbox" name="auto_add_pages" value="1" <?= get_setting('auto_add_pages') === '1' ? 'checked' : '' ?>>
            Automatically add new pages to the header menu
        </label>

        <hr style="margin:20px 0; border:none; border-top:1px solid #eee;">

        <label>
            <input type="checkbox" name="behind_cloudflare" value="1" <?= get_setting('behind_cloudflare') === '1' ? 'checked' : '' ?>>
            Site runs behind Cloudflare
        </label>
        <p class="help">Keep this off unless all traffic goes through Cloudflare. When on, the site uses Cloudflare's CF-Connecting-IP header instead of the proxy IP for the contact form IP, the admin login rate limit, ad registration IP, and ad geo lookup. Never turn this on if visitors can reach the server without Cloudflare.</p>
    </div>

    <div class="card">
        <h2>Logo</h2>
        <?php $logo = get_setting('logo_path'); if ($logo): ?>
            <p><img src="<?= e($logo) ?>" alt="Logo" style="max-height:60px; background:#eee; padding:8px;"></p>
            <label><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label>
            <br><br>
        <?php endif; ?>
        <label for="logo">Upload new logo</label>
        <input type="file" id="logo" name="logo" accept="image/*">
        <p class="help">Recommended: transparent PNG, max height ~50–60 px. SVG files are not allowed.</p>
    </div>

    <div class="card">
        <h2>Colors</h2>
        <div class="form-row">
            <div>
                <label for="header_bg">Header Background</label>
                <input type="color" id="header_bg" name="header_bg" value="<?= e(get_setting('header_bg', '#8B0000')) ?>">
            </div>
            <div>
                <label for="header_text">Header Site Name Color</label>
                <input type="color" id="header_text" name="header_text" value="<?= e(get_setting('header_text', '#ffffff')) ?>">
            </div>
            <div>
                <label for="header_link">Header Link Color</label>
                <input type="color" id="header_link" name="header_link" value="<?= e(get_setting('header_link', '#ffffff')) ?>">
            </div>
            <div>
                <label for="footer_bg">Footer Background</label>
                <input type="color" id="footer_bg" name="footer_bg" value="<?= e(get_setting('footer_bg', '#D2B48C')) ?>">
            </div>
        </div>
        <p class="help">Page background is always white. Text colors inside content are controlled by the Quill editor.</p>
    </div>

    <div class="card">
        <h2>Footer Text</h2>
        <label for="footer_text">Footer content (HTML allowed)</label>
        <textarea id="footer_text" name="footer_text" rows="2"><?= e(get_setting('footer_text')) ?></textarea>
    </div>

    <div class="card">
        <h2>Sidebar Custom HTML</h2>
        <label for="sidebar_html">HTML that appears in the right sidebar</label>
        <textarea id="sidebar_html" name="sidebar_html" rows="6"><?= e(get_setting('sidebar_html')) ?></textarea>
        <p class="help">You can paste any HTML here (widgets, text, extra links, etc.).</p>
    </div>

    <div class="card">
        <h2>Affiliate / Ad Iframes (optional)</h2>
        <p class="help">Turn these on only if you want to insert ad or affiliate iframe codes that appear automatically on every page.</p>
        <p class="help">The code boxes are pre-filled with the Main zone and Sidebar zone iframes. Edit the width and height values in each iframe style to fit your page.</p>

        <label>
            <input type="checkbox" name="ad_top_enabled" value="1" <?= get_setting('ad_top_enabled') === '1' ? 'checked' : '' ?>>
            Enable Top-of-Page Ad Slot
        </label>
        <label for="ad_top_code">Top Ad Code (iframe or script)</label>
        <textarea id="ad_top_code" name="ad_top_code" rows="3"><?= e(get_setting('ad_top_code')) ?></textarea>

        <hr style="margin:20px 0; border:none; border-top:1px solid #eee;">

        <label>
            <input type="checkbox" name="ad_sidebar_enabled" value="1" <?= get_setting('ad_sidebar_enabled') === '1' ? 'checked' : '' ?>>
            Enable Sidebar Ad Slot
        </label>
        <label for="ad_sidebar_before">HTML before sidebar ad</label>
        <textarea id="ad_sidebar_before" name="ad_sidebar_before" rows="2"><?= e(get_setting('ad_sidebar_before')) ?></textarea>

        <label for="ad_sidebar_code">Sidebar Ad Code (iframe or script)</label>
        <textarea id="ad_sidebar_code" name="ad_sidebar_code" rows="3"><?= e(get_setting('ad_sidebar_code')) ?></textarea>

        <label for="ad_sidebar_after">HTML after sidebar ad</label>
        <textarea id="ad_sidebar_after" name="ad_sidebar_after" rows="2"><?= e(get_setting('ad_sidebar_after')) ?></textarea>
    </div>

    <div class="card">
        <h2>Contact Form &amp; Email</h2>
        <p class="help" style="margin-top:0;">The contact form at <code>/contact</code> sends messages to this address. Honeypot fields block bots.</p>

        <label for="contact_email">Contact form recipient email</label>
        <input type="text" id="contact_email" name="contact_email" value="<?= e(get_setting('contact_email')) ?>" placeholder="you@example.com">

        <label for="mail_from_email">From email address</label>
        <input type="text" id="mail_from_email" name="mail_from_email" value="<?= e(get_setting('mail_from_email')) ?>" placeholder="no-reply@yourdomain.com">

        <label for="mail_from_name">From name</label>
        <input type="text" id="mail_from_name" name="mail_from_name" value="<?= e(get_setting('mail_from_name')) ?>" placeholder="Site name">

        <p class="help" style="margin-top:12px;">SMTP server (for real email delivery). Leave the host blank to use PHP <code>mail()</code>, which needs a local mail server on XAMPP.</p>

        <div class="form-row">
            <div>
                <label for="smtp_host">SMTP host</label>
                <input type="text" id="smtp_host" name="smtp_host" value="<?= e(get_setting('smtp_host')) ?>" placeholder="smtp.example.com">
            </div>
            <div>
                <label for="smtp_port">SMTP port</label>
                <input type="text" id="smtp_port" name="smtp_port" value="<?= e(get_setting('smtp_port', '587')) ?>">
            </div>
            <div>
                <label for="smtp_secure">Encryption</label>
                <select id="smtp_secure" name="smtp_secure">
                    <?php $smtpSecure = get_setting('smtp_secure', 'tls'); ?>
                    <option value="tls" <?= $smtpSecure === 'tls' ? 'selected' : '' ?>>TLS (port 587)</option>
                    <option value="ssl" <?= $smtpSecure === 'ssl' ? 'selected' : '' ?>>SSL (port 465)</option>
                    <option value="none" <?= $smtpSecure === 'none' ? 'selected' : '' ?>>None</option>
                </select>
            </div>
        </div>

        <label for="smtp_user">SMTP user name</label>
        <input type="text" id="smtp_user" name="smtp_user" value="<?= e(get_setting('smtp_user')) ?>" autocomplete="off">

        <p class="help" style="margin-top:8px;">The SMTP password is kept outside the database in <code>includes/mail-config.local.php</code> (ignored by git, not in backups). See README.txt for the file format.</p>
    </div>
    <div class="actions">
        <button type="submit" class="btn">Save Settings</button>
    </div>
</form>
<?php require __DIR__ . '/admin-footer.php'; ?>

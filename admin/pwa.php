<?php
/**
 * Family Market CMS - PWA Builder
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pwa.php';
require_admin();

$manifest = cms_pwa_read_manifest();
$siteName = (string) get_setting('site_name', defined('SITE_NAME') ? SITE_NAME : 'My Website');
$values = [
    'app_name' => (string) ($manifest['name'] ?? $siteName),
    'short_name' => (string) ($manifest['short_name'] ?? $siteName),
    'description' => (string) ($manifest['description'] ?? get_setting('meta_description', '')),
    'theme_color' => (string) ($manifest['theme_color'] ?? get_setting('header_bg', '#8B0000')),
    'background_color' => (string) ($manifest['background_color'] ?? '#ffffff'),
    'start_url' => (string) ($manifest['start_url'] ?? cms_pwa_default_start_url()),
    'scope' => (string) ($manifest['scope'] ?? cms_pwa_default_start_url()),
    'display' => (string) ($manifest['display'] ?? 'standalone'),
    'orientation' => (string) ($manifest['orientation'] ?? 'any'),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/pwa.php');
    }

    $posted = static function (string $key): string {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
    };
    foreach (array_keys($values) as $key) {
        $values[$key] = $posted($key);
    }

    if ($values['app_name'] === '') {
        $errors[] = 'App name is required.';
    } elseif (strlen($values['app_name']) > 80) {
        $errors[] = 'App name must be 80 characters or fewer.';
    }
    if ($values['short_name'] === '') {
        $errors[] = 'Short name is required.';
    } elseif (strlen($values['short_name']) > 30) {
        $errors[] = 'Short name must be 30 characters or fewer.';
    }
    if ($values['description'] === '') {
        $errors[] = 'Description is required.';
    } elseif (strlen($values['description']) > 300) {
        $errors[] = 'Description must be 300 characters or fewer.';
    }
    foreach (['theme_color' => 'Theme color', 'background_color' => 'Background color'] as $key => $label) {
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $values[$key])) {
            $errors[] = $label . ' must be a 6-digit hex color such as #8B0000.';
        }
    }

    $scope = $values['scope'];
    if ($scope !== '/' && $scope !== '' && !str_ends_with($scope, '/')) {
        $scope .= '/';
    }
    $values['scope'] = $scope;
    $basePrefix = cms_pwa_base_path() === '' ? '/' : cms_pwa_base_path() . '/';
    foreach (['start_url' => 'Start URL', 'scope' => 'Scope'] as $key => $label) {
        if (!cms_pwa_is_valid_local_path($values[$key])) {
            $errors[] = $label . ' must be a local path that starts with /.';
        } elseif (!str_starts_with($values[$key], $basePrefix) && !($basePrefix === '/' && $values[$key] === '/')) {
            $errors[] = $label . ' must start with ' . $basePrefix . '.';
        }
    }
    if ($values['start_url'] !== '' && $values['scope'] !== '' && !str_starts_with($values['start_url'], $values['scope'])) {
        $errors[] = 'Start URL must begin with the scope path.';
    }
    if (!in_array($values['display'], ['standalone', 'fullscreen', 'minimal-ui', 'browser'], true)) {
        $errors[] = 'Display mode is not valid.';
    }
    if (!in_array($values['orientation'], ['any', 'portrait', 'landscape'], true)) {
        $errors[] = 'Orientation is not valid.';
    }

    $iconFile = $_FILES['icon'] ?? null;
    $hasUpload = is_array($iconFile) && (int) ($iconFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $sourceIconPath = null;
    if ($hasUpload) {
        if ((int) $iconFile['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The icon upload failed. Choose the file again.';
        } elseif ((int) $iconFile['size'] > 5 * 1024 * 1024) {
            $errors[] = 'The icon file must be 5 MB or smaller.';
        } else {
            $iconInfo = cms_pwa_icon_info((string) $iconFile['tmp_name']);
            if (!$iconInfo['ok']) {
                $errors[] = $iconInfo['error'];
            } else {
                $sourceIconPath = (string) $iconFile['tmp_name'];
            }
        }
    } else {
        $existingSource = cms_pwa_icon_dir() . '/source.png';
        $existingFallback = cms_pwa_icon_dir() . '/icon-512.png';
        if (is_file($existingSource)) {
            $sourceIconPath = $existingSource;
        } elseif (is_file($existingFallback)) {
            $sourceIconPath = $existingFallback;
        } else {
            $errors[] = 'Upload a square PWA app icon, 512x512 pixels or larger.';
        }
    }

    if (!$errors) {
        try {
            $built = cms_pwa_build_assets($values, (string) $sourceIconPath);
            cms_audit_log('pwa_build', 'Built PWA files for ' . $values['app_name'] . '.');
            set_flash('success', 'PWA files are built: manifest.webmanifest, sw.js, offline.html, and ' . count($built['icons']) . ' icon files.');
            redirect('/admin/pwa.php');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$manifest = cms_pwa_read_manifest();
$existingIconRel = '';
$existingIconPath = '';
if (is_file(cms_pwa_icon_dir() . '/source.png')) {
    $existingIconRel = 'pwa-icons/source.png';
    $existingIconPath = cms_pwa_icon_dir() . '/source.png';
} elseif (is_file(cms_pwa_icon_dir() . '/icon-512.png')) {
    $existingIconRel = 'pwa-icons/icon-512.png';
    $existingIconPath = cms_pwa_icon_dir() . '/icon-512.png';
}
$builtManifest = is_file(cms_pwa_manifest_path()) && cms_pwa_read_manifest() !== null;
$builtSw = is_file(cms_pwa_service_worker_path());
$builtOffline = is_file(cms_pwa_offline_path());
$generatedIconCount = count(glob(cms_pwa_icon_dir() . '/icon-*.png') ?: []);
$generatedMaskableCount = count(glob(cms_pwa_icon_dir() . '/maskable-*.png') ?: []);

$pageTitle = 'PWA Builder';
require __DIR__ . '/admin-header.php';
?>
<h1>PWA Builder</h1>

<?php if ($errors): ?>
<div class="flash flash-error">
    <strong>Please fix these items:</strong>
    <ul style="margin:8px 0 0 20px;">
        <?php foreach ($errors as $error): ?>
            <li><?= e($error) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<div class="card">
    <h2>Status</h2>
    <?php if ($builtManifest): ?>
        <p style="margin-bottom:10px;">PWA files are installed for <strong><?= e((string) ($manifest['name'] ?? $siteName)) ?></strong> at <code><?= e(cms_pwa_base_path() ?: '/') ?></code>.</p>
        <table>
            <tr><th>File</th><th>Status</th></tr>
            <tr><td><a href="<?= e(url('manifest.webmanifest')) ?>" target="_blank">manifest.webmanifest</a></td><td>Installed</td></tr>
            <tr><td><a href="<?= e(url('sw.js')) ?>" target="_blank">sw.js</a></td><td><?= $builtSw ? 'Installed' : 'Missing' ?></td></tr>
            <tr><td><a href="<?= e(url('offline.html')) ?>" target="_blank">offline.html</a></td><td><?= $builtOffline ? 'Installed' : 'Missing' ?></td></tr>
            <tr><td>pwa-icons/</td><td><?= $generatedIconCount ?> app icons and <?= $generatedMaskableCount ?> maskable icons</td></tr>
        </table>
        <p class="help" style="margin-top:12px;">The builder writes these files in the site root folder (the folder that holds <code>index.php</code>). Test the install prompt over HTTPS or on localhost. On iPhone, use Safari's Add to Home Screen.</p>
    <?php else: ?>
        <p>No PWA files are built yet. Complete the required site information, upload one app icon, and click <strong>Build PWA Files</strong>.</p>
        <p class="help" style="margin-top:8px;">The builder writes <code>manifest.webmanifest</code>, <code>sw.js</code>, <code>offline.html</code>, and <code>pwa-icons/</code> in the site root folder (the folder that holds <code>index.php</code>).</p>
    <?php endif; ?>
</div>

<form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="card">
        <h2>Required site information</h2>

        <label for="app_name">App name (required)</label>
        <input type="text" id="app_name" name="app_name" maxlength="80" required value="<?= e($values['app_name']) ?>">
        <p class="help">The full app name shown on install prompts and splash screens. Up to 80 characters.</p>

        <label for="short_name">Short name (required)</label>
        <input type="text" id="short_name" name="short_name" maxlength="30" required value="<?= e($values['short_name']) ?>">
        <p class="help">The name under the phone home screen icon. 12 characters or fewer fits best; 30 maximum.</p>

        <label for="description">Description (required)</label>
        <textarea id="description" name="description" maxlength="300" required><?= e($values['description']) ?></textarea>
        <p class="help">A short description of the site or app. Up to 300 characters.</p>

        <div class="form-row">
            <div>
                <label for="start_url">Start URL (required)</label>
                <input type="text" id="start_url" name="start_url" required value="<?= e($values['start_url']) ?>">
                <p class="help">The page that opens when the app starts. It must start with <?= e(cms_pwa_base_path() === '' ? '/' : cms_pwa_base_path() . '/') ?>.</p>
            </div>
            <div>
                <label for="scope">Scope (required)</label>
                <input type="text" id="scope" name="scope" required value="<?= e($values['scope']) ?>">
                <p class="help">The URL path controlled by the app. Keep the default site path unless you need a narrower scope.</p>
            </div>
        </div>

        <div class="form-row">
            <div>
                <label for="display">Display mode (required)</label>
                <select id="display" name="display" required>
                    <?php foreach (['standalone' => 'Standalone (looks like an app)', 'fullscreen' => 'Fullscreen', 'minimal-ui' => 'Minimal UI', 'browser' => 'Browser'] as $option => $label): ?>
                        <option value="<?= e($option) ?>" <?= $values['display'] === $option ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="help">Standalone hides the browser address bar and is the usual choice.</p>
            </div>
            <div>
                <label for="orientation">Orientation (required)</label>
                <select id="orientation" name="orientation" required>
                    <?php foreach (['any' => 'Any orientation', 'portrait' => 'Portrait', 'landscape' => 'Landscape'] as $option => $label): ?>
                        <option value="<?= e($option) ?>" <?= $values['orientation'] === $option ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="help">Choose any orientation for responsive phone layouts.</p>
            </div>
        </div>

        <div class="form-row">
            <div>
                <label for="theme_color">Theme color (required)</label>
                <input type="color" id="theme_color" name="theme_color" required value="<?= e($values['theme_color']) ?>" style="height:42px;max-width:160px;padding:2px;">
                <p class="help">The browser bar and splash screen color.</p>
            </div>
            <div>
                <label for="background_color">Background color (required)</label>
                <input type="color" id="background_color" name="background_color" required value="<?= e($values['background_color']) ?>" style="height:42px;max-width:160px;padding:2px;">
                <p class="help">The splash screen background and padding color for maskable Android icons.</p>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>App icon</h2>

        <label for="icon">PWA app icon <?= $existingIconRel === '' ? '(required)' : '(leave blank to keep the current icon)' ?></label>
        <input type="file" id="icon" name="icon" accept="image/png,image/jpeg,image/webp" <?= $existingIconRel === '' ? 'required' : '' ?> style="margin-bottom:14px;">
        <p class="help">Upload one square image, 512x512 pixels or larger. 512x512 is ideal. PNG, JPG, and WebP are accepted. The builder resizes it automatically to all Android and iPhone sizes: 16, 32, 48, 57, 60, 72, 76, 96, 114, 120, 144, 152, 167, 180, 192, 256, 384, and 512 pixels, plus maskable 192 and 512 icons.</p>

        <?php if ($existingIconRel !== ''): ?>
            <p style="margin-bottom:6px;">
                <img src="<?= e(url($existingIconRel)) ?>?v=<?= (int) @filemtime($existingIconPath) ?>" alt="Current PWA app icon" width="64" height="64" style="vertical-align:middle;border:1px solid #ddd;border-radius:8px;background:#fff;">
                <span class="help" style="display:inline;margin-left:8px;">Current icon. Upload a new file to replace it.</span>
            </p>
        <?php endif; ?>

        <div class="actions">
            <button type="submit" class="btn">Build PWA Files</button>
        </div>
    </div>
</form>
<?php require __DIR__ . '/admin-footer.php'; ?>

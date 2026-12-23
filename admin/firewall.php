<?php
/**
 * Family Market CMS - Firewall control panel.
 * Manages the GPL derivative of NinjaFirewall and its host loader.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$db = get_db();
$currentIp = firewall_current_ip();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request. Reload the page and try again.');
        redirect('/admin/firewall.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'export_settings') {
        if (!firewall_installed()) {
            set_flash('error', 'Initialize the firewall before exporting settings.');
            redirect('/admin/firewall.php');
        }
        $json = json_encode(firewall_export_settings_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            set_flash('error', 'Could not create the settings export.');
            redirect('/admin/firewall.php');
        }
        cms_audit_log('firewall_export', 'Exported firewall settings.');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="fm-cms-firewall-settings-' . date('Ymd-His') . '.json"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $json;
        exit;
    }

    if ($action === 'import_settings') {
        if (!firewall_installed()) {
            set_flash('error', 'Initialize the firewall before importing settings.');
            redirect('/admin/firewall.php');
        }
        $file = $_FILES['settings_file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            set_flash('error', 'Choose a firewall settings JSON file to import.');
            redirect('/admin/firewall.php');
        }
        if ((int) ($file['size'] ?? 0) > 2097152) {
            set_flash('error', 'Settings file is too large (maximum 2 MB).');
            redirect('/admin/firewall.php');
        }
        $json = (string) @file_get_contents((string) $file['tmp_name']);
        $data = firewall_validate_import_data($json);
        if (is_string($data)) {
            set_flash('error', $data);
            redirect('/admin/firewall.php');
        }
        $stmt = $db->prepare('SELECT username, password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) ($_SESSION['admin_id'] ?? 0)]);
        $admin = $stmt->fetch() ?: [];
        $res = firewall_import_settings($data, $admin);
        if ($res !== '') {
            set_flash('error', 'Import failed: ' . $res);
            redirect('/admin/firewall.php');
        }
        $loader = firewall_loader_status();
        if ($loader['htaccess'] || $loader['userini']) {
            $guard = firewall_write_loader_guard();
            if ($guard !== '') {
                cms_audit_log('firewall_import', 'Imported firewall settings with a loader guard warning.');
                set_flash('error', 'Settings imported, but the loader guard could not be regenerated: ' . $guard);
                redirect('/admin/firewall.php');
            }
        }
        cms_audit_log('firewall_import', 'Imported firewall settings, rules and whitelist.');
        $ping = firewall_ping();
        if ($ping['active']) {
            set_flash('success', 'Firewall settings imported. The loader guard was regenerated and the firewall is active.');
        } else {
            set_flash('error', 'Settings imported, but the loader test did not see the firewall active (HTTP ' . (int) $ping['http_code'] . '). Run Test Firewall.');
        }
        redirect('/admin/firewall.php');
    }

    if ($action === 'harden_permissions') {
        $res = firewall_harden_permissions();
        if ($res === '') {
            cms_audit_log('firewall_permissions', 'Restricted firewall secret file permissions.');
            set_flash('success', 'Firewall config, bypass key and log files are restricted to the site account (0600).');
        } else {
            set_flash('error', $res);
        }
        redirect('/admin/firewall.php');
    }

    if ($action === 'initialize') {
        $stmt = $db->prepare('SELECT id, username, password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) ($_SESSION['admin_id'] ?? 0)]);
        $admin = $stmt->fetch();
        if (!$admin) {
            set_flash('error', 'Could not find the CMS admin account.');
        } elseif (firewall_installed() && empty($_POST['force_reinit'])) {
            set_flash('error', 'The firewall is already initialized.');
        } else {
            $res = firewall_initialize_from_cms($admin);
            if ($res !== '') {
                set_flash('error', 'Firewall setup failed: ' . $res);
            } else {
                cms_audit_log('firewall_initialize', 'Initialized FM CMS firewall configuration.');
                set_flash('success', 'Firewall initialized. The firewall console uses your CMS admin username and password. Your current IP was added to the administrator whitelist.');
            }
        }
        redirect('/admin/firewall.php');
    }

    if ($action === 'whitelist_save') {
        $list = preg_split('/\r\n|\r|\n/', (string) ($_POST['admin_whitelist'] ?? ''));
        if (!empty($_POST['add_current_ip']) && $currentIp !== '') {
            $list[] = $currentIp;
        }
        $valid = [];
        $invalid = [];
        foreach ((array) $list as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }
            if (!firewall_ip_valid($entry)) {
                $invalid[] = $entry;
                continue;
            }
            if (!in_array($entry, $valid, true)) {
                $valid[] = $entry;
            }
        }
        if ($invalid !== []) {
            set_flash('error', 'Invalid IP address or CIDR range: ' . implode(', ', $invalid));
            redirect('/admin/firewall.php');
        }
        if ($valid === []) {
            set_flash('error', 'Keep at least one administrator IP address in the whitelist.');
            redirect('/admin/firewall.php');
        }
        if ($currentIp !== '' && !firewall_ip_in_list($currentIp, $valid) && empty($_POST['confirm_remove_current'])) {
            set_flash('error', 'Your current IP (' . $currentIp . ') is not in the new whitelist. Tick the confirmation box to save without it.');
            redirect('/admin/firewall.php');
        }
        $res = firewall_save_admin_whitelist($valid);
        if ($res === '') {
            cms_audit_log('firewall_whitelist', 'Updated firewall administrator IP whitelist.');
            set_flash('success', 'Administrator IP whitelist saved.');
        } else {
            set_flash('error', $res);
        }
        redirect('/admin/firewall.php');
    }

    if ($action === 'whitelist_current') {
        $res = firewall_add_admin_ip($currentIp);
        if ($res === '') {
            cms_audit_log('firewall_whitelist', 'Whitelisted current admin IP: ' . $currentIp);
            set_flash('success', 'Current IP ' . $currentIp . ' is now whitelisted.');
        } else {
            set_flash('error', $res);
        }
        redirect('/admin/firewall.php');
    }

    if ($action === 'sync_credentials') {
        if (!firewall_installed()) {
            set_flash('error', 'Initialize the firewall first.');
        } else {
            $stmt = $db->prepare('SELECT username, password_hash FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([(int) ($_SESSION['admin_id'] ?? 0)]);
            $admin = $stmt->fetch();
            if ($admin) {
                firewall_sync_admin_credentials($admin);
                set_flash('success', 'Firewall console login synchronized with the CMS admin account.');
            }
        }
        redirect('/admin/firewall.php');
    }

    if (in_array($action, ['install_htaccess', 'install_userini'], true)) {
        if (!firewall_installed()) {
            set_flash('error', 'Initialize the firewall before installing a loader.');
            redirect('/admin/firewall.php');
        }
        if (!firewall_ip_in_list($currentIp, firewall_admin_whitelist())) {
            $wres = firewall_add_admin_ip($currentIp);
            if ($wres !== '') {
                set_flash('error', 'Could not whitelist your IP before enabling the loader: ' . $wres);
                redirect('/admin/firewall.php');
            }
        }
        $res = $action === 'install_htaccess' ? firewall_install_htaccess() : firewall_install_userini();
        if ($res !== '') {
            set_flash('error', $res);
        } else {
            cms_audit_log('firewall_loader', 'Installed firewall loader: ' . $action);
            $ping = firewall_ping();
            if ($ping['active']) {
                set_flash('success', 'Loader installed and the firewall is active.');
            } else {
                set_flash('error', 'Loader installed, but the test did not see the firewall active (HTTP ' . (int) $ping['http_code'] . '). ' . ($ping['error'] !== '' ? $ping['error'] : 'Use the other loader option or check the server configuration.'));
            }
        }
        redirect('/admin/firewall.php');
    }

    if (in_array($action, ['remove_htaccess', 'remove_userini'], true)) {
        $res = $action === 'remove_htaccess' ? firewall_remove_htaccess() : firewall_remove_userini();
        if ($res !== '') {
            set_flash('error', $res);
        } else {
            cms_audit_log('firewall_loader', 'Removed firewall loader: ' . $action);
            set_flash('success', 'Loader removed.');
        }
        redirect('/admin/firewall.php');
    }

    if ($action === 'test') {
        $ping = firewall_ping();
        if ($ping['active']) {
            set_flash('success', 'Firewall test passed: the firewall is active on this site.');
        } else {
            set_flash('error', 'Firewall test failed: not active. HTTP ' . (int) $ping['http_code'] . ($ping['error'] !== '' ? ' — ' . $ping['error'] : '') . '.');
        }
        redirect('/admin/firewall.php');
    }

    redirect('/admin/firewall.php');
}

$installed = firewall_installed();
$options = $installed ? firewall_load_options() : null;
$whitelist = firewall_admin_whitelist();
$whitelisted = $currentIp !== '' && firewall_ip_in_list($currentIp, $whitelist);
$loader = firewall_loader_status();
$sapiWarning = firewall_loader_sapi_warning();
$health = firewall_health_checks();
$bypassValid = firewall_admin_bypass_cookie_valid();
$pageTitle = 'Firewall';
require __DIR__ . '/admin-header.php';
?>
<h1>Firewall</h1>
<?php if ($sapiWarning !== ''): ?>
    <div class="flash" style="background:#fff4e5;color:#8a4b00;"><?= e($sapiWarning) ?></div>
<?php endif; ?>

<div class="card">
    <h2>Status</h2>
    <table>
        <tr><th>Firewall configuration</th><td><?= $installed ? 'Installed and initialized' : 'Not initialized' ?></td></tr>
        <tr><th>Firewall edition</th><td>FM CMS Firewall (Full GPL Edition), based on NinjaFirewall</td></tr>
        <tr><th>License</th><td>GNU GPL v3 or later. <code>firewall/license.txt</code> and <code>firewall/NOTICE.txt</code> are kept in the firewall folder.</td></tr>
        <tr><th>Firewall protection enabled</th><td><?= $installed && !empty($options['enabled']) ? 'Yes' : 'No' ?></td></tr>
        <tr><th>Current visitor IP</th><td><code><?= e($currentIp) ?></code> — <?= $whitelisted ? 'whitelisted' : 'not whitelisted' ?></td></tr>
        <tr><th>Admin session bypass</th><td><?= $bypassValid ? 'Valid for this browser session' : 'Not set (it is created when you sign in)' ?></td></tr>
        <tr><th>Loader files</th><td>.htaccess: <?= $loader['htaccess'] ? 'installed' : 'not installed' ?> · .user.ini: <?= $loader['userini'] ? 'installed' : 'not installed' ?></td></tr>
        <tr><th>Runtime loader guard</th><td><code>.fm-cms-firewall-loader.php</code> in the host document root: <?= $loader['guard'] ? 'present' : 'missing (generated when a loader is installed)' ?></td></tr>
        <tr><th>.user.ini loader target</th><td><code>fm-cms-loader.php</code> (shipped in the project root and in <code>firewall/</code> as an include-path fallback): <?= $loader['userini_target'] ? 'present' : 'missing' ?></td></tr>
        <tr><th>PHP server type</th><td><code><?= e($loader['sapi']) ?></code> — recommended loader: <strong><?= $loader['recommended'] === 'htaccess' ? '.htaccess' : '.user.ini' ?></strong></td></tr>
    </table>
    <div class="actions">
        <?php if ($installed): ?>
            <a class="btn" href="<?= e(url('firewall/')) ?>" target="_blank" rel="noopener">Open Firewall Console</a>
            <form method="post" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="test">
                <button type="submit" class="btn btn-secondary">Test Firewall</button>
            </form>
        <?php endif; ?>
    </div>
    <p class="help" style="margin-top:12px;">The firewall console uses the same username and password as this CMS admin account. Change the CMS password on the Password page to keep the firewall login in sync automatically.</p>
</div>

<div class="card">
    <h2>Host Health</h2>
    <table>
        <?php foreach ($health as $item): ?>
            <tr>
                <th style="width:42%;"><?= e((string) $item['label']) ?></th>
                <td>
                    <strong style="color:<?= !empty($item['ok']) ? '#137333' : '#9b1c1c' ?>;"><?= !empty($item['ok']) ? 'OK' : 'Check' ?></strong>
                    &mdash; <?= e((string) $item['detail']) ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    <div class="actions">
        <form method="post" style="display:inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="harden_permissions">
            <button type="submit" class="btn btn-secondary">Restrict File Permissions</button>
        </form>
    </div>
    <p class="help" style="margin-top:12px;">File permission check applies to Unix hosts. On Windows, permissions are controlled by the server account ACLs.</p>
</div>

<?php if (!$installed): ?>
<div class="card">
    <h2>1. Initialize firewall</h2>
    <p>This creates the local firewall configuration, unlocks all features, connects the firewall console to the CMS admin account, and whitelists your current IP address.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="initialize">
        <button type="submit" class="btn">Initialize Firewall</button>
    </form>
</div>
<?php else: ?>
<div class="card">
    <h2>Firewall login sync</h2>
    <p>Copy the current CMS admin username and password hash to the firewall console login.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="sync_credentials">
        <button type="submit" class="btn btn-secondary">Sync Firewall Login</button>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2>Administrator IP whitelist</h2>
    <p>Whitelisted IP addresses bypass every firewall check. This keeps the CMS Dashboard reachable. Active CMS admin sessions also receive a signed bypass cookie for <code>/admin/</code> and <code>/firewall/</code>. The CMS login page itself is allowed through the firewall so you can sign in again if your IP changes.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="whitelist_save">
        <label for="admin_whitelist">Whitelisted IPs or CIDR ranges (one per line, IPv4 or IPv6)</label>
        <textarea id="admin_whitelist" name="admin_whitelist" rows="5" spellcheck="false" placeholder="127.0.0.1&#10;::1"><?= e(implode("\n", $whitelist)) ?></textarea>
        <label style="display:flex;align-items:flex-start;gap:8px;font-weight:400;margin-bottom:10px;">
            <input type="checkbox" name="confirm_remove_current" value="1" style="width:auto;margin-top:3px;">
            <span>Confirm saving a whitelist that does not include my current IP (<code><?= e($currentIp) ?></code>). This can lock me out of the firewall-protected admin pages.</span>
        </label>
        <div class="actions">
            <button type="submit" class="btn">Save Whitelist</button>
            <button type="submit" name="add_current_ip" value="1" class="btn btn-secondary">Save and Add My Current IP (<?= e($currentIp) ?>)</button>
        </div>
    </form>
    <p class="help">An empty whitelist is rejected. If you remove your current IP, you must tick the confirmation box first.</p>
    <form method="post" style="margin-top:10px;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="whitelist_current">
        <button type="submit" class="btn btn-secondary">Whitelist My Current IP Now</button>
    </form>
</div>

<div class="card">
    <h2>Host loader configuration</h2>
    <p>The firewall starts before PHP scripts through <code>auto_prepend_file</code>. Choose the loader that matches your host:</p>
    <ul style="padding-left:20px; line-height:1.8;">
        <li><strong>.htaccess</strong> — use on Apache with PHP as a module (XAMPP and many shared hosts).</li>
        <li><strong>.user.ini</strong> — use on PHP-FPM, CGI or FastCGI hosts (cPanel, LiteSpeed and most live hosts). Do not use .htaccess php_value on PHP-FPM; it can cause HTTP 500.</li>
    </ul>
    <p>Recommended for this server (<code><?= e($loader['sapi']) ?></code>): <strong><?= $loader['recommended'] === 'htaccess' ? '.htaccess' : '.user.ini' ?></strong>. Installing a loader automatically whitelists your current IP first. Always run <strong>Test Firewall</strong> after installing or removing a loader.</p>
    <p>The host-specific engine path is written only to the untracked runtime guard file <code>.fm-cms-firewall-loader.php</code> in the host document root. The loader block in <code>.htaccess</code> or <code>.user.ini</code> contains only relative names, so no machine path is committed or shipped. The <code>.htaccess</code> block checks that the guard file exists before it starts PHP. The <code>.user.ini</code> block uses the shipped <code>fm-cms-loader.php</code> guard, which loads the runtime guard only when both the guard and engine files exist; a second copy in <code>firewall/</code> is found through <code>include_path</code> if one target copy is missing. If the guard or engine file is missing, the site keeps loading without the firewall.</p>

    <div class="form-row">
        <div>
            <h3 style="font-size:1rem;margin-bottom:8px;">.htaccess loader</h3>
            <p>Status: <strong><?= $loader['htaccess'] ? 'Installed' : 'Not installed' ?></strong></p>
            <div class="actions">
                <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="install_htaccess">
                    <button type="submit" class="btn" <?= $installed ? '' : 'disabled' ?>>Install .htaccess Loader</button>
                </form>
                <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="remove_htaccess">
                    <button type="submit" class="btn btn-secondary">Remove .htaccess Loader</button>
                </form>
            </div>
        </div>
        <div>
            <h3 style="font-size:1rem;margin-bottom:8px;">.user.ini loader</h3>
            <p>Status: <strong><?= $loader['userini'] ? 'Installed' : 'Not installed' ?></strong></p>
            <div class="actions">
                <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="install_userini">
                    <button type="submit" class="btn" <?= $installed ? '' : 'disabled' ?>>Install .user.ini Loader</button>
                </form>
                <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="remove_userini">
                    <button type="submit" class="btn btn-secondary">Remove .user.ini Loader</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card" style="box-shadow:none;border:1px solid #eee;margin-top:14px;">
        <h2>Settings backup and restore</h2>
        <p>Export firewall options, rules and the administrator whitelist as JSON. Keep the export file private: it can contain secret keys such as the Centralized Logging secret. On import, the CMS admin login replaces the exported console password hash, and your current IP is added to the whitelist.</p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="export_settings">
            <button type="submit" class="btn btn-secondary">Download Settings JSON</button>
        </form>
        <form method="post" enctype="multipart/form-data" style="margin-top:14px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import_settings">
            <label for="settings_file">Import settings JSON (replaces options, rules and whitelist)</label>
            <input type="file" id="settings_file" name="settings_file" accept=".json,application/json" required>
            <button type="submit" class="btn btn-danger">Import Settings</button>
        </form>
        <p class="help">Import validates the file first. If a write fails, the previous files are restored. The runtime loader guard is regenerated and the loader is tested after import.</p>
    </div>

    <h3 style="font-size:1rem;margin-top:18px;">Loader code that will be added</h3>
    <pre style="background:#f6f6f6;padding:12px;border-radius:6px;overflow:auto;font-size:0.8rem;"><?= e(firewall_htaccess_block()) ?>

<?= e(firewall_userini_block()) ?></pre>
    <p class="help">Existing .htaccess rules are kept. The installer only adds or replaces the block between the FM CMS Firewall markers. The runtime guard file is generated separately and is not shown here because its path belongs only to this host.</p>
</div>

<div class="card">
    <h2>If the firewall blocks the Dashboard</h2>
    <ol style="padding-left:20px; line-height:1.8;">
        <li>The CMS login page <code>/admin/login.php</code> is always allowed through the firewall. Sign in there to get a new signed admin bypass cookie.</li>
        <li>Use the <strong>Whitelist My Current IP Now</strong> button above from the Dashboard.</li>
        <li>If you cannot open the Dashboard at all, edit <code>firewall/conf/admin-whitelist.php</code> in a file manager or on the server and add your IP address. The engine checks this file before every other firewall rule.</li>
        <li>Last resort: remove the <code># BEGIN FM CMS Firewall ... # END FM CMS Firewall</code> block from <code>.htaccess</code> or <code>.user.ini</code> to stop the auto_prepend loader, then fix the whitelist.</li>
    </ol>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

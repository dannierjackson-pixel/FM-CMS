<?php
/**
 * Family Market CMS - One-time Installer
 * Creates SQLite database, tables, config.php and first admin user.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
$error = '';
$success = '';

// Paths
$root = __DIR__;
$dataDir = $root . '/data';
$configFile = $root . '/includes/config.php';
$dbFile = $dataDir . '/cms.sqlite';

/**
 * True only when config and database exist and the database has the CMS tables
 * and at least one admin user. A stale config or an empty database is not an install.
 */
function fmcms_install_complete(string $configFile, string $dbFile): bool {
    if (!is_file($configFile) || !is_file($dbFile) || filesize($dbFile) === 0) {
        return false;
    }
    try {
        $pdo = new PDO('sqlite:' . $dbFile);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('users', 'settings')")->fetchAll(PDO::FETCH_COLUMN);
        if (count(array_unique($tables)) < 2) {
            return false;
        }
        return (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

// Already installed? Block every request until the old install is removed by hand.
if (fmcms_install_complete($configFile, $dbFile)) {
    http_response_code(403);
    die('<!DOCTYPE html><html><head><title>Already Installed</title></head><body style="font-family:sans-serif;padding:40px;">
        <h1>Family Market CMS is already installed</h1>
        <p>This installer is locked. If you need to reinstall, delete <code>includes/config.php</code> and the <code>data/</code> folder by hand, then run this again.</p>
        <p><a href="./">Go to site</a> &nbsp;|&nbsp; <a href="admin/">Admin</a></p>
        </body></html>');
}

// Ensure data directory exists and is writable
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}
if (!is_writable($dataDir)) {
    $error = 'The data/ directory is not writable. Please make it writable (chmod 755 or 775).';
}

// ========== STEP 2: Process form ==========
if ($step === 2 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $siteName   = trim($_POST['site_name'] ?? 'My Website');
    $siteUrl    = rtrim(trim($_POST['site_url'] ?? ''), '/');
    $adminUser  = trim($_POST['admin_user'] ?? '');
    $adminPass  = $_POST['admin_pass'] ?? '';
    $adminPass2 = $_POST['admin_pass2'] ?? '';

    if ($adminUser === '' || $adminPass === '') {
        $error = 'Admin username and password are required.';
        $step = 1;
    } elseif ($adminPass !== $adminPass2) {
        $error = 'Passwords do not match.';
        $step = 1;
    } elseif (strlen($adminPass) < 6) {
        $error = 'Password must be at least 6 characters.';
        $step = 1;
    } else {
        try {
            // Remove an empty or partial database from an unfinished install.
            if (is_file($dbFile)) {
                @unlink($dbFile);
            }
            // Create SQLite database & tables
            $pdo = new PDO('sqlite:' . $dbFile);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec('PRAGMA foreign_keys = ON');

            // Users (single admin for now)
            $pdo->exec('CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');

            // Settings (key-value)
            $pdo->exec('CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT
            )');

            // Content (pages + posts)
            $pdo->exec('CREATE TABLE IF NOT EXISTS content (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                type TEXT NOT NULL DEFAULT "page",          -- page | post
                status TEXT NOT NULL DEFAULT "draft",       -- draft | published
                content TEXT,
                excerpt TEXT,
                meta_title TEXT,
                meta_description TEXT,
                meta_keywords TEXT,
                og_image TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');

            // Menu items
            $pdo->exec('CREATE TABLE IF NOT EXISTS menu_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                label TEXT NOT NULL,
                url TEXT NOT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                is_visible INTEGER NOT NULL DEFAULT 1,
                is_auto INTEGER NOT NULL DEFAULT 0,         -- was auto-added from a page
                is_permanent INTEGER NOT NULL DEFAULT 0,    -- locked menu link
                content_id INTEGER,
                FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE SET NULL
            )');

            // Media library
            $pdo->exec('CREATE TABLE IF NOT EXISTS media (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                filename TEXT NOT NULL,
                original_name TEXT,
                mime_type TEXT,
                size INTEGER,
                alt_text TEXT DEFAULT \'\',
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');

            // Categories
            $pdo->exec('CREATE TABLE IF NOT EXISTS categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                description TEXT,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');

            // Content ↔ Categories (many-to-many)
            $pdo->exec('CREATE TABLE IF NOT EXISTS content_categories (
                content_id INTEGER NOT NULL,
                category_id INTEGER NOT NULL,
                PRIMARY KEY (content_id, category_id),
                FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
                FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
            )');

            // Create admin user
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
            $stmt->execute([$adminUser, $hash]);

            // Sample zone iframe code. New installs show the user the format and
            // let them edit the width and height values in the style attribute.
            $basePath = rtrim((string) parse_url($siteUrl ?: '', PHP_URL_PATH), '/');
            $adServeUrl = htmlspecialchars($basePath . '/ad-system/serve-ad.php', ENT_QUOTES, 'UTF-8');
            $defaultTopAdCode = '<iframe src="' . $adServeUrl . '?zone=main" title="Advertisement" loading="lazy" scrolling="no" style="border:0;width:100%;height:170px;"></iframe>';
            $defaultSidebarAdCode = '<iframe src="' . $adServeUrl . '?zone=sidebar" title="Advertisement" loading="lazy" scrolling="no" style="border:0;width:300px;height:250px;max-width:100%;"></iframe>';

            // Default settings
            $defaults = [
                'site_name'           => $siteName,
                'site_url'            => $siteUrl ?: '',
                'header_bg'           => '#8B0000',
                'header_text'         => '#ffffff',
                'header_link'         => '#ffffff',
                'footer_bg'           => '#D2B48C',
                'footer_text'         => '© ' . date('Y') . ' ' . $siteName . '. All Rights Reserved.',
                'logo_path'           => '',
                'sidebar_html'        => '<p>Welcome! Edit this sidebar content in the admin.</p>',
                'ad_top_enabled'      => '0',
                'ad_top_code'         => $defaultTopAdCode,
                'ad_sidebar_enabled'  => '0',
                'ad_sidebar_code'     => $defaultSidebarAdCode,
                'ad_sidebar_before'   => '',
                'ad_sidebar_after'    => '',
                'auto_add_pages'      => '1',
                'home_content_id'     => '',
            ];

            $ins = $pdo->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)');
            foreach ($defaults as $k => $v) {
                $ins->execute([$k, $v]);
            }

            // Create a sample Home page. The admin link keeps the site base path.
            $adminUrl = $basePath . '/admin/';
            $homeContent = '<p class="ql-align-center">Welcome to your new website built with <strong>Family Market CMS</strong>.</p>'
                . '<p class="ql-align-center">Edit this page from the admin area and start adding your own content.</p>'
                . '<p class="ql-align-center"><a class="cta-button" href="' . htmlspecialchars($adminUrl, ENT_QUOTES, 'UTF-8') . '">Go to Admin</a></p>';
            $homeStmt = $pdo->prepare('INSERT INTO content (title, slug, type, status, content, excerpt, meta_title, meta_description)
                        VALUES (?,?,?,?,?,?,?,?)');
            $homeStmt->execute([
                'Home',
                'home',
                'page',
                'published',
                $homeContent,
                'Welcome to your new site.',
                'Home',
                'Welcome to your new website.'
            ]);

            $homeId = (int)$pdo->lastInsertId();

            // Create the permanent listing pages.
            $pageStmt = $pdo->prepare('INSERT INTO content (title, slug, type, status, content, excerpt, meta_title, meta_description)
                        VALUES (?,?,?,?,?,?,?,?)');
            $pageStmt->execute([
                'Recent Posts',
                'recent',
                'page',
                'published',
                '[recent-posts]',
                'The newest published posts.',
                'Recent Posts',
                'The newest published posts.'
            ]);
            $recentId = (int)$pdo->lastInsertId();
            $pageStmt->execute([
                'Categories',
                'categories',
                'page',
                'published',
                '[categories]',
                'Browse published posts by category.',
                'Categories',
                'Browse published posts by category.'
            ]);
            $categoriesId = (int)$pdo->lastInsertId();

            // Add the three permanent menu links in fixed order.
            $menuStmt = $pdo->prepare('INSERT INTO menu_items (label, url, sort_order, is_visible, is_auto, is_permanent, content_id)
                        VALUES (?,?,?,1,1,1,?)');
            $menuStmt->execute(['Home', '/', 0, $homeId]);
            $menuStmt->execute(['Recent Posts', '/recent', 1, $recentId]);
            $menuStmt->execute(['Categories', '/categories', 2, $categoriesId]);

            // Write config.php
            $configContent = "<?php\n"
                . "/**\n * Family Market CMS - Generated configuration\n * Created by installer on " . date('Y-m-d H:i:s') . "\n */\n\n"
                . "define('DB_PATH', __DIR__ . '/../data/cms.sqlite');\n"
                . "define('SITE_URL', " . var_export($siteUrl ?: '', true) . ");\n"
                . "define('SITE_NAME', " . var_export($siteName, true) . ");\n"
                . "define('ADMIN_SESSION_NAME', 'fmcms_admin');\n"
                . "define('CSRF_TOKEN_NAME', 'fmcms_csrf');\n"
                . "define('UPLOADS_DIR', __DIR__ . '/../uploads');\n"
                . "define('UPLOADS_URL', " . var_export(rtrim((string) parse_url($siteUrl ?: '', PHP_URL_PATH), '/') . '/uploads', true) . ");\n"
                . "define('CMS_VERSION', '1.0.0');\n";

            if (file_put_contents($configFile, $configContent) === false) {
                throw new Exception('Could not write includes/config.php. Check permissions.');
            }

            // Protect data directory
            file_put_contents($dataDir . '/.htaccess', "Deny from all\n");

            $step = 3; // success
        } catch (Exception $e) {
            $error = 'Installation failed: ' . $e->getMessage();
            $step = 1;
            // Clean up partial files
            if (file_exists($dbFile)) @unlink($dbFile);
            if (file_exists($configFile)) @unlink($configFile);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install Family Market CMS</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f4f4f4; color: #333; line-height: 1.5; }
        .wrap { max-width: 520px; margin: 60px auto; background: #fff; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow: hidden; }
        .header { background: #8B0000; color: #fff; padding: 24px 30px; }
        .header h1 { font-size: 1.4rem; font-weight: 600; }
        .header p { opacity: 0.9; font-size: 0.95rem; margin-top: 4px; }
        .body { padding: 30px; }
        label { display: block; font-weight: 500; margin-bottom: 6px; font-size: 0.9rem; }
        input[type="text"], input[type="password"], input[type="url"] {
            width: 100%; padding: 10px 12px; border: 1px solid #ccc; border-radius: 6px;
            font-size: 1rem; margin-bottom: 18px;
        }
        input:focus { outline: none; border-color: #8B0000; }
        .btn { display: inline-block; background: #8B0000; color: #fff; border: none; padding: 12px 28px;
               border-radius: 6px; font-size: 1rem; font-weight: 600; cursor: pointer; }
        .btn:hover { background: #6d0000; }
        .error { background: #fde8e8; color: #9b1c1c; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
        .success { background: #e6f4ea; color: #137333; padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
        .note { font-size: 0.85rem; color: #666; margin-top: -10px; margin-bottom: 18px; }
        .done-links a { color: #8B0000; font-weight: 500; margin-right: 16px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="header">
        <h1>Family Market CMS</h1>
        <p>Simple installation wizard</p>
    </div>
    <div class="body">
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <p style="margin-bottom:22px;">Welcome! This wizard will create the database, configuration file, and your admin account.</p>
            <form method="post" action="?step=2">
                <label for="site_name">Site Name</label>
                <input type="text" id="site_name" name="site_name" value="My Website" required>

                <label for="site_url">Site URL (optional)</label>
                <input type="url" id="site_url" name="site_url" placeholder="https://example.com">
                <p class="note">Leave blank if you are not sure. You can change it later in Settings.</p>

                <label for="admin_user">Admin Username</label>
                <input type="text" id="admin_user" name="admin_user" required autocomplete="username">

                <label for="admin_pass">Admin Password</label>
                <input type="password" id="admin_pass" name="admin_pass" required minlength="6" autocomplete="new-password">

                <label for="admin_pass2">Confirm Password</label>
                <input type="password" id="admin_pass2" name="admin_pass2" required minlength="6" autocomplete="new-password">

                <button type="submit" class="btn">Install Now</button>
            </form>

        <?php elseif ($step === 3): ?>
            <div class="success">
                <strong>Installation complete!</strong><br>
                Your Family Market CMS is ready.
            </div>
            <p style="margin-bottom:20px;">For security, you should now delete or rename <code>install.php</code>.</p>
            <div class="done-links">
                <a href="./">View your site</a>
                <a href="admin/login.php">Go to Admin Login</a>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>

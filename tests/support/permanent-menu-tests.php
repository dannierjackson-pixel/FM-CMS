<?php
/**
 * Family Market CMS - Permanent header menu regression checks.
 *
 * Uses temporary copies of the admin menu and page scripts and a temporary
 * SQLite database. The live menu and live content are not changed.
 */
declare(strict_types=1);

function permMenuRemoveDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

function permMenuWrite(string $file, string $content): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    file_put_contents($file, $content);
}

/** @return array{output: string, code: int} */
function permMenuRunPhp(string $script, string $cwd, array $args = []): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
    foreach ($args as $arg) {
        $cmd .= ' ' . escapeshellarg((string) $arg);
    }
    $cmd .= ' 2>&1';
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($proc)) {
        return ['output' => '', 'code' => 1];
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['output' => $out . $err, 'code' => (int) proc_close($proc)];
}

/** @return array{output: string, code: int} */
function permMenuAdminPost(string $base, string $file, array $post, string $csrf): array
{
    $caseFile = $base . '/case.json';
    file_put_contents($caseFile, json_encode([
        'file' => $file,
        'csrf' => $csrf,
        'post' => $post,
    ]));
    return permMenuRunPhp($base . '/admin-runner.php', $base, [$caseFile]);
}

function runPermanentMenuTests(): void
{
    $project = dirname(__DIR__, 2);
    $base = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-perm-menu-test-' . bin2hex(random_bytes(6));
    $tempProject = $base . '/project';
    $dbPath = $base . '/data/cms.sqlite';
    $pdo = null;

    try {
        foreach ([$tempProject . '/includes', $tempProject . '/admin', $base . '/data'] as $dir) {
            if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new RuntimeException('Could not create temp test folder.');
            }
        }
        foreach (['includes/db.php', 'includes/functions.php', 'admin/menu.php', 'admin/pages.php'] as $file) {
            if (!copy($project . '/' . $file, $tempProject . '/' . $file)) {
                throw new RuntimeException('Could not copy file for permanent menu test: ' . $file);
            }
        }

        permMenuWrite($tempProject . '/includes/config.php', "<?php\n"
            . "define('DB_PATH', " . var_export($dbPath, true) . ");\n"
            . "define('SITE_URL', 'http://localhost/FM-CMS');\n"
            . "define('SITE_NAME', 'FM CMS');\n"
            . "define('ADMIN_SESSION_NAME', 'fmcms_admin');\n"
            . "define('CSRF_TOKEN_NAME', 'fmcms_csrf');\n"
            . "define('UPLOADS_DIR', " . var_export($base . '/uploads', true) . ");\n"
            . "define('UPLOADS_URL', '/FM-CMS/uploads');\n"
            . "define('CMS_VERSION', '1.0.0');\n");
        permMenuWrite($tempProject . '/includes/auth.php', "<?php\n"
            . "require_once __DIR__ . '/db.php';\n"
            . "require_once __DIR__ . '/functions.php';\n"
            . "function require_admin(): void {}\n");
        permMenuWrite($base . '/ensure-runner.php', "<?php\n"
            . "require __DIR__ . '/project/includes/config.php';\n"
            . "require __DIR__ . '/project/includes/functions.php';\n"
            . "ensure_permanent_menu_items();\n");
        permMenuWrite($base . '/admin-runner.php', <<<'PHP'
<?php
$case = json_decode((string) file_get_contents($argv[1]), true);
$_POST = $case['post'] ?? [];
$_GET = $case['get'] ?? [];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_NAME'] = '/admin/' . ($case['file'] ?? 'menu.php');
$_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['HTTP_HOST'] = 'localhost';
$_SESSION = [];
$csrf = (string) ($case['csrf'] ?? '');
if ($csrf !== '') {
    $_SESSION['fmcms_csrf'] = $csrf;
}
require __DIR__ . '/project/admin/' . ($case['file'] ?? 'menu.php');
PHP);

        // Old installation schema: no is_permanent column yet, only Home and one custom link.
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('CREATE TABLE content (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            slug TEXT NOT NULL,
            type TEXT NOT NULL DEFAULT "page",
            status TEXT NOT NULL DEFAULT "draft",
            content TEXT,
            excerpt TEXT,
            meta_title TEXT,
            meta_description TEXT,
            meta_keywords TEXT,
            og_image TEXT,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        $pdo->exec('CREATE TABLE menu_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            label TEXT NOT NULL,
            url TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_visible INTEGER NOT NULL DEFAULT 1,
            is_auto INTEGER NOT NULL DEFAULT 0,
            content_id INTEGER
        )');
        $pdo->exec("INSERT INTO content (title, slug, type, status, content)
            VALUES ('Home', 'home', 'page', 'published', '<p>Home</p>')");
        $homeContentId = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO menu_items (label, url, sort_order, is_visible, is_auto, content_id)
            VALUES ('Home', '/', 0, 1, 1, " . $homeContentId . ")");
        $pdo->exec("INSERT INTO menu_items (label, url, sort_order, is_visible, is_auto, content_id)
            VALUES ('Shop', '/shop', 1, 1, 0, NULL)");
        $pdo = null;

        $firstRun = permMenuRunPhp($base . '/ensure-runner.php', $base);
        check('permanent menu ensure runs without error', $firstRun['code'] === 0, $firstRun['output']);

        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $columns = $pdo->query('PRAGMA table_info(menu_items)')->fetchAll(PDO::FETCH_COLUMN, 1);
        check('permanent menu migration adds is_permanent column', in_array('is_permanent', $columns, true));
        if (!in_array('is_permanent', $columns, true)) {
            return;
        }

        $pages = [];
        foreach ($pdo->query("SELECT slug, status, content FROM content WHERE slug IN ('recent', 'categories')") as $row) {
            $pages[$row['slug']] = $row;
        }
        check(
            'permanent menu migration creates published Recent Posts and Categories pages',
            ($pages['recent']['status'] ?? '') === 'published'
                && ($pages['recent']['content'] ?? '') === '[recent-posts]'
                && ($pages['categories']['status'] ?? '') === 'published'
                && ($pages['categories']['content'] ?? '') === '[categories]',
            json_encode($pages)
        );

        $menuRows = $pdo->query('SELECT id, label, url, sort_order, is_visible, is_permanent, content_id FROM menu_items ORDER BY sort_order ASC, id ASC')->fetchAll();
        $menuByUrl = [];
        foreach ($menuRows as $row) {
            $menuByUrl[$row['url']] = $row;
        }
        check(
            'permanent menu creates Home, Recent Posts, and Categories in the first three positions',
            count($menuRows) >= 3
                && ($menuRows[0]['url'] ?? '') === '/'
                && ($menuRows[0]['label'] ?? '') === 'Home'
                && (int) ($menuRows[0]['sort_order'] ?? -1) === 0
                && (int) ($menuRows[0]['is_visible'] ?? 0) === 1
                && (int) ($menuRows[0]['is_permanent'] ?? 0) === 1
                && ($menuRows[1]['url'] ?? '') === '/recent'
                && ($menuRows[1]['label'] ?? '') === 'Recent Posts'
                && (int) ($menuRows[1]['sort_order'] ?? -1) === 1
                && (int) ($menuRows[1]['is_visible'] ?? 0) === 1
                && (int) ($menuRows[1]['is_permanent'] ?? 0) === 1
                && ($menuRows[2]['url'] ?? '') === '/categories'
                && ($menuRows[2]['label'] ?? '') === 'Categories'
                && (int) ($menuRows[2]['sort_order'] ?? -1) === 2
                && (int) ($menuRows[2]['is_visible'] ?? 0) === 1
                && (int) ($menuRows[2]['is_permanent'] ?? 0) === 1,
            json_encode($menuRows)
        );
        check(
            'permanent menu moves custom links after the locked links',
            isset($menuByUrl['/shop'])
                && (int) $menuByUrl['/shop']['sort_order'] >= 3
                && (int) $menuByUrl['/shop']['is_permanent'] === 0,
            json_encode($menuByUrl['/shop'] ?? null)
        );

        // Tamper with a locked link and its page, then verify the next load restores them.
        $pdo->exec("UPDATE menu_items SET label = 'Changed', sort_order = 99, is_visible = 0, is_permanent = 0 WHERE url = '/categories'");
        $pdo->exec("UPDATE content SET status = 'draft' WHERE slug = 'recent'");
        $pdo = null;
        $secondRun = permMenuRunPhp($base . '/ensure-runner.php', $base);
        check('permanent menu ensure restores changed data without error', $secondRun['code'] === 0, $secondRun['output']);

        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $cats = $pdo->query("SELECT label, url, sort_order, is_visible, is_permanent FROM menu_items WHERE url = '/categories'")->fetch();
        $recentPage = $pdo->query("SELECT status FROM content WHERE slug = 'recent'")->fetch();
        check(
            'permanent menu restores a hidden or changed link and republishes its page',
            ($cats['label'] ?? '') === 'Categories'
                && (int) ($cats['sort_order'] ?? -1) === 2
                && (int) ($cats['is_visible'] ?? 0) === 1
                && (int) ($cats['is_permanent'] ?? 0) === 1
                && ($recentPage['status'] ?? '') === 'published',
            json_encode(['categories' => $cats, 'recent_page' => $recentPage])
        );

        $homeMenuId = (int) $pdo->query("SELECT id FROM menu_items WHERE url = '/'")->fetchColumn();
        $recentMenuId = (int) $pdo->query("SELECT id FROM menu_items WHERE url = '/recent'")->fetchColumn();
        $categoriesMenuId = (int) $pdo->query("SELECT id FROM menu_items WHERE url = '/categories'")->fetchColumn();
        $shopMenuId = (int) $pdo->query("SELECT id FROM menu_items WHERE url = '/shop'")->fetchColumn();
        $pdo = null;

        $csrf = str_repeat('a1', 32);
        $updateRun = permMenuAdminPost($base, 'menu.php', [
            'csrf_token' => $csrf,
            'items' => [
                $homeMenuId => ['label' => 'Hacked Home', 'url' => '/hacked-home', 'sort_order' => 99],
                $recentMenuId => ['label' => 'Hacked Recent', 'url' => '/hacked-recent', 'sort_order' => 98],
                $categoriesMenuId => ['label' => 'Hacked Categories', 'url' => '/hacked-categories', 'sort_order' => 97],
                $shopMenuId => ['label' => 'Shop Updated', 'url' => '/shop-updated', 'sort_order' => 7, 'is_visible' => '1'],
            ],
        ], $csrf);
        check('permanent menu admin save request runs without error', $updateRun['code'] === 0, $updateRun['output']);

        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $locked = $pdo->query("SELECT label, url, sort_order, is_visible, is_permanent FROM menu_items WHERE is_permanent = 1 ORDER BY sort_order ASC")->fetchAll();
        $lockedExpected = [
            ['Home', '/', 0, 1, 1],
            ['Recent Posts', '/recent', 1, 1, 1],
            ['Categories', '/categories', 2, 1, 1],
        ];
        $lockedActual = array_map(static fn (array $row): array => [
            $row['label'],
            $row['url'],
            (int) $row['sort_order'],
            (int) $row['is_visible'],
            (int) $row['is_permanent'],
        ], $locked);
        check(
            'permanent menu admin save ignores edits and hiding of locked links',
            $lockedActual === $lockedExpected,
            json_encode($lockedActual)
        );

        $shop = $pdo->query("SELECT label, url, sort_order FROM menu_items WHERE id = " . $shopMenuId)->fetch();
        check(
            'permanent menu admin save still updates a custom link',
            ($shop['label'] ?? '') === 'Shop Updated'
                && ($shop['url'] ?? '') === '/shop-updated'
                && (int) ($shop['sort_order'] ?? 0) === 7,
            json_encode($shop)
        );

        foreach ([
            ['Home', '/'],
            ['Recent Posts', '/recent'],
            ['Categories', '/categories'],
        ] as [$label, $url]) {
            $menuId = (int) $pdo->query('SELECT id FROM menu_items WHERE url = ' . $pdo->quote($url))->fetchColumn();
            permMenuAdminPost($base, 'menu.php', [
                'csrf_token' => $csrf,
                'delete_id' => $menuId,
            ], $csrf);
            $pdoCheck = new PDO('sqlite:' . $dbPath);
            $pdoCheck->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $exists = $pdoCheck->query('SELECT 1 FROM menu_items WHERE id = ' . $menuId . " AND url = " . $pdoCheck->quote($url))->fetchColumn();
            check('permanent menu delete lock keeps ' . $label, (bool) $exists);
            $pdoCheck = null;
        }

        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (['home' => 'Home', 'recent' => 'Recent Posts', 'categories' => 'Categories'] as $slug => $label) {
            $pageId = (int) $pdo->query('SELECT id FROM content WHERE slug = ' . $pdo->quote($slug))->fetchColumn();
            permMenuAdminPost($base, 'pages.php', [
                'csrf_token' => $csrf,
                'delete_id' => $pageId,
            ], $csrf);
            $pdoCheck = new PDO('sqlite:' . $dbPath);
            $pdoCheck->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $exists = $pdoCheck->query('SELECT 1 FROM content WHERE id = ' . $pageId . " AND slug = " . $pdoCheck->quote($slug))->fetchColumn();
            check('permanent page delete lock keeps ' . $label . ' page', (bool) $exists);
            $pdoCheck = null;
        }

        // A normal page and its non-permanent menu link are still deletable.
        $pdo->exec("INSERT INTO content (title, slug, type, status, content)
            VALUES ('Contact', 'contact', 'page', 'published', '<p>Contact</p>')");
        $contactId = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO menu_items (label, url, sort_order, is_visible, is_auto, is_permanent, content_id)
            VALUES ('Contact', '/contact', 8, 1, 1, 0, " . $contactId . ")");
        $pdo = null;
        permMenuAdminPost($base, 'pages.php', [
            'csrf_token' => $csrf,
            'delete_id' => $contactId,
        ], $csrf);

        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $contactPage = $pdo->query('SELECT 1 FROM content WHERE id = ' . $contactId)->fetchColumn();
        $contactMenu = $pdo->query('SELECT 1 FROM menu_items WHERE content_id = ' . $contactId)->fetchColumn();
        $permanentCount = (int) $pdo->query('SELECT COUNT(*) FROM menu_items WHERE is_permanent = 1')->fetchColumn();
        check(
            'normal page delete still removes the page and its non-permanent menu link',
            !$contactPage && !$contactMenu && $permanentCount === 3,
            json_encode(['page' => $contactPage, 'menu' => $contactMenu, 'permanent_count' => $permanentCount])
        );

        $installSource = (string) file_get_contents($project . '/install.php');
        check(
            'installer creates permanent Home, Recent Posts, and Categories menu links',
            str_contains($installSource, 'is_permanent INTEGER NOT NULL DEFAULT 0')
                && str_contains($installSource, "\$menuStmt->execute(['Home', '/', 0, \$homeId]);")
                && str_contains($installSource, "\$menuStmt->execute(['Recent Posts', '/recent', 1, \$recentId]);")
                && str_contains($installSource, "\$menuStmt->execute(['Categories', '/categories', 2, \$categoriesId]);")
                && str_contains($installSource, "'[recent-posts]'")
                && str_contains($installSource, "'[categories]'")
        );
    } finally {
        $pdo = null;
        permMenuRemoveDir($base);
    }
}

<?php
/**
 * Family Market CMS - PWA Builder regression checks.
 *
 * Uses a temporary project copy and temporary SQLite database. The live PWA
 * files, site root, and live database are not changed.
 */
declare(strict_types=1);

function pwaTestRemoveDir(string $dir): void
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

function pwaTestWrite(string $file, string $content): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    file_put_contents($file, $content);
}

/** @return array{output: string, code: int} */
function pwaTestRunPhp(string $script, string $cwd, array $args = []): array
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

/** @return array{ok: bool, error: string, width: int, height: int, mime: string} */
function pwaTestMakeSolidPng(string $path, int $width, int $height, array $rgb = [139, 0, 0]): array
{
    $img = imagecreatetruecolor($width, $height);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    $bg = imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], 0);
    imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, $bg);
    $white = imagecolorallocate($img, 255, 255, 255);
    $radius = (int) round(min($width, $height) * 0.3);
    imagefilledellipse($img, (int) round($width / 2), (int) round($height / 2), $radius * 2, $radius * 2, $white);
    imagepng($img, $path, 6);
    imagedestroy($img);
    return cms_pwa_icon_info($path);
}

function runPwaBuilderTests(): void
{
    $project = dirname(__DIR__, 2);
    $base = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-pwa-test-' . bin2hex(random_bytes(6));
    $tempProject = $base . '/project';
    $dbPath = $base . '/data/cms.sqlite';
    $pdo = null;

    try {
        foreach ([$tempProject . '/includes', $tempProject . '/admin', $base . '/data'] as $dir) {
            if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new RuntimeException('Could not create temp PWA test folder.');
            }
        }
        foreach (['includes/db.php', 'includes/functions.php', 'includes/pwa.php', 'admin/pwa.php'] as $file) {
            if (!copy($project . '/' . $file, $tempProject . '/' . $file)) {
                throw new RuntimeException('Could not copy file for PWA test: ' . $file);
            }
        }
        pwaTestWrite($tempProject . '/includes/config.php', "<?php\n"
            . "define('DB_PATH', " . var_export($dbPath, true) . ");\n"
            . "define('SITE_URL', 'http://localhost/FM-CMS');\n"
            . "define('SITE_NAME', 'FM CMS');\n"
            . "define('ADMIN_SESSION_NAME', 'fmcms_admin');\n"
            . "define('CSRF_TOKEN_NAME', 'fmcms_csrf');\n"
            . "define('UPLOADS_DIR', " . var_export($base . '/uploads', true) . ");\n"
            . "define('UPLOADS_URL', '/FM-CMS/uploads');\n"
            . "define('CMS_VERSION', '1.0.0');\n");
        pwaTestWrite($tempProject . '/includes/auth.php', "<?php\n"
            . "require_once __DIR__ . '/db.php';\n"
            . "require_once __DIR__ . '/functions.php';\n"
            . "function require_admin(): void {}\n");

        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT)');
        $pdo->exec("INSERT INTO settings (key, value) VALUES
            ('site_name', 'Test PWA Site'),
            ('meta_description', 'A test description.'),
            ('header_bg', '#8B0000')");
        $pdo = null;

        $iconPath = $base . '/icon-test.png';
        $pwaFunctions = $tempProject . '/includes/pwa.php';
        if (!defined('SITE_URL')) {
            define('SITE_URL', 'http://localhost/FM-CMS');
        }
        require_once $pwaFunctions;
        $iconInfo = pwaTestMakeSolidPng($iconPath, 600, 600);
        check(
            'PWA builder accepts a square icon of 512x512 or larger',
            $iconInfo['ok'] && $iconInfo['width'] === 600 && $iconInfo['height'] === 600,
            json_encode($iconInfo)
        );

        $runner = <<<'PHP'
<?php
$case = json_decode((string) file_get_contents($argv[1]), true);
$_POST = $case['post'];
$_SESSION = ['fmcms_csrf' => $case['csrf']];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['SCRIPT_NAME'] = '/admin/pwa.php';
$_SERVER['REQUEST_URI'] = '/admin/pwa.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_FILES['icon'] = [
    'name' => 'icon.png',
    'type' => 'image/png',
    'tmp_name' => $case['icon'],
    'size' => filesize($case['icon']),
    'error' => UPLOAD_ERR_OK,
];
require __DIR__ . '/project/admin/pwa.php';
PHP;
        pwaTestWrite($base . '/admin-runner.php', $runner);

        $csrf = str_repeat('b2', 32);
        $caseFile = $base . '/case.json';
        file_put_contents($caseFile, json_encode([
            'csrf' => $csrf,
            'icon' => $iconPath,
            'post' => [
                'csrf_token' => $csrf,
                'app_name' => 'Test PWA Site',
                'short_name' => 'Test PWA',
                'description' => 'A test progressive web app.',
                'theme_color' => '#123456',
                'background_color' => '#f0f0f0',
                'start_url' => '/FM-CMS/',
                'scope' => '/FM-CMS/',
                'display' => 'standalone',
                'orientation' => 'any',
            ],
        ]));
        $run = pwaTestRunPhp($base . '/admin-runner.php', $base, [$caseFile]);
        check('PWA builder admin POST runs without error', $run['code'] === 0, $run['output']);

        $expectedSizes = [16, 32, 48, 57, 60, 72, 76, 96, 114, 120, 144, 152, 167, 180, 192, 256, 384, 512];
        $iconFailures = [];
        foreach ($expectedSizes as $size) {
            $file = $tempProject . '/pwa-icons/icon-' . $size . '.png';
            $info = is_file($file) ? @getimagesize($file) : false;
            if (!$info || (int) $info[0] !== $size || (int) $info[1] !== $size || ($info['mime'] ?? '') !== 'image/png') {
                $iconFailures[] = $size;
            }
        }
        check(
            'PWA builder creates all Android and iPhone icon sizes',
            $iconFailures === [] && is_file($tempProject . '/pwa-icons/source.png'),
            'bad sizes=' . json_encode($iconFailures)
        );

        $maskableFailures = [];
        foreach ([192, 512] as $size) {
            $file = $tempProject . '/pwa-icons/maskable-' . $size . '.png';
            $info = is_file($file) ? @getimagesize($file) : false;
            if (!$info || (int) $info[0] !== $size || (int) $info[1] !== $size) {
                $maskableFailures[] = $size;
            }
        }
        check(
            'PWA builder creates Android maskable icons',
            $maskableFailures === [],
            'bad sizes=' . json_encode($maskableFailures)
        );

        $manifestFile = $tempProject . '/manifest.webmanifest';
        $manifest = is_file($manifestFile) ? json_decode((string) file_get_contents($manifestFile), true) : null;
        $icons = is_array($manifest['icons'] ?? null) ? $manifest['icons'] : [];
        $icon192 = null;
        $maskable512 = null;
        foreach ($icons as $icon) {
            if (($icon['src'] ?? '') === 'pwa-icons/icon-192.png') {
                $icon192 = $icon;
            }
            if (($icon['src'] ?? '') === 'pwa-icons/maskable-512.png') {
                $maskable512 = $icon;
            }
        }
        check(
            'PWA builder writes a manifest with site information and icon entries',
            is_array($manifest)
                && ($manifest['name'] ?? '') === 'Test PWA Site'
                && ($manifest['short_name'] ?? '') === 'Test PWA'
                && ($manifest['description'] ?? '') === 'A test progressive web app.'
                && ($manifest['start_url'] ?? '') === '/FM-CMS/'
                && ($manifest['scope'] ?? '') === '/FM-CMS/'
                && ($manifest['display'] ?? '') === 'standalone'
                && ($manifest['orientation'] ?? '') === 'any'
                && ($manifest['theme_color'] ?? '') === '#123456'
                && ($manifest['background_color'] ?? '') === '#f0f0f0'
                && ($manifest['id'] ?? '') === '/FM-CMS/'
                && count($icons) === count($expectedSizes) + 2
                && ($icon192['sizes'] ?? '') === '192x192'
                && ($icon192['purpose'] ?? '') === 'any'
                && ($maskable512['purpose'] ?? '') === 'maskable',
            json_encode($manifest)
        );

        $swFile = $tempProject . '/sw.js';
        $offlineFile = $tempProject . '/offline.html';
        $sw = is_file($swFile) ? (string) file_get_contents($swFile) : '';
        $offline = is_file($offlineFile) ? (string) file_get_contents($offlineFile) : '';
        check(
            'PWA builder writes the service worker and offline page',
            $sw !== ''
                && str_contains($sw, 'fmcms-pwa-')
                && str_contains($sw, "./offline.html")
                && str_contains($sw, "admin|ad-system")
                && $offline !== ''
                && str_contains($offline, 'Test PWA Site')
                && str_contains($offline, '/FM-CMS/')
                && str_contains($offline, '#123456'),
            'sw=' . strlen($sw) . ' offline=' . strlen($offline)
        );

        $smallPath = $base . '/small.png';
        $tallPath = $base . '/tall.png';
        $smallInfo = pwaTestMakeSolidPng($smallPath, 256, 256);
        $tallInfo = pwaTestMakeSolidPng($tallPath, 512, 600);
        check(
            'PWA builder rejects icons smaller than 512x512',
            !$smallInfo['ok'] && str_contains($smallInfo['error'], '512x512'),
            json_encode($smallInfo)
        );
        check(
            'PWA builder rejects non-square icons',
            !$tallInfo['ok'] && str_contains($tallInfo['error'], 'square'),
            json_encode($tallInfo)
        );

        $adminHeaderSource = (string) file_get_contents($project . '/admin/admin-header.php');
        $adminSource = (string) file_get_contents($project . '/admin/pwa.php');
        $templateSource = (string) file_get_contents($project . '/includes/template.php');
        $htaccessSource = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents($project . '/.htaccess'));
        check(
            'PWA htaccess serves manifest.webmanifest with the manifest MIME type',
            preg_match('/^\s*AddType\s+application\/manifest\+json\s+\.webmanifest\s*$/mi', $htaccessSource) === 1
        );
        check(
            'PWA builder adds the PWA admin link and site manifest/service worker integration',
            str_contains($adminHeaderSource, "url('admin/pwa.php')")
                && str_contains($adminHeaderSource, '>PWA</a>')
                && str_contains($adminSource, 'Build PWA Files')
                && str_contains($adminSource, 'pwa-icons')
                && str_contains($templateSource, 'manifest.webmanifest')
                && str_contains($templateSource, 'cms_pwa_service_worker_path()')
                && str_contains($templateSource, 'serviceWorker.register')
        );
    } finally {
        $pdo = null;
        pwaTestRemoveDir($base);
    }
}

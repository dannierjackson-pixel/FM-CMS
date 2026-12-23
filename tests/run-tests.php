<?php
/**
 * Family Market CMS - Automated checks for ad money and targeting logic.
 * Run: php tests/run-tests.php
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/../ad-system/lib.php';
require_once __DIR__ . '/../includes/path-honeypot.php';
require_once __DIR__ . '/../includes/backup-dump.php';
require_once __DIR__ . '/support/ad-test-kit.php';
require_once __DIR__ . '/support/ad-endpoint-tests.php';
require_once __DIR__ . '/support/firewall-loader-tests.php';
require_once __DIR__ . '/support/firewall-core-tests.php';
require_once __DIR__ . '/support/firewall-ad-tests.php';
require_once __DIR__ . '/support/permanent-menu-tests.php';
require_once __DIR__ . '/support/pwa-builder-tests.php';

$passed = 0;
$failed = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

function checkSame(string $name, mixed $expected, mixed $actual): void
{
    check($name, $expected === $actual, 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

// Money formatting and parsing
checkSame('cents to dollars 0', '0.00', dollarsFromCents(0));
checkSame('cents to dollars 1234', '12.34', dollarsFromCents(1234));
checkSame('cents to dollars negative', '-0.50', dollarsFromCents(-50));
checkSame('dollars to cents whole', 1000, dollarsToCents('10.00'));
checkSame('dollars to cents decimal', 1099, dollarsToCents('10.99'));
checkSame('dollars to cents reject letters', null, dollarsToCents('abc'));
checkSame('dollars to cents reject negative', null, dollarsToCents('-5.00'));

// Budget inputs
checkSame('budget blank means 0', 0, adsBudgetToCents(''));
checkSame('budget 25', 2500, adsBudgetToCents('25'));
checkSame('budget 12.50', 1250, adsBudgetToCents('12.50'));
checkSame('budget rejects negative', null, adsBudgetToCents('-1'));
checkSame('budget rejects letters', null, adsBudgetToCents('ten'));
checkSame('budget rejects too many decimals', null, adsBudgetToCents('1.234'));

// End dates
$future = date('Y-m-d', strtotime('+5 days'));
$past = date('Y-m-d', strtotime('-1 day'));
checkSame('empty end date allowed', '', adsExpiresDateToDb(''));
checkSame('future end date allowed', $future, adsExpiresDateToDb($future));
checkSame('past end date rejected', null, adsExpiresDateToDb($past));
checkSame('bad end date rejected', null, adsExpiresDateToDb('2026-13-40'));

// State and region targeting
check('no targets matches everyone', adsAdMatchesRegion('', null));
check('exact region matches', adsAdMatchesRegion('US-CA', 'US-CA'));
check('country target matches state', adsAdMatchesRegion('US', 'US-CA'));
check('multi target matches second', adsAdMatchesRegion('US-CA,CA', 'CA'));
check('unknown region blocked for targeted ad', !adsAdMatchesRegion('US', null));
check('other country blocked', !adsAdMatchesRegion('US', 'GB'));
check('lowercase targets match', adsAdMatchesRegion('us-ca', 'US-CA'));

// Destination URL safety
checkSame('https URL allowed', null, adsDestinationUrlError('https://example.com/page'));
checkSame('http public URL allowed', null, adsDestinationUrlError('http://example.com'));
checkSame('public IP allowed', null, adsDestinationUrlError('https://8.8.8.8/'));
check('no scheme rejected', adsDestinationUrlError('example.com') !== null);
check('javascript scheme rejected', adsDestinationUrlError('javascript:alert(1)') !== null);
check('ftp scheme rejected', adsDestinationUrlError('ftp://example.com') !== null);
check('localhost rejected', adsDestinationUrlError('http://localhost/admin') !== null);
check('.local host rejected', adsDestinationUrlError('http://printer.local') !== null);
check('loopback IPv4 rejected', adsDestinationUrlError('http://127.0.0.1/') !== null);
check('private 192.168 rejected', adsDestinationUrlError('http://192.168.1.20/') !== null);
check('private 10.x rejected', adsDestinationUrlError('http://10.0.0.5/') !== null);
check('metadata IP rejected', adsDestinationUrlError('http://169.254.169.254/latest') !== null);
check('IPv6 loopback rejected', adsDestinationUrlError('http://[::1]/') !== null);
check('URL with user name and password rejected', adsDestinationUrlError('https://user:pass@example.com/') !== null);
check('short host without dot rejected', adsDestinationUrlError('https://example') !== null);
check('overlong URL rejected', adsDestinationUrlError('https://example.com/' . str_repeat('a', 2100)) !== null);

// URL warnings
checkSame('https clean URL has no warning', [], adsDestinationWarnings('https://example.com/'));
$httpWarnings = adsDestinationWarnings('http://example.com/');
check('http URL warns', count($httpWarnings) === 1 && str_contains($httpWarnings[0], 'http'));
$shortWarnings = adsDestinationWarnings('https://bit.ly/abc');
check('shortener URL warns', count($shortWarnings) === 1 && str_contains(strtolower($shortWarnings[0]), 'shortener'));
$ipWarnings = adsDestinationWarnings('http://8.8.8.8/');
check('direct IP URL warns', count($ipWarnings) === 2);

// Rate limit buckets (uses a unique test bucket and clears it)
$bucket = 'test-bucket-' . bin2hex(random_bytes(4));
try {
    adsRateLimitClear($bucket);
    checkSame('fresh bucket is open', 0, adsRateLimitBlockedFor($bucket, 2, 3600));
    adsRateLimitRecord($bucket, 3600);
    checkSame('bucket open after one hit', 0, adsRateLimitBlockedFor($bucket, 2, 3600));
    adsRateLimitRecord($bucket, 3600);
    check('bucket blocked after limit', adsRateLimitBlockedFor($bucket, 2, 3600) > 0);
    adsRateLimitClear($bucket);
    checkSame('cleared bucket is open again', 0, adsRateLimitBlockedFor($bucket, 2, 3600));
} finally {
    adsRateLimitClear($bucket);
}

// Safety checklist
$checklist = adsAdSafetyChecklist([
    'destination_url' => 'https://example.com/',
    'ad_type' => 'image',
    'image_path' => 'uploads/does-not-exist.png',
    'alt_text' => 'Example ad',
]);
$checkByLabel = [];
foreach ($checklist as $item) {
    $checkByLabel[$item['label']] = $item['ok'];
}
check('checklist passes public destination', $checkByLabel['Destination link'] ?? false);
check('checklist flags missing image', !($checkByLabel['Image file'] ?? true));
check('checklist passes alt text', $checkByLabel['Alt text'] ?? false);

// SQL file runner using in-memory SQLite
$sqlFile = tempnam(sys_get_temp_dir(), 'fmcms-sql-test-');
file_put_contents($sqlFile, "-- comment\nCREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT);\nINSERT INTO t (name) VALUES ('a');\nINSERT INTO t (name) VALUES ('b');\n");
try {
    $mem = new PDO('sqlite::memory:');
    $count = adsRunSqlFile($mem, $sqlFile);
    checkSame('sql file statement count', 3, $count);
    $rows = $mem->query('SELECT COUNT(*) FROM t')->fetchColumn();
    checkSame('sql file rows created', 2, (int) $rows);
} finally {
    @unlink($sqlFile);
}

// Pricing rates sanity (pure function on pricing array)
$pricing = [
    'cpc_cents' => 25,
    'cpm_cents' => 500,
    'video_cpc_cents' => 50,
    'video_cpm_cents' => 800,
];
$imageRates = adsAdRates($pricing, 'image');
$videoRates = adsAdRates($pricing, 'video');
checkSame('image click rate', 25, (int) $imageRates['cpc_cents']);
checkSame('image impression rate', 500, (int) $imageRates['cpm_cents']);
checkSame('video click rate', 50, (int) $videoRates['cpc_cents']);
checkSame('video impression rate', 800, (int) $videoRates['cpm_cents']);



// Honeypot path matching
checkSame('honeypot matches .env', '/.env', PathHoneypot::matchPath('/.env'));
checkSame('honeypot matches .env.local', '/.env.local', PathHoneypot::matchPath('/.env.local'));
checkSame('honeypot matches encoded .env', '/.env', PathHoneypot::matchPath('/%2eenv'));
checkSame('honeypot matches .git config', '/.git/config', PathHoneypot::matchPath('/.git/config'));
checkSame('honeypot matches wp-login case', '/wp-login.php', PathHoneypot::matchPath('/WP-LOGIN.PHP'));
checkSame('honeypot matches phpmyadmin subpath', '/phpmyadmin', PathHoneypot::matchPath('/phpmyadmin/index.php'));
checkSame('honeypot matches adminer query', '/adminer.php', PathHoneypot::matchPath('/adminer.php?x=1'));
check('honeypot ignores normal path', PathHoneypot::matchPath('/contact') === null);
check('honeypot ignores home', PathHoneypot::matchPath('/') === null);
check('honeypot ignores admin', PathHoneypot::matchPath('/admin/') === null);
check('honeypot login path detects wp-login', PathHoneypot::isLoginPath('/wp-login.php'));
check('honeypot login path detects phpmyadmin', PathHoneypot::isLoginPath('/phpmyadmin'));
check('honeypot login path rejects .env', !PathHoneypot::isLoginPath('/.env'));
$_SERVER['REQUEST_URI'] = '/FM-CMS/.env?x=1';
$_SERVER['SCRIPT_NAME'] = '/FM-CMS/honeypot.php';
checkSame('honeypot strips install folder', '/.env', PathHoneypot::requestPath());
$_SERVER['REQUEST_URI'] = '/.env?x=1';
$_SERVER['SCRIPT_NAME'] = '/honeypot.php';
checkSame('honeypot root path works', '/.env', PathHoneypot::requestPath());
// Backup dump builder: foreign key guard, table drops, values and closing guard
$backupQuote = static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'";
$backupDump = backupBuildAdDatabaseSql([
    [
        'name' => 'ad_alerts',
        'create' => "CREATE TABLE `ad_alerts` (id INT PRIMARY KEY, alert_key VARCHAR(128))",
        'rows' => [['id' => 1, 'alert_key' => "O'Reilly"]],
    ],
    [
        'name' => 'ads',
        'create' => "CREATE TABLE `ads` (id INT PRIMARY KEY)",
        'rows' => [],
    ],
], $backupQuote, '2026-01-02T03:04:05+00:00');
check('backup dump starts with foreign key guard', str_starts_with($backupDump, "-- FM CMS ad server database backup") && strpos($backupDump, "SET FOREIGN_KEY_CHECKS=0;") < strpos($backupDump, "DROP TABLE IF EXISTS `ad_alerts`;"));
check('backup dump drops ad_alerts before create', strpos($backupDump, "DROP TABLE IF EXISTS `ad_alerts`;") !== false && strpos($backupDump, "DROP TABLE IF EXISTS `ad_alerts`;") < strpos($backupDump, "CREATE TABLE `ad_alerts`"));
check('backup dump drops ads before create', strpos($backupDump, "DROP TABLE IF EXISTS `ads`;") !== false && strpos($backupDump, "DROP TABLE IF EXISTS `ads`;") < strpos($backupDump, "CREATE TABLE `ads`"));
check('backup dump quotes row values', str_contains($backupDump, "INSERT INTO `ad_alerts` (`id`, `alert_key`) VALUES ('1', 'O''Reilly');"));
check('backup dump ends with foreign key guard on', str_ends_with($backupDump, "SET FOREIGN_KEY_CHECKS=1;\n"));

// Impression billing boundary and race guard
check('billing not due at impression 999', !adsImpressionChargeDue(999, 0, 500));
check('billing due at impression 1000', adsImpressionChargeDue(1000, 0, 500));
check('billing not due at impression 1001', !adsImpressionChargeDue(1001, 0, 500));
check('billing due again at impression 2000', adsImpressionChargeDue(2000, 0, 500));
check('free allowance moves first charge to impression 2000', !adsImpressionChargeDue(1000, 1000, 500) && adsImpressionChargeDue(2000, 1000, 500));
check('zero CPM never charges', !adsImpressionChargeDue(1000, 0, 0));
$serveSource = (string) file_get_contents(__DIR__ . '/../ad-system/serve-ad.php');
$txPos = strpos($serveSource, 'beginTransaction()');
$lockPos = strpos($serveSource, 'FOR UPDATE');
$eventPos = strpos($serveSource, "adsRecordAdEvent(\$pdo, \$adId, 'impression')");
$countPos = strpos($serveSource, "WHERE ad_id = :id AND event_type = 'impression'");
$duePos = strpos($serveSource, 'adsImpressionChargeDue(');
$commitPos = strpos($serveSource, 'commit()');
check(
    'serve-ad keeps impression billing inside one locked transaction',
    $txPos !== false && $lockPos !== false && $eventPos !== false && $countPos !== false && $duePos !== false && $commitPos !== false
        && $txPos < $lockPos && $lockPos < $eventPos && $eventPos < $countPos && $countPos < $duePos && $duePos < $commitPos
);

// Video overlay wrong-origin close-message guard
$overlaySource = (string) file_get_contents(__DIR__ . '/../assets/js/video-overlay.js');
$closeListenerPos = strpos($overlaySource, "window.addEventListener('message'");
$originGuardPos = strpos($overlaySource, 'event.origin !== activeAdOrigin');
$typeGuardPos = strpos($overlaySource, "data.type !== 'fmads-video-ad-close'");
$removeSlotPos = $closeListenerPos === false ? false : strpos($overlaySource, 'removeActiveSlot();', $closeListenerPos);
check(
    'video overlay rejects a wrong-origin close message before removing the slot',
    $closeListenerPos !== false && $originGuardPos !== false && $typeGuardPos !== false && $removeSlotPos !== false
        && $closeListenerPos < $originGuardPos && $originGuardPos < $removeSlotPos
        && $closeListenerPos < $typeGuardPos && $typeGuardPos < $removeSlotPos
);
check(
    'video overlay derives the allowed close-message origin from data-video-ad-src',
    str_contains($overlaySource, 'activeAdOrigin = originFor(adSrc);')
        && str_contains($overlaySource, 'return new URL(src, window.location.href).origin;')
);
$closeMessageCount = substr_count($serveSource, "window.parent.postMessage({ type: 'fmads-video-ad-close' }, '*')");
check('serve-ad sends the video close message for no-ad and overlay close', $closeMessageCount >= 2, 'count=' . $closeMessageCount);

// ad-slot.js main/mobile zone switching guard
$adSlotSource = (string) file_get_contents(__DIR__ . '/../ad-system/ad-slot.js');
check(
    'ad-slot.js finds fixed src and responsive data-ad-src iframes',
    str_contains($adSlotSource, "var FRAME_SELECTOR = 'iframe[src*=\"serve-ad.php\"], iframe[data-ad-src*=\"serve-ad.php\"]';")
        && str_contains($adSlotSource, "frame.getAttribute('data-ad-src') || frame.getAttribute('src') || ''")
);
check(
    'ad-slot.js switches main and articles between desktop and mobile zones',
    str_contains($adSlotSource, 'var RESPONSIVE_ZONES = { main: true, articles: true };')
        && str_contains($adSlotSource, 'var DEFAULT_BREAKPOINT = 768;')
        && str_contains($adSlotSource, "window.matchMedia('(max-width: ' + limit + 'px)')")
        && str_contains($adSlotSource, "mobileZone = mobileZone || 'mobile';")
        && str_contains($adSlotSource, "var zone = modeFor(frame) === 'mobile' ? mobileZone : desktopZone;")
        && str_contains($adSlotSource, "if (!desktopZone || (!mobileZone && !RESPONSIVE_ZONES[desktopZone])) {")
);
check(
    'ad-slot.js replaces only the zone query value and keeps other query values',
    str_contains($adSlotSource, 'if (/([?&]zone=)[^&]*/.test(src)) {')
        && str_contains($adSlotSource, "return src.replace(/([?&]zone=)[^&]*/, '\$1' + encoded);")
        && str_contains($adSlotSource, "return src + (src.indexOf('?') === -1 ? '?' : '&') + 'zone=' + encoded;")
);
check(
    'ad-slot.js sets the iframe src and desktop/mobile heights',
    str_contains($adSlotSource, 'frame.src = target;')
        && str_contains($adSlotSource, "if (frame.getAttribute('data-mobile-height') && zone === mobileZone)")
        && str_contains($adSlotSource, "frame.style.height = mh + 'px';")
        && str_contains($adSlotSource, "else if (frame.getAttribute('data-desktop-height') && zone === desktopZone)")
        && str_contains($adSlotSource, "frame.style.height = dh + 'px';")
);
check(
    'ad-slot.js refreshes on breakpoint and resize events',
    str_contains($adSlotSource, "query.addEventListener('change', onResize)")
        && str_contains($adSlotSource, "window.addEventListener('resize', onResize, { passive: true });")
        && str_contains($adSlotSource, 'window.setInterval(update, 500);')
);

// Cross-site image zone markup guard
$readmeSource = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents(__DIR__ . '/../README.txt'));
foreach (['main', 'mobile', 'articles', 'sidebar'] as $zone) {
    $iframeNeedle = '<iframe src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=' . $zone . "\"\n"
        . "        title=\"Advertisement\" loading=\"lazy\" scrolling=\"no\"\n"
        . "        style=\"border:0;width:";
    check(
        'README has absolute cross-site image zone iframe for ' . $zone,
        str_contains($readmeSource, $iframeNeedle)
    );
}
$responsiveNeedle = '<iframe data-ad-src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=main"' . "\n"
    . "        data-desktop-zone=\"main\"\n"
    . "        data-mobile-zone=\"mobile\"\n"
    . "        data-desktop-height=\"170\"\n"
    . "        data-mobile-height=\"165\"\n"
    . "        data-ad-breakpoint=\"768\"\n"
    . "        title=\"Advertisement\" loading=\"lazy\" scrolling=\"no\"\n"
    . "        style=\"border:0;width:100%;height:170px;\"></iframe>\n"
    . '<script src="https://example.com/fm-cms/ad-system/ad-slot.js" defer></script>';
check(
    'README has responsive main/mobile iframe without src and loads ad-slot.js',
    str_contains($readmeSource, $responsiveNeedle)
);
check(
    'serve-ad image ads use safe click links and lazy image markup',
    str_contains($serveSource, '<a href="<?= h($clickUrl) ?>"')
        && str_contains($serveSource, 'target="_blank" rel="noopener noreferrer nofollow"')
        && str_contains($serveSource, '<img src="<?= h($imageUrl) ?>"')
        && str_contains($serveSource, 'alt="<?= h((string) $ad[\'alt_text\']) ?>"')
        && str_contains($serveSource, 'loading="lazy">')
);

// Click redirect destination safety guard (runs a temp copy with a small DB stub)
$clickAdSource = (string) file_get_contents(__DIR__ . '/../ad-system/click-ad.php');
$clickRoot = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-click-ad-test-' . bin2hex(random_bytes(6));
mkdir($clickRoot, 0777, true);
file_put_contents(
    $clickRoot . '/click-ad.php',
    str_replace("filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)", '123', $clickAdSource)
);
file_put_contents(
    $clickRoot . '/db.php',
    "<?php\n"
    . "\$pdo = new PDO('sqlite::memory:');\n"
    . "\$pdo->exec(\"CREATE TABLE users (id INTEGER PRIMARY KEY, status TEXT)\");\n"
    . "\$pdo->exec(\"CREATE TABLE ads (id INTEGER PRIMARY KEY, destination_url TEXT, owner_user_id INTEGER, ad_type TEXT, daily_budget_cents INTEGER, total_budget_cents INTEGER, status TEXT, expires_at TEXT)\");\n"
    . "\$pdo->exec(\"CREATE TABLE ad_daily_stats (ad_id INTEGER, stat_date TEXT, spend_cents INTEGER DEFAULT 0)\");\n"
    . "\$pdo->exec(\"INSERT INTO users (id, status) VALUES (1, 'active')\");\n"
    . "\$pdo->exec(\"INSERT INTO ads (id, destination_url, owner_user_id, ad_type, daily_budget_cents, total_budget_cents, status, expires_at) VALUES (123, 'http://127.0.0.1/private-admin', 1, 'image', 0, 0, 'active', NULL)\");\n"
);
file_put_contents(
    $clickRoot . '/lib.php',
    "<?php\n"
    . "function isValidHttpUrl(string \$url, int \$maxLen = 2048): bool { return true; }\n"
    . "function adsDestinationUrlError(string \$url): ?string { return str_starts_with(\$url, 'http://127.') ? 'Use a public website address, not a local or private network address.' : null; }\n"
    . "function adsIsBot(): bool { return true; }\n"
    . "function adsVisitorClickAllowed(): bool { return false; }\n"
    . "function adsRecordAdEvent(PDO \$pdo, int \$adId, string \$event): void {}\n"
    . "function adsPricing(PDO \$pdo): array { return []; }\n"
    . "function adsAdRates(array \$pricing, string \$adType): array { return ['cpc_cents' => 0]; }\n"
    . "function adsChargeAdWallet(PDO \$pdo, int \$userId, int \$adId, int \$cents, string \$note): void {}\n"
);
$clickWrapper = $clickRoot . '/run-click.php';
file_put_contents(
    $clickWrapper,
    "<?php\n"
    . "register_shutdown_function(static function (): void {\n"
    . "    \$code = http_response_code();\n"
    . "    fwrite(STDOUT, \"\\nHTTP_CODE=\" . (\$code === false ? 'none' : (string) \$code) . \"\\n\");\n"
    . "});\n"
    . "require __DIR__ . '/click-ad.php';\n"
);
$clickOut = [];
$clickCode = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($clickWrapper) . ' 2>&1', $clickOut, $clickCode);
$clickText = implode("\n", $clickOut);
check('click-ad rejects unsafe destination with full URL safety check', str_contains($clickText, 'Invalid destination.') && str_contains($clickText, 'HTTP_CODE=400'), trim($clickText));
@unlink($clickWrapper);
@unlink($clickRoot . '/click-ad.php');
@unlink($clickRoot . '/db.php');
@unlink($clickRoot . '/lib.php');
@rmdir($clickRoot);

// Installer lock: a forced POST request must be blocked and keep the files
$installRoot = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-install-lock-test-' . bin2hex(random_bytes(6));
mkdir($installRoot . '/includes', 0777, true);
mkdir($installRoot . '/data', 0777, true);
copy(__DIR__ . '/../install.php', $installRoot . '/install.php');
$testConfig = "<?php\n// test config\n";
file_put_contents($installRoot . '/includes/config.php', $testConfig);
$lockDb = new PDO('sqlite:' . $installRoot . '/data/cms.sqlite');
$lockDb->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, password_hash TEXT)');
$lockDb->exec('CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT)');
$lockDb->exec("INSERT INTO users (username, password_hash) VALUES ('admin', 'x')");
$lockDb = null;
$testDbHash = md5_file($installRoot . '/data/cms.sqlite');
$installWrapper = $installRoot . '/run-install.php';
file_put_contents(
    $installWrapper,
    "<?php\n"
    . "\$_GET = ['step' => '2', 'force' => '1'];\n"
    . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
    . "\$_POST = ['site_name' => 'Bad', 'admin_user' => 'bad_test', 'admin_pass' => 'badpass123456', 'admin_pass2' => 'badpass123456'];\n"
    . "require __DIR__ . '/install.php';\n"
);
$installOut = [];
$installCode = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($installWrapper) . ' 2>&1', $installOut, $installCode);
$installText = implode("\n", $installOut);
check('installer lock blocks forced POST', stripos($installText, 'already installed') !== false || stripos($installText, 'installer is locked') !== false, trim($installText));
check('installer lock keeps config and database files', is_file($installRoot . '/includes/config.php') && file_get_contents($installRoot . '/includes/config.php') === $testConfig && is_file($installRoot . '/data/cms.sqlite') && md5_file($installRoot . '/data/cms.sqlite') === $testDbHash);
// Incomplete install: stale config and an empty database must show the installer, not the lock.
$emptyRoot = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-install-empty-test-' . bin2hex(random_bytes(6));
mkdir($emptyRoot . '/includes', 0777, true);
mkdir($emptyRoot . '/data', 0777, true);
copy(__DIR__ . '/../install.php', $emptyRoot . '/install.php');
file_put_contents($emptyRoot . '/includes/config.php', $testConfig);
file_put_contents($emptyRoot . '/data/cms.sqlite', '');
$emptyWrapper = $emptyRoot . '/run-install.php';
file_put_contents($emptyWrapper, "<?php\nrequire __DIR__ . '/install.php';\n");
$emptyOut = [];
$emptyCode = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($emptyWrapper) . ' 2>&1', $emptyOut, $emptyCode);
$emptyText = implode("\n", $emptyOut);
check('installer allows install with stale config and empty database', stripos($emptyText, 'Simple installation wizard') !== false && stripos($emptyText, 'already installed') === false, trim($emptyText));
@unlink($emptyWrapper);
@unlink($emptyRoot . '/install.php');
@unlink($emptyRoot . '/includes/config.php');
@unlink($emptyRoot . '/data/cms.sqlite');
@rmdir($emptyRoot . '/includes');
@rmdir($emptyRoot . '/data');
@rmdir($emptyRoot);
@unlink($installWrapper);
@unlink($installRoot . '/install.php');
@unlink($installRoot . '/includes/config.php');
@unlink($installRoot . '/data/cms.sqlite');
@rmdir($installRoot . '/includes');
@rmdir($installRoot . '/data');
@rmdir($installRoot);

// Permanent header menu and deletion lock checks (temporary copies and database)
runPermanentMenuTests();

// PWA Builder checks (temporary project copy and database)
runPwaBuilderTests();

// Firewall loader safety checks (temporary copies; live runtime files are not changed)
runFirewallLoaderTests();

// Core firewall checks (temporary copies; live config is not changed)
runFirewallCoreTests();

// Ad Server public flow checks through the live firewall rules (temp copy)
runFirewallAdTests();

// Ad endpoint checks: real HTTP requests, temporary database and test kit
if (adTestKitCanConnect()) {
    runAdEndpointTests();
} else {
    echo "SKIP: ad endpoint tests (MySQL test database is not available)\n";
}

// Editor iframe handling: HTML Source <-> Visual Editor round-trip guards
echo "\nEditor iframe checks\n";
$editorSource = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents(__DIR__ . '/../admin/edit-page.php'));
check(
    'editor iframe blot keeps every pasted attribute and size',
    str_contains($editorSource, 'function iframeAttrs(node)')
        && str_contains($editorSource, 'function applyIframeAttrs(node, value)')
        && str_contains($editorSource, 'node.setAttribute(name, attrs[name]);')
        && str_contains($editorSource, "return { src: node.getAttribute('src') || '', attrs: iframeAttrs(node) };")
);
check(
    'editor video iframe blot replaces built-in video format and keeps allow settings',
    str_contains($editorSource, 'class VideoIframeBlot extends IframeBlot')
        && str_contains($editorSource, "static className = 'ql-video';")
        && str_contains($editorSource, 'Quill.register(VideoIframeBlot, true);')
        && str_contains($editorSource, 'Object.keys(attrs).forEach(function (name)')
);
check(
    'editor Article Ad toolbar insert keeps article zone defaults only for new string inserts',
    str_contains($editorSource, "if (typeof value === 'string') {")
        && str_contains($editorSource, "node.setAttribute('zone', 'articles');")
        && str_contains($editorSource, "node.setAttribute('title', 'Advertisement');")
        && str_contains($editorSource, "node.setAttribute('loading', 'lazy');")
);

// Installer default ad iframe samples
$installSource = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents(__DIR__ . '/../install.php'));
check(
    'installer pre-fills the Main zone iframe in Top Ad Code',
    str_contains($installSource, "?zone=main\"")
        && str_contains($installSource, 'width:100%;height:170px;')
        && str_contains($installSource, "'ad_top_code'         => \$defaultTopAdCode")
);
check(
    'installer pre-fills the Sidebar zone iframe in Sidebar Ad Code',
    str_contains($installSource, "?zone=sidebar\"")
        && str_contains($installSource, 'width:300px;height:250px;max-width:100%;')
        && str_contains($installSource, "'ad_sidebar_code'     => \$defaultSidebarAdCode")
);

// [video-ad] output checks (temp wrapper with no database use)
$videoAdRoot = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-video-ad-test-' . bin2hex(random_bytes(6));
mkdir($videoAdRoot, 0777, true);
$videoAdWrapper = $videoAdRoot . '/render.php';
file_put_contents(
    $videoAdWrapper,
    "<?php\n"
    . "define('DB_PATH', " . var_export($videoAdRoot . '/cms.sqlite', true) . ");\n"
    . "define('SITE_URL', 'https://example.com/fm-cms');\n"
    . "define('CSRF_TOKEN_NAME', 'fmcms_csrf');\n"
    . "require " . var_export(realpath(__DIR__ . '/../includes/functions.php'), true) . ";\n"
    . "echo render_content(\$argv[1] ?? '');\n"
);
$videoAdBlockOut = [];
$videoAdBlockCode = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($videoAdWrapper) . ' ' . escapeshellarg('<p>[video-ad]</p>') . ' 2>&1', $videoAdBlockOut, $videoAdBlockCode);
$videoAdBlock = implode("\n", $videoAdBlockOut);
check(
    'video-ad block shortcode outputs a block slot with the video zone iframe',
    $videoAdBlockCode === 0
        && str_starts_with($videoAdBlock, '<div class="fmads-video-ad-slot"')
        && !str_contains($videoAdBlock, '<p><div')
        && str_contains($videoAdBlock, '/fm-cms/ad-system/serve-ad.php?zone=video&amp;overlay=1')
        && str_contains($videoAdBlock, 'title="Video advertisement"'),
    $videoAdBlock
);
$videoAdInlineOut = [];
$videoAdInlineCode = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($videoAdWrapper) . ' ' . escapeshellarg('<p>Text [video-ad]</p>') . ' 2>&1', $videoAdInlineOut, $videoAdInlineCode);
$videoAdInline = implode("\n", $videoAdInlineOut);
check(
    'video-ad inline shortcode outputs a valid span slot inside its paragraph',
    $videoAdInlineCode === 0
        && str_starts_with($videoAdInline, '<p>Text <span class="fmads-video-ad-slot" style="display:block;')
        && str_ends_with($videoAdInline, '</span></p>')
        && !str_contains($videoAdInline, '<p>Text <div')
        && !str_contains($videoAdInline, '<div class="fmads-video-ad-slot"')
        && str_contains($videoAdInline, '/fm-cms/ad-system/serve-ad.php?zone=video&amp;overlay=1'),
    $videoAdInline
);
@unlink($videoAdWrapper);
@unlink($videoAdRoot . '/cms.sqlite');
@rmdir($videoAdRoot);

// Password reset input checks
$memPdo = new PDO('sqlite::memory:');
check('bad reset token rejected', adsPasswordResetLookup($memPdo, 'bad-token') === null);
check('short reset password rejected', !adsConsumePasswordReset($memPdo, 1, 1, 'short'));
// Optional live HTTP checks are separate: run php tests/firewall-http-tests.php
// Optional editor iframe browser checks: node tests/browser/editor-iframe-tests.mjs

echo "\nPassed: $passed, Failed: $failed\n";
exit($failed === 0 ? 0 : 1);

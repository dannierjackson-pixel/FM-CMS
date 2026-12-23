<?php
/**
 * Family Market CMS - shared local test kit for the ad server.
 *
 * Creates a temporary database and web folder, copies the ad server with a
 * local test config, seeds ads, and removes everything on destroy.
 * No production config or upload files are copied.
 */
declare(strict_types=1);

function adTestKitProjectRoot(): string
{
    return dirname(__DIR__, 2);
}

function adTestKitDefaultWebRoot(): string
{
    $env = getenv('FM_TEST_WEB_ROOT');
    if (is_string($env) && trim($env) !== '') {
        return rtrim(trim($env), '/\\');
    }
    $xampp = 'C:/xampp/htdocs';
    if (is_dir($xampp)) {
        return $xampp;
    }
    return rtrim((string) sys_get_temp_dir(), '/\\');
}

/** @return array{host: string, user: string, pass: string} */
function adTestKitDbConfig(): array
{
    return [
        'host' => (string) (getenv('FM_TEST_DB_HOST') ?: '127.0.0.1'),
        'user' => (string) (getenv('FM_TEST_DB_USER') ?: 'root'),
        'pass' => (string) (getenv('FM_TEST_DB_PASS') ?: ''),
    ];
}

function adTestKitCanConnect(): bool
{
    try {
        $db = adTestKitDbConfig();
        $pdo = new PDO(
            'mysql:host=' . $db['host'] . ';charset=utf8mb4',
            $db['user'],
            $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
        );
        return $pdo->query('SELECT 1')->fetchColumn() !== false;
    } catch (Throwable $e) {
        return false;
    }
}

function adTestKitConnectDb(string $dbName): PDO
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbName)) {
        throw new RuntimeException('Invalid test database name.');
    }
    $db = adTestKitDbConfig();
    $pdo = new PDO(
        'mysql:host=' . $db['host'] . ';dbname=' . $dbName . ';charset=utf8mb4',
        $db['user'],
        $db['pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    return $pdo;
}

function adTestKitTempPath(string $webRoot, string $name): string
{
    return rtrim($webRoot, '/\\') . DIRECTORY_SEPARATOR . $name;
}

/**
 * Create a temp web folder with a patched ad-system copy and a temp database.
 *
 * @param array<string, mixed> $options webRoot, clickLimit, impressionLimit, settings, balanceCents
 * @return array<string, mixed>
 */
function adTestKitCreate(array $options = []): array
{
    $root = adTestKitProjectRoot();
    $webRoot = (string) ($options['webRoot'] ?? adTestKitDefaultWebRoot());
    $webRoot = rtrim($webRoot, '/\\');
    if ($webRoot === '') {
        throw new RuntimeException('Test web root is empty.');
    }
    if (!is_dir($webRoot) && !mkdir($webRoot, 0777, true) && !is_dir($webRoot)) {
        throw new RuntimeException('Could not create test web root.');
    }

    $token = bin2hex(random_bytes(4));
    $folderName = 'fmcms-ad-test-' . $token;
    $dbName = 'fmcms_ads_test_' . $token;
    $folderPath = adTestKitTempPath($webRoot, $folderName);
    $adSystemPath = $folderPath . DIRECTORY_SEPARATOR . 'ad-system';
    $uploadsPath = $adSystemPath . DIRECTORY_SEPARATOR . 'uploads';
    $parentPath = $folderPath . DIRECTORY_SEPARATOR . 'parent';
    $assetsJsPath = $folderPath . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js';
    foreach ([$adSystemPath, $uploadsPath, $parentPath, $assetsJsPath] as $dir) {
        if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create test folder: ' . basename($dir));
        }
    }

    $files = ['db.php', 'lib.php', 'serve-ad.php', 'click-ad.php', 'ad-slot.js'];
    foreach ($files as $file) {
        if (!copy($root . '/ad-system/' . $file, $adSystemPath . DIRECTORY_SEPARATOR . $file)) {
            throw new RuntimeException('Could not copy ad-system file: ' . $file);
        }
    }
    $videoOverlay = $root . '/assets/js/video-overlay.js';
    if (is_file($videoOverlay) && !copy($videoOverlay, $assetsJsPath . DIRECTORY_SEPARATOR . 'video-overlay.js')) {
        throw new RuntimeException('Could not copy video-overlay.js.');
    }

    $db = adTestKitDbConfig();
    $clickLimit = max(1, (int) ($options['clickLimit'] ?? 10));
    $impressionLimit = max(1, (int) ($options['impressionLimit'] ?? 10));
    $basePath = '/' . $folderName . '/ad-system';

    $config = (string) file_get_contents($root . '/ad-system/ads-config.php');
    $replacements = [
        "define('DB_HOST', getenv('FM_ADS_DB_HOST') ?: '127.0.0.1');" => "define('DB_HOST', " . var_export($db['host'], true) . ");",
        "define('DB_NAME', getenv('FM_ADS_DB_NAME') ?: 'fmcms_ads');" => "define('DB_NAME', " . var_export($dbName, true) . ");",
        "define('DB_USER', getenv('FM_ADS_DB_USER') ?: 'root');" => "define('DB_USER', " . var_export($db['user'], true) . ");",
        "define('DB_PASS', getenv('FM_ADS_DB_PASS') ?: '');" => "define('DB_PASS', " . var_export($db['pass'], true) . ");",
        "define('ADS_BASE_PATH', getenv('FM_ADS_BASE_PATH') ?: '/FM-CMS/ad-system');" => "define('ADS_BASE_PATH', " . var_export($basePath, true) . ");",
        "define('ADS_SITE_ORIGIN', getenv('FM_ADS_SITE_ORIGIN') ?: 'http://localhost');" => "define('ADS_SITE_ORIGIN', 'http://127.0.0.1');",
        "define('ADS_VISITOR_DAILY_IMPRESSION_LIMIT', max(1, (int) (getenv('FM_ADS_VISITOR_DAILY_IMPRESSION_LIMIT') ?: 10)));" => "define('ADS_VISITOR_DAILY_IMPRESSION_LIMIT', " . $impressionLimit . ');',
        "define('ADS_VISITOR_DAILY_CLICK_LIMIT', max(1, (int) (getenv('FM_ADS_VISITOR_DAILY_CLICK_LIMIT') ?: 10)));" => "define('ADS_VISITOR_DAILY_CLICK_LIMIT', " . $clickLimit . ');',
    ];
    foreach ($replacements as $old => $new) {
        if (!str_contains($config, $old)) {
            adTestKitDeleteDirectory($folderPath);
            throw new RuntimeException('Could not patch test ad config.');
        }
        $config = str_replace($old, $new, $config);
    }
    if (file_put_contents($adSystemPath . DIRECTORY_SEPARATOR . 'ads-config.php', $config) === false) {
        adTestKitDeleteDirectory($folderPath);
        throw new RuntimeException('Could not write test ad config.');
    }

    try {
        $admin = new PDO(
            'mysql:host=' . $db['host'] . ';charset=utf8mb4',
            $db['user'],
            $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $admin->exec('CREATE DATABASE `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = adTestKitConnectDb($dbName);
        require_once $root . '/ad-system/lib.php';
        adsRunSqlFile($pdo, $root . '/ad-system/schema.sql');
        adTestKitReset($pdo, $options);
    } catch (Throwable $e) {
        adTestKitDeleteDirectory($folderPath);
        throw $e;
    }

    return [
        'token' => $token,
        'webRoot' => $webRoot,
        'docRoot' => $webRoot,
        'folderName' => $folderName,
        'folderPath' => $folderPath,
        'adSystemPath' => $adSystemPath,
        'uploadsPath' => $uploadsPath,
        'parentPath' => $parentPath,
        'assetsJsPath' => $assetsJsPath,
        'adBasePath' => $basePath,
        'parentBasePath' => '/' . $folderName . '/parent/',
        'dbName' => $dbName,
        'pdo' => $pdo,
    ];
}

/** @return array<string, mixed> */
function adTestKitPublicEnv(array $env): array
{
    $keys = [
        'token', 'webRoot', 'docRoot', 'folderName', 'folderPath', 'adSystemPath',
        'uploadsPath', 'parentPath', 'assetsJsPath', 'adBasePath', 'parentBasePath', 'dbName',
    ];
    $out = [];
    foreach ($keys as $key) {
        $out[$key] = $env[$key] ?? null;
    }
    return $out;
}

/**
 * Clear test data and seed the default test advertiser and settings.
 *
 * @param array<string, mixed> $options settings, balanceCents
 */
function adTestKitReset(PDO $pdo, array $options = []): void
{
    $tables = [
        'ad_events', 'ad_daily_stats', 'ad_alerts', 'user_alerts', 'wallet_transactions',
        'payment_checkouts', 'auto_reload_log', 'auto_reload_attempts', 'password_resets',
        'ad_admin_audit', 'ads', 'users', 'settings', 'ad_stats',
    ];
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($tables as $table) {
        try {
            $pdo->exec('TRUNCATE TABLE `' . $table . '`');
        } catch (Throwable $e) {
            // Optional legacy table may not exist.
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

    $pdo->exec(
        "INSERT INTO users (id, display_name, email, password_hash, role, status)
         VALUES (1, 'Test Owner', 'test-owner@example.test', 'test-hash', 'advertiser', 'active')"
    );

    $defaults = [
        'cpc_cents' => 0,
        'cpm_cents' => 0,
        'video_cpc_cents' => 0,
        'video_cpm_cents' => 0,
        'free_impressions' => 1000,
        'low_budget_alert_percent' => 20,
        'expiry_alert_days' => 3,
        'wallet_low_alert_cents' => 500,
    ];
    $settings = array_merge($defaults, is_array($options['settings'] ?? null) ? $options['settings'] : []);
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach ($settings as $key => $value) {
        $stmt->execute(['k' => (string) $key, 'v' => (string) (int) $value]);
    }

    $balance = (int) ($options['balanceCents'] ?? 0);
    if ($balance > 0) {
        adTestKitCreditWallet($pdo, $balance);
    }
}

function adTestKitCreditWallet(PDO $pdo, int $cents, int $userId = 1): void
{
    if ($cents <= 0) {
        return;
    }
    $stmt = $pdo->prepare(
        "INSERT INTO wallet_transactions (user_id, amount_cents, currency, transaction_type, description)
         VALUES (:uid, :cents, 'USD', 'top_up', 'Test top-up')"
    );
    $stmt->execute(['uid' => $userId, 'cents' => $cents]);
}

/**
 * Insert one test ad and return its id.
 *
 * @param array<string, mixed> $fields
 */
function adTestKitAddAd(PDO $pdo, array $fields = []): int
{
    $ad = array_merge([
        'owner_user_id' => 1,
        'zone' => 'main',
        'name' => 'Test ad ' . bin2hex(random_bytes(3)),
        'ad_type' => 'image',
        'destination_url' => 'https://example.com/test-destination',
        'image_path' => 'uploads/test.png',
        'video_path' => '',
        'duration_seconds' => 0,
        'daily_budget_cents' => 0,
        'total_budget_cents' => 0,
        'expires_at' => null,
        'target_states' => '',
        'alt_text' => 'Test ad',
        'status' => 'active',
    ], $fields);

    $stmt = $pdo->prepare(
        "INSERT INTO ads
            (owner_user_id, zone, name, ad_type, destination_url, image_path, video_path,
             duration_seconds, daily_budget_cents, total_budget_cents, expires_at, target_states,
             alt_text, status)
         VALUES
            (:owner_user_id, :zone, :name, :ad_type, :destination_url, :image_path, :video_path,
             :duration_seconds, :daily_budget_cents, :total_budget_cents, :expires_at, :target_states,
             :alt_text, :status)"
    );
    $stmt->execute([
        'owner_user_id' => (int) $ad['owner_user_id'],
        'zone' => (string) $ad['zone'],
        'name' => (string) $ad['name'],
        'ad_type' => (string) $ad['ad_type'],
        'destination_url' => (string) $ad['destination_url'],
        'image_path' => (string) $ad['image_path'],
        'video_path' => (string) $ad['video_path'],
        'duration_seconds' => (int) $ad['duration_seconds'],
        'daily_budget_cents' => (int) $ad['daily_budget_cents'],
        'total_budget_cents' => (int) $ad['total_budget_cents'],
        'expires_at' => $ad['expires_at'] === null || $ad['expires_at'] === '' ? null : (string) $ad['expires_at'],
        'target_states' => (string) $ad['target_states'],
        'alt_text' => (string) $ad['alt_text'],
        'status' => (string) $ad['status'],
    ]);
    return (int) $pdo->lastInsertId();
}

/** @param array<string, mixed> $fields */
function adTestKitUpdateAd(PDO $pdo, int $adId, array $fields): void
{
    $allowed = [
        'owner_user_id', 'zone', 'name', 'ad_type', 'destination_url', 'image_path',
        'video_path', 'duration_seconds', 'daily_budget_cents', 'total_budget_cents',
        'expires_at', 'target_states', 'alt_text', 'status',
    ];
    $sets = [];
    $params = ['id' => $adId];
    foreach ($fields as $key => $value) {
        if (!in_array($key, $allowed, true)) {
            continue;
        }
        $sets[] = '`' . $key . '` = :' . $key;
        $params[$key] = $value;
    }
    if ($sets === []) {
        return;
    }
    $stmt = $pdo->prepare('UPDATE ads SET ' . implode(', ', $sets) . ' WHERE id = :id');
    $stmt->execute($params);
}

/** @return array<string, mixed>|null */
function adTestKitAdState(PDO $pdo, int $adId): ?array
{
    $stmt = $pdo->prepare('SELECT id, owner_user_id FROM ads WHERE id = :id');
    $stmt->execute(['id' => $adId]);
    $ad = $stmt->fetch();
    if (!$ad) {
        return null;
    }
    $ownerId = (int) $ad['owner_user_id'];

    $q = $pdo->prepare("SELECT COUNT(*) FROM ad_events WHERE ad_id = :id AND event_type = 'click'");
    $q->execute(['id' => $adId]);
    $clicks = (int) $q->fetchColumn();

    $q = $pdo->prepare("SELECT COUNT(*) FROM ad_events WHERE ad_id = :id AND event_type = 'impression'");
    $q->execute(['id' => $adId]);
    $impressions = (int) $q->fetchColumn();

    $q = $pdo->prepare(
        'SELECT COALESCE(SUM(clicks), 0), COALESCE(SUM(impressions), 0), COALESCE(SUM(spend_cents), 0)
         FROM ad_daily_stats WHERE ad_id = :id'
    );
    $q->execute(['id' => $adId]);
    $daily = $q->fetch(PDO::FETCH_NUM) ?: [0, 0, 0];

    $q = $pdo->prepare('SELECT COALESCE(SUM(amount_cents), 0) FROM wallet_transactions WHERE user_id = :uid');
    $q->execute(['uid' => $ownerId]);
    $balance = (int) $q->fetchColumn();

    $q = $pdo->prepare(
        "SELECT COUNT(*) FROM wallet_transactions
         WHERE user_id = :uid AND transaction_type = 'ad_charge' AND description LIKE :needle"
    );
    $q->execute(['uid' => $ownerId, 'needle' => '%ad #' . $adId . '%']);
    $chargeCount = (int) $q->fetchColumn();

    return [
        'clicks' => $clicks,
        'impressions' => $impressions,
        'dailyClicks' => (int) $daily[0],
        'dailyImpressions' => (int) $daily[1],
        'dailySpendCents' => (int) $daily[2],
        'balanceCents' => $balance,
        'chargeCount' => $chargeCount,
    ];
}

function adTestKitDeleteDirectory(string $path): void
{
    if ($path === '' || !file_exists($path)) {
        return;
    }
    if (is_file($path) || is_link($path)) {
        @unlink($path);
        return;
    }
    $items = scandir($path);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            adTestKitDeleteDirectory($path . DIRECTORY_SEPARATOR . $item);
        }
    }
    @rmdir($path);
}

function adTestKitDestroy(array $env): void
{
    $dbName = (string) ($env['dbName'] ?? '');
    if (preg_match('/^fmcms_ads_test_[a-f0-9]+$/', $dbName)) {
        try {
            $db = adTestKitDbConfig();
            $admin = new PDO(
                'mysql:host=' . $db['host'] . ';charset=utf8mb4',
                $db['user'],
                $db['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $admin->exec('DROP DATABASE IF EXISTS `' . $dbName . '`');
        } catch (Throwable $e) {
            // Cleanup should not hide the test result.
        }
    }

    $folderPath = (string) ($env['folderPath'] ?? '');
    if ($folderPath !== '' && preg_match('/^fmcms-ad-test-[a-f0-9]+$/', basename($folderPath))) {
        adTestKitDeleteDirectory($folderPath);
    }
}

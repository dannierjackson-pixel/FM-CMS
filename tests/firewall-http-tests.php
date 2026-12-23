<?php
/**
 * FM CMS Firewall - optional live HTTP checks.
 *
 * Run on a local or test site (default http://localhost/FM-CMS):
 *   php tests/firewall-http-tests.php
 * Or set FMCMS_TEST_URL. This script temporarily backs up and restores the
 * live .htaccess, .user.ini, runtime guard and firewall options. Do not run it
 * on a production site while visitors are active. It is not part of the core
 * CLI test suite.
 */
declare(strict_types=1);

$base = rtrim(getenv('FMCMS_TEST_URL') ?: 'http://localhost/FM-CMS', '/');
$project = dirname(__DIR__);
$docroot = getenv('FMCMS_DOCUMENT_ROOT') ?: dirname($project);
$passed = 0;
$failed = 0;

function fwHttpCheck(string $name, bool $ok, string $detail = ''): void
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

function fwHttpRequest(string $url, string $method = 'GET', array $post = [], string $cookieHeader = '', ?string $userAgent = null, array $extraHeaders = []): array
{
    $userAgent = $userAgent ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    $headers = $extraHeaders;
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    } elseif ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    }
    if ($cookieHeader !== '') {
        $headers[] = 'Cookie: ' . $cookieHeader;
    }
    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $error = curl_error($ch);
    if (PHP_VERSION_ID < 80500) {
        curl_close($ch);
    }
    if ($raw === false) {
        return ['code' => 0, 'headers' => '', 'body' => '', 'error' => $error, 'set_cookies' => []];
    }
    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    preg_match_all('/^Set-Cookie:\s*([^\r\n]+)/mi', $headers, $matches);
    return ['code' => $code, 'headers' => $headers, 'body' => $body, 'error' => '', 'set_cookies' => $matches[1] ?? []];
}

function fwHttpHeaderValue(string $headers, string $name): string
{
    if (preg_match('/^' . preg_quote($name, '/') . ':\s*([^\r\n]+)/mi', $headers, $m)) {
        return trim($m[1]);
    }
    return '';
}

function fwHttpCookieJarApply(array &$jar, array $setCookies): void
{
    foreach ($setCookies as $line) {
        $parts = array_map('trim', explode(';', $line));
        $pair = array_shift($parts);
        if ($pair === null || strpos($pair, '=') === false) {
            continue;
        }
        [$name, $value] = explode('=', $pair, 2);
        $expired = false;
        foreach ($parts as $attr) {
            if (stripos($attr, 'expires=') === 0 && strtotime(substr($attr, 8)) !== false && strtotime(substr($attr, 8)) < time()) {
                $expired = true;
            }
            if (stripos($attr, 'max-age=') === 0 && (int) substr($attr, 8) <= 0) {
                $expired = true;
            }
        }
        if ($expired || $value === '') {
            unset($jar[$name]);
        } else {
            $jar[$name] = $value;
        }
    }
}

function fwHttpCookieHeader(array $jar): string
{
    $parts = [];
    foreach ($jar as $name => $value) {
        $parts[] = $name . '=' . $value;
    }
    return implode('; ', $parts);
}

if (!function_exists('curl_init')) {
    echo "SKIP: PHP cURL extension is not available.\n";
    exit(0);
}

$home = fwHttpRequest($base . '/');
if ($home['code'] === 0) {
    echo "SKIP: test site is not reachable at $base (" . $home['error'] . ").\n";
    exit(0);
}

fwHttpCheck('home page returns HTTP 200', $home['code'] === 200, 'HTTP ' . $home['code']);
$active = stripos($home['headers'], 'X-FM-CMS-Firewall: active') !== false;
fwHttpCheck('home page has active firewall header', $active, 'header missing');
if (!$active) {
    echo "\nSkipping destructive loader/login checks because the firewall is not active.\n";
    echo "\nPassed: $passed, Failed: $failed\n";
    exit($failed === 0 ? 0 : 1);
}

$ping = fwHttpRequest($base . '/firewall/ping.php');
$pingJson = json_decode($ping['body'], true);
fwHttpCheck('ping endpoint reports firewall loaded', $ping['code'] === 200 && is_array($pingJson) && !empty($pingJson['firewall_loaded']), 'HTTP ' . $ping['code'] . ' ' . trim($ping['body']));

// Direct access to the shipped loaders must return 404.
$rootUrl = preg_replace('~/[^/]*$~', '/', $base);
$loader1 = fwHttpRequest($base . '/fm-cms-loader.php');
$loader2 = fwHttpRequest($base . '/firewall/fm-cms-loader.php');
$guardUrl = rtrim($rootUrl, '/') . '/.fm-cms-firewall-loader.php';
$guardDirect = fwHttpRequest($guardUrl);
fwHttpCheck('direct access to root fm-cms-loader.php is 404', $loader1['code'] === 404, 'HTTP ' . $loader1['code']);
fwHttpCheck('direct access to firewall/fm-cms-loader.php is 404', $loader2['code'] === 404, 'HTTP ' . $loader2['code']);
fwHttpCheck('direct access to runtime loader guard is 404', $guardDirect['code'] === 404, 'HTTP ' . $guardDirect['code']);

require_once $project . '/includes/firewall.php';
$_SERVER['DOCUMENT_ROOT'] = $docroot;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$htFile = $project . '/.htaccess';
$uiFile = $project . '/.user.ini';
$guardFile = $docroot . '/.fm-cms-firewall-loader.php';
$htBackup = is_file($htFile) ? (string) file_get_contents($htFile) : null;
$uiBackup = is_file($uiFile) ? (string) file_get_contents($uiFile) : null;
$guardBackup = is_file($guardFile) ? (string) file_get_contents($guardFile) : null;
$optionsFile = $project . '/firewall/conf/options.php';
$optionsBackup = is_file($optionsFile) ? (string) file_get_contents($optionsFile) : null;
$adminLogFile = $project . '/firewall/nfwlog/admin.php';
$adminLogBackup = is_file($adminLogFile) ? (string) file_get_contents($adminLogFile) : null;
$loginCache = $project . '/firewall/nfwlog/cache/login_127.0.0.1.php';
$loginCacheBackup = is_file($loginCache) ? (string) file_get_contents($loginCache) : null;

try {
    // Missing runtime guard: the site must keep loading, with no PHP error.
    if (is_file($guardFile)) {
        @unlink($guardFile);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($guardFile, true);
        }
        $missing = fwHttpRequest($base . '/');
        $noError = !preg_match('/Fatal error|Parse error|Warning:|Notice:|Deprecated:/i', $missing['body']);
        fwHttpCheck('missing runtime guard keeps site at HTTP 200 without PHP error', $missing['code'] === 200 && $noError, 'HTTP ' . $missing['code']);
        fwHttpCheck('missing runtime guard skips firewall header', stripos($missing['headers'], 'X-FM-CMS-Firewall: active') === false);
        fwHttpCheck('direct access to missing guard is 404', fwHttpRequest($guardUrl)['code'] === 404);
        if ($guardBackup !== null) {
            file_put_contents($guardFile, $guardBackup);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($guardFile, true);
            }
        }
        $restored = fwHttpRequest($base . '/');
        fwHttpCheck('restored guard makes firewall active again', stripos($restored['headers'], 'X-FM-CMS-Firewall: active') !== false, 'HTTP ' . $restored['code']);
    }

    // Loader install switches: only one loader stays installed.
    $u = firewall_install_userini();
    $uiContent = is_file($uiFile) ? (string) file_get_contents($uiFile) : '';
    $htContent = is_file($htFile) ? (string) file_get_contents($htFile) : '';
    fwHttpCheck('install .user.ini writes its block and removes .htaccess block', $u === '' && strpos($uiContent, '; BEGIN FM CMS Firewall') !== false && strpos($htContent, '# BEGIN FM CMS Firewall') === false && is_file($guardFile), $u);

    $h = firewall_install_htaccess();
    $htContent = is_file($htFile) ? (string) file_get_contents($htFile) : '';
    fwHttpCheck('install .htaccess writes its block and removes .user.ini loader', $h === '' && strpos($htContent, '# BEGIN FM CMS Firewall') !== false && !is_file($uiFile) && is_file($guardFile), $h);
    $afterSwitch = fwHttpRequest($base . '/');
    fwHttpCheck('switched .htaccess loader is active over HTTP', stripos($afterSwitch['headers'], 'X-FM-CMS-Firewall: active') !== false, 'HTTP ' . $afterSwitch['code']);
} finally {
    if ($htBackup === null) {
        @unlink($htFile);
    } else {
        file_put_contents($htFile, $htBackup);
    }
    if ($uiBackup === null) {
        @unlink($uiFile);
    } else {
        file_put_contents($uiFile, $uiBackup);
    }
    if ($guardBackup === null) {
        @unlink($guardFile);
    } else {
        file_put_contents($guardFile, $guardBackup);
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($guardFile, true);
    }
}

$afterRestore = fwHttpRequest($base . '/');
fwHttpCheck('loader backup restored and firewall active', stripos($afterRestore['headers'], 'X-FM-CMS-Firewall: active') !== false, 'HTTP ' . $afterRestore['code']);

// Console login, session cookie flags, session ID regeneration and logout.
$dbFile = $project . '/data/cms.sqlite';
if (is_file($dbFile) && $optionsBackup !== null) {
    $pdo = null;
    $tempUserId = null;
    $tempUser = 'fwtest_' . bin2hex(random_bytes(4));
    $tempPass = 'T_' . bin2hex(random_bytes(10)) . 'a1!';
    try {
        $pdo = new PDO('sqlite:' . $dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $hash = password_hash($tempPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
        $stmt->execute([$tempUser, $hash]);
        $tempUserId = (int) $pdo->lastInsertId();
        firewall_sync_admin_credentials(['username' => $tempUser, 'password_hash' => $hash]);
        // Wait for Apache OPcache timestamp revalidation after the CLI write.
        @sleep(3);

        $jar = [];
        $loginPage = fwHttpRequest($base . '/firewall/login.php');
        fwHttpCookieJarApply($jar, $loginPage['set_cookies']);
        fwHttpCheck('firewall console login page returns HTTP 200', $loginPage['code'] === 200, 'HTTP ' . $loginPage['code']);
        $loginCookie = implode("\n", $loginPage['set_cookies']);
        $hasHttpOnly = stripos($loginCookie, 'HttpOnly') !== false;
        $hasSameSite = stripos($loginCookie, 'SameSite=Lax') !== false;
        $isHttps = stripos($base, 'https://') === 0;
        $secureOk = !$isHttps || stripos($loginCookie, 'Secure') !== false;
        fwHttpCheck('console session cookie has HttpOnly, SameSite=Lax and HTTPS Secure rule', $hasHttpOnly && $hasSameSite && $secureOk, 'cookie=' . preg_replace('/=[^;]+/', '=***', $loginCookie));
        $beforeSession = '';
        foreach ($loginPage['set_cookies'] as $line) {
            if (preg_match('/^([A-Za-z0-9_]+)=([^;]+)/', $line, $m) && stripos($m[1], 'FM') !== 0 && stripos($m[1], 'fmcms') !== 0) {
                $beforeSession = $m[2];
            }
        }

        $loginPost = fwHttpRequest($base . '/firewall/login.php', 'POST', [
            'admin_name' => $tempUser,
            'admin_pass' => $tempPass,
        ], fwHttpCookieHeader($jar));
        $location = fwHttpHeaderValue($loginPost['headers'], 'Location');
        fwHttpCheck('console login redirects with a token', $loginPost['code'] === 302 && strpos($location, 'index.php?token=') === 0, 'HTTP ' . $loginPost['code'] . ' Location=' . $location . ' body=' . substr(preg_replace('/\s+/', ' ', strip_tags($loginPost['body'])), 0, 240));
        $loginSetCookie = implode("\n", $loginPost['set_cookies']);
        fwHttpCheck('console login regenerates the session ID', strpos($loginSetCookie, 'HttpOnly') !== false && $loginSetCookie !== '' && ($beforeSession === '' || strpos($loginSetCookie, $beforeSession) === false), 'Set-Cookie=' . preg_replace('/=[^;]+/', '=***', $loginSetCookie));
        fwHttpCookieJarApply($jar, $loginPost['set_cookies']);

        $token = '';
        if (preg_match('/[?&]token=([A-Za-z0-9]+)/', $location, $m)) {
            $token = $m[1];
        }
        $index = fwHttpRequest($base . '/firewall/index.php?token=' . rawurlencode($token), 'GET', [], fwHttpCookieHeader($jar));
        fwHttpCheck('console index opens after login', $index['code'] === 200 && stripos($index['body'], 'admin_pass') === false, 'HTTP ' . $index['code']);

        $logout = fwHttpRequest($base . '/firewall/index.php?logout', 'GET', [], fwHttpCookieHeader($jar));
        fwHttpCheck('console logout redirects to login', $logout['code'] === 302 && strpos(fwHttpHeaderValue($logout['headers'], 'Location'), 'login.php?logout') === 0, 'HTTP ' . $logout['code'] . ' Location=' . fwHttpHeaderValue($logout['headers'], 'Location'));
        fwHttpCookieJarApply($jar, $logout['set_cookies']);
        $afterLogout = fwHttpRequest($base . '/firewall/index.php?token=' . rawurlencode($token), 'GET', [], fwHttpCookieHeader($jar));
        fwHttpCheck('console index is closed after logout', $afterLogout['code'] === 302 && strpos(fwHttpHeaderValue($afterLogout['headers'], 'Location'), 'login.php') === 0, 'HTTP ' . $afterLogout['code'] . ' Location=' . fwHttpHeaderValue($afterLogout['headers'], 'Location'));
    } catch (Throwable $e) {
        fwHttpCheck('console login test setup', false, $e->getMessage());
    } finally {
        if ($pdo instanceof PDO && $tempUserId !== null) {
            try {
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$tempUserId]);
            } catch (Throwable $e) {
                // Best-effort cleanup below.
            }
        }
        if ($optionsBackup !== null) {
            file_put_contents($optionsFile, $optionsBackup);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($optionsFile, true);
            }
        }
        if ($adminLogBackup === null) {
            @unlink($adminLogFile);
        } else {
            file_put_contents($adminLogFile, $adminLogBackup);
        }
        if ($loginCacheBackup === null) {
            @unlink($loginCache);
        } else {
            file_put_contents($loginCache, $loginCacheBackup);
        }
    }
} else {
    echo "SKIP: console login test needs data/cms.sqlite and firewall/conf/options.php\n";
}

// Ad Server smoke check: temporary advertiser and active ad are inserted directly
// in the database so no notification emails are sent. All test rows and the
// temporary image are removed in finally. If every image zone has active ads,
// active ads in one chosen zone are paused for the serve check and restored.
$adConfigFile = $project . '/ad-system/ads-config.php';
if (!is_file($adConfigFile)) {
    echo "SKIP: live Ad Server smoke check (ad-system/ads-config.php is missing)\n";
} else {
    $adPdo = null;
    $adReady = false;
    try {
        require_once $adConfigFile;
        $adDsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $adPdo = new PDO($adDsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $adPdo->query('SELECT 1 FROM ads LIMIT 1');
        $adReady = true;
    } catch (Throwable $e) {
        fwHttpCheck('live Ad Server database is reachable', false, $e->getMessage());
    }
    if ($adReady) {
        $adBase = $base . '/ad-system';
        $adRand = bin2hex(random_bytes(5));
        $adEmail = 'fwhttp_' . $adRand . '@example.invalid';
        $adPass = 'HttpCheck!Pass#2026';
        $adImageFile = $project . '/ad-system/uploads/fwhttp_' . $adRand . '.png';
        $adImagePath = 'uploads/fwhttp_' . $adRand . '.png';
        $adImageBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zs1sAAAAASUVORK5CYII=');
        file_put_contents($adImageFile, $adImageBytes);
        $adThrottleFile = sys_get_temp_dir() . '/fmcms-ads-throttle.json';
        $adThrottleBackup = is_file($adThrottleFile) ? file_get_contents($adThrottleFile) : null;
        $adUserId = null;
        $adAdId = null;
        $pausedAds = [];
        $adCleanupOk = false;
        try {
            // Pick an image zone with no active ad so serve-ad returns the test ad.
            $imageZones = array_values(array_filter((array) ADS_ZONES, static fn ($zone) => $zone !== 'video'));
            $adZone = '';
            foreach ($imageZones as $candidate) {
                $zoneStmt = $adPdo->prepare("SELECT COUNT(*) FROM ads WHERE zone = ? AND status = 'active' AND (expires_at IS NULL OR expires_at >= CURDATE())");
                $zoneStmt->execute([$candidate]);
                if ((int) $zoneStmt->fetchColumn() === 0) {
                    $adZone = $candidate;
                    break;
                }
            }
            if ($adZone === '') {
                $adZone = $imageZones[0] ?? 'sidebar';
                $zoneStmt = $adPdo->prepare("SELECT id, status FROM ads WHERE zone = ? AND status = 'active'");
                $zoneStmt->execute([$adZone]);
                foreach ($zoneStmt->fetchAll() as $row) {
                    $pausedAds[(int) $row['id']] = (string) $row['status'];
                }
                if ($pausedAds) {
                    $ids = implode(',', array_map('intval', array_keys($pausedAds)));
                    $adPdo->exec("UPDATE ads SET status = 'paused' WHERE id IN ($ids)");
                }
            }

            $insertUser = $adPdo->prepare("INSERT INTO users (display_name, email, password_hash, role, status, website_url, registration_ip) VALUES (?, ?, ?, 'advertiser', 'active', ?, '203.0.113.5')");
            $insertUser->execute(['HTTP Smoke Advertiser', $adEmail, password_hash($adPass, PASSWORD_DEFAULT), 'https://example.com/']);
            $adUserId = (int) $adPdo->lastInsertId();

            // A temporary wallet credit keeps the ad eligible even if free impressions are zero.
            $insertWallet = $adPdo->prepare("INSERT INTO wallet_transactions (user_id, amount_cents, currency, transaction_type, provider_reference, description) VALUES (?, ?, ?, 'top_up', ?, ?)");
            $insertWallet->execute([$adUserId, 100000, ADS_CURRENCY, 'fwhttp_' . $adRand, 'HTTP smoke check temporary credit']);

            $adDestination = 'https://example.com/landing?utm_source=fm-cms&utm_campaign=http-smoke-test';
            $insertAd = $adPdo->prepare("INSERT INTO ads (owner_user_id, zone, name, ad_type, destination_url, image_path, alt_text, daily_budget_cents, total_budget_cents, expires_at, target_states, status) VALUES (?, ?, ?, 'image', ?, ?, ?, 2500, 50000, ?, '', 'active')");
            $insertAd->execute([$adUserId, $adZone, 'HTTP Smoke Test Ad', $adDestination, $adImagePath, 'HTTP smoke banner', date('Y-m-d', strtotime('+30 days'))]);
            $adAdId = (int) $adPdo->lastInsertId();

            $adJar = [];
            $adLoginPage = fwHttpRequest($adBase . '/login.php');
            fwHttpCookieJarApply($adJar, $adLoginPage['set_cookies']);
            fwHttpCheck('live Ad Server login page returns HTTP 200', $adLoginPage['code'] === 200, 'HTTP ' . $adLoginPage['code']);
            $adCsrf = preg_match('/name="csrf"\s+value="([a-f0-9]+)"/i', $adLoginPage['body'], $csrfMatch) ? $csrfMatch[1] : '';
            fwHttpCheck('live Ad Server login page has a CSRF token', $adCsrf !== '');

            $adLogin = fwHttpRequest($adBase . '/login.php', 'POST', [
                'csrf' => $adCsrf,
                'email' => $adEmail,
                'password' => $adPass,
            ], fwHttpCookieHeader($adJar));
            $adLoginLocation = fwHttpHeaderValue($adLogin['headers'], 'Location');
            fwHttpCheck('live advertiser sign-in redirects to dashboard', $adLogin['code'] === 302 && strpos($adLoginLocation, 'dashboard.php') !== false, 'HTTP ' . $adLogin['code'] . ' Location=' . $adLoginLocation);
            fwHttpCookieJarApply($adJar, $adLogin['set_cookies']);

            $adDashboard = fwHttpRequest($adBase . '/dashboard.php', 'GET', [], fwHttpCookieHeader($adJar));
            fwHttpCheck('live advertiser dashboard returns HTTP 200 after sign-in', $adDashboard['code'] === 200 && stripos($adDashboard['body'], 'name="password"') === false, 'HTTP ' . $adDashboard['code']);
            $adCreatePage = fwHttpRequest($adBase . '/create-ad.php', 'GET', [], fwHttpCookieHeader($adJar));
            fwHttpCheck('live advertiser create-ad page returns HTTP 200', $adCreatePage['code'] === 200 && strpos($adCreatePage['body'], 'fm-ad-form') !== false, 'HTTP ' . $adCreatePage['code']);

            $adServe = fwHttpRequest($adBase . '/serve-ad.php?zone=' . rawurlencode($adZone));
            $servesTestAd = strpos($adServe['body'], 'click-ad.php?id=' . $adAdId) !== false;
            $servesTestImage = strpos($adServe['body'], $adImagePath) !== false;
            fwHttpCheck('live ad serve returns the active test ad', $adServe['code'] === 200 && $servesTestAd && $servesTestImage, 'HTTP ' . $adServe['code'] . ' click=' . ($servesTestAd ? 'yes' : 'no') . ' image=' . ($servesTestImage ? 'yes' : 'no'));
            $impStmt = $adPdo->prepare("SELECT COUNT(*) FROM ad_events WHERE ad_id = ? AND event_type = 'impression'");
            $impStmt->execute([$adAdId]);
            fwHttpCheck('live ad serve records an impression', (int) $impStmt->fetchColumn() >= 1);

            $adImage = fwHttpRequest($adBase . '/' . $adImagePath);
            fwHttpCheck('live ad image loads from uploads', $adImage['code'] === 200 && strncmp($adImage['body'], "\x89PNG", 4) === 0, 'HTTP ' . $adImage['code'] . ' bytes=' . strlen($adImage['body']));

            $adClick = fwHttpRequest($adBase . '/click-ad.php?id=' . $adAdId);
            $adClickLocation = fwHttpHeaderValue($adClick['headers'], 'Location');
            fwHttpCheck('live ad click redirects to the destination URL', $adClick['code'] === 302 && $adClickLocation === $adDestination, 'HTTP ' . $adClick['code'] . ' Location=' . $adClickLocation);
            $clickStmt = $adPdo->prepare("SELECT COUNT(*) FROM ad_events WHERE ad_id = ? AND event_type = 'click'");
            $clickStmt->execute([$adAdId]);
            fwHttpCheck('live ad click records a click', (int) $clickStmt->fetchColumn() >= 1);
        } catch (Throwable $e) {
            fwHttpCheck('live Ad Server smoke check completed without error', false, $e->getMessage());
        } finally {
            try {
                if ($adPdo instanceof PDO) {
                    if ($adAdId !== null) {
                        foreach (['ad_events' => 'ad_id', 'ad_daily_stats' => 'ad_id', 'ad_alerts' => 'ad_id'] as $table => $column) {
                            $del = $adPdo->prepare("DELETE FROM `$table` WHERE `$column` = ?");
                            $del->execute([$adAdId]);
                        }
                    }
                    if ($adUserId !== null) {
                        foreach (['wallet_transactions' => 'user_id', 'user_alerts' => 'user_id'] as $table => $column) {
                            $del = $adPdo->prepare("DELETE FROM `$table` WHERE `$column` = ?");
                            $del->execute([$adUserId]);
                        }
                    }
                    if ($adAdId !== null) {
                        $adPdo->prepare('DELETE FROM ads WHERE id = ?')->execute([$adAdId]);
                    }
                    if ($adUserId !== null) {
                        $adPdo->prepare('DELETE FROM users WHERE id = ?')->execute([$adUserId]);
                    }
                }
            } catch (Throwable $e) {
                echo 'Ad Server smoke cleanup error: ' . $e->getMessage() . "\n";
            }
            try {
                if ($adPdo instanceof PDO) {
                    foreach ($pausedAds as $pausedId => $pausedStatus) {
                        $restore = $adPdo->prepare('UPDATE ads SET status = ? WHERE id = ?');
                        $restore->execute([$pausedStatus, $pausedId]);
                    }
                }
            } catch (Throwable $e) {
                echo 'Ad Server smoke restore error: ' . $e->getMessage() . "\n";
            }
            if (is_file($adImageFile)) {
                @unlink($adImageFile);
            }
            if ($adThrottleBackup === null) {
                @unlink($adThrottleFile);
            } else {
                file_put_contents($adThrottleFile, $adThrottleBackup);
            }
            try {
                if ($adPdo instanceof PDO) {
                    $leftAd = $adAdId !== null ? (int) $adPdo->query('SELECT COUNT(*) FROM ads WHERE id = ' . (int) $adAdId)->fetchColumn() : 0;
                    $leftUser = $adUserId !== null ? (int) $adPdo->query('SELECT COUNT(*) FROM users WHERE id = ' . (int) $adUserId)->fetchColumn() : 0;
                    $adCleanupOk = $leftAd === 0 && $leftUser === 0;
                }
            } catch (Throwable $e) {
                $adCleanupOk = false;
            }
        }
        fwHttpCheck('live Ad Server smoke cleanup removed test rows and image', $adCleanupOk && !is_file($adImageFile));
    }
}

// Optional firewall controls smoke check: IP allow/block lists, geolocation and
// rate limits on. The live options, whitelist, firewall log, rate-limit cache
// and throttle file are backed up and restored in finally. Temporary database
// rows and the test image are removed; no notification emails are sent.
$ctrlConfigFile = $project . '/ad-system/ads-config.php';
$ctrlOptionsFile = $project . '/firewall/conf/options.php';
$ctrlWhitelistFile = $project . '/firewall/conf/admin-whitelist.php';
if (!is_file($ctrlConfigFile) || !is_file($ctrlOptionsFile) || !is_file($ctrlWhitelistFile)) {
    echo "SKIP: live optional firewall controls check (Ad Server config or firewall options are missing)\n";
} else {
    $ctrlPdo = null;
    $ctrlBaseOptions = firewall_load_options();
    $ctrlBaseWhitelist = firewall_admin_whitelist();
    if (!is_array($ctrlBaseOptions)) {
        fwHttpCheck('live optional controls firewall options are readable', false);
    } else {
        try {
            require_once $ctrlConfigFile;
            $ctrlDsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
            $ctrlPdo = new PDO($ctrlDsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $ctrlPdo->query('SELECT 1 FROM ads LIMIT 1');
        } catch (Throwable $e) {
            fwHttpCheck('live optional controls database is reachable', false, $e->getMessage());
            $ctrlPdo = null;
        }
    }

    if ($ctrlPdo instanceof PDO && is_array($ctrlBaseOptions)) {
        $ctrlBase = $base . '/ad-system';
        $ctrlRand = bin2hex(random_bytes(5));
        $ctrlEmail = 'fwctrl_' . $ctrlRand . '@example.invalid';
        $ctrlPass = 'Controls!Pass#2026';
        $ctrlImageFile = $project . '/ad-system/uploads/fwctrl_' . $ctrlRand . '.png';
        $ctrlImageRel = 'uploads/fwctrl_' . $ctrlRand . '.png';
        $ctrlImageBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zs1sAAAAASUVORK5CYII=');
        file_put_contents($ctrlImageFile, $ctrlImageBytes);
        $ctrlDestination = 'https://example.com/landing?utm_source=fm-cms&utm_campaign=controls-check';
        $ctrlOptionsBackup = (string) file_get_contents($ctrlOptionsFile);
        $ctrlWhitelistBackup = (string) file_get_contents($ctrlWhitelistFile);
        $ctrlLogFile = $project . '/firewall/nfwlog/firewall_' . date('Y-m') . '.php';
        $ctrlLogBackup = is_file($ctrlLogFile) ? (string) file_get_contents($ctrlLogFile) : null;
        $ctrlThrottleFile = sys_get_temp_dir() . '/fmcms-ads-throttle.json';
        $ctrlThrottleBackup = is_file($ctrlThrottleFile) ? (string) file_get_contents($ctrlThrottleFile) : null;
        $ctrlCacheDir = $project . '/firewall/nfwlog/cache';
        $ctrlRlBackups = [];
        foreach (array_merge((array) glob($ctrlCacheDir . '/rl_*.php'), (array) glob($ctrlCacheDir . '/rlban_*.php')) as $file) {
            $ctrlRlBackups[basename($file)] = (string) file_get_contents($file);
        }
        $ctrlUserId = null;
        $ctrlAdId = null;
        $ctrlPausedAds = [];
        $ctrlCleanupOk = false;

        try {
            $ctrlPdo->prepare("INSERT INTO users (display_name, email, password_hash, role, status, website_url, registration_ip) VALUES (?, ?, ?, 'advertiser', 'active', ?, '203.0.113.5')")
                ->execute(['Controls Check Advertiser', $ctrlEmail, password_hash($ctrlPass, PASSWORD_DEFAULT), 'https://example.com/']);
            $ctrlUserId = (int) $ctrlPdo->lastInsertId();
            $ctrlPdo->prepare("INSERT INTO wallet_transactions (user_id, amount_cents, currency, transaction_type, provider_reference, description) VALUES (?, 100000, ?, 'top_up', ?, 'Controls check temporary credit')")
                ->execute([$ctrlUserId, ADS_CURRENCY, 'fwctrl_' . $ctrlRand]);

            // Choose an image zone with no active ad so serve-ad returns the test ad.
            $ctrlImageZones = array_values(array_filter((array) ADS_ZONES, static fn ($zone) => $zone !== 'video'));
            $ctrlZone = '';
            foreach ($ctrlImageZones as $candidate) {
                $zoneStmt = $ctrlPdo->prepare("SELECT COUNT(*) FROM ads WHERE zone = ? AND status = 'active' AND (expires_at IS NULL OR expires_at >= CURDATE())");
                $zoneStmt->execute([$candidate]);
                if ((int) $zoneStmt->fetchColumn() === 0) {
                    $ctrlZone = $candidate;
                    break;
                }
            }
            if ($ctrlZone === '') {
                $ctrlZone = $ctrlImageZones[0] ?? 'sidebar';
                $zoneStmt = $ctrlPdo->prepare("SELECT id, status FROM ads WHERE zone = ? AND status = 'active'");
                $zoneStmt->execute([$ctrlZone]);
                foreach ($zoneStmt->fetchAll() as $row) {
                    $ctrlPausedAds[(int) $row['id']] = (string) $row['status'];
                }
                if ($ctrlPausedAds) {
                    $ctrlIds = implode(',', array_map('intval', array_keys($ctrlPausedAds)));
                    $ctrlPdo->exec("UPDATE ads SET status = 'paused' WHERE id IN ($ctrlIds)");
                }
            }
            $ctrlPdo->prepare("INSERT INTO ads (owner_user_id, zone, name, ad_type, destination_url, image_path, alt_text, daily_budget_cents, total_budget_cents, expires_at, target_states, status) VALUES (?, ?, ?, 'image', ?, ?, ?, 2500, 50000, ?, '', 'active')")
                ->execute([$ctrlUserId, $ctrlZone, 'Controls Check Ad', $ctrlDestination, $ctrlImageRel, 'Controls check banner', date('Y-m-d', strtotime('+30 days'))]);
            $ctrlAdId = (int) $ctrlPdo->lastInsertId();

            $ctrlOptions = $ctrlBaseOptions;
            $ctrlOptions['ac_scan_loopback'] = 1;
            $ctrlOptions['ac_allow_ip'] = 1;
            $ctrlOptions['ac_allow_ip_list'] = "198.51.100.0/24\n2001:db8::/32";
            $ctrlOptions['ac_block_ip'] = 1;
            $ctrlOptions['ac_block_ip_list'] = "192.0.2.0/24\n2001:db9::/32";
            $ctrlOptions['ac_geoip'] = 1;
            $ctrlOptions['ac_geoip_cn'] = "XX\nZZ";
            $ctrlOptions['ac_geoip_var'] = 'HTTP_CF_IPCOUNTRY';
            $ctrlOptions['ac_rl_on'] = 1;
            $ctrlOptions['ac_rl_conn'] = 50;
            $ctrlOptions['ac_rl_intv'] = 10;
            $ctrlOptions['ac_rl_time'] = 30;
            $save = firewall_save_options($ctrlOptions);
            if ($save !== '') {
                throw new RuntimeException($save);
            }
            file_put_contents($ctrlWhitelistFile, "<?php\n// Temporary empty whitelist for controls check.\nreturn [];\n");
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($ctrlOptionsFile, true);
                @opcache_invalidate($ctrlWhitelistFile, true);
            }
            sleep(5);

            fwHttpCheck('live optional controls active: localhost is not whitelisted', !firewall_ip_in_list('127.0.0.1', firewall_admin_whitelist()));
            $ctrlGeoBlocked = fwHttpRequest($ctrlBase . '/serve-ad.php?zone=sidebar', 'GET', [], '', null, ['CF-IPCountry: XX']);
            fwHttpCheck('live geo control blocks a blocked country with HTTP 403', $ctrlGeoBlocked['code'] === 403 && strpos($ctrlGeoBlocked['body'], 'cannot be processed') !== false, 'HTTP ' . $ctrlGeoBlocked['code']);

            $ctrlJar = [];
            $ctrlLoginPage = fwHttpRequest($ctrlBase . '/login.php', 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCookieJarApply($ctrlJar, $ctrlLoginPage['set_cookies']);
            $ctrlCsrf = preg_match('/name="csrf"\s+value="([a-f0-9]+)"/i', $ctrlLoginPage['body'], $ctrlCsrfMatch) ? $ctrlCsrfMatch[1] : '';
            fwHttpCheck('live Ad Server login page allowed with IP/geo/rate controls on', $ctrlLoginPage['code'] === 200 && $ctrlCsrf !== '', 'HTTP ' . $ctrlLoginPage['code']);
            $ctrlLogin = fwHttpRequest($ctrlBase . '/login.php', 'POST', [
                'csrf' => $ctrlCsrf,
                'email' => $ctrlEmail,
                'password' => $ctrlPass,
            ], fwHttpCookieHeader($ctrlJar), null, ['CF-IPCountry: US']);
            fwHttpCookieJarApply($ctrlJar, $ctrlLogin['set_cookies']);
            fwHttpCheck('live advertiser sign-in allowed with IP/geo/rate controls on', $ctrlLogin['code'] === 302 && strpos(fwHttpHeaderValue($ctrlLogin['headers'], 'Location'), 'dashboard.php') !== false, 'HTTP ' . $ctrlLogin['code'] . ' Location=' . fwHttpHeaderValue($ctrlLogin['headers'], 'Location'));
            $ctrlDash = fwHttpRequest($ctrlBase . '/dashboard.php', 'GET', [], fwHttpCookieHeader($ctrlJar), null, ['CF-IPCountry: US']);
            fwHttpCheck('live advertiser dashboard allowed with IP/geo/rate controls on', $ctrlDash['code'] === 200, 'HTTP ' . $ctrlDash['code']);
            $ctrlServe = fwHttpRequest($ctrlBase . '/serve-ad.php?zone=' . rawurlencode($ctrlZone), 'GET', [], '', null, ['CF-IPCountry: US']);
            $ctrlServesAd = strpos($ctrlServe['body'], 'click-ad.php?id=' . $ctrlAdId) !== false && strpos($ctrlServe['body'], $ctrlImageRel) !== false;
            fwHttpCheck('live ad serve allowed and returns the test ad with controls on', $ctrlServe['code'] === 200 && $ctrlServesAd, 'HTTP ' . $ctrlServe['code']);
            $ctrlImg = fwHttpRequest($ctrlBase . '/' . $ctrlImageRel, 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCheck('live ad image loads with IP/geo/rate controls on', $ctrlImg['code'] === 200 && strncmp($ctrlImg['body'], "\x89PNG", 4) === 0, 'HTTP ' . $ctrlImg['code']);
            $ctrlClick = fwHttpRequest($ctrlBase . '/click-ad.php?id=' . $ctrlAdId, 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCheck('live ad click allowed and redirects with controls on', $ctrlClick['code'] === 302 && fwHttpHeaderValue($ctrlClick['headers'], 'Location') === $ctrlDestination, 'HTTP ' . $ctrlClick['code'] . ' Location=' . fwHttpHeaderValue($ctrlClick['headers'], 'Location'));
            $ctrlImpr = $ctrlPdo->prepare("SELECT COUNT(*) FROM ad_events WHERE ad_id = ? AND event_type = 'impression'");
            $ctrlImpr->execute([$ctrlAdId]);
            $ctrlClicks = $ctrlPdo->prepare("SELECT COUNT(*) FROM ad_events WHERE ad_id = ? AND event_type = 'click'");
            $ctrlClicks->execute([$ctrlAdId]);
            fwHttpCheck('live impression and click tracking work with controls on', (int) $ctrlImpr->fetchColumn() >= 1 && (int) $ctrlClicks->fetchColumn() >= 1);

            // Live IP block-list check: block localhost, confirm HTTP 403, then restore and confirm traffic passes.
            $ctrlBlockOptions = $ctrlOptions;
            $ctrlBlockOptions['ac_block_ip'] = 1;
            $ctrlBlockOptions['ac_block_ip_list'] = "127.0.0.1\n::1\n192.0.2.0/24\n2001:db9::/32";
            $save = firewall_save_options($ctrlBlockOptions);
            if ($save !== '') {
                throw new RuntimeException($save);
            }
            if (function_exists('opcache_invalidate')) { @opcache_invalidate($ctrlOptionsFile, true); }
            sleep(5);
            $ctrlBlocked = fwHttpRequest($ctrlBase . '/login.php', 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCheck('live IP block list blocks localhost on the Ad Server with HTTP 403', $ctrlBlocked['code'] === 403 && strpos($ctrlBlocked['body'], 'cannot be processed') !== false, 'HTTP ' . $ctrlBlocked['code']);
            $save = firewall_save_options($ctrlOptions);
            if ($save !== '') {
                throw new RuntimeException($save);
            }
            if (function_exists('opcache_invalidate')) { @opcache_invalidate($ctrlOptionsFile, true); }
            sleep(5);
            $ctrlAfterBlockLogin = fwHttpRequest($ctrlBase . '/login.php', 'GET', [], '', null, ['CF-IPCountry: US']);
            $ctrlAfterBlockServe = fwHttpRequest($ctrlBase . '/serve-ad.php?zone=' . rawurlencode($ctrlZone), 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCheck('live IP block list restore lets normal Ad Server traffic pass again', $ctrlAfterBlockLogin['code'] === 200 && $ctrlAfterBlockServe['code'] === 200, 'login HTTP ' . $ctrlAfterBlockLogin['code'] . ' serve HTTP ' . $ctrlAfterBlockServe['code']);

            // Live IP allow-list precedence: localhost is on both lists; allow must win.
            $ctrlAllowOptions = $ctrlOptions;
            $ctrlAllowOptions['ac_allow_ip'] = 1;
            $ctrlAllowOptions['ac_allow_ip_list'] = "127.0.0.1\n::1\n198.51.100.0/24\n2001:db8::/32";
            $ctrlAllowOptions['ac_block_ip'] = 1;
            $ctrlAllowOptions['ac_block_ip_list'] = "127.0.0.1\n::1\n192.0.2.0/24\n2001:db9::/32";
            $save = firewall_save_options($ctrlAllowOptions);
            if ($save !== '') {
                throw new RuntimeException($save);
            }
            if (function_exists('opcache_invalidate')) { @opcache_invalidate($ctrlOptionsFile, true); }
            sleep(5);
            $ctrlAllowed = fwHttpRequest($ctrlBase . '/login.php', 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCheck('live IP allow list wins over block list for localhost on the Ad Server', $ctrlAllowed['code'] === 200, 'HTTP ' . $ctrlAllowed['code']);
            $save = firewall_save_options($ctrlOptions);
            if ($save !== '') {
                throw new RuntimeException($save);
            }
            if (function_exists('opcache_invalidate')) { @opcache_invalidate($ctrlOptionsFile, true); }
            sleep(5);
            $ctrlAfterAllow = fwHttpRequest($ctrlBase . '/login.php', 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCheck('live IP allow/block list cleanup lets normal Ad Server traffic pass again', $ctrlAfterAllow['code'] === 200, 'HTTP ' . $ctrlAfterAllow['code']);

            // Low rate limit threshold: two requests pass, the third is blocked.
            $ctrlRateOptions = $ctrlOptions;
            $ctrlRateOptions['ac_rl_conn'] = 2;
            $save = firewall_save_options($ctrlRateOptions);
            if ($save !== '') {
                throw new RuntimeException($save);
            }
            if (function_exists('opcache_invalidate')) { @opcache_invalidate($ctrlOptionsFile, true); }
            foreach ((array) glob($ctrlCacheDir . '/rl_*.php') as $file) { @unlink($file); }
            foreach ((array) glob($ctrlCacheDir . '/rlban_*.php') as $file) { @unlink($file); }
            sleep(5);
            $ctrlR1 = fwHttpRequest($ctrlBase . '/serve-ad.php?zone=' . rawurlencode($ctrlZone), 'GET', [], '', null, ['CF-IPCountry: US']);
            $ctrlR2 = fwHttpRequest($ctrlBase . '/serve-ad.php?zone=' . rawurlencode($ctrlZone), 'GET', [], '', null, ['CF-IPCountry: US']);
            $ctrlR3 = fwHttpRequest($ctrlBase . '/serve-ad.php?zone=' . rawurlencode($ctrlZone), 'GET', [], '', null, ['CF-IPCountry: US']);
            fwHttpCheck('live rate limit allows normal ad requests under the threshold', $ctrlR1['code'] === 200 && $ctrlR2['code'] === 200, 'HTTP ' . $ctrlR1['code'] . '/' . $ctrlR2['code']);
            fwHttpCheck('live rate limit blocks a request over the threshold with HTTP 403', $ctrlR3['code'] === 403 && strpos($ctrlR3['body'], 'cannot be processed') !== false, 'HTTP ' . $ctrlR3['code']);
        } catch (Throwable $e) {
            fwHttpCheck('live optional controls check completed without error', false, $e->getMessage());
        } finally {
            // Restore the exact firewall files, log, rate-limit cache and throttle file first.
            file_put_contents($ctrlOptionsFile, $ctrlOptionsBackup);
            file_put_contents($ctrlWhitelistFile, $ctrlWhitelistBackup);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($ctrlOptionsFile, true);
                @opcache_invalidate($ctrlWhitelistFile, true);
            }
            if ($ctrlLogBackup === null) { @unlink($ctrlLogFile); } else { file_put_contents($ctrlLogFile, $ctrlLogBackup); }
            if ($ctrlThrottleBackup === null) { @unlink($ctrlThrottleFile); } else { file_put_contents($ctrlThrottleFile, $ctrlThrottleBackup); }
            foreach ((array) glob($ctrlCacheDir . '/rl_*.php') as $file) { @unlink($file); }
            foreach ((array) glob($ctrlCacheDir . '/rlban_*.php') as $file) { @unlink($file); }
            foreach ($ctrlRlBackups as $name => $content) {
                file_put_contents($ctrlCacheDir . '/' . $name, $content);
            }
            try {
                foreach ($ctrlPausedAds as $pausedId => $pausedStatus) {
                    $ctrlPdo->prepare('UPDATE ads SET status = ? WHERE id = ?')->execute([$pausedStatus, $pausedId]);
                }
                if ($ctrlAdId !== null) {
                    foreach (['ad_events' => 'ad_id', 'ad_daily_stats' => 'ad_id', 'ad_alerts' => 'ad_id'] as $table => $column) {
                        $ctrlPdo->prepare("DELETE FROM `$table` WHERE `$column` = ?")->execute([$ctrlAdId]);
                    }
                }
                if ($ctrlUserId !== null) {
                    foreach (['wallet_transactions' => 'user_id', 'user_alerts' => 'user_id'] as $table => $column) {
                        $ctrlPdo->prepare("DELETE FROM `$table` WHERE `$column` = ?")->execute([$ctrlUserId]);
                    }
                }
                if ($ctrlAdId !== null) { $ctrlPdo->prepare('DELETE FROM ads WHERE id = ?')->execute([$ctrlAdId]); }
                if ($ctrlUserId !== null) { $ctrlPdo->prepare('DELETE FROM users WHERE id = ?')->execute([$ctrlUserId]); }
            } catch (Throwable $e) {
                echo 'Optional controls cleanup error: ' . $e->getMessage() . "\n";
            }
            if (is_file($ctrlImageFile)) { @unlink($ctrlImageFile); }
            try {
                $leftAd = $ctrlAdId !== null ? (int) $ctrlPdo->query('SELECT COUNT(*) FROM ads WHERE id = ' . (int) $ctrlAdId)->fetchColumn() : 0;
                $leftUser = $ctrlUserId !== null ? (int) $ctrlPdo->query('SELECT COUNT(*) FROM users WHERE id = ' . (int) $ctrlUserId)->fetchColumn() : 0;
                $ctrlCleanupOk = $leftAd === 0 && $leftUser === 0 && !is_file($ctrlImageFile)
                    && file_get_contents($ctrlOptionsFile) === $ctrlOptionsBackup
                    && file_get_contents($ctrlWhitelistFile) === $ctrlWhitelistBackup;
            } catch (Throwable $e) {
                $ctrlCleanupOk = false;
            }
        }

        sleep(5); // Let Apache OPcache revalidate the restored options and whitelist.
        fwHttpCheck('live optional controls cleanup restored files and test data', $ctrlCleanupOk);
        $ctrlRestored = firewall_load_options();
        $ctrlRestoredWl = firewall_admin_whitelist();
        $ctrlBaseWlSorted = $ctrlBaseWhitelist;
        $ctrlRestoredWlSorted = $ctrlRestoredWl;
        sort($ctrlBaseWlSorted);
        sort($ctrlRestoredWlSorted);
        fwHttpCheck('live optional controls restored original firewall settings', is_array($ctrlRestored) && (int) ($ctrlRestored['ac_rl_on'] ?? -1) === (int) ($ctrlBaseOptions['ac_rl_on'] ?? -2) && (int) ($ctrlRestored['ac_geoip'] ?? -1) === (int) ($ctrlBaseOptions['ac_geoip'] ?? -2) && (int) ($ctrlRestored['ac_block_ip'] ?? -1) === (int) ($ctrlBaseOptions['ac_block_ip'] ?? -2) && (int) ($ctrlRestored['ac_allow_ip'] ?? -1) === (int) ($ctrlBaseOptions['ac_allow_ip'] ?? -2) && $ctrlRestoredWlSorted === $ctrlBaseWlSorted);
        $ctrlHome = fwHttpRequest($base . '/');
        fwHttpCheck('live site firewall active after optional controls restore', $ctrlHome['code'] === 200 && stripos($ctrlHome['headers'], 'X-FM-CMS-Firewall: active') !== false, 'HTTP ' . $ctrlHome['code']);
    }
}

echo "\nPassed: $passed, Failed: $failed\n";
exit($failed === 0 ? 0 : 1);

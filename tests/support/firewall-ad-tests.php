<?php
/**
 * Family Market CMS - Firewall checks for Ad Server signup and advertiser flows.
 * Uses a temporary copy of the live firewall rules and options. The visitor IP
 * is not whitelisted, so the firewall check runs like a normal public visitor.
 */
declare(strict_types=1);

function fwAdRemoveDir(string $dir): void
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

function fwAdRunPhp(string $script, string $cwd = ''): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1';
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd !== '' ? $cwd : null);
    if (!is_resource($proc)) {
        return ['output' => '', 'code' => 1];
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['output' => $out . $err, 'code' => (int) proc_close($proc)];
}

function fwAdWriteFile(string $file, string $content): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    file_put_contents($file, $content);
}

function fwAdRunEngine(string $base, array $case): array
{
    file_put_contents($base . '/case.json', json_encode($case));
    $run = fwAdRunPhp($base . '/runner.php', $base);
    return [
        'out' => $run['output'],
        'reached' => str_contains($run['output'], 'REACHED_TARGET'),
        'blocked' => !str_contains($run['output'], 'REACHED_TARGET')
            && (str_contains($run['output'], 'cannot be processed') || str_contains($run['output'], 'HTTP_CODE=403')),
    ];
}

function fwAdAllow(string $base, string $label, array $case): void
{
    $r = fwAdRunEngine($base, $case);
    check('fw ad flow allowed: ' . $label, $r['reached'], $r['out']);
}

function fwAdClearCache(string $base): void
{
    foreach ((array) glob($base . '/firewall/nfwlog/cache/*.php') as $file) {
        @unlink($file);
    }
}

function runFirewallAdTests(): void
{
    $project = dirname(__DIR__, 2);
    $rulesFile = $project . '/firewall/conf/rules.php';
    $liveOptions = firewall_load_options();
    if (!is_file($rulesFile) || !is_array($liveOptions)) {
        echo "SKIP: firewall ad flow checks (runtime rules/options are not initialized)\n";
        return;
    }

    $base = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-fw-ad-test-' . bin2hex(random_bytes(6));
    $fw = $base . '/firewall';
    @mkdir($fw . '/conf', 0777, true);
    @mkdir($fw . '/nfwlog/cache', 0777, true);
    @mkdir($fw . '/lib', 0777, true);
    @mkdir($base . '/docroot', 0777, true);
    @mkdir($base . '/uploads', 0777, true);
    copy($project . '/firewall/firewall.php', $fw . '/firewall.php');
    copy($project . '/firewall/ping.php', $fw . '/ping.php');
    copy($project . '/firewall/lib/fw_centlog.php', $fw . '/lib/fw_centlog.php');
    copy($rulesFile, $fw . '/conf/rules.php');
    fwAdWriteFile($base . '/docroot/index.php', "<?php echo 'ok';\n");
    fwAdWriteFile($base . '/firewall/conf/admin-whitelist.php', "<?php\nreturn [];\n");

    $options = $liveOptions;
    $options['enabled'] = 1;
    $options['logging'] = 0;
    $options['admin_email'] = '';
    $options['timezone'] = 'UTC';
    $options['clogs_pubkey'] = '';
    $options['ac_rl_on'] = 0;
    $options['fg_enable'] = 0;
    $options['wf_enable'] = 0;
    $options['live_enable'] = 0;
    fwAdWriteFile($fw . '/conf/options.php', "<?php\n\$nfw_options = <<<'EOT'\n" . serialize($options) . "\nEOT;\n");
    fwAdWriteFile($fw . '/conf/rules.php', "<?php\n\$nfw_rules = <<<'EOT'\n" . serialize(firewall_load_rules()) . "\nEOT;\n");

    $defaults = firewall_default_options();
    check(
        'fw default upload limit covers 25 MB Ad Server video limit',
        (int) ($defaults['upload_maxsize'] ?? 0) >= 25 * 1024 * 1024
            && (int) ($liveOptions['upload_maxsize'] ?? 0) >= 25 * 1024 * 1024,
        'default=' . (int) ($defaults['upload_maxsize'] ?? 0) . ' live=' . (int) ($liveOptions['upload_maxsize'] ?? 0)
    );

    $runner = <<<'PHP'
<?php
$base = __DIR__;
$case = json_decode((string) file_get_contents($base . '/case.json'), true);
$_GET = $case['get'] ?? [];
$_POST = $case['post'] ?? [];
$_COOKIE = $case['cookie'] ?? [];
$_FILES = [];
$_REQUEST = array_merge($_GET, $_POST);
foreach (($case['files'] ?? []) as $key => $file) {
    $tmp = (string) ($file['tmp'] ?? '');
    $_FILES[$key] = [
        'name' => (string) ($file['name'] ?? basename($tmp)),
        'type' => (string) ($file['type'] ?? 'application/octet-stream'),
        'tmp_name' => $tmp,
        'size' => (int) ($file['size'] ?? (is_file($tmp) ? filesize($tmp) : 0)),
        'error' => UPLOAD_ERR_OK,
    ];
}
$_SERVER = array_merge($_SERVER, [
    'DOCUMENT_ROOT' => $base . '/docroot',
    'SCRIPT_FILENAME' => $base . '/docroot' . ($case['script_name'] ?? '/index.php'),
    'SCRIPT_NAME' => $case['script_name'] ?? '/index.php',
    'REQUEST_URI' => $case['request_uri'] ?? ($case['script_name'] ?? '/index.php'),
    'REQUEST_METHOD' => $case['method'] ?? 'GET',
    'SERVER_NAME' => 'localhost',
    'HTTP_HOST' => 'localhost',
    'REMOTE_ADDR' => $case['ip'] ?? '203.0.113.5',
    'HTTP_USER_AGENT' => $case['ua'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    'HTTP_ACCEPT' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
    'HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9',
]);
if (!empty($case['referer'])) {
    $_SERVER['HTTP_REFERER'] = (string) $case['referer'];
}
if (isset($case['cf_country'])) {
    $_SERVER['HTTP_CF_IPCOUNTRY'] = (string) $case['cf_country'];
} else {
    unset($_SERVER['HTTP_CF_IPCOUNTRY']);
}
register_shutdown_function(function (): void {
    echo "\nHTTP_CODE=" . (int) http_response_code() . "\n";
});
require $base . '/firewall/firewall.php';
echo "REACHED_TARGET\n";
PHP;
    fwAdWriteFile($base . '/runner.php', $runner);

    $csrf = str_repeat('a1', 32);

    $getPages = [
        ['Advertiser signup page', '/ad-system/register.php'],
        ['Advertiser sign-in page', '/ad-system/login.php'],
        ['Forgot password page', '/ad-system/forgot-password.php'],
        ['Terms page', '/ad-system/terms.php'],
        ['Privacy page', '/ad-system/privacy.php'],
        ['Sidebar ad serve', '/ad-system/serve-ad.php?zone=sidebar'],
        ['Mobile ad serve', '/ad-system/serve-ad.php?zone=mobile'],
        ['Video overlay serve', '/ad-system/serve-ad.php?zone=video&overlay=1'],
        ['Ad click redirect', '/ad-system/click-ad.php?id=42'],
        ['Advertiser dashboard', '/ad-system/dashboard.php'],
        ['Advertiser reports', '/ad-system/reports.php?range=30'],
        ['Advertiser ad list', '/ad-system/ads.php?status=active&q=spring'],
        ['Advertiser ad view', '/ad-system/ad.php?id=42&saved=1'],
        ['Advertiser account', '/ad-system/account.php'],
        ['Advertiser add funds', '/ad-system/top-up.php?canceled=1'],
        ['Top-up return page', '/ad-system/top-up-success.php?session_id=cs_test_abc123'],
        ['Password reset page', '/ad-system/reset-password.php?token=abc123def456'],
        ['Cron URL', '/ad-system/cron.php?key=test-key'],
        ['Edit ad page', '/ad-system/edit-ad.php?id=42'],
        ['Receipt page', '/ad-system/receipt.php?id=1'],
        ['Export stats page', '/ad-system/export-ad-stats.php'],
        ['Installer or updater page', '/ad-system/install.php'],
        ['Admin ads page', '/ad-system/admin-ads.php'],
        ['Admin users page', '/ad-system/admin-users.php?q=advertiser'],
        ['Admin user page', '/ad-system/admin-user.php?id=1'],
        ['Admin overview page', '/ad-system/admin-overview.php'],
        ['Admin billing page', '/ad-system/admin-billing.php'],
        ['Admin pricing page', '/ad-system/admin-pricing.php'],
        ['Admin health page', '/ad-system/admin-health.php'],
        ['Admin audit page', '/ad-system/admin-audit.php'],
    ];
    foreach ($getPages as [$label, $path]) {
        fwAdAllow($base, $label, ['script_name' => strtok($path, '?'), 'request_uri' => $path]);
    }

    fwAdAllow($base, 'signup POST with website URL, plus email and strong password', [
        'script_name' => '/ad-system/register.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/register.php',
        'post' => [
            'csrf' => $csrf,
            'display_name' => 'Smith & Sons Market',
            'email' => 'advertiser+spring@example.com',
            'website_url' => 'https://www.example.co.uk/?utm_source=fm-cms&utm_medium=referral',
            'password' => 'Str0ng!Pass#2026',
            'confirm_password' => 'Str0ng!Pass#2026',
        ],
    ]);

    fwAdAllow($base, 'sign-in POST', [
        'script_name' => '/ad-system/login.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/login.php',
        'post' => [
            'csrf' => $csrf,
            'email' => 'advertiser+spring@example.com',
            'password' => 'Str0ng!Pass#2026',
        ],
    ]);

    fwAdAllow($base, 'forgot password POST', [
        'script_name' => '/ad-system/forgot-password.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/forgot-password.php',
        'post' => ['csrf' => $csrf, 'email' => 'advertiser+spring@example.com'],
    ]);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zs1sAAAAASUVORK5CYII=');
    $imagePath = $base . '/uploads/banner.png';
    file_put_contents($imagePath, $png);
    $mp4Path = $base . '/uploads/promo.mp4';
    file_put_contents($mp4Path, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat("\0", 128));
    $expires = date('Y-m-d', strtotime('+30 days'));
    $adFields = [
        'csrf' => $csrf,
        'ad_type' => 'image',
        'name' => 'Spring Sale 2026',
        'zone' => 'sidebar',
        'destination_url' => 'https://shop.example.com/landing?utm_source=fm-cms&utm_campaign=spring#offer',
        'alt_text' => "Spring sale — 20% off Bob's Market",
        'daily_budget' => '25.00',
        'total_budget' => '500.00',
        'expires_at' => $expires,
        'target_states' => ['US-CA', 'US-NY'],
    ];

    fwAdAllow($base, 'create image ad POST with upload and destination URL', [
        'script_name' => '/ad-system/create-ad.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/create-ad.php',
        'post' => $adFields,
        'files' => ['image' => ['name' => 'banner.png', 'type' => 'image/png', 'tmp' => $imagePath]],
    ]);

    $videoFields = $adFields;
    $videoFields['ad_type'] = 'video';
    $videoFields['zone'] = 'video';
    $videoFields['name'] = 'Summer Video 2026';
    $videoFields['alt_text'] = 'Summer video ad';
    fwAdAllow($base, 'create 24 MB video ad POST (below Ad Server 25 MB limit)', [
        'script_name' => '/ad-system/create-ad.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/create-ad.php',
        'post' => $videoFields,
        'files' => ['video' => ['name' => 'promo.mp4', 'type' => 'video/mp4', 'tmp' => $mp4Path, 'size' => 24 * 1024 * 1024]],
    ]);

    $editFields = $adFields;
    $editFields['ad_type'] = 'image';
    fwAdAllow($base, 'edit image ad POST with optional upload', [
        'script_name' => '/ad-system/edit-ad.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/edit-ad.php?id=42',
        'post' => $editFields,
        'files' => ['image' => ['name' => 'banner.png', 'type' => 'image/png', 'tmp' => $imagePath]],
    ]);

    fwAdAllow($base, 'account profile update POST', [
        'script_name' => '/ad-system/account.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/account.php',
        'post' => [
            'form' => 'profile',
            'csrf' => $csrf,
            'display_name' => 'Smith & Sons Market',
            'website_url' => 'https://www.example.co.uk/',
            'weekly_summary_enabled' => '1',
        ],
    ]);

    fwAdAllow($base, 'account password change POST', [
        'script_name' => '/ad-system/account.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/account.php',
        'post' => [
            'form' => 'password',
            'csrf' => $csrf,
            'current_password' => 'Str0ng!Pass#2026',
            'new_password' => 'N3w!Pass#2026Secure',
            'confirm_password' => 'N3w!Pass#2026Secure',
        ],
    ]);

    fwAdAllow($base, 'wallet top-up POST', [
        'script_name' => '/ad-system/top-up.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/top-up.php',
        'post' => ['csrf' => $csrf, 'amount_cents' => '2500'],
    ]);

    fwAdAllow($base, 'delete ad POST', [
        'script_name' => '/ad-system/delete-ad.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/ads.php',
        'post' => ['csrf' => $csrf, 'ad_id' => '42'],
    ]);

    fwAdAllow($base, 'account auto top-up save POST', [
        'script_name' => '/ad-system/account.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/account.php',
        'post' => ['form' => 'auto_reload_save', 'csrf' => $csrf, 'amount_cents' => '2500'],
    ]);

    fwAdAllow($base, 'reset password POST', [
        'script_name' => '/ad-system/reset-password.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/reset-password.php?token=abc123def456',
        'post' => [
            'token' => 'abc123def456',
            'csrf' => $csrf,
            'password' => 'N3w!Pass#2026Secure',
            'confirm_password' => 'N3w!Pass#2026Secure',
        ],
    ]);

    fwAdAllow($base, 'sign out POST', [
        'script_name' => '/ad-system/logout.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/dashboard.php',
        'post' => ['csrf' => $csrf],
    ]);

    // Sanity check: a real directory traversal attack on an ad endpoint must still block.
    $attack = fwAdRunEngine($base, [
        'script_name' => '/ad-system/serve-ad.php',
        'request_uri' => '/ad-system/serve-ad.php?zone=sidebar&file=../../../../etc/passwd',
        'get' => ['zone' => 'sidebar', 'file' => '../../../../etc/passwd'],
    ]);
    check('fw ad flow blocks directory traversal attack', $attack['blocked'], $attack['out']);

    // Optional controls on: IP allow/block lists, geolocation and rate limits.
    $writeAdOptions = static function (array $overrides) use ($fw, $options): void {
        $next = array_replace($options, $overrides);
        fwAdWriteFile($fw . '/conf/options.php', "<?php\n\$nfw_options = <<<'EOT'\n" . serialize($next) . "\nEOT;\n");
    };
    fwAdClearCache($base);
    $writeAdOptions([
        'ac_allow_ip' => 1,
        'ac_allow_ip_list' => "198.51.100.0/24\n2001:db8::/32",
        'ac_block_ip' => 1,
        'ac_block_ip_list' => "192.0.2.0/24\n2001:db9::/32",
        'ac_geoip' => 1,
        'ac_geoip_cn' => "XX\nZZ",
        'ac_geoip_var' => 'HTTP_CF_IPCOUNTRY',
        'ac_rl_on' => 1,
        'ac_rl_conn' => 50,
        'ac_rl_intv' => 10,
        'ac_rl_time' => 30,
    ]);
    fwAdAllow($base, 'with IP/geo/rate controls on: register page', [
        'script_name' => '/ad-system/register.php',
        'cf_country' => 'US',
    ]);
    fwAdAllow($base, 'with IP/geo/rate controls on: signup POST', [
        'script_name' => '/ad-system/register.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/register.php',
        'cf_country' => 'US',
        'post' => [
            'csrf' => $csrf,
            'display_name' => 'Smith & Sons Market',
            'email' => 'advertiser+spring@example.com',
            'website_url' => 'https://www.example.co.uk/?utm_source=fm-cms&utm_medium=referral',
            'password' => 'Str0ng!Pass#2026',
            'confirm_password' => 'Str0ng!Pass#2026',
        ],
    ]);
    fwAdAllow($base, 'with IP/geo/rate controls on: sign-in POST', [
        'script_name' => '/ad-system/login.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/login.php',
        'cf_country' => 'US',
        'post' => ['csrf' => $csrf, 'email' => 'advertiser+spring@example.com', 'password' => 'Str0ng!Pass#2026'],
    ]);
    fwAdAllow($base, 'with IP/geo/rate controls on: create image ad POST', [
        'script_name' => '/ad-system/create-ad.php',
        'method' => 'POST',
        'referer' => 'http://localhost/FM-CMS/ad-system/create-ad.php',
        'cf_country' => 'US',
        'post' => $adFields,
        'files' => ['image' => ['name' => 'banner.png', 'type' => 'image/png', 'tmp' => $imagePath]],
    ]);
    fwAdAllow($base, 'with IP/geo/rate controls on: ad serve', [
        'script_name' => '/ad-system/serve-ad.php',
        'request_uri' => '/ad-system/serve-ad.php?zone=sidebar',
        'get' => ['zone' => 'sidebar'],
        'cf_country' => 'US',
    ]);
    fwAdAllow($base, 'with IP/geo/rate controls on: ad click', [
        'script_name' => '/ad-system/click-ad.php',
        'request_uri' => '/ad-system/click-ad.php?id=42',
        'get' => ['id' => '42'],
        'cf_country' => 'US',
    ]);
    fwAdAllow($base, 'with IP/geo/rate controls on: account page without country header', [
        'script_name' => '/ad-system/account.php',
    ]);

    $blockedIp = fwAdRunEngine($base, [
        'ip' => '192.0.2.55',
        'script_name' => '/ad-system/serve-ad.php',
        'request_uri' => '/ad-system/serve-ad.php?zone=sidebar',
        'get' => ['zone' => 'sidebar'],
        'cf_country' => 'US',
    ]);
    check('fw ad optional control blocks an IP on the block list', $blockedIp['blocked'], $blockedIp['out']);
    $blockedCountry = fwAdRunEngine($base, [
        'script_name' => '/ad-system/serve-ad.php',
        'request_uri' => '/ad-system/serve-ad.php?zone=sidebar',
        'get' => ['zone' => 'sidebar'],
        'cf_country' => 'XX',
    ]);
    check('fw ad optional control blocks a country on the geo block list', $blockedCountry['blocked'], $blockedCountry['out']);
    $allowedIp = fwAdRunEngine($base, [
        'ip' => '198.51.100.25',
        'script_name' => '/ad-system/serve-ad.php',
        'request_uri' => '/ad-system/serve-ad.php?zone=sidebar',
        'get' => ['zone' => 'sidebar'],
        'cf_country' => 'US',
    ]);
    check('fw ad optional control allows an IP on the allow list', $allowedIp['reached'], $allowedIp['out']);

    // Rate limit: two requests under the threshold pass; the third is blocked.
    fwAdClearCache($base);
    $writeAdOptions([
        'ac_allow_ip' => 0,
        'ac_block_ip' => 0,
        'ac_geoip' => 0,
        'ac_rl_on' => 1,
        'ac_rl_conn' => 2,
        'ac_rl_intv' => 10,
        'ac_rl_time' => 30,
    ]);
    $rlCase = [
        'ip' => '203.0.113.77',
        'script_name' => '/ad-system/serve-ad.php',
        'request_uri' => '/ad-system/serve-ad.php?zone=sidebar',
        'get' => ['zone' => 'sidebar'],
    ];
    $rl1 = fwAdRunEngine($base, $rlCase);
    $rl2 = fwAdRunEngine($base, $rlCase);
    $rl3 = fwAdRunEngine($base, $rlCase);
    check('fw ad rate limit allows normal ad requests under the threshold', $rl1['reached'] && $rl2['reached'], $rl1['out'] . $rl2['out']);
    check('fw ad rate limit blocks a request over the threshold', $rl3['blocked'], $rl3['out']);
    fwAdClearCache($base);

    fwAdRemoveDir($base);
}

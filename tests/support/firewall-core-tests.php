<?php
/**
 * Family Market CMS - Core firewall checks.
 * Uses temporary copies of the firewall engine and helper. Live config is not changed.
 */
declare(strict_types=1);

function fwCoreRemoveDir(string $dir): void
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

function fwCoreRunPhp(string $script, string $cwd = ''): array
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

function fwCoreMinimalRules(): array
{
    return [
        1 => [
            'why' => 'Core test disabled rule',
            'lev' => 3,
            'ena' => 0,
            'cha' => [1 => ['whe' => 'GET', 'wha' => 'nevermatch', 'ope' => 5, 'nor' => 1]],
        ],
    ];
}

function fwCoreWriteOptionsFile(string $file, array $options): void
{
    file_put_contents($file, "<?php\n\$nfw_options = <<<'EOT'\n" . serialize($options) . "\nEOT;\n");
}

function fwCoreWriteRulesFile(string $file, array $rules): void
{
    file_put_contents($file, "<?php\n\$nfw_rules = <<<'EOT'\n" . serialize($rules) . "\nEOT;\n");
}

function fwCoreRunHelperTests(string $base): void
{
    $project = $base . '/project';
    @mkdir($project . '/includes', 0777, true);
    @mkdir($project . '/firewall/conf', 0777, true);
    @mkdir($project . '/firewall/nfwlog/cache', 0777, true);
    @mkdir($base . '/docroot', 0777, true);
    @mkdir($base . '/data', 0777, true);
    copy(dirname(__DIR__, 2) . '/includes/firewall.php', $project . '/includes/firewall.php');
    file_put_contents($project . '/firewall/firewall.php', "<?php\n// test engine placeholder\n");

    $script = <<<'PHP'
<?php
require __DIR__ . '/includes/firewall.php';
$results = [];
$t = function (string $name, bool $ok, string $detail = '') use (&$results): void {
    $results[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
};
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__) . '/docroot';
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';

$t('fw ip validation accepts IPv4 and IPv6', firewall_ip_valid('192.0.2.1') && firewall_ip_valid('::1'));
$t('fw ip validation accepts CIDR', firewall_ip_valid('10.0.0.0/8') && firewall_ip_valid('2001:db8::/32'));
$t('fw ip validation rejects invalid entries', !firewall_ip_valid('999.1.1.1') && !firewall_ip_valid('10.0.0.0/33') && !firewall_ip_valid(''));

$default = firewall_default_options();
$default['enabled'] = 1;
$oRes = firewall_save_options($default);
$rRes = firewall_save_rules([
    1 => ['why' => 'test', 'lev' => 3, 'ena' => 0, 'cha' => [1 => ['whe' => 'GET', 'wha' => 'nevermatch', 'ope' => 5, 'nor' => 1]]],
]);
$t('fw helper can write options and rules', $oRes === '' && $rRes === '' && firewall_installed(), $oRes . ' ' . $rRes);
$t('fw empty whitelist is rejected', firewall_save_admin_whitelist([]) !== '');
$wlRes = firewall_save_admin_whitelist(['192.0.2.10', '10.0.0.0/8', '2001:db8::/32']);
$wl = firewall_admin_whitelist();
$t('fw whitelist save and load keeps valid entries', $wlRes === '' && $wl === ['192.0.2.10', '10.0.0.0/8', '2001:db8::/32'], $wlRes);
$t('fw whitelist IPv4 exact and CIDR checks', firewall_ip_in_list('192.0.2.10', $wl) && firewall_ip_in_list('10.1.2.3', $wl) && !firewall_ip_in_list('11.0.0.1', $wl));
$t('fw whitelist IPv6 CIDR check', firewall_ip_in_list('2001:db8::1', $wl) && !firewall_ip_in_list('2001:db9::1', $wl));
$t('fw invalid whitelist entry is rejected', firewall_save_admin_whitelist(['192.0.2.10', 'not-an-ip']) !== '');

$export = firewall_export_settings_data();
$t('fw export includes options, rules and whitelist', ($export['format'] ?? '') === 'fm-cms-firewall-settings' && ($export['version'] ?? 0) === 1 && isset($export['options'], $export['rules'], $export['admin_whitelist']));
$validated = firewall_validate_import_data((string) json_encode($export));
$t('fw export JSON validates for import', is_array($validated));
$t('fw invalid JSON import is rejected', is_string(firewall_validate_import_data('{bad-json')));
$t('fw wrong format import is rejected', is_string(firewall_validate_import_data((string) json_encode(['format' => 'other']))));
$t('fw unsupported version import is rejected', is_string(firewall_validate_import_data((string) json_encode(['format' => 'fm-cms-firewall-settings', 'version' => 99, 'options' => []]))));
$t('fw missing options import is rejected', is_string(firewall_validate_import_data((string) json_encode(['format' => 'fm-cms-firewall-settings', 'version' => 1]))));

$changed = firewall_load_options();
$changed['enabled'] = 0;
$changed['wf_keywords'] = 'changed-by-test';
firewall_save_options($changed);
$impRes = firewall_import_settings($export, ['username' => 'cmsadmin', 'password_hash' => '$2y$testhash']);
$after = firewall_load_options();
$t('fw import restores options and rules', $impRes === '' && (int) ($after['enabled'] ?? 0) === 1 && ($after['wf_keywords'] ?? '') === ($export['options']['wf_keywords'] ?? ''), $impRes);
$t('fw import uses current CMS admin login', ($after['admin_name'] ?? '') === 'cmsadmin' && ($after['admin_pass'] ?? '') === '$2y$testhash');
$t('fw import adds current IP to whitelist', firewall_ip_in_list('198.51.100.7', firewall_admin_whitelist()));

$bad = $export;
$bad['admin_whitelist'] = ['not-an-ip'];
$badData = firewall_validate_import_data((string) json_encode($bad));
$t('fw invalid whitelist import fails before writing', is_array($badData) ? firewall_import_settings($badData) !== '' : false);
$keep = firewall_load_options();
$keep['wf_keywords'] = 'keepme';
firewall_save_options($keep);
$t('fw failed import keeps existing options', firewall_import_settings($badData) !== '' && (firewall_load_options()['wf_keywords'] ?? '') === 'keepme');

$health = firewall_health_checks();
$labels = array_column($health, 'label');
$healthShape = count($health) >= 7;
foreach ($health as $item) {
    $healthShape = $healthShape && isset($item['label'], $item['ok'], $item['detail']) && is_bool($item['ok']);
}
$t('fw health checks return structured items', $healthShape && in_array('PHP version', $labels, true) && in_array('ModSecurity', $labels, true) && in_array('Secret file permissions', $labels, true), implode(', ', $labels));
$ipItem = null;
foreach ($health as $item) {
    if ($item['label'] === 'Current IP in administrator whitelist') {
        $ipItem = $item;
    }
}
$t('fw health check sees current IP whitelisted', is_array($ipItem) && $ipItem['ok'] === true);
$t('fw permission hardening runs without error', is_string(firewall_harden_permissions()));

file_put_contents(firewall_loader_file_htaccess(), "# preexisting rule\n");
$h1 = firewall_install_htaccess();
$ht = (string) @file_get_contents(firewall_loader_file_htaccess());
$t('fw htaccess install adds block and keeps existing rules', $h1 === '' && str_contains($ht, '# BEGIN FM CMS Firewall') && str_contains($ht, '# preexisting rule') && is_file(firewall_loader_guard_file()), $h1);
$t('fw htaccess install leaves no user.ini loader', !is_file(firewall_loader_file_userini()));
$t('fw SAPI warning flags htaccess on FPM', str_contains(firewall_loader_sapi_warning('fpm-fcgi'), '.htaccess') && str_contains(firewall_loader_sapi_warning('fpm-fcgi'), 'HTTP 500'));
$t('fw SAPI warning accepts htaccess on Apache module', firewall_loader_sapi_warning('apache2handler') === '');

$h2 = firewall_install_userini();
$ui = (string) @file_get_contents(firewall_loader_file_userini());
$htAfter = (string) @file_get_contents(firewall_loader_file_htaccess());
$t('fw user.ini install adds block and removes htaccess loader', $h2 === '' && str_contains($ui, '; BEGIN FM CMS Firewall') && !str_contains($htAfter, '# BEGIN FM CMS Firewall') && str_contains($htAfter, '# preexisting rule') && is_file(firewall_loader_guard_file()), $h2);
$t('fw SAPI warning flags user.ini on mod_php', str_contains(firewall_loader_sapi_warning('apache2handler'), '.user.ini') && str_contains(firewall_loader_sapi_warning('apache2handler'), 'mod_php'));
$t('fw SAPI warning accepts user.ini on FPM', firewall_loader_sapi_warning('fpm-fcgi') === '');
firewall_write_managed_block(firewall_loader_file_htaccess(), firewall_htaccess_block(), '# BEGIN FM CMS Firewall', '# END FM CMS Firewall');
$t('fw SAPI warning flags both loaders', str_contains(firewall_loader_sapi_warning('apache2handler'), 'Both .htaccess and .user.ini'));
firewall_remove_htaccess();
$r1 = firewall_remove_userini();
$t('fw loader removal cleans guard and keeps htaccess base', $r1 === '' && !is_file(firewall_loader_file_userini()) && !is_file(firewall_loader_guard_file()) && str_contains((string) @file_get_contents(firewall_loader_file_htaccess()), '# preexisting rule'), $r1);

echo json_encode($results);
PHP;
    file_put_contents($project . '/helper_runner.php', $script);
    $run = fwCoreRunPhp($project . '/helper_runner.php', $project);
    if ($run['code'] !== 0) {
        check('fw helper test runner completed', false, trim($run['output']));
        return;
    }
    $results = json_decode($run['output'], true);
    if (!is_array($results)) {
        check('fw helper tests return JSON', false, trim($run['output']));
        return;
    }
    foreach ($results as $result) {
        check((string) ($result['name'] ?? 'fw helper check'), !empty($result['ok']), (string) ($result['detail'] ?? ''));
    }
}

function fwCoreEngineOptions(string $base, array $overrides): void
{
    $options = array_replace(firewall_default_options(), [
        'enabled' => 1,
        'logging' => 1,
        'log_rotate' => 0,
        'timezone' => 'UTC',
        'admin_wl' => 1,
        'admin_email' => '',
        'scan_protocol' => 3,
        'ban_ip' => 0,
        'request_method' => 0,
        'no_host_ip' => 0,
        'referer_post' => 0,
        'fg_enable' => 0,
        'wf_enable' => 0,
        'live_enable' => 0,
        'ac_bl_url' => 0,
        'ac_wl_url' => 0,
        'ac_block_ip' => 0,
        'ac_allow_ip' => 0,
        'ac_geoip' => 0,
        'ac_rl_on' => 0,
        'ac_bl_bot' => 'badbot',
        'ac_bl_input' => '',
        'clogs_pubkey' => '',
    ], $overrides);
    fwCoreWriteOptionsFile($base . '/firewall/conf/options.php', $options);
}

function fwCoreEngineWhitelist(string $base, array $ips): void
{
    file_put_contents($base . '/firewall/conf/admin-whitelist.php', "<?php\nreturn " . var_export($ips, true) . ";\n");
}

function fwCoreRunEngine(string $base, array $case): array
{
    file_put_contents($base . '/case.json', json_encode($case));
    $run = fwCoreRunPhp($base . '/runner.php', $base);
    $out = $run['output'];
    return [
        'out' => $out,
        'code' => $run['code'],
        'reached' => str_contains($out, 'REACHED_TARGET'),
        'blocked' => !str_contains($out, 'REACHED_TARGET') && (str_contains($out, 'cannot be processed') || str_contains($out, 'HTTP_CODE=403')),
    ];
}

function fwCoreClearLogs(string $base): void
{
    foreach ((array) glob($base . '/firewall/nfwlog/firewall_*.php') as $file) {
        @unlink($file);
    }
    foreach ((array) glob($base . '/firewall/nfwlog/cache/*.php') as $file) {
        @unlink($file);
    }
}

function fwCoreReadLogs(string $base): string
{
    $text = '';
    foreach ((array) glob($base . '/firewall/nfwlog/firewall_*.php') as $file) {
        $text .= (string) @file_get_contents($file);
    }
    return $text;
}

function fwCoreRunEngineTests(string $base): void
{
    $fw = $base . '/firewall';
    @mkdir($fw . '/conf', 0777, true);
    @mkdir($fw . '/nfwlog/cache', 0777, true);
    @mkdir($fw . '/lib', 0777, true);
    @mkdir($base . '/docroot', 0777, true);
    @mkdir($base . '/data', 0777, true);
    $src = dirname(__DIR__, 2) . '/firewall';
    copy($src . '/firewall.php', $fw . '/firewall.php');
    copy($src . '/ping.php', $fw . '/ping.php');
    copy($src . '/lib/fw_centlog.php', $fw . '/lib/fw_centlog.php');
    file_put_contents($base . '/docroot/index.php', "<?php echo 'index';\n");
    fwCoreWriteRulesFile($fw . '/conf/rules.php', fwCoreMinimalRules());

    $runner = <<<'PHP'
<?php
$base = __DIR__;
$case = json_decode((string) file_get_contents($base . '/case.json'), true);
$_GET = [];
$_POST = [];
$_COOKIE = [];
$_FILES = [];
$_SERVER = array_merge($_SERVER, [
    'DOCUMENT_ROOT' => $base . '/docroot',
    'SCRIPT_FILENAME' => $base . '/docroot/' . ($case['script_file'] ?? 'index.php'),
    'SCRIPT_NAME' => $case['script_name'] ?? '/index.php',
    'REQUEST_URI' => $case['request_uri'] ?? ($case['script_name'] ?? '/index.php'),
    'REQUEST_METHOD' => $case['method'] ?? 'GET',
    'SERVER_NAME' => 'localhost',
    'HTTP_HOST' => 'localhost',
    'REMOTE_ADDR' => $case['ip'] ?? '203.0.113.5',
    'HTTP_USER_AGENT' => $case['ua'] ?? 'Mozilla/5.0 CoreTest',
]);
$_GET = $case['get'] ?? [];
$_POST = $case['post'] ?? [];
$_COOKIE = $case['cookie'] ?? [];
$_REQUEST = array_merge($_GET, $_POST);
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
if (!empty($case['body'])) {
    echo (string) $case['body'];
}
PHP;
    file_put_contents($base . '/runner.php', $runner);

    // Whitelist bypasses URL block.
    fwCoreEngineWhitelist($base, ['203.0.113.5']);
    fwCoreEngineOptions($base, ['ac_bl_url' => 1, 'ac_bl_url_list' => 'blocked-path']);
    $r = fwCoreRunEngine($base, ['request_uri' => '/blocked-path']);
    check('fw engine administrator whitelist allows blocked URL', $r['reached'], $r['out']);

    fwCoreEngineWhitelist($base, []);

    // URL controls.
    fwCoreEngineOptions($base, ['ac_bl_url' => 1, 'ac_bl_url_list' => 'blocked-path']);
    $r = fwCoreRunEngine($base, ['request_uri' => '/blocked-path']);
    check('fw engine URL block list blocks matching URL', $r['blocked'], $r['out']);
    $r = fwCoreRunEngine($base, ['request_uri' => '/normal-path']);
    check('fw engine URL block list allows normal URL', $r['reached'], $r['out']);
    fwCoreEngineOptions($base, ['ac_wl_url' => 1, 'ac_wl_url_list' => 'safe-path', 'ac_bl_url' => 1, 'ac_bl_url_list' => 'blocked-path']);
    $r = fwCoreRunEngine($base, ['request_uri' => '/safe-path']);
    check('fw engine URL allow list wins before block list', $r['reached'], $r['out']);

    // IP controls.
    fwCoreEngineOptions($base, ['ac_block_ip' => 1, 'ac_block_ip_list' => '203.0.113.5']);
    $r = fwCoreRunEngine($base, []);
    check('fw engine blocked IP list blocks matching IP', $r['blocked'], $r['out']);
    fwCoreEngineOptions($base, ['ac_allow_ip' => 1, 'ac_allow_ip_list' => '203.0.113.5', 'ac_block_ip' => 1, 'ac_block_ip_list' => '203.0.113.5']);
    $r = fwCoreRunEngine($base, []);
    check('fw engine allowed IP list wins before block list', $r['reached'], $r['out']);

    // Bot controls.
    fwCoreEngineOptions($base, ['ac_bl_bot' => 'badbot|sqlmap']);
    $r = fwCoreRunEngine($base, ['ua' => 'BadBot/1.0']);
    check('fw engine bot block list blocks matching user-agent', $r['blocked'], $r['out']);
    $r = fwCoreRunEngine($base, ['ua' => 'Mozilla/5.0 Normal']);
    check('fw engine bot block list allows normal user-agent', $r['reached'], $r['out']);

    // Blocked input controls.
    fwCoreEngineOptions($base, ['ac_bl_input' => 'GET:secret']);
    $r = fwCoreRunEngine($base, ['get' => ['secret' => '1']]);
    check('fw engine blocked input list blocks matching parameter', $r['blocked'], $r['out']);
    $r = fwCoreRunEngine($base, ['get' => ['other' => '1']]);
    check('fw engine blocked input list allows other parameter', $r['reached'], $r['out']);

    // Geo controls.
    fwCoreEngineOptions($base, ['ac_geoip' => 1, 'ac_geoip_cn' => 'XX', 'ac_geoip_var' => 'HTTP_CF_IPCOUNTRY']);
    $r = fwCoreRunEngine($base, ['cf_country' => 'XX']);
    check('fw engine geolocation block list blocks matching country', $r['blocked'], $r['out']);
    $r = fwCoreRunEngine($base, ['cf_country' => 'US']);
    check('fw engine geolocation block list allows other country', $r['reached'], $r['out']);

    // Rate limit controls.
    fwCoreClearLogs($base);
    fwCoreEngineOptions($base, ['ac_rl_on' => 1, 'ac_rl_conn' => 2, 'ac_rl_intv' => 10, 'ac_rl_time' => 30]);
    $r1 = fwCoreRunEngine($base, []);
    $r2 = fwCoreRunEngine($base, []);
    $r3 = fwCoreRunEngine($base, []);
    check('fw engine rate limit allows requests under threshold', $r1['reached'] && $r2['reached'], $r1['out'] . $r2['out']);
    check('fw engine rate limit blocks request over threshold', $r3['blocked'], $r3['out']);
    fwCoreClearLogs($base);

    // File Guard.
    file_put_contents($base . '/docroot/recent.php', "<?php echo 'recent';\n");
    @touch($base . '/docroot/recent.php', time());
    fwCoreEngineOptions($base, ['fg_enable' => 1, 'fg_mtime' => 10]);
    $r = fwCoreRunEngine($base, ['script_file' => 'recent.php', 'script_name' => '/recent.php', 'request_uri' => '/recent.php']);
    $log = fwCoreReadLogs($base);
    check('fw engine File Guard logs recent PHP script without block', $r['reached'] && str_contains($log, 'File Guard: recently modified or created PHP script accessed'), $r['out'] . ' | ' . $log);
    fwCoreClearLogs($base);

    // Web Filter.
    fwCoreEngineOptions($base, ['wf_enable' => 1, 'wf_keywords' => 'secretkeyword', 'wf_case' => 0, 'wf_alert' => 30, 'wf_attach' => 0]);
    $r = fwCoreRunEngine($base, ['body' => 'Hello secretkeyword world']);
    $log = fwCoreReadLogs($base);
    check('fw engine Web Filter logs keyword and returns page', $r['reached'] && str_contains($r['out'], 'secretkeyword') && str_contains($log, 'Web Filter: keyword found in HTML output'), $r['out'] . ' | ' . $log);
    fwCoreClearLogs($base);

    // Signed admin bypass cookie.
    $secret = bin2hex(random_bytes(32));
    file_put_contents($base . '/data/firewall-bypass.key', $secret . "\n");
    $sid = 'testadmin123';
    $exp = time() + 3600;
    $validCookie = $exp . '|' . hash_hmac('sha256', $sid . '|' . $exp, $secret);
    fwCoreEngineOptions($base, ['ac_bl_url' => 1, 'ac_bl_url_list' => 'admin']);
    $adminCase = [
        'script_name' => '/admin/index.php',
        'request_uri' => '/admin/index.php',
        'cookie' => ['fmcms_admin' => $sid, 'fmcms_fw_bypass' => $validCookie],
    ];
    $r = fwCoreRunEngine($base, $adminCase);
    check('fw engine valid signed admin bypass cookie allows blocked admin URL', $r['reached'], $r['out']);
    $adminCase['cookie']['fmcms_fw_bypass'] = $exp . '|' . str_repeat('a', 64);
    $r = fwCoreRunEngine($base, $adminCase);
    check('fw engine tampered admin bypass cookie is blocked', $r['blocked'], $r['out']);
    @unlink($base . '/data/firewall-bypass.key');

    // Centralized Logging receiver.
    $secretKey = 'test-secret-key-12345678901234567890';
    $pub = sha1($secretKey) . ':*';
    fwCoreEngineOptions($base, ['clogs_pubkey' => $pub, 'timezone' => 'UTC']);
    $logFile = $fw . '/nfwlog/firewall_' . gmdate('Y-m') . '.php';
    file_put_contents($logFile, "<?php exit; ?>\n[test-log-line]\n");
    $r = fwCoreRunEngine($base, ['post' => ['clogs_req' => 'wrong-key']]);
    check('fw centlog rejects wrong key with HTTP 406', !$r['reached'] && str_contains($r['out'], 'HTTP_CODE=406'), $r['out']);
    $r = fwCoreRunEngine($base, ['post' => ['clogs_req' => '']]);
    check('fw centlog rejects empty key with HTTP 406', !$r['reached'] && str_contains($r['out'], 'HTTP_CODE=406'), $r['out']);
    $r = fwCoreRunEngine($base, ['post' => ['clogs_req' => $secretKey]]);
    check('fw centlog returns log payload for correct key', str_contains($r['out'], '0:~*~:') && str_contains($r['out'], 'HTTP_CODE=200'), $r['out']);
    @unlink($logFile);
}

function runFirewallCoreTests(): void
{
    $base = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-fw-core-test-' . bin2hex(random_bytes(6));
    @mkdir($base, 0777, true);
    fwCoreRunHelperTests($base . '/helper');
    fwCoreRunEngineTests($base . '/engine');
    fwCoreRemoveDir($base);
}

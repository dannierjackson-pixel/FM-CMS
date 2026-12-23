<?php
/**
 * FM CMS Firewall integration helper.
 * Connects the GPL derivative of NinjaFirewall to the FM CMS admin area.
 */

function firewall_root(): string {
    return dirname(__DIR__) . '/firewall';
}

function firewall_conf_file(string $name): string {
    return firewall_root() . '/conf/' . $name;
}

function firewall_installed(): bool {
    return is_file(firewall_conf_file('options.php')) && is_file(firewall_conf_file('rules.php'));
}

function firewall_load_options(): ?array {
    $file = firewall_conf_file('options.php');
    if (!is_file($file)) {
        return null;
    }
    // Read the serialized payload without including options.php here. The
    // firewall engine uses include_once for the same file on the next request
    // path in tests and must still receive the options.
    $raw = (string) @file_get_contents($file);
    if (preg_match('/<<<\'EOT\'\r?\n(.*?)\r?\nEOT;/s', $raw, $m)) {
        $payload = rtrim($m[1], "\r\n");
        $data = @unserialize($payload);
        return is_array($data) ? $data : null;
    }
    $nfw_options = null;
    include $file;
    if (!is_string($nfw_options)) {
        return null;
    }
    $data = @unserialize($nfw_options);
    return is_array($data) ? $data : null;
}

function firewall_save_options(array $options): string {
    $file = firewall_conf_file('options.php');
    $data = "<?php\n\$nfw_options = <<<'EOT'\n" . serialize($options) . "\nEOT;\n";
    if (@file_put_contents($file, $data, LOCK_EX) === false) {
        return 'Cannot write ' . $file;
    }
    @chmod($file, 0600);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    return '';
}

function firewall_load_rules(): ?array {
    $file = firewall_conf_file('rules.php');
    if (!is_file($file)) {
        return null;
    }
    $raw = (string) @file_get_contents($file);
    if (preg_match('/<<<\'EOT\'\r?\n(.*?)\r?\nEOT;/s', $raw, $m)) {
        $data = @unserialize(rtrim($m[1], "\r\n"));
        return is_array($data) ? $data : null;
    }
    return null;
}

function firewall_save_rules(array $rules): string {
    $file = firewall_conf_file('rules.php');
    $data = "<?php\n\$nfw_rules = <<<'EOT'\n" . serialize($rules) . "\nEOT;\n";
    if (@file_put_contents($file, $data, LOCK_EX) === false) {
        return 'Cannot write the firewall rules file.';
    }
    @chmod($file, 0600);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    return '';
}

function firewall_current_ip(): string {
    if (function_exists('cms_client_ip')) {
        return cms_client_ip();
    }
    return trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}

function firewall_ip_valid(string $entry): bool {
    $entry = trim($entry);
    if ($entry === '') {
        return false;
    }
    if (strpos($entry, '/') !== false) {
        [$subnet, $bits] = explode('/', $entry, 2);
        if (!preg_match('/^\d+$/', $bits)) {
            return false;
        }
        $bin = @inet_pton(trim($subnet));
        if ($bin === false) {
            return false;
        }
        $bits = (int) $bits;
        return $bits >= 0 && $bits <= strlen($bin) * 8;
    }
    return filter_var($entry, FILTER_VALIDATE_IP) !== false;
}

function firewall_admin_whitelist(): array {
    $file = firewall_conf_file('admin-whitelist.php');
    if (!is_file($file)) {
        return [];
    }
    $list = @include $file;
    if (!is_array($list)) {
        return [];
    }
    $out = [];
    foreach ($list as $entry) {
        if (is_string($entry) && firewall_ip_valid($entry)) {
            $out[] = trim($entry);
        }
    }
    return array_values(array_unique($out));
}

function firewall_save_admin_whitelist(array $list): string {
    $clean = [];
    foreach ($list as $entry) {
        $entry = trim((string) $entry);
        if ($entry === '') {
            continue;
        }
        if (!firewall_ip_valid($entry)) {
            return 'Invalid IP address or CIDR range: ' . $entry;
        }
        if (!in_array($entry, $clean, true)) {
            $clean[] = $entry;
        }
    }
    if ($clean === []) {
        return 'Keep at least one administrator IP address in the whitelist.';
    }
    $dir = firewall_conf_file('');
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return 'Cannot create firewall conf folder.';
    }
    $file = firewall_conf_file('admin-whitelist.php');
    $data = "<?php\n// Managed by FM CMS Firewall. Administrator IP whitelist.\nreturn " . var_export($clean, true) . ";\n";
    if (@file_put_contents($file, $data, LOCK_EX) === false) {
        return 'Cannot write ' . $file;
    }
    @chmod($file, 0600);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    return '';
}

function firewall_add_admin_ip(string $ip): string {
    $ip = trim($ip);
    if (!firewall_ip_valid($ip)) {
        return 'The current IP address is not valid.';
    }
    $list = firewall_admin_whitelist();
    if (!in_array($ip, $list, true)) {
        $list[] = $ip;
    }
    return firewall_save_admin_whitelist($list);
}

function firewall_ip_in_list(string $ip, array $list): bool {
    $ipBin = @inet_pton($ip);
    if ($ipBin === false) {
        return false;
    }
    foreach ($list as $entry) {
        if (strpos($entry, '/') !== false) {
            [$subnet, $bits] = explode('/', $entry, 2);
            $subBin = @inet_pton(trim($subnet));
            $bits = (int) $bits;
            if ($subBin === false || strlen($ipBin) !== strlen($subBin)) {
                continue;
            }
            $bytes = intdiv($bits, 8);
            $rem = $bits % 8;
            if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
                continue;
            }
            if ($rem > 0) {
                $mask = (0xFF << (8 - $rem)) & 0xFF;
                if ((ord($ipBin[$bytes]) & $mask) !== (ord($subBin[$bytes]) & $mask)) {
                    continue;
                }
            }
            return true;
        }
        $entryBin = @inet_pton($entry);
        if ($entryBin !== false && $entryBin === $ipBin) {
            return true;
        }
    }
    return false;
}

function firewall_bypass_secret(bool $create = true): string {
    $file = dirname(__DIR__) . '/data/firewall-bypass.key';
    if (!is_file($file) && $create) {
        $secret = bin2hex(random_bytes(32));
        @file_put_contents($file, $secret . "\n", LOCK_EX);
        @chmod($file, 0600);
    }
    return is_file($file) ? trim((string) @file_get_contents($file)) : '';
}

function firewall_set_admin_bypass_cookie(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $secret = firewall_bypass_secret(true);
    $sid = session_id();
    if ($secret === '' || $sid === '' || headers_sent()) {
        return;
    }
    $exp = time() + 43200;
    $mac = hash_hmac('sha256', $sid . '|' . $exp, $secret);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    setcookie('fmcms_fw_bypass', $exp . '|' . $mac, [
        'expires' => $exp,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function firewall_clear_admin_bypass_cookie(): void {
    if (!isset($_COOKIE['fmcms_fw_bypass'])) {
        return;
    }
    if (!headers_sent()) {
        setcookie('fmcms_fw_bypass', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    unset($_COOKIE['fmcms_fw_bypass']);
}

function firewall_admin_bypass_cookie_valid(): bool {
    $sid = session_id();
    $cookie = trim((string) ($_COOKIE['fmcms_fw_bypass'] ?? ''));
    if ($sid === '' || !preg_match('/^\d+\|[a-f0-9]{64}$/', $cookie)) {
        return false;
    }
    [$exp, $mac] = explode('|', $cookie, 2);
    if ((int) $exp < time()) {
        return false;
    }
    $secret = firewall_bypass_secret(false);
    if (strlen($secret) < 32) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $sid . '|' . $exp, $secret), $mac);
}

function firewall_default_options(): array {
    $blocked = '<br /><br /><br /><br /><center>Sorry <b>%%REM_ADDRESS%%</b>, your request cannot be processed.<br />For security reasons, it was blocked and logged.<br /><br />Incident ID: <b>#%%NUM_INCIDENT%%</b></center>';
    return [
        'engine_version' => '4.3.2',
        'rules_version' => '20260615.1',
        'admin_login_alert' => 0,
        'admin_ssl' => 0,
        'login_updates' => 0,
        'enabled' => 1,
        'debug' => 0,
        'ret_code' => 403,
        'blocked_msg' => base64_encode($blocked),
        'ban_ip' => 0,
        'ban_time' => 0,
        'admin_wl' => 1,
        'admin_wl_session' => 0,
        'ac_ip' => 1,
        'ac_ip_2' => 0,
        'ac_ip_var' => '',
        'ac_ip_custom' => 0,
        'ac_scan_loopback' => 1,
        'ac_method' => 'GETPOSTHEADPUTDELETEPATCH',
        'ac_geoip' => 0,
        'ac_geoip_db' => 1,
        'ac_geoip_db2' => '',
        'ac_geoip_cn' => '',
        'ac_geoip_ninja' => 0,
        'ac_geoip_var' => 'HTTP_CF_IPCOUNTRY',
        'ac_allow_ip' => 0,
        'ac_block_ip' => 0,
        'ac_allow_ip_list' => '',
        'ac_block_ip_list' => '',
        'ac_rl_on' => 0,
        'ac_rl_time' => 30,
        'ac_rl_conn' => 10,
        'ac_rl_intv' => 5,
        'ac_bl_url' => 0,
        'ac_wl_url' => 0,
        'ac_wl_url_list' => '',
        'ac_bl_url_list' => '',
        'ac_bl_bot' => 'acunetix|backdoor|bandit|blackwidow|BOT for JCE|core-project|dts agent|emailmagnet|exploit|extract|flood|grabber|harvest|httrack|havij|hunter|indy library|LoadTimeBot|mfibot|Microsoft URL Control|Miami Style|morfeus|nessus|NetLyzer|pmafind|scanner|siphon|spbot|sqlmap|survey|teleport|updown_tester|xovibot|zgrap|zmap',
        'ac_allow_input' => '',
        'ac_bl_input' => '',
        'ac_geoip_log' => 1,
        'ac_allow_ip_log' => 0,
        'ac_block_ip_log' => 1,
        'ac_rl_log' => 1,
        'ac_bl_url_log' => 1,
        'ac_bl_bot_log' => 1,
        'ac_wl_url_log' => 0,
        'ac_bl_input_log' => 0,
        'wf_enable' => 0,
        'wf_pattern' => '',
        'wf_keywords' => '',
        'wf_case' => 1,
        'wf_alert' => 30,
        'wf_attach' => 0,
        'fg_enable' => 0,
        'fg_mtime' => 10,
        'fg_exclude' => '',
        'live_enable' => 0,
        'live_refresh' => 5,
        'clogs_enable' => 0,
        'clogs_seckey' => '',
        'clogs_server_ip' => '*',
        'clogs_remote_urls' => '',
        'clogs_pubkey' => '',
        'scan_protocol' => 3,
        'uploads' => 2,
        'scan_zip' => 0,
        'substitute' => 'X',
        'sanitise_fn' => 0,
        'upload_maxsize' => 33554432,
        'get_scan' => 1,
        'get_sanitise' => 0,
        'post_scan' => 1,
        'post_sanitise' => 0,
        'post_b64' => 1,
        'request_sanitise' => 0,
        'cookies_scan' => 1,
        'cookies_sanitise' => 0,
        'ua_scan' => 1,
        'ua_sanitise' => 1,
        'ua_mozilla' => 0,
        'ua_accept' => 0,
        'ua_accept_lang' => 0,
        'block_bots' => 0,
        'referer_scan' => 0,
        'referer_sanitise' => 1,
        'referer_post' => 0,
        'php_superglobals' => 1,
        'php_errors' => 1,
        'php_self' => 1,
        'php_path_t' => 1,
        'php_path_i' => 1,
        'no_host_ip' => 0,
        'request_method' => 0,
        'logging' => 1,
        'log_rotate' => 1,
        'log_maxsize' => 2097152,
        'log_line' => 1500,
        'syslog' => 0,
        'response_headers' => '0003000000',
        'referrer_policy_enabled' => 0,
        'timezone' => date_default_timezone_get() ?: 'UTC',
        'admin_lang' => 'en_US',
    ];
}

function firewall_initialize_from_cms(array $admin): string {
    $root = firewall_root();
    $conf = $root . '/conf';
    if (!is_dir($conf) || !is_writable($conf)) {
        return 'The firewall conf folder is not writable.';
    }
    foreach ([$root . '/nfwlog', $root . '/nfwlog/cache'] as $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return 'Cannot create ' . $dir;
        }
    }

    $options = firewall_default_options();
    $username = trim((string) ($admin['username'] ?? ''));
    if ($username === '') {
        $username = 'fmcms_admin';
    }
    $options['admin_name'] = $username;
    $options['admin_pass'] = (string) ($admin['password_hash'] ?? '');
    if (!preg_match('/^[^\s@]+@[^\s@]+$/', (string) ($admin['email'] ?? ''))) {
        $email = function_exists('get_setting') ? trim((string) get_setting('contact_email', '')) : '';
        $options['admin_email'] = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'admin@localhost';
    } else {
        $options['admin_email'] = $admin['email'];
    }
    if (function_exists('cms_behind_cloudflare') && cms_behind_cloudflare()) {
        $options['ac_ip'] = 2;
        $options['ac_ip_custom'] = 1;
        $options['ac_ip_var'] = 'HTTP_CF_CONNECTING_IP';
    }
    $options['timezone'] = date_default_timezone_get() ?: 'UTC';

    $rulesFile = $root . '/conf/.rules.php';
    if (!is_file($rulesFile)) {
        return 'The firewall rules template is missing.';
    }
    $nfw_rules_new = '';
    include $rulesFile;
    $rules = @unserialize($nfw_rules_new);
    if (!is_array($rules)) {
        return 'The firewall rules template is invalid.';
    }
    $docRoot = str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)));
    if (strlen($docRoot) > 1) {
        $rules[510]['cha'][1]['wha'] = str_replace('/', '/[./]*', $docRoot);
        $rules[510]['ena'] = 1;
    } else {
        $rules[510]['ena'] = 0;
    }
    $rules[520]['ena'] = 1;
    $rules[2]['ena'] = 1;
    $rules[500]['ena'] = 0;
    $rules[540]['ena'] = 0;
    unset($rules[531]);
    $res = firewall_save_rules($rules);
    if ($res !== '') {
        return $res;
    }
    $res = firewall_save_options($options);
    if ($res !== '') {
        return $res;
    }
    firewall_bypass_secret(true);
    $currentIp = firewall_current_ip();
    if ($currentIp !== '') {
        $wl = firewall_admin_whitelist();
        if (!firewall_ip_in_list($currentIp, $wl)) {
            $wl[] = $currentIp;
            $wres = firewall_save_admin_whitelist($wl);
            if ($wres !== '') {
                return $wres;
            }
        }
    }
    return '';
}

function firewall_sync_admin_credentials(array $admin): void {
    if (!firewall_installed()) {
        return;
    }
    $options = firewall_load_options();
    if (!$options) {
        return;
    }
    $changed = false;
    if (!empty($admin['username']) && ($options['admin_name'] ?? '') !== $admin['username']) {
        $options['admin_name'] = $admin['username'];
        $changed = true;
    }
    if (!empty($admin['password_hash']) && ($options['admin_pass'] ?? '') !== $admin['password_hash']) {
        $options['admin_pass'] = $admin['password_hash'];
        $changed = true;
    }
    if ($changed) {
        firewall_save_options($options);
    }
}

function firewall_loader_file_htaccess(): string {
    return dirname(__DIR__) . '/.htaccess';
}

function firewall_loader_file_userini(): string {
    return dirname(__DIR__) . '/.user.ini';
}

function firewall_document_root(): string {
    $doc = isset($_SERVER['DOCUMENT_ROOT']) ? trim((string) $_SERVER['DOCUMENT_ROOT']) : '';
    if ($doc !== '') {
        $real = @realpath($doc);
        if ($real !== false && is_dir($real)) {
            return rtrim(str_replace('\\', '/', $real), '/');
        }
    }
    $project = @realpath(dirname(__DIR__));
    $project = str_replace('\\', '/', $project !== false ? $project : dirname(__DIR__));
    $base = '';
    if (defined('SITE_URL')) {
        $base = (string) parse_url((string) SITE_URL, PHP_URL_PATH);
        $base = '/' . trim($base, '/');
        if ($base === '/') {
            $base = '';
        }
    }
    if ($base !== '' && substr($project, -strlen($base)) === $base) {
        return rtrim(substr($project, 0, -strlen($base)), '/');
    }
    return $project;
}

function firewall_loader_guard_name(): string {
    return '.fm-cms-firewall-loader.php';
}

function firewall_loader_guard_file(): string {
    return firewall_document_root() . '/' . firewall_loader_guard_name();
}

function firewall_loader_target(): string {
    // Relative name resolved through the loader include_path. The guard file
    // is generated in the host document root and is not shipped or committed.
    return firewall_loader_guard_name();
}

function firewall_loader_guard_content(): string {
    $engine = str_replace('\\', '/', firewall_root() . '/firewall.php');
    return implode("\n", [
        '<?php',
        '// FM CMS Firewall runtime loader guard. This file is generated per host.',
        '// It is not part of the source package. Do not commit or ship it.',
        'if (isset($_SERVER[\'SCRIPT_FILENAME\']) && realpath((string) $_SERVER[\'SCRIPT_FILENAME\']) === __FILE__) {',
        '    http_response_code(404);',
        '    exit;',
        '}',
        '$fmcms_firewall_engine = ' . var_export($engine, true) . ';',
        'if (is_file($fmcms_firewall_engine)) {',
        '    require $fmcms_firewall_engine;',
        '}',
        'return;',
        '',
    ]);
}

function firewall_write_loader_guard(): string {
    if (!is_file(firewall_root() . '/firewall.php')) {
        return 'The firewall engine file firewall/firewall.php is missing.';
    }
    $guard = firewall_loader_guard_file();
    $dir = dirname($guard);
    if (!is_dir($dir)) {
        return 'The document root folder does not exist: ' . $dir;
    }
    if (@file_put_contents($guard, firewall_loader_guard_content(), LOCK_EX) === false) {
        return 'Cannot write the runtime loader guard in the document root (' . $dir . '). Check folder permissions.';
    }
    @chmod($guard, 0644);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($guard, true);
    }
    return '';
}

function firewall_htaccess_block(): string {
    $target = firewall_loader_target();
    $guard = '%{DOCUMENT_ROOT}/' . firewall_loader_guard_name();
    $winPaths = '.;..;../..;../../..;../../../..;../../../../..;../../../../../..;../../../../../../..';
    $unixPaths = '.:..:../..:../../..:../../../..:../../../../..:../../../../../..:../../../../../../..';
    return "# BEGIN FM CMS Firewall\n"
        . "<IfModule php_module>\n"
        . "    <If \"(%{SERVER_SOFTWARE} =~ /Win/) && -f '" . $guard . "'\">\n"
        . "        php_value include_path \"" . $winPaths . "\"\n"
        . "        php_value auto_prepend_file \"" . $target . "\"\n"
        . "    </If>\n"
        . "    <If \"(%{SERVER_SOFTWARE} !~ /Win/) && -f '" . $guard . "'\">\n"
        . "        php_value include_path \"" . $unixPaths . "\"\n"
        . "        php_value auto_prepend_file \"" . $target . "\"\n"
        . "    </If>\n"
        . "</IfModule>\n"
        . "# END FM CMS Firewall\n";
}

function firewall_userini_target(): string {
    // Stable shipped loader. A second shipped copy lives in firewall/ and is
    // found through include_path if the project-root copy is missing.
    return 'fm-cms-loader.php';
}

function firewall_userini_block(): string {
    $dirs = ['.', '..', '../..', '../../..', '../../../..', '../../../../..', '../../../../../..', '../../../../../../..'];
    $fallbacks = [];
    foreach ($dirs as $dir) {
        $fallbacks[] = ($dir === '.' ? 'firewall' : $dir . '/firewall');
    }
    $paths = array_merge($dirs, $fallbacks);
    return "; BEGIN FM CMS Firewall\ninclude_path = \"" . implode(PATH_SEPARATOR, $paths) . "\"\nauto_prepend_file = \"" . firewall_userini_target() . "\"\n; END FM CMS Firewall\n";
}

function firewall_write_managed_block(string $file, string $block, string $begin, string $end): string {
    $existing = is_file($file) ? (string) @file_get_contents($file) : '';
    $pattern = '/' . preg_quote($begin, '/') . '.*?' . preg_quote($end, '/') . '\r?\n?/s';
    if (preg_match($pattern, $existing)) {
        $next = preg_replace($pattern, '', $existing);
        $next = ltrim((string) $next, "\r\n");
        $next = $block . ($next !== '' ? "\n" . $next : '');
    } else {
        $next = $block . ($existing !== '' ? "\n" . $existing : '');
    }
    if (@file_put_contents($file, $next, LOCK_EX) === false) {
        return 'Cannot write ' . $file;
    }
    return '';
}

function firewall_install_htaccess(): string {
    $guard = firewall_write_loader_guard();
    if ($guard !== '') {
        return $guard;
    }
    $res = firewall_write_managed_block(firewall_loader_file_htaccess(), firewall_htaccess_block(), '# BEGIN FM CMS Firewall', '# END FM CMS Firewall');
    if ($res !== '') {
        return $res;
    }
    // Keep one loader active at a time.
    return firewall_remove_managed_block(firewall_loader_file_userini(), '; BEGIN FM CMS Firewall', '; END FM CMS Firewall');
}

function firewall_install_userini(): string {
    $guard = firewall_write_loader_guard();
    if ($guard !== '') {
        return $guard;
    }
    $res = firewall_write_managed_block(firewall_loader_file_userini(), firewall_userini_block(), '; BEGIN FM CMS Firewall', '; END FM CMS Firewall');
    if ($res !== '') {
        return $res;
    }
    // Keep one loader active at a time.
    return firewall_remove_managed_block(firewall_loader_file_htaccess(), '# BEGIN FM CMS Firewall', '# END FM CMS Firewall');
}

function firewall_remove_managed_block(string $file, string $begin, string $end): string {
    if (!is_file($file)) {
        return '';
    }
    $existing = (string) @file_get_contents($file);
    $pattern = '/' . preg_quote($begin, '/') . '.*?' . preg_quote($end, '/') . '\r?\n?/s';
    if (!preg_match($pattern, $existing)) {
        return '';
    }
    $next = ltrim((string) preg_replace($pattern, '', $existing), "\r\n");
    if (trim($next) === '') {
        @unlink($file);
        return '';
    }
    if (@file_put_contents($file, $next, LOCK_EX) === false) {
        return 'Cannot write ' . $file;
    }
    return '';
}

function firewall_cleanup_loader_guard(): void {
    $ht = firewall_loader_file_htaccess();
    $ui = firewall_loader_file_userini();
    $htContent = is_file($ht) ? (string) @file_get_contents($ht) : '';
    $uiContent = is_file($ui) ? (string) @file_get_contents($ui) : '';
    $htOn = strpos($htContent, '# BEGIN FM CMS Firewall') !== false;
    $uiOn = strpos($uiContent, '; BEGIN FM CMS Firewall') !== false;
    if (!$htOn && !$uiOn) {
        @unlink(firewall_loader_guard_file());
    }
}

function firewall_remove_htaccess(): string {
    $res = firewall_remove_managed_block(firewall_loader_file_htaccess(), '# BEGIN FM CMS Firewall', '# END FM CMS Firewall');
    if ($res === '') {
        firewall_cleanup_loader_guard();
    }
    return $res;
}

function firewall_remove_userini(): string {
    $res = firewall_remove_managed_block(firewall_loader_file_userini(), '; BEGIN FM CMS Firewall', '; END FM CMS Firewall');
    if ($res === '') {
        firewall_cleanup_loader_guard();
    }
    return $res;
}

function firewall_loader_status(): array {
    $ht = firewall_loader_file_htaccess();
    $ui = firewall_loader_file_userini();
    $htContent = is_file($ht) ? (string) @file_get_contents($ht) : '';
    $uiContent = is_file($ui) ? (string) @file_get_contents($ui) : '';
    return [
        'htaccess' => strpos($htContent, '# BEGIN FM CMS Firewall') !== false,
        'userini' => strpos($uiContent, '; BEGIN FM CMS Firewall') !== false,
        'guard' => is_file(firewall_loader_guard_file()),
        'userini_target' => is_file(dirname(__DIR__) . '/' . firewall_userini_target()) && is_file(firewall_root() . '/' . firewall_userini_target()),
        'recommended' => PHP_SAPI === 'apache2handler' ? 'htaccess' : 'userini',
        'sapi' => PHP_SAPI,
    ];
}

function firewall_loader_sapi_warning(?string $sapi = null): string {
    $loader = firewall_loader_status();
    if ($sapi !== null) {
        $loader['sapi'] = $sapi;
    }
    if ($loader['htaccess'] && $loader['userini']) {
        return 'Both .htaccess and .user.ini loaders are installed. Keep only one loader. Use the install button for the correct loader, or remove one loader.';
    }
    if ($loader['userini'] && $loader['sapi'] === 'apache2handler') {
        return '.user.ini is installed, but this Apache server runs PHP as a module (mod_php). PHP ignores .user.ini on mod_php. Use the .htaccess loader instead.';
    }
    if ($loader['htaccess'] && in_array($loader['sapi'], ['fpm-fcgi', 'cgi-fcgi', 'cgi'], true)) {
        return '.htaccess is installed, but PHP runs as CGI/FastCGI/PHP-FPM on this server. php_value in .htaccess can cause HTTP 500 on these hosts. Use the .user.ini loader instead.';
    }
    return '';
}

function firewall_modsecurity_detected(): ?bool {
    if (!function_exists('apache_get_modules')) {
        return null;
    }
    $modules = @apache_get_modules();
    if (!is_array($modules)) {
        return null;
    }
    foreach ($modules as $module) {
        $name = strtolower((string) $module);
        if ($name === 'mod_security' || $name === 'mod_security2') {
            return true;
        }
    }
    return false;
}

function firewall_harden_permissions(): string {
    if (DIRECTORY_SEPARATOR === '\\') {
        return '';
    }
    $files = [
        firewall_conf_file('options.php'),
        firewall_conf_file('rules.php'),
        firewall_conf_file('admin-whitelist.php'),
        dirname(__DIR__) . '/data/firewall-bypass.key',
    ];
    foreach ((array) glob(firewall_root() . '/nfwlog/*.php') as $file) {
        $files[] = $file;
    }
    foreach ((array) glob(firewall_root() . '/nfwlog/cache/*.php') as $file) {
        $files[] = $file;
    }
    $failed = [];
    foreach (array_unique($files) as $file) {
        if (!is_file($file)) {
            continue;
        }
        if (!@chmod($file, 0600)) {
            $failed[] = basename($file);
        }
    }
    return $failed === [] ? '' : 'Could not restrict file permissions for: ' . implode(', ', $failed);
}

function firewall_health_checks(): array {
    $items = [];
    $loader = firewall_loader_status();
    $confDir = firewall_conf_file('');
    $logDir = firewall_root() . '/nfwlog';
    $cacheDir = $logDir . '/cache';
    $guardFile = firewall_loader_guard_file();
    $anyLoader = $loader['htaccess'] || $loader['userini'];

    $items[] = [
        'label' => 'PHP version',
        'ok' => version_compare(PHP_VERSION, '8.0.0', '>='),
        'detail' => PHP_VERSION,
    ];
    $missing = [];
    foreach (['curl', 'openssl', 'pdo_sqlite'] as $ext) {
        if (!extension_loaded($ext)) {
            $missing[] = $ext;
        }
    }
    $items[] = [
        'label' => 'PHP extensions',
        'ok' => $missing === [],
        'detail' => $missing === [] ? 'curl, openssl and pdo_sqlite are loaded' : 'Missing extensions: ' . implode(', ', $missing),
    ];
    $items[] = [
        'label' => 'PHP server type',
        'ok' => true,
        'detail' => $loader['sapi'] . ' - recommended loader: ' . ($loader['recommended'] === 'htaccess' ? '.htaccess' : '.user.ini'),
    ];
    $items[] = [
        'label' => 'Runtime loader guard',
        'ok' => !$anyLoader || $loader['guard'],
        'detail' => $loader['guard'] ? 'Present in the host document root' : ($anyLoader ? 'Missing; reinstall the loader' : 'Not installed yet'),
    ];
    if ($anyLoader) {
        if ($loader['guard'] && PHP_SAPI !== 'cli' && $loader['htaccess']) {
            $ping = firewall_ping(null, 3);
            $items[] = [
                'label' => 'Loader HTTP test',
                'ok' => (bool) $ping['active'],
                'detail' => $ping['active'] ? 'Firewall is active on this site' : 'Not active (HTTP ' . (int) $ping['http_code'] . ')' . ($ping['error'] !== '' ? ' - ' . $ping['error'] : ''),
            ];
        } else {
            $items[] = [
                'label' => 'Loader HTTP test',
                'ok' => true,
                'detail' => 'Use Test Firewall on the web dashboard to test the live loader',
            ];
        }
    }
    $writable = is_dir(firewall_document_root()) && is_writable(firewall_document_root());
    $items[] = [
        'label' => 'Host document root writable',
        'ok' => $writable,
        'detail' => $writable ? 'The runtime guard can be written' : 'Cannot write the runtime guard file',
    ];
    $confWritable = is_dir($confDir) && is_writable($confDir);
    $items[] = [
        'label' => 'Firewall config folder writable',
        'ok' => $confWritable,
        'detail' => $confWritable ? 'Options, rules and whitelist can be saved' : 'Cannot write to the firewall config folder',
    ];
    $logWritable = is_dir($logDir) && is_writable($logDir) && is_dir($cacheDir) && is_writable($cacheDir);
    $items[] = [
        'label' => 'Firewall log folder writable',
        'ok' => $logWritable,
        'detail' => $logWritable ? 'Live log, firewall log and login cache can be written' : 'Cannot write to firewall/nfwlog or its cache folder',
    ];
    if (DIRECTORY_SEPARATOR === '\\') {
        $permOk = true;
        $permDetail = 'Not applicable on Windows';
    } else {
        $secretFiles = [
            firewall_conf_file('options.php'),
            firewall_conf_file('rules.php'),
            firewall_conf_file('admin-whitelist.php'),
            dirname(__DIR__) . '/data/firewall-bypass.key',
        ];
        $open = [];
        $seen = 0;
        foreach ($secretFiles as $file) {
            if (!is_file($file)) {
                continue;
            }
            $seen++;
            $perms = @fileperms($file);
            if ($perms !== false && (($perms & 0077) !== 0)) {
                $open[] = basename($file);
            }
        }
        $permOk = $open === [];
        $permDetail = $permOk ? ($seen > 0 ? 'Secret files are owner-only (0600)' : 'No secret files yet') : 'Readable by other users: ' . implode(', ', $open) . '. Use Restrict File Permissions.';
    }
    $items[] = ['label' => 'Secret file permissions', 'ok' => $permOk, 'detail' => $permDetail];
    $modsec = firewall_modsecurity_detected();
    $items[] = [
        'label' => 'ModSecurity',
        'ok' => $modsec !== false,
        'detail' => $modsec === true ? 'Detected in Apache modules' : ($modsec === false ? 'Not detected in Apache modules (host WAF; optional)' : 'Cannot detect on this PHP server type'),
    ];
    $ip = firewall_current_ip();
    $ipOk = $ip !== '' && firewall_ip_in_list($ip, firewall_admin_whitelist());
    $items[] = [
        'label' => 'Current IP in administrator whitelist',
        'ok' => $ipOk,
        'detail' => $ip === '' ? 'Unknown visitor IP' : $ip . ($ipOk ? ' is whitelisted' : ' is not whitelisted'),
    ];
    return $items;
}

function firewall_export_settings_data(): array {
    return [
        'format' => 'fm-cms-firewall-settings',
        'version' => 1,
        'exported_at' => gmdate('c'),
        'options' => firewall_load_options() ?? [],
        'rules' => firewall_load_rules() ?? [],
        'admin_whitelist' => firewall_admin_whitelist(),
    ];
}

function firewall_validate_import_data(string $json): array|string {
    if (strlen($json) > 2097152) {
        return 'Settings file is too large (maximum 2 MB).';
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return 'Settings file is not valid JSON.';
    }
    if (($data['format'] ?? '') !== 'fm-cms-firewall-settings') {
        return 'Settings file format is not recognized.';
    }
    if ((int) ($data['version'] ?? 0) !== 1) {
        return 'Settings file version is not supported.';
    }
    if (!isset($data['options']) || !is_array($data['options'])) {
        return 'Settings file has no valid options.';
    }
    if (isset($data['rules']) && !is_array($data['rules'])) {
        return 'Settings file has invalid rules.';
    }
    if (isset($data['admin_whitelist']) && !is_array($data['admin_whitelist'])) {
        return 'Settings file has an invalid administrator whitelist.';
    }
    return $data;
}

function firewall_import_settings(array $data, array $admin = []): string {
    $options = array_replace(firewall_default_options(), (array) ($data['options'] ?? []));
    if (!empty($admin['username']) && !empty($admin['password_hash'])) {
        $options['admin_name'] = (string) $admin['username'];
        $options['admin_pass'] = (string) $admin['password_hash'];
    }
    $rules = array_key_exists('rules', $data) ? $data['rules'] : firewall_load_rules();
    if (!is_array($rules)) {
        return 'Settings file has no valid rules.';
    }
    $whitelist = [];
    $rawWhitelist = array_key_exists('admin_whitelist', $data) ? $data['admin_whitelist'] : firewall_admin_whitelist();
    if (!is_array($rawWhitelist)) {
        return 'Settings file has an invalid administrator whitelist.';
    }
    foreach ($rawWhitelist as $entry) {
        if (!is_string($entry) && !is_numeric($entry)) {
            return 'Whitelist entries in the settings file are invalid.';
        }
        $entry = trim((string) $entry);
        if ($entry === '') {
            continue;
        }
        if (!firewall_ip_valid($entry)) {
            return 'Invalid IP address or CIDR range in settings file: ' . $entry;
        }
        if (!in_array($entry, $whitelist, true)) {
            $whitelist[] = $entry;
        }
    }
    $currentIp = firewall_current_ip();
    if ($currentIp !== '' && firewall_ip_valid($currentIp) && !firewall_ip_in_list($currentIp, $whitelist)) {
        $whitelist[] = $currentIp;
    }
    if ($whitelist === []) {
        return 'The imported administrator whitelist is empty.';
    }
    $files = [
        firewall_conf_file('rules.php'),
        firewall_conf_file('options.php'),
        firewall_conf_file('admin-whitelist.php'),
    ];
    $backup = [];
    foreach ($files as $file) {
        if (is_file($file)) {
            $backup[$file] = (string) @file_get_contents($file);
        }
    }
    $res = firewall_save_rules($rules);
    if ($res === '') {
        $res = firewall_save_options($options);
    }
    if ($res === '') {
        $res = firewall_save_admin_whitelist($whitelist);
    }
    if ($res !== '') {
        foreach ($files as $file) {
            if (array_key_exists($file, $backup)) {
                @file_put_contents($file, $backup[$file], LOCK_EX);
                @chmod($file, 0600);
            } else {
                @unlink($file);
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($file, true);
            }
        }
    }
    return $res;
}

function firewall_ping(?string $url = null, int $timeout = 8): array {
    if ($url === null) {
        if (function_exists('absolute_url')) {
            $url = absolute_url('firewall/ping.php');
        } else {
            $base = defined('SITE_URL') ? rtrim((string) SITE_URL, '/') : '';
            $url = $base . '/firewall/ping.php';
        }
    }
    $result = ['ok' => false, 'active' => false, 'http_code' => 0, 'error' => '', 'body' => '', 'url' => $url];
    if (!function_exists('curl_init')) {
        $result['error'] = 'PHP cURL extension is not available.';
        return $result;
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(5, max(1, $timeout)));
    curl_setopt($ch, CURLOPT_TIMEOUT, max(1, $timeout));
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    $raw = curl_exec($ch);
    $result['http_code'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $result['error'] = curl_error($ch);
    if (PHP_VERSION_ID < 80500) {
        curl_close($ch);
    }
    if ($raw === false) {
        return $result;
    }
    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $result['body'] = $body;
    $result['ok'] = $result['http_code'] === 200;
    $result['active'] = stripos($headers, 'X-FM-CMS-Firewall: active') !== false;
    if (!$result['active']) {
        $json = json_decode($body, true);
        if (is_array($json) && !empty($json['firewall_loaded'])) {
            $result['active'] = true;
        }
    }
    return $result;
}

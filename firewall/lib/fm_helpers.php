<?php
// FM CMS Firewall helpers for the unlocked admin pages.
// Part of the FM CMS derivative work based on NinjaFirewall (GPL v3 or later).
if (! defined('NFW_ENGINE_VERSION')) { die('Forbidden'); }

function fmfw_lines($text) {
    $parts = preg_split('/\r\n|\r|\n/', (string) $text);
    $out = [];
    foreach ((array) $parts as $part) {
        $part = trim($part);
        if ($part !== '' && $part[0] !== '#') {
            $out[] = $part;
        }
    }
    return $out;
}

function fmfw_ip_valid($entry) {
    $entry = trim((string) $entry);
    if ($entry === '') {
        return false;
    }
    if (strpos($entry, '/') !== false) {
        list($subnet, $bits) = explode('/', $entry, 2);
        if (! preg_match('/^\d+$/', $bits)) {
            return false;
        }
        $bin = @inet_pton(trim($subnet));
        if ($bin === false) {
            return false;
        }
        $max = strlen($bin) * 8;
        $bits = (int) $bits;
        return $bits >= 0 && $bits <= $max;
    }
    return filter_var($entry, FILTER_VALIDATE_IP) !== false;
}

function fmfw_admin_whitelist_path() {
    return dirname(__DIR__) . '/conf/admin-whitelist.php';
}

function fmfw_load_admin_whitelist() {
    $file = fmfw_admin_whitelist_path();
    if (! is_file($file)) {
        return [];
    }
    $list = @include $file;
    if (! is_array($list)) {
        return [];
    }
    $out = [];
    foreach ($list as $entry) {
        if (is_string($entry) && fmfw_ip_valid($entry)) {
            $out[] = trim($entry);
        }
    }
    return array_values(array_unique($out));
}

function fmfw_save_admin_whitelist($list) {
    $clean = [];
    foreach ((array) $list as $entry) {
        $entry = trim((string) $entry);
        if ($entry === '') {
            continue;
        }
        if (! fmfw_ip_valid($entry)) {
            return 'Invalid IP address or CIDR range: ' . htmlspecialchars($entry, ENT_QUOTES, 'UTF-8');
        }
        if (! in_array($entry, $clean, true)) {
            $clean[] = $entry;
        }
    }
    $file = fmfw_admin_whitelist_path();
    $data = "<?php\n// Managed by FM CMS Firewall. Administrator IP whitelist.\nreturn " . var_export($clean, true) . ";\n";
    if (@file_put_contents($file, $data, LOCK_EX) === false) {
        return 'Cannot write ' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '.';
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    return '';
}

function fmfw_current_ip() {
    if (defined('NFW_REMOTE_ADDR')) {
        return NFW_REMOTE_ADDR;
    }
    return trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}

function fmfw_save_options($options) {
    return save_config($options, 'options');
}

<?php
/**
 * Family Market CMS - Simple single-admin authentication
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => $https,
        'samesite' => 'Lax',
    ]);
    session_name(ADMIN_SESSION_NAME ?? 'fmcms_admin');
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/firewall.php';

/**
 * Check if current user is logged in as admin
 */
function is_admin_logged_in(): bool {
    return !empty($_SESSION['admin_id']);
}

/**
 * Require admin login or redirect to login page
 */
function require_admin(): void {
    if (!is_admin_logged_in()) {
        redirect('/admin/login.php');
    }
}

/**
 * Attempt login
 */
function attempt_login(string $username, string $password): bool {
    $db = get_db();
    $stmt = $db->prepare('SELECT id, username, password_hash FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['admin_id'] = $user['id'];
        $_SESSION['admin_username'] = $user['username'];
        // Regenerate session ID for security
        session_regenerate_id(true);
        // Give the signed-in admin a firewall bypass cookie for the dashboard.
        firewall_set_admin_bypass_cookie();
        cms_audit_log('admin_login', 'CMS admin signed in.');
        return true;
    }
    return false;
}

/**
 * Logout
 */
function admin_logout(): void {
    if (is_admin_logged_in()) {
        cms_audit_log('admin_logout', 'CMS admin signed out.');
    }

    firewall_clear_admin_bypass_cookie();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Login attempt throttling (5 failed tries in 15 minutes locks the IP for 15 minutes).
 */
function login_throttle_file(): string {
    return dirname(DB_PATH) . '/login_attempts.json';
}

function login_throttle_key(): string {
    $ip = cms_client_ip();
    return $ip !== '' ? $ip : 'unknown';
}

function login_throttle_data(): array {
    $file = login_throttle_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = @file_get_contents($file);
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

function login_throttle_save(array $data): void {
    @file_put_contents(login_throttle_file(), json_encode($data), LOCK_EX);
}

function login_throttle_blocked_for(): int {
    $data = login_throttle_data();
    $key = login_throttle_key();
    $row = $data[$key] ?? null;
    if (!is_array($row)) {
        return 0;
    }
    $now = time();
    $last = (int) ($row['last'] ?? 0);
    if ($last + 900 < $now) {
        unset($data[$key]);
        login_throttle_save($data);
        return 0;
    }
    if ((int) ($row['count'] ?? 0) >= 5) {
        return max(0, $last + 900 - $now);
    }
    return 0;
}

function login_throttle_record_fail(): void {
    $data = login_throttle_data();
    $now = time();
    foreach ($data as $k => $row) {
        if (!is_array($row) || ((int) ($row['last'] ?? 0) + 900) < $now) {
            unset($data[$k]);
        }
    }
    $key = login_throttle_key();
    $row = $data[$key] ?? ['count' => 0, 'last' => $now];
    if (($now - (int) ($row['last'] ?? 0)) > 900) {
        $row = ['count' => 0, 'last' => $now];
    }
    $row['count'] = (int) ($row['count'] ?? 0) + 1;
    $row['last'] = $now;
    $data[$key] = $row;
    login_throttle_save($data);
}

function login_throttle_clear(): void {
    $data = login_throttle_data();
    unset($data[login_throttle_key()]);
    login_throttle_save($data);
}

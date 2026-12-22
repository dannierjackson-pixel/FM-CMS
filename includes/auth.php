<?php
/**
 * Family Market CMS - Simple single-admin authentication
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_name(ADMIN_SESSION_NAME ?? 'fmcms_admin');
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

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
        return true;
    }
    return false;
}

/**
 * Logout
 */
function admin_logout(): void {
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

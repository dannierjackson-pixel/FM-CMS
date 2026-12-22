<?php
/**
 * Family Market CMS
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function verifyCsrfToken(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

function currentUser(PDO $pdo): ?array
{
    $userId = $_SESSION['user_id'] ?? null;

    if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, email, role, status FROM users WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'active') {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function requireLogin(PDO $pdo): array
{
    $user = currentUser($pdo);

    if ($user === null) {
        header('Location: login.php');
        exit;
    }

    return $user;
}

function requireAdmin(PDO $pdo): array
{
    $user = requireLogin($pdo);

    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Access denied.');
    }

    return $user;
}
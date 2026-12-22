<?php
/**
 * Family Market CMS - Client Ad Server
 * Database connection. Creates a shared $pdo instance.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/ads-config.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        // Do not leak credentials or full DSN to the browser.
        error_log('FM Client Ad Server DB connection failed: ' . $e->getMessage());
        http_response_code(503);
        exit('The ad server is temporarily unavailable. Please try again later.');
    }
}

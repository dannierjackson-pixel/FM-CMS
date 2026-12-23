<?php
/**
 * Family Market CMS – One-time upgrade to v1.2 (Categories)
 * Run this once in the browser, then delete the file.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/includes/db.php';

header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html><head><title>Upgrade to v1.2</title>
<style>body{font-family:sans-serif;max-width:600px;margin:40px auto;padding:20px;}
.ok{color:#137333;background:#e6f4ea;padding:12px;border-radius:6px;}
.err{color:#9b1c1c;background:#fde8e8;padding:12px;border-radius:6px;}</style></head><body>';
echo '<h1>Family Market CMS – Upgrade to v1.2</h1>';

try {
    $db = get_db();

    // Categories table
    $db->exec('CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        description TEXT,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');

    // Junction table
    $db->exec('CREATE TABLE IF NOT EXISTS content_categories (
        content_id INTEGER NOT NULL,
        category_id INTEGER NOT NULL,
        PRIMARY KEY (content_id, category_id),
        FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
    )');

    echo '<div class="ok"><strong>Success!</strong> Categories tables have been created.<br>
    You can now manage categories in the admin and assign them to pages/posts.<br><br>
    <strong>Please delete this file (upgrade-to-v1.2.php) for security.</strong></div>';
    echo '<p><a href="' . e(url('admin/categories.php')) . '">Go to Categories →</a></p>';

} catch (Exception $e) {
    echo '<div class="err">Upgrade failed: ' . htmlspecialchars($e->getMessage()) . '</div>';
}

echo '</body></html>';

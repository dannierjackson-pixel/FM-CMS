<?php
/**
 * Family Market CMS - Backup download
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

function backup_add_directory(ZipArchive $zip, string $dir, string $prefix): void {
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
        $zip->addFile($file->getPathname(), $prefix . '/' . $rel);
    }
}

function backup_ad_database_sql(): ?string {
    $config = __DIR__ . '/../ad-system/ads-config.php';
    if (!is_file($config)) {
        return null;
    }
    require_once $config;
    try {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $sql = "-- FM CMS ad server database backup\n-- Created: " . date('c') . "\n\n"
            . "SET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($tables as $table) {
            $quoted = '`' . str_replace('`', '``', $table) . '`';
            $create = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_NUM);
            $sql .= ($create[1] ?? '') . ";\n\n";
            foreach ($pdo->query('SELECT * FROM ' . $quoted) as $row) {
                $cols = [];
                $vals = [];
                foreach ($row as $col => $val) {
                    $cols[] = '`' . str_replace('`', '``', $col) . '`';
                    $vals[] = ($val === null) ? 'NULL' : $pdo->quote((string) $val);
                }
                $sql .= 'INSERT INTO ' . $quoted . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n";
            }
            $sql .= "\n";
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        return $sql;
    } catch (Throwable $e) {
        return "-- Ad database backup failed: " . str_replace(["\r", "\n"], ' ', $e->getMessage()) . "\n";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['download_backup'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/backup.php');
    }
    if (!class_exists('ZipArchive')) {
        set_flash('error', 'The PHP zip extension is not available.');
        redirect('/admin/backup.php');
    }

    $tmp = tempnam(sys_get_temp_dir(), 'fmcms-backup-');
    $zip = new ZipArchive();
    if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        set_flash('error', 'Could not create the backup file.');
        redirect('/admin/backup.php');
    }

    if (is_file(DB_PATH)) {
        $zip->addFile(DB_PATH, 'data/cms.sqlite');
    }
    backup_add_directory($zip, UPLOADS_DIR, 'uploads');
    backup_add_directory($zip, __DIR__ . '/../ad-system/uploads', 'ad-uploads');

    $adSql = backup_ad_database_sql();
    if ($adSql !== null) {
        $zip->addFromString('ad-database.sql', $adSql);
    }
    $zip->close();

    $name = 'fm-cms-backup-' . date('Ymd-His') . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

$pageTitle = 'Backup';
require __DIR__ . '/admin-header.php';
?>
<h1>Backup</h1>
<div class="card">
    <p>Download one ZIP file with these items:</p>
    <ul style="margin:10px 0 16px 20px;">
        <li><code>data/cms.sqlite</code> – site content, settings, menu, categories, and media list</li>
        <li><code>uploads/</code> – images uploaded in the Media Library and editor</li>
        <li><code>ad-uploads/</code> – ad server images and videos, if present</li>
        <li><code>ad-database.sql</code> – ad server database dump, if the database is reachable</li>
    </ul>
    <form method="post">
        <?= csrf_field() ?>
        <button type="submit" name="download_backup" value="1" class="btn">Download Backup</button>
    </form>
    <p class="help" style="margin-top:12px;">Keep the backup file in a safe place. It contains site content and ad account data.</p>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

<?php
/**
 * Family Market CMS - Client Ad Server
 * Fresh install and database upgrade page.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$userCount = 0;
$hasUsersTable = false;
try {
    $pdo->query('SELECT 1 FROM users LIMIT 1');
    $hasUsersTable = true;
    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
} catch (Throwable $e) {
    $hasUsersTable = false;
}
$installed = $hasUsersTable && $userCount > 0;
$admin = $installed ? requireAdmin($pdo) : null;

$error = '';
$done = isset($_GET['done']) && $_GET['done'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'update');
        $displayName = trim((string) ($_POST['display_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if (!$installed && $action === 'install') {
            if ($displayName === '' || mb_strlen($displayName) > 100) {
                $error = 'Enter an Admin name of up to 100 characters.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Enter a valid admin email address.';
            } elseif (strlen($password) < 12) {
                $error = 'Use a password with at least 12 characters.';
            } elseif ($password !== $confirm) {
                $error = 'The passwords do not match.';
            }
        }

        if ($error === '') {
            try {
                adsRunSqlFile($pdo, __DIR__ . '/schema.sql');
                adsEnsurePasswordResetsTable($pdo);
                adsEnsureAuditTable($pdo);
                adsEnsureColumn($pdo, 'ads', 'target_states', "VARCHAR(255) NOT NULL DEFAULT ''");
                adsEnsureColumn($pdo, 'users', 'weekly_summary_enabled', 'TINYINT(1) NOT NULL DEFAULT 1');

                if (!$installed && $action === 'install') {
                    $stmt = $pdo->prepare(
                        "INSERT INTO users (display_name, email, password_hash, role, status)
                         VALUES (:name, :email, :hash, 'admin', 'active')"
                    );
                    $stmt->execute([
                        'name' => $displayName,
                        'email' => $email,
                        'hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $pdo->lastInsertId();
                    unset($_SESSION['csrf']);
                    header('Location: install.php?done=1');
                    exit;
                }
                if ($admin !== null) {
                    adsAuditLog($pdo, 'database_upgrade', 'Ran the ad server installer / database update.', (int) $admin['id']);
                }
                header('Location: install.php?done=1');
                exit;
            } catch (Throwable $e) {
                error_log('Ad server install failed: ' . $e->getMessage());
                $error = 'The database update failed: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle  = $installed ? 'Database update' : 'Install ad server';
$activePage = 'install.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1><?= $installed ? 'Database update' : 'Install FM Ad Server' ?></h1>

    <?php if ($done): ?>
        <p class="note">The database is ready. <a href="<?= $installed ? 'admin-health.php' : 'dashboard.php' ?>">Continue</a>.</p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <div class="card">
        <?php if ($installed): ?>
            <p>This updates the ad server database tables and columns. Existing ads, users, and wallet history are kept.</p>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="action" value="update">
                <button type="submit">Update database</button>
            </form>
            <p class="note">After the update, open <a href="admin-health.php">Health</a> to check the server.</p>
        <?php else: ?>
            <p>Create the ad server tables and your first admin account. Use the database details in <code>ads-config.php</code>.</p>
            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="action" value="install">
                <label>Admin name
                    <input type="text" name="display_name" required maxlength="100" autocomplete="name" value="<?= h((string) ($_POST['display_name'] ?? '')) ?>">
                </label>
                <label>Admin email
                    <input type="email" name="email" required autocomplete="email" value="<?= h((string) ($_POST['email'] ?? '')) ?>">
                </label>
                <label>Password (at least 12 characters)
                    <input type="password" name="password" required minlength="12" autocomplete="new-password">
                </label>
                <label>Confirm password
                    <input type="password" name="confirm_password" required minlength="12" autocomplete="new-password">
                </label>
                <button type="submit">Install ad server</button>
            </form>
        <?php endif; ?>
    </div>

<?php require __DIR__ . '/footer.php'; ?>

<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: advertiser accounts. Review registered advertisers (website, signup IP,
 * wallet and top-up status) and suspend or reactivate them.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);

$message     = '';
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Invalid request token.');
    }

    $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $action   = (string) ($_POST['action'] ?? '');

    if (!$targetId || $targetId < 1 || !in_array($action, ['suspend', 'activate'], true)) {
        $actionError = 'Invalid request.';
    } elseif ((int) $targetId === (int) $admin['id']) {
        $actionError = 'You cannot change your own account status.';
    } else {
        $targetStmt = $pdo->prepare(
            'SELECT id, role, email FROM users WHERE id = :id LIMIT 1'
        );
        $targetStmt->execute(['id' => $targetId]);
        $target = $targetStmt->fetch();

        if (!$target) {
            $actionError = 'That account could not be found.';
        } elseif ($target['role'] !== 'advertiser') {
            $actionError = 'Only advertiser accounts can be changed from this page.';
        } else {
            $newStatus = $action === 'suspend' ? 'suspended' : 'active';

            $update = $pdo->prepare(
                "UPDATE users
                 SET status = :status
                 WHERE id = :id AND role = 'advertiser'"
            );
            $update->execute([
                'status' => $newStatus,
                'id'     => $targetId,
            ]);

            if ($update->rowCount() === 1) {
                $message = $newStatus === 'suspended'
                    ? 'Account suspended.'
                    : 'Account reactivated.';
                adsAuditLog(
                    $pdo,
                    $newStatus === 'suspended' ? 'advertiser_suspend' : 'advertiser_activate',
                    'User #' . (int) $targetId . ' (' . (string) ($target['email'] ?? '') . ') status set to ' . $newStatus . '.',
                    (int) $admin['id']
                );
            } else {
                $message = 'No change was needed — the account already has that status.';
            }
        }
    }
}

$q      = trim((string) ($_GET['q'] ?? ''));
$where  = "u.role = 'advertiser'";
$params = [];

if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';

    // Separate placeholders: named params cannot repeat with native prepares.
    $where .= ' AND (u.display_name LIKE :q_name
                     OR u.email LIKE :q_email
                     OR u.website_url LIKE :q_site)';

    $params = [
        'q_name'  => $like,
        'q_email' => $like,
        'q_site'  => $like,
    ];
}

$sql = "SELECT u.id,
               u.display_name,
               u.email,
               u.status,
               u.website_url,
               u.registration_ip,
               u.created_at,
               COALESCE(w.balance_cents, 0) AS balance_cents,
               COALESCE(w.topup_cents, 0) AS topup_cents,
               w.last_topup_at,
               COALESCE(a.ads_total, 0) AS ads_total,
               COALESCE(a.ads_active, 0) AS ads_active
        FROM users AS u
        LEFT JOIN (
            SELECT user_id,
                   SUM(amount_cents) AS balance_cents,
                   SUM(CASE WHEN transaction_type = 'top_up'
                            THEN amount_cents ELSE 0 END) AS topup_cents,
                   MAX(CASE WHEN transaction_type = 'top_up'
                            THEN created_at END) AS last_topup_at
            FROM wallet_transactions
            GROUP BY user_id
        ) AS w ON w.user_id = u.id
        LEFT JOIN (
            SELECT owner_user_id,
                   COUNT(*) AS ads_total,
                   SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS ads_active
            FROM ads
            GROUP BY owner_user_id
        ) AS a ON a.owner_user_id = u.id
        WHERE {$where}
        ORDER BY u.created_at DESC, u.id DESC";

$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$advertisers = $listStmt->fetchAll();

$suspendedCount = 0;
foreach ($advertisers as $row) {
    if ($row['status'] !== 'active') {
        $suspendedCount++;
    }
}


$pageTitle  = 'Advertiser accounts';
$activePage = 'admin-users.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Advertiser accounts</h1>
    <p class="note">Every registered advertiser, with their signup IP, website and current
        wallet / top-up status. Suspend an account to block sign-in and keep its data.</p>

    

    <?php if ($message !== ''): ?>
        <p class="ok"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($actionError !== ''): ?>
        <p class="err"><?= h($actionError) ?></p>
    <?php endif; ?>

    <form class="search" method="get" action="admin-users.php">
        <label for="q" class="note">Search</label>
        <input id="q" type="search" name="q" value="<?= h($q) ?>"
               placeholder="Name, email, or website">
        <button type="submit">Search</button>
        <?php if ($q !== ''): ?>
            <a class="note" href="admin-users.php">Clear</a>
        <?php endif; ?>
    </form>

    <p class="note">
        <?= count($advertisers) ?> advertiser<?= count($advertisers) === 1 ? '' : 's' ?>
        <?= $q !== '' ? 'matching “' . h($q) . '”' : 'registered' ?>
        · <?= $suspendedCount ?> suspended
    </p>

    <?php if (!$advertisers): ?>
        <p>
            <?php if ($q !== ''): ?>
                No advertisers match that search.
            <?php else: ?>
                No advertisers have registered yet.
            <?php endif; ?>
        </p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Advertiser</th>
                    <th>Website</th>
                    <th>Signup IP</th>
                    <th>Signed up</th>
                    <th>Ads</th>
                    <th>Wallet</th>
                    <th>Top-ups</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($advertisers as $row): ?>
                    <?php
                        $isActive     = $row['status'] === 'active';
                        $website      = (string) ($row['website_url'] ?? '');
                        $signupIp     = (string) ($row['registration_ip'] ?? '');
                        $balanceCents = (int) ($row['balance_cents'] ?? 0);
                        $topupCents   = (int) ($row['topup_cents'] ?? 0);
                        $lastTopupAt  = (string) ($row['last_topup_at'] ?? '');
                        $adsTotal     = (int) ($row['ads_total'] ?? 0);
                        $adsActive    = (int) ($row['ads_active'] ?? 0);
                    ?>
                    <tr>
                        <td>
                            <a href="admin-user.php?id=<?= (int) $row['id'] ?>">
                                <?= h((string) $row['display_name']) ?>
                            </a>
                            <div class="note"><?= h((string) $row['email']) ?></div>
                        </td>
                        <td>
                            <?php if ($website !== ''): ?>
                                <a href="<?= h($website) ?>" target="_blank"
                                   rel="noopener noreferrer"><?= h($website) ?></a>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($signupIp !== ''): ?>
                                <?= h($signupIp) ?>
                            <?php else: ?>
                                <span class="muted">not recorded</span>
                            <?php endif; ?>
                        </td>
                        <td class="note"><?= h((string) $row['created_at']) ?></td>
                        <td class="num">
                            <?= $adsActive ?> active<br>
                            <span class="note"><?= $adsTotal ?> total</span>
                        </td>
                        <td class="num">
                            $<?= h(dollarsFromCents($balanceCents)) ?>
                        </td>
                        <td class="num">
                            $<?= h(dollarsFromCents($topupCents)) ?><br>
                            <span class="note">
                                <?= $lastTopupAt !== '' ? h($lastTopupAt) : 'never' ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $isActive ? 'badge-active' : 'badge-suspended' ?>">
                                <?= $isActive ? 'Active' : 'Suspended' ?>
                            </span>
                        </td>
                        <td>
                            <div class="row-actions">
                                <a href="admin-user.php?id=<?= (int) $row['id'] ?>">Details</a>

                                <form method="post" action="admin-users.php">
                                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                    <?php if ($isActive): ?>
                                        <button type="submit" name="action" value="suspend"
                                            onclick="return confirm('Suspend this advertiser? They will be signed out and unable to sign in.');">
                                            Suspend
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" name="action" value="activate">
                                            Reactivate
                                        </button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

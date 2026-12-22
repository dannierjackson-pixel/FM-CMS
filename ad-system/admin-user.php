<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: one advertiser account in detail — profile, website, signup IP,
 * wallet / top-up history, submitted ads, and suspend / reactivate.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId || $userId < 1) {
    http_response_code(404);
    exit('Account not found.');
}

$message     = '';
$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Invalid request token.');
    }

    $action = (string) ($_POST['action'] ?? '');

    if (!in_array($action, ['suspend', 'activate'], true)) {
        $actionError = 'Invalid request.';
    } elseif ((int) $userId === (int) $admin['id']) {
        $actionError = 'You cannot change your own account status.';
    } else {
        $check = $pdo->prepare(
            'SELECT id, role FROM users WHERE id = :id LIMIT 1'
        );
        $check->execute(['id' => $userId]);
        $target = $check->fetch();

        if (!$target) {
            http_response_code(404);
            exit('Account not found.');
        }

        if ($target['role'] !== 'advertiser') {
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
                'id'     => $userId,
            ]);

            $message = $update->rowCount() === 1
                ? ($newStatus === 'suspended' ? 'Account suspended.' : 'Account reactivated.')
                : 'No change was needed — the account already has that status.';
        }
    }
}

$userStmt = $pdo->prepare(
    'SELECT id, display_name, email, role, status, website_url,
            registration_ip, created_at, auto_reload_enabled, auto_reload_amount_cents,
            stripe_payment_method_brand, stripe_payment_method_last4
     FROM users
     WHERE id = :id
     LIMIT 1'
);
$userStmt->execute(['id' => $userId]);
$account = $userStmt->fetch();

if (!$account) {
    http_response_code(404);
    exit('Account not found.');
}

$walletStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount_cents), 0) AS balance_cents,
            COALESCE(SUM(CASE WHEN transaction_type = 'top_up'
                              THEN amount_cents ELSE 0 END), 0) AS topup_cents,
            MAX(CASE WHEN transaction_type = 'top_up'
                     THEN created_at END) AS last_topup_at
     FROM wallet_transactions
     WHERE user_id = :id"
);
$walletStmt->execute(['id' => $userId]);
$wallet = $walletStmt->fetch();

$adsStmt = $pdo->prepare(
    "SELECT a.id,
            a.name,
            a.zone,
            a.status,
            a.created_at,
            COALESCE(SUM(CASE WHEN e.event_type = 'impression' THEN 1 ELSE 0 END), 0)
                AS impressions,
            COALESCE(SUM(CASE WHEN e.event_type = 'click' THEN 1 ELSE 0 END), 0)
                AS clicks
     FROM ads AS a
     LEFT JOIN ad_events AS e ON e.ad_id = a.id
     WHERE a.owner_user_id = :owner_id
     GROUP BY a.id, a.name, a.zone, a.status, a.created_at
     ORDER BY a.created_at DESC"
);
$adsStmt->execute(['owner_id' => $userId]);
$ads = $adsStmt->fetchAll();

$checkoutStmt = $pdo->prepare(
    "SELECT amount_cents, currency, status, created_at, paid_at
     FROM payment_checkouts
     WHERE user_id = :id
     ORDER BY created_at DESC
     LIMIT 10"
);
$checkoutStmt->execute(['id' => $userId]);
$checkouts = $checkoutStmt->fetchAll();

$isActive     = $account['status'] === 'active';
$website      = (string) ($account['website_url'] ?? '');
$signupIp     = (string) ($account['registration_ip'] ?? '');
$balanceCents = (int) ($wallet['balance_cents'] ?? 0);
$topupCents   = (int) ($wallet['topup_cents'] ?? 0);
$lastTopupAt  = (string) ($wallet['last_topup_at'] ?? '');
$isAdvertiser = $account['role'] === 'advertiser';
$autoReloadEnabled = !empty($account['auto_reload_enabled']);
$autoReloadAmount = (int) ($account['auto_reload_amount_cents'] ?? 0);
$savedCardBrand = trim((string) ($account['stripe_payment_method_brand'] ?? ''));
$savedCardLast4 = trim((string) ($account['stripe_payment_method_last4'] ?? ''));
$hasSavedCard = $savedCardBrand !== '' || $savedCardLast4 !== '';
$pageTitle  = 'Advertiser: ' . (string) $account['display_name'];
$activePage = 'admin-user.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1><?= h((string) $account['display_name']) ?></h1>
    <p class="note"><?= h((string) $account['email']) ?></p>

    

    <?php if ($message !== ''): ?>
        <p class="ok"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($actionError !== ''): ?>
        <p class="err"><?= h($actionError) ?></p>
    <?php endif; ?>

    <h2>Account</h2>
    <div class="card">
        <dl>
            <dt>Display name</dt>
            <dd><?= h((string) $account['display_name']) ?></dd>

            <dt>Email</dt>
            <dd><?= h((string) $account['email']) ?></dd>

            <dt>Website</dt>
            <dd>
                <?php if ($website !== ''): ?>
                    <a href="<?= h($website) ?>" target="_blank"
                       rel="noopener noreferrer"><?= h($website) ?></a>
                <?php else: ?>
                    <span class="note">Not set</span>
                <?php endif; ?>
            </dd>

            <dt>Signup IP</dt>
            <dd><?= $signupIp !== '' ? h($signupIp) : '<span class="note">Not recorded</span>' ?></dd>

            <dt>Signed up</dt>
            <dd><?= h((string) $account['created_at']) ?></dd>

            <dt>Account type</dt>
            <dd><?= $isAdvertiser ? 'Advertiser' : 'Administrator' ?></dd>

            <dt>Status</dt>
            <dd>
                <span class="badge <?= $isActive ? 'badge-active' : 'badge-suspended' ?>">
                    <?= $isActive ? 'Active' : 'Suspended' ?>
                </span>
            </dd>

            <dt>Automatic top-up</dt>
            <dd>
                <?php if ($autoReloadEnabled): ?>
                    <span class="badge badge-active">On</span>
                    $<?= h(dollarsFromCents($autoReloadAmount)) ?>
                <?php else: ?>
                    <span class="badge">Off</span>
                <?php endif; ?>
                <?php if ($hasSavedCard): ?>
                    <div class="note">Saved card:
                        <?= h($savedCardBrand !== '' ? ucfirst($savedCardBrand) : 'Card') ?>
                        <?= $savedCardLast4 !== '' ? ' ending in ' . h($savedCardLast4) : '' ?></div>
                <?php else: ?>
                    <div class="note">No saved card</div>
                <?php endif; ?>
            </dd>
        </dl>

        <?php if ($isAdvertiser): ?>
            <div class="nav" style="margin-bottom:0;">
                <form method="post" action="admin-user.php?id=<?= (int) $account['id'] ?>"
                      style="margin:0;">
                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                    <?php if ($isActive): ?>
                        <button type="submit" name="action" value="suspend"
                            onclick="return confirm('Suspend this advertiser? They will be signed out and unable to sign in.');">
                            Suspend account
                        </button>
                    <?php else: ?>
                        <button type="submit" name="action" value="activate">
                            Reactivate account
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <h2>Wallet and top-up status</h2>
    <div class="card">
        <div class="stats">
            <p>Balance: <strong>$<?= h(dollarsFromCents($balanceCents)) ?></strong>
                <?= h(ADS_CURRENCY) ?></p>
            <p>Total topped up: <strong>$<?= h(dollarsFromCents($topupCents)) ?></strong>
                <?= h(ADS_CURRENCY) ?></p>
            <p>Last top-up:
                <?= $lastTopupAt !== '' ? h($lastTopupAt) : '<span class="note">never</span>' ?>
            </p>
        </div>
    </div>

    <?php if ($checkouts): ?>
        <h2>Recent top-up attempts</h2>
        <table>
            <thead>
                <tr>
                    <th>Started</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Paid</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($checkouts as $checkout): ?>
                    <tr>
                        <td class="note"><?= h((string) $checkout['created_at']) ?></td>
                        <td class="num">$<?= h(dollarsFromCents((int) $checkout['amount_cents'])) ?>
                            <?= h((string) $checkout['currency']) ?></td>
                        <td><?= h((string) $checkout['status']) ?></td>
                        <td class="note">
                            <?= $checkout['paid_at'] !== null
                                ? h((string) $checkout['paid_at'])
                                : '—' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h2>Ads</h2>
    <p class="note">
        <a href="ads.php?user=<?= (int) $account['id'] ?>">View and search this advertiser’s ads</a>
        — open one to see it full size or delete it.
    </p>

    <?php if (!$ads): ?>
        <p class="note">This advertiser has not submitted any ads yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Zone</th>
                    <th>Status</th>
                    <th>Impressions</th>
                    <th>Clicks</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ads as $ad): ?>
                    <tr>
                        <td><?= h((string) $ad['name']) ?></td>
                        <td><?= h((string) $ad['zone']) ?></td>
                        <td class="status-<?= h((string) $ad['status']) ?>">
                            <?= h((string) $ad['status']) ?>
                        </td>
                        <td class="num"><?= (int) $ad['impressions'] ?></td>
                        <td class="num"><?= (int) $ad['clicks'] ?></td>
                        <td class="note"><?= h((string) $ad['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

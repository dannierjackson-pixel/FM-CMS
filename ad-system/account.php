<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser account: review account details, update the website / display name,
 * and change the password.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user   = requireLogin($pdo);
$userId = (int) $user['id'];

$stmt = $pdo->prepare(
    'SELECT id, display_name, email, role, status, website_url,
            registration_ip, created_at
     FROM users
     WHERE id = :id
     LIMIT 1'
);
$stmt->execute(['id' => $userId]);
$account = $stmt->fetch();

if (!$account) {
    http_response_code(404);
    exit('Account not found.');
}

$profileError  = '';
$passwordError = '';
$notice        = '';

$displayName = (string) $account['display_name'];
$websiteUrl  = (string) ($account['website_url'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = (string) ($_POST['form'] ?? '');

    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        if ($form === 'password') {
            $passwordError = 'Please reload the page and try again.';
        } else {
            $profileError = 'Please reload the page and try again.';
        }
    } elseif ($form === 'profile') {
        $displayName = trim((string) ($_POST['display_name'] ?? ''));
        $websiteUrl  = trim((string) ($_POST['website_url'] ?? ''));

        if ($displayName === '' || mb_strlen($displayName) > 100) {
            $profileError = 'Enter a name of 1–100 characters.';
        } elseif ($websiteUrl !== '' && !isValidHttpUrl($websiteUrl)) {
            $profileError = 'Enter a website URL starting with http:// or https://, or leave it blank.';
        } else {
            $update = $pdo->prepare(
                'UPDATE users
                 SET display_name = :name, website_url = :website
                 WHERE id = :id'
            );
            $update->execute([
                'name'    => $displayName,
                'website' => $websiteUrl !== '' ? $websiteUrl : null,
                'id'      => $userId,
            ]);

            $account['display_name'] = $displayName;
            $account['website_url']  = $websiteUrl !== '' ? $websiteUrl : null;
            $notice = 'Your account details were saved.';
        }
    } elseif ($form === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $hashStmt = $pdo->prepare(
            'SELECT password_hash FROM users WHERE id = :id LIMIT 1'
        );
        $hashStmt->execute(['id' => $userId]);
        $hashRow = $hashStmt->fetch();
        $hash    = (string) ($hashRow['password_hash'] ?? '');

        if ($hash === '' || !password_verify($current, $hash)) {
            $passwordError = 'Your current password is not correct.';
        } elseif (strlen($new) < 12) {
            $passwordError = 'Use a new password with at least 12 characters.';
        } elseif ($new !== $confirm) {
            $passwordError = 'The new passwords do not match.';
        } elseif ($new === $current) {
            $passwordError = 'Choose a password that differs from your current one.';
        } else {
            $update = $pdo->prepare(
                'UPDATE users SET password_hash = :hash WHERE id = :id'
            );
            $update->execute([
                'hash' => password_hash($new, PASSWORD_DEFAULT),
                'id'   => $userId,
            ]);

            session_regenerate_id(true);
            $notice = 'Your password was changed.';
        }
    } else {
        $profileError = 'Unknown form submission. Please reload the page.';
    }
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

$balanceCents = (int) ($wallet['balance_cents'] ?? 0);
$topupCents   = (int) ($wallet['topup_cents'] ?? 0);
$lastTopupAt  = (string) ($wallet['last_topup_at'] ?? '');
$isActive     = $account['status'] === 'active';
$website      = (string) ($account['website_url'] ?? '');
$signupIp     = (string) ($account['registration_ip'] ?? '');


$pageTitle  = 'My account';
$activePage = 'account.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1>My account</h1>
    <p class="note">Review the details we hold for you, update your website, or change
        your password.</p>

    

    <?php if ($notice !== ''): ?>
        <p class="ok"><?= h($notice) ?></p>
    <?php endif; ?>

    <h2>Account details</h2>
    <div class="card">
        <dl>
            <dt>Display name</dt>
            <dd><?= h((string) $account['display_name']) ?></dd>

            <dt>Email (sign-in)</dt>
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

            <dt>Account type</dt>
            <dd><?= $account['role'] === 'admin' ? 'Administrator' : 'Advertiser' ?></dd>

            <dt>Status</dt>
            <dd>
                <span class="badge <?= $isActive ? 'badge-active' : 'badge-suspended' ?>">
                    <?= $isActive ? 'Active' : 'Suspended' ?>
                </span>
            </dd>

            <dt>Signed up</dt>
            <dd><?= h((string) $account['created_at']) ?></dd>

            <dt>Signup IP</dt>
            <dd><?= $signupIp !== '' ? h($signupIp) : '<span class="note">Not recorded</span>' ?></dd>

            <dt>Wallet balance</dt>
            <dd><strong>$<?= h(dollarsFromCents($balanceCents)) ?></strong>
                <?= h(ADS_CURRENCY) ?></dd>

            <dt>Total topped up</dt>
            <dd>$<?= h(dollarsFromCents($topupCents)) ?> <?= h(ADS_CURRENCY) ?></dd>

            <dt>Last top-up</dt>
            <dd>
                <?= $lastTopupAt !== '' ? h($lastTopupAt) : '<span class="note">No top-ups yet</span>' ?>
            </dd>
        </dl>
    </div>

    <h2>Update details</h2>

    <?php if ($profileError !== ''): ?>
        <p class="err"><?= h($profileError) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="form" value="profile">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

        <label for="display_name">Display name</label>
        <input id="display_name" type="text" name="display_name" maxlength="100"
               required autocomplete="name"
               value="<?= h($displayName) ?>">

        <label for="website_url">Website URL</label>
        <input id="website_url" type="url" name="website_url" maxlength="2048"
               placeholder="https://example.com" autocomplete="url"
               value="<?= h($websiteUrl) ?>">

        <button type="submit">Save details</button>
    </form>

    <h2>Change password</h2>

    <?php if ($passwordError !== ''): ?>
        <p class="err"><?= h($passwordError) ?></p>
    <?php endif; ?>

    <form method="post" autocomplete="off">
        <input type="hidden" name="form" value="password">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

        <label for="current_password">Current password</label>
        <input id="current_password" type="password" name="current_password"
               required autocomplete="current-password">

        <label for="new_password">New password (at least 12 characters)</label>
        <input id="new_password" type="password" name="new_password"
               required minlength="12" autocomplete="new-password">

        <label for="confirm_password">Confirm new password</label>
        <input id="confirm_password" type="password" name="confirm_password"
               required minlength="12" autocomplete="new-password">

        <button type="submit">Change password</button>
    </form>

<?php require __DIR__ . '/footer.php'; ?>

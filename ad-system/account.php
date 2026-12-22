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
            registration_ip, created_at, auto_reload_enabled, auto_reload_amount_cents,
            stripe_customer_id, stripe_payment_method_id,
            stripe_payment_method_brand, stripe_payment_method_last4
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
$autoReloadError = '';
$notice        = '';

$displayName = (string) $account['display_name'];
$websiteUrl  = (string) ($account['website_url'] ?? '');

$hasWeeklySetting = false;
try {
    $hasWeeklySetting = adsColumnExists($pdo, 'users', 'weekly_summary_enabled');
} catch (Throwable $e) {
    $hasWeeklySetting = false;
}
$weeklySummaryEnabled = true;
if ($hasWeeklySetting) {
    $weeklyStmt = $pdo->prepare('SELECT weekly_summary_enabled FROM users WHERE id = :id LIMIT 1');
    $weeklyStmt->execute(['id' => $userId]);
    $weeklySummaryEnabled = (int) $weeklyStmt->fetchColumn() === 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = (string) ($_POST['form'] ?? '');

    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        if ($form === 'password') {
            $passwordError = 'Please reload the page and try again.';
        } elseif (in_array($form, ['auto_reload_save', 'auto_reload_setup'], true)) {
            $autoReloadError = 'Please reload the page and try again.';
        } else {
            $profileError = 'Please reload the page and try again.';
        }
    } elseif ($form === 'auto_reload_save') {
        $amount = filter_input(INPUT_POST, 'amount_cents', FILTER_VALIDATE_INT);
        $enabled = !empty($_POST['auto_reload_enabled']) ? 1 : 0;

        if (!$amount || !in_array($amount, ADS_TOPUP_PRESETS_CENTS, true)) {
            $autoReloadError = 'Choose a valid automatic top-up amount.';
        } elseif ($enabled && trim((string) ($account['stripe_payment_method_id'] ?? '')) === '') {
            $autoReloadError = 'Save a card before you turn on automatic top-up.';
        } else {
            $update = $pdo->prepare(
                'UPDATE users
                 SET auto_reload_enabled = :enabled, auto_reload_amount_cents = :amount
                 WHERE id = :id'
            );
            $update->execute([
                'enabled' => $enabled,
                'amount' => (int) $amount,
                'id' => $userId,
            ]);
            $account['auto_reload_enabled'] = $enabled;
            $account['auto_reload_amount_cents'] = (int) $amount;
            $notice = 'Automatic top-up settings saved.';
        }
    } elseif ($form === 'auto_reload_setup') {
        $amount = filter_input(INPUT_POST, 'amount_cents', FILTER_VALIDATE_INT);

        if (!stripeIsConfigured()) {
            $autoReloadError = 'Online payments are not configured yet. Contact the site owner.';
        } elseif (!$amount || !in_array($amount, ADS_TOPUP_PRESETS_CENTS, true)) {
            $autoReloadError = 'Choose a valid automatic top-up amount.';
        } else {
            try {
                $customerId = trim((string) ($account['stripe_customer_id'] ?? ''));
                if ($customerId === '') {
                    $customer = stripeRequest('POST', 'customers', [
                        'email' => (string) $account['email'],
                        'name' => (string) $account['display_name'],
                        'metadata[user_id]' => (string) $userId,
                    ]);
                    $customerId = (string) ($customer['id'] ?? '');
                    if ($customerId === '') {
                        throw new RuntimeException('Stripe did not return a customer.');
                    }
                    $update = $pdo->prepare(
                        'UPDATE users SET stripe_customer_id = :customer WHERE id = :id'
                    );
                    $update->execute(['customer' => $customerId, 'id' => $userId]);
                    $account['stripe_customer_id'] = $customerId;
                }

                $session = stripeRequest('POST', 'checkout/sessions', [
                    'mode' => 'setup',
                    'customer' => $customerId,
                    'payment_method_types[0]' => 'card',
                    'success_url' => adsPublicUrl('account.php?auto_reload=setup'),
                    'cancel_url' => adsPublicUrl('account.php?auto_reload=canceled'),
                    'metadata[user_id]' => (string) $userId,
                    'metadata[auto_reload_amount_cents]' => (string) $amount,
                ]);
                $setupUrl = (string) ($session['url'] ?? '');
                if ($setupUrl === '') {
                    throw new RuntimeException('Stripe did not return a card setup page.');
                }

                header('Location: ' . $setupUrl, true, 303);
                exit;
            } catch (Throwable $e) {
                error_log('Automatic top-up card setup failed: ' . $e->getMessage());
                $autoReloadError = 'Could not start card setup. Please try again later.';
            }
        }
    } elseif ($form === 'profile') {
        $displayName = trim((string) ($_POST['display_name'] ?? ''));
        $websiteUrl  = trim((string) ($_POST['website_url'] ?? ''));
        $weeklySummaryEnabled = !empty($_POST['weekly_summary_enabled']);

        if ($displayName === '' || mb_strlen($displayName) > 100) {
            $profileError = 'Enter a name of 1–100 characters.';
        } elseif ($websiteUrl !== '' && !isValidHttpUrl($websiteUrl)) {
            $profileError = 'Enter a website URL starting with http:// or https://, or leave it blank.';
        } else {
            $updateSql = 'UPDATE users SET display_name = :name, website_url = :website';
            $updateParams = [
                'name'    => $displayName,
                'website' => $websiteUrl !== '' ? $websiteUrl : null,
                'id'      => $userId,
            ];
            if ($hasWeeklySetting) {
                $updateSql .= ', weekly_summary_enabled = :weekly';
                $updateParams['weekly'] = $weeklySummaryEnabled ? 1 : 0;
            }
            $updateSql .= ' WHERE id = :id';
            $update = $pdo->prepare($updateSql);
            $update->execute($updateParams);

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

$receiptsStmt = $pdo->prepare(
    "SELECT id, amount_cents, currency, transaction_type, description, created_at
     FROM wallet_transactions
     WHERE user_id = :id AND transaction_type IN ('top_up', 'refund', 'adjustment')
     ORDER BY id DESC LIMIT 20"
);
$receiptsStmt->execute(['id' => $userId]);
$receipts = $receiptsStmt->fetchAll();

$pricing           = adsPricing($pdo);
$lowWalletCents    = max(0, (int) ($pricing['wallet_low_alert_cents'] ?? 500));
$autoReloadEnabled = !empty($account['auto_reload_enabled']);
$autoReloadAmount  = (int) ($account['auto_reload_amount_cents'] ?? 0);
$savedCardBrand    = trim((string) ($account['stripe_payment_method_brand'] ?? ''));
$savedCardLast4    = trim((string) ($account['stripe_payment_method_last4'] ?? ''));
$hasSavedCard      = trim((string) ($account['stripe_payment_method_id'] ?? '')) !== '';
$stripeConfigured  = stripeIsConfigured();
$autoReloadDefault = in_array($autoReloadAmount, ADS_TOPUP_PRESETS_CENTS, true) ? $autoReloadAmount : 2500;

if (($_GET['auto_reload'] ?? '') === 'canceled' && $autoReloadError === '') {
    $autoReloadError = 'Card setup was canceled. No card was saved.';
} elseif (($_GET['auto_reload'] ?? '') === 'setup' && $notice === '') {
    $notice = 'Card saved. Your automatic top-up setting will be updated when Stripe confirms the card.';
}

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

    <h2>Automatic top-up</h2>

    <?php if ($autoReloadError !== ''): ?>
        <p class="err"><?= h($autoReloadError) ?></p>
    <?php endif; ?>

    <div class="card">
        <p>
            Status:
            <?php if ($autoReloadEnabled): ?>
                <span class="badge badge-active">On</span>
                $<?= h(dollarsFromCents($autoReloadAmount)) ?> when the balance is at or below
                $<?= h(dollarsFromCents($lowWalletCents)) ?>.
            <?php else: ?>
                <span class="badge">Off</span>
            <?php endif; ?>
        </p>
        <p>
            Saved card:
            <?php if ($hasSavedCard): ?>
                <strong><?= h($savedCardBrand !== '' ? ucfirst($savedCardBrand) : 'Card') ?>
                <?= $savedCardLast4 !== '' ? ' ending in ' . h($savedCardLast4) : '' ?></strong>
            <?php else: ?>
                <span class="note">No saved card</span>
            <?php endif; ?>
        </p>

        <?php if (!$stripeConfigured && !$hasSavedCard): ?>
            <p class="note">Online payments are not enabled yet. The site owner needs to add
                Stripe keys in <code>ads-config.php</code>.</p>
        <?php elseif ($hasSavedCard): ?>
            <form method="post">
                <input type="hidden" name="form" value="auto_reload_save">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

                <label>
                    <input type="checkbox" name="auto_reload_enabled" value="1"
                        <?= $autoReloadEnabled ? 'checked' : '' ?>>
                    Turn on automatic top-up
                </label>

                <label for="auto_reload_amount_save">Top-up amount</label>
                <select id="auto_reload_amount_save" name="amount_cents" required>
                    <?php foreach (ADS_TOPUP_PRESETS_CENTS as $cents): ?>
                        <option value="<?= (int) $cents ?>" <?= (int) $cents === $autoReloadDefault ? 'selected' : '' ?>>
                            $<?= h(dollarsFromCents($cents)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit">Save automatic top-up</button>
            </form>

            <?php if ($stripeConfigured): ?>
                <form method="post" style="margin-top:0.75rem;">
                    <input type="hidden" name="form" value="auto_reload_setup">
                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="amount_cents" value="<?= (int) $autoReloadDefault ?>">
                    <button type="submit">Replace saved card</button>
                    <span class="note">Uses the same top-up amount.</span>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p class="note">Save a card in Stripe to turn on automatic top-up. The card is
                charged only when the wallet balance is low.</p>
            <form method="post">
                <input type="hidden" name="form" value="auto_reload_setup">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

                <label for="auto_reload_amount_setup">Top-up amount</label>
                <select id="auto_reload_amount_setup" name="amount_cents" required>
                    <?php foreach (ADS_TOPUP_PRESETS_CENTS as $cents): ?>
                        <option value="<?= (int) $cents ?>" <?= (int) $cents === 2500 ? 'selected' : '' ?>>
                            $<?= h(dollarsFromCents($cents)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit">Save card and turn on automatic top-up</button>
            </form>
        <?php endif; ?>
    </div>

    <h2>Receipts</h2>
    <div class="card">
        <?php if (!$receipts): ?>
            <p class="note">No receipts yet. Receipts appear here after a wallet top-up, refund or adjustment.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr><th>Receipt</th><th>Date</th><th>Type</th><th>Amount</th><th>Description</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($receipts as $receipt): ?>
                        <tr>
                            <td><a href="receipt.php?id=<?= (int) $receipt['id'] ?>">FM-ADS-<?= str_pad((string) $receipt['id'], 6, '0', STR_PAD_LEFT) ?></a></td>
                            <td><?= h((string) $receipt['created_at']) ?></td>
                            <td><?= h((string) $receipt['transaction_type']) ?></td>
                            <td>$<?= h(dollarsFromCents((int) $receipt['amount_cents'])) ?> <?= h((string) $receipt['currency']) ?></td>
                            <td><?= h((string) ($receipt['description'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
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

        <?php if ($hasWeeklySetting): ?>
            <label style="display:flex;gap:8px;align-items:center;margin-bottom:12px;">
                <input type="checkbox" name="weekly_summary_enabled" value="1" <?= $weeklySummaryEnabled ? 'checked' : '' ?>>
                Send me a weekly performance summary email
            </label>
        <?php endif; ?>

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

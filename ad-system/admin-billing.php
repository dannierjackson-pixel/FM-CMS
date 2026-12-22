<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: wallet adjustment, refund, receipts and failed automatic top-ups.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);
$error = '';
$message = '';
$receiptId = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'adjust') {
            $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
            $entryType = (string) ($_POST['entry_type'] ?? 'adjustment');
            $direction = (string) ($_POST['direction'] ?? 'credit');
            $amountCents = dollarsToCents(trim((string) ($_POST['amount'] ?? '')));
            $note = trim((string) ($_POST['note'] ?? ''));

            if (!in_array($entryType, ['adjustment', 'refund'], true)) {
                $error = 'Choose adjustment or refund.';
            } elseif (!in_array($direction, ['credit', 'debit'], true)) {
                $error = 'Choose add funds or remove funds.';
            } elseif ($entryType === 'refund' && $direction === 'debit') {
                $error = 'A refund must add funds to the wallet.';
            } elseif (!$userId) {
                $error = 'Choose an advertiser.';
            } elseif ($amountCents === null || $amountCents <= 0 || $amountCents > 1000000) {
                $error = 'Enter an amount from 0.01 to 10000.00.';
            } elseif (mb_strlen($note) < 3 || mb_strlen($note) > 255) {
                $error = 'Enter a note of 3 to 255 characters.';
            } else {
                $userStmt = $pdo->prepare('SELECT id, email, role FROM users WHERE id = :id LIMIT 1');
                $userStmt->execute(['id' => $userId]);
                $target = $userStmt->fetch();
                if (!$target) {
                    $error = 'That advertiser was not found.';
                } else {
                    $signed = $direction === 'credit' ? $amountCents : -$amountCents;
                    $balance = walletBalanceCents($pdo, (int) $target['id']);
                    if ($signed < 0 && $balance + $signed < 0) {
                        $error = 'The deduction is larger than the wallet balance.';
                    } else {
                        try {
                            $stmt = $pdo->prepare(
                                "INSERT INTO wallet_transactions
                                    (user_id, amount_cents, currency, transaction_type, description)
                                 VALUES
                                    (:user_id, :amount_cents, :currency, :type, :description)"
                            );
                            $stmt->execute([
                                'user_id' => (int) $target['id'],
                                'amount_cents' => $signed,
                                'currency' => ADS_CURRENCY,
                                'type' => $entryType,
                                'description' => $note,
                            ]);
                            $receiptId = (int) $pdo->lastInsertId();
                            $label = $entryType === 'refund' ? 'Refund' : 'Adjustment';
                            $message = $label . ' of $' . dollarsFromCents(abs($signed)) . ' saved for '
                                . (string) $target['email'] . '. Receipt #' . $receiptId . '.';
                            adsAuditLog(
                                $pdo,
                                'wallet_' . $entryType,
                                $label . ' for user #' . (int) $target['id'] . ' (' . (string) $target['email']
                                    . '): ' . ($signed >= 0 ? '+' : '-') . '$' . dollarsFromCents(abs($signed))
                                    . ' ' . ADS_CURRENCY . '. Note: ' . $note . ' Receipt #' . $receiptId . '.',
                                (int) $admin['id']
                            );
                        } catch (Throwable $e) {
                            error_log('Wallet adjustment failed: ' . $e->getMessage());
                            $error = 'The wallet change could not be saved.';
                        }
                    }
                }
            }
        } elseif ($action === 'retry_reload') {
            $reloadId = filter_input(INPUT_POST, 'reload_id', FILTER_VALIDATE_INT);
            if (!$reloadId) {
                $error = 'Invalid retry request.';
            } else {
                $stmt = $pdo->prepare(
                    "SELECT l.id, l.user_id, l.status, l.amount_cents, u.email
                     FROM auto_reload_log AS l
                     JOIN users AS u ON u.id = l.user_id
                     WHERE l.id = :id LIMIT 1"
                );
                $stmt->execute(['id' => $reloadId]);
                $log = $stmt->fetch();
                if (!$log || !in_array((string) $log['status'], ['failed', 'requires_action'], true)) {
                    $error = 'That automatic top-up attempt cannot be retried.';
                } else {
                    // Move the failed attempt outside the 1-hour cooldown so the next cron can try again.
                    $pdo->prepare("UPDATE auto_reload_log SET created_at = DATE_SUB(NOW(), INTERVAL 2 HOUR) WHERE id = :id")
                        ->execute(['id' => $reloadId]);
                    adsAuditLog(
                        $pdo,
                        'auto_reload_retry',
                        'Cleared failed automatic top-up #' . (int) $reloadId . ' for user #' . (int) $log['user_id']
                            . ' (' . (string) $log['email'] . '). The next cron run will retry the saved card.',
                        (int) $admin['id']
                    );
                    $message = 'Retry scheduled. The next cron run will try the saved card again.';
                }
            }
        }
    }
}

$advertisers = $pdo->query(
    "SELECT u.id, u.display_name, u.email, u.status,
            COALESCE((SELECT SUM(w.amount_cents) FROM wallet_transactions AS w WHERE w.user_id = u.id), 0) AS balance_cents
     FROM users AS u
     WHERE u.role = 'advertiser'
     ORDER BY u.display_name ASC"
)->fetchAll();

$failed = $pdo->query(
    "SELECT l.id, l.user_id, l.amount_cents, l.status, l.error_message, l.created_at,
            u.display_name, u.email, u.auto_reload_enabled
     FROM auto_reload_log AS l
     JOIN users AS u ON u.id = l.user_id
     WHERE l.status IN ('failed', 'requires_action')
     ORDER BY l.id DESC
     LIMIT 50"
)->fetchAll();

$recent = $pdo->query(
    "SELECT w.id, w.user_id, w.amount_cents, w.currency, w.transaction_type, w.description,
            w.provider_reference, w.created_at, u.display_name, u.email
     FROM wallet_transactions AS w
     JOIN users AS u ON u.id = w.user_id
     WHERE w.transaction_type IN ('top_up', 'refund', 'adjustment')
     ORDER BY w.id DESC
     LIMIT 30"
)->fetchAll();

$pageTitle  = 'Billing';
$activePage = 'admin-billing.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Billing tools</h1>

    <?php if ($message !== ''): ?>
        <p class="note"><?= h($message) ?>
            <?php if ($receiptId > 0): ?>
                <a href="receipt.php?id=<?= $receiptId ?>">Open receipt</a>
            <?php endif; ?>
        </p>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <div class="card">
        <h2>Wallet adjustment or refund</h2>
        <p class="note">Every change adds a wallet ledger row and an audit log entry. A refund can only add funds.</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <input type="hidden" name="action" value="adjust">
            <label>Advertiser
                <select name="user_id" required>
                    <option value="">Choose an advertiser</option>
                    <?php foreach ($advertisers as $adv): ?>
                        <option value="<?= (int) $adv['id'] ?>">
                            <?= h((string) $adv['display_name']) ?> · <?= h((string) $adv['email']) ?>
                            · balance $<?= h(dollarsFromCents((int) $adv['balance_cents'])) ?>
                            <?= $adv['status'] !== 'active' ? ' (' . h((string) $adv['status']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Type
                <select name="entry_type">
                    <option value="adjustment">Adjustment</option>
                    <option value="refund">Refund</option>
                </select>
            </label>
            <label>Direction
                <select name="direction">
                    <option value="credit">Add funds to wallet</option>
                    <option value="debit">Remove funds from wallet</option>
                </select>
            </label>
            <label>Amount (<?= h(ADS_CURRENCY) ?>)
                <input type="text" name="amount" inputmode="decimal" required placeholder="10.00">
            </label>
            <label>Note (shown on the receipt and audit log)
                <input type="text" name="note" required minlength="3" maxlength="255"
                       placeholder="Reason for this wallet change">
            </label>
            <button type="submit">Save wallet change</button>
        </form>
    </div>

    <div class="card">
        <h2>Failed automatic top-ups</h2>
        <?php if (!$failed): ?>
            <p class="note">No failed automatic top-up attempts.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr><th>Time</th><th>Advertiser</th><th>Amount</th><th>Status</th><th>Error</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($failed as $row): ?>
                        <tr>
                            <td><?= h((string) $row['created_at']) ?></td>
                            <td><?= h((string) $row['display_name']) ?><br><span class="note"><?= h((string) $row['email']) ?></span></td>
                            <td>$<?= h(dollarsFromCents((int) $row['amount_cents'])) ?></td>
                            <td><?= h((string) $row['status']) ?></td>
                            <td><?= h((string) ($row['error_message'] ?: '—')) ?></td>
                            <td>
                                <form method="post">
                                    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="retry_reload">
                                    <input type="hidden" name="reload_id" value="<?= (int) $row['id'] ?>">
                                    <button type="submit">Retry on next cron</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="note">Retry clears the 1-hour cooldown for that attempt. The next cron run tries the saved card again. Check that the advertiser has automatic top-up on and a saved card.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Recent receipts</h2>
        <?php if (!$recent): ?>
            <p class="note">No wallet receipts yet.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr><th>Receipt</th><th>Time</th><th>Advertiser</th><th>Type</th><th>Amount</th><th>Description</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recent as $row): ?>
                        <tr>
                            <td><a href="receipt.php?id=<?= (int) $row['id'] ?>">#<?= (int) $row['id'] ?></a></td>
                            <td><?= h((string) $row['created_at']) ?></td>
                            <td><?= h((string) $row['display_name']) ?><br><span class="note"><?= h((string) $row['email']) ?></span></td>
                            <td><?= h((string) $row['transaction_type']) ?></td>
                            <td>$<?= h(dollarsFromCents((int) $row['amount_cents'])) ?></td>
                            <td><?= h((string) ($row['description'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php require __DIR__ . '/footer.php'; ?>

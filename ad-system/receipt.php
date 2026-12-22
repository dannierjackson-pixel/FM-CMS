<?php
/**
 * Family Market CMS - Client Ad Server
 * Wallet top-up / refund / adjustment receipt.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user = requireLogin($pdo);
$receiptId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$receiptId || $receiptId < 1) {
    http_response_code(400);
    exit('Invalid receipt number.');
}

$stmt = $pdo->prepare(
    "SELECT w.id, w.user_id, w.amount_cents, w.currency, w.transaction_type,
            w.provider_reference, w.description, w.created_at,
            u.display_name, u.email
     FROM wallet_transactions AS w
     JOIN users AS u ON u.id = w.user_id
     WHERE w.id = :id AND w.transaction_type IN ('top_up', 'refund', 'adjustment')
     LIMIT 1"
);
$stmt->execute(['id' => $receiptId]);
$receipt = $stmt->fetch();

if (!$receipt) {
    http_response_code(404);
    exit('Receipt not found.');
}

$isAdmin = (string) $user['role'] === 'admin';
if (!$isAdmin && (int) $receipt['user_id'] !== (int) $user['id']) {
    http_response_code(403);
    exit('You can only view your own receipts.');
}

$labels = ['top_up' => 'Wallet top-up', 'refund' => 'Wallet refund', 'adjustment' => 'Wallet adjustment'];
$typeLabel = $labels[(string) $receipt['transaction_type']] ?? 'Wallet payment';
$amount = (int) $receipt['amount_cents'];
$amountText = ($amount < 0 ? '-$' : '$') . dollarsFromCents(abs($amount));

$pageTitle  = 'Receipt #' . $receiptId;
$activePage = 'account.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1>Receipt</h1>
    <div class="card">
        <h2>FM Ad Server receipt</h2>
        <dl>
            <dt>Receipt number</dt>
            <dd>FM-ADS-<?= str_pad((string) $receiptId, 6, '0', STR_PAD_LEFT) ?></dd>

            <dt>Date</dt>
            <dd><?= h((string) $receipt['created_at']) ?></dd>

            <dt>Advertiser</dt>
            <dd><?= h((string) $receipt['display_name']) ?> &lt;<?= h((string) $receipt['email']) ?>&gt;</dd>

            <dt>Description</dt>
            <dd><?= h($typeLabel) ?><?= trim((string) $receipt['description']) !== '' ? ' — ' . h((string) $receipt['description']) : '' ?></dd>

            <dt>Amount</dt>
            <dd><strong><?= h($amountText) ?> <?= h((string) $receipt['currency']) ?></strong></dd>

            <?php if (trim((string) $receipt['provider_reference']) !== ''): ?>
                <dt>Payment reference</dt>
                <dd><?= h((string) $receipt['provider_reference']) ?></dd>
            <?php endif; ?>

            <dt>Status</dt>
            <dd>Recorded</dd>
        </dl>
        <p class="note">This receipt records a wallet ledger entry. Keep it for your records.</p>
        <div class="nav">
            <button type="button" onclick="window.print()">Print this receipt</button>
            <a href="account.php">Back to my account</a>
            <?php if ($isAdmin): ?>
                <a href="admin-billing.php">Billing tools</a>
            <?php endif; ?>
        </div>
    </div>

<?php require __DIR__ . '/footer.php'; ?>

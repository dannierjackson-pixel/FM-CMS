<?php
/**
 * Family Market CMS - Client Ad Server
 * Landing page after Stripe Checkout success.
 * Wallet credit is applied by the webhook; this page only confirms status.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user = requireLogin($pdo);
$sessionId = trim((string) ($_GET['session_id'] ?? ''));
$statusNote = 'If you just paid, your balance should update within a few seconds.';
$paid = false;

if ($sessionId !== '') {
    $stmt = $pdo->prepare(
        "SELECT status, amount_cents
         FROM payment_checkouts
         WHERE provider_session_id = :session_id
           AND user_id = :user_id
         LIMIT 1"
    );
    $stmt->execute([
        'session_id' => $sessionId,
        'user_id' => $user['id'],
    ]);
    $row = $stmt->fetch();
    if ($row && $row['status'] === 'paid') {
        $paid = true;
        $statusNote = 'Payment received. $'
            . dollarsFromCents($row['amount_cents'])
            . ' was added to your wallet.';
    } elseif ($row) {
        $statusNote = 'Payment is still being confirmed. Refresh this page in a moment, '
            . 'or return to the dashboard shortly.';
    }
}

$balance = walletBalanceCents($pdo, (int) $user['id']);


$pageTitle  = 'Top-up status';
$activePage = 'top-up-success.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1>Top-up status</h1>

    <p class="<?= $paid ? 'ok' : 'wait' ?>"><?= h($statusNote) ?></p>
    <p>Current balance: <strong>$<?= h(dollarsFromCents($balance)) ?></strong>
        <?= h(ADS_CURRENCY) ?></p>

    <p>
        <a href="dashboard.php">Back to dashboard</a>
        ·
        <a href="top-up.php">Add more funds</a>
    </p>

<?php require __DIR__ . '/footer.php'; ?>

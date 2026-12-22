<?php
/**
 * Family Market CMS - Client Ad Server
 * Stripe webhook endpoint. Marks checkouts paid and credits the wallet ledger.
 *
 * Configure this URL in the Stripe Dashboard:
 *   https://yoursite.com/ad-system/stripe-webhook.php
 * Events to send: checkout.session.completed
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib.php';

$payload = file_get_contents('php://input');
if ($payload === false || $payload === '') {
    http_response_code(400);
    exit('Empty payload');
}

$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

try {
    $event = stripeVerifyAndParseWebhook(
        $payload,
        $sigHeader,
        STRIPE_WEBHOOK_SECRET
    );
} catch (Throwable $e) {
    error_log('Stripe webhook verify failed: ' . $e->getMessage());
    http_response_code(400);
    exit('Invalid signature');
}

$type = (string) ($event['type'] ?? '');

if ($type !== 'checkout.session.completed') {
    // Acknowledge other events without action.
    http_response_code(200);
    echo json_encode(['received' => true, 'ignored' => $type]);
    exit;
}

$session = $event['data']['object'] ?? null;
if (!is_array($session)) {
    http_response_code(400);
    exit('Missing session');
}

$sessionId = (string) ($session['id'] ?? '');
$paymentStatus = (string) ($session['payment_status'] ?? '');
$checkoutIdMeta = (string) ($session['metadata']['checkout_id'] ?? $session['client_reference_id'] ?? '');
$amountTotal = (int) ($session['amount_total'] ?? 0);
$currency = strtoupper((string) ($session['currency'] ?? ADS_CURRENCY));

if ($sessionId === '' || $paymentStatus !== 'paid') {
    http_response_code(200);
    echo json_encode(['received' => true, 'note' => 'not paid yet']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT id, user_id, amount_cents, status
         FROM payment_checkouts
         WHERE provider_session_id = :session_id
         LIMIT 1
         FOR UPDATE"
    );
    $stmt->execute(['session_id' => $sessionId]);
    $checkout = $stmt->fetch();

    // Fallback by our internal id if session id was not yet stored (rare race).
    if (!$checkout && $checkoutIdMeta !== '' && ctype_digit($checkoutIdMeta)) {
        $stmt = $pdo->prepare(
            "SELECT id, user_id, amount_cents, status
             FROM payment_checkouts
             WHERE id = :id
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute(['id' => (int) $checkoutIdMeta]);
        $checkout = $stmt->fetch();
    }

    if (!$checkout) {
        $pdo->rollBack();
        error_log('Stripe webhook: unknown checkout session ' . $sessionId);
        http_response_code(200);
        echo json_encode(['received' => true, 'note' => 'unknown checkout']);
        exit;
    }

    if ($checkout['status'] === 'paid') {
        $pdo->commit();
        http_response_code(200);
        echo json_encode(['received' => true, 'note' => 'already paid']);
        exit;
    }

    // Prefer the amount we recorded; fall back to Stripe total.
    $creditCents = (int) $checkout['amount_cents'];
    if ($creditCents <= 0 && $amountTotal > 0) {
        $creditCents = $amountTotal;
    }

    $upd = $pdo->prepare(
        "UPDATE payment_checkouts
         SET status = 'paid',
             paid_at = NOW(),
             provider_session_id = :session_id
         WHERE id = :id AND status = 'pending'"
    );
    $upd->execute([
        'session_id' => $sessionId,
        'id' => $checkout['id'],
    ]);

    if ($upd->rowCount() === 1 && $creditCents > 0) {
        $ledger = $pdo->prepare(
            "INSERT INTO wallet_transactions
                (user_id, amount_cents, currency, transaction_type,
                 provider_reference, description)
             VALUES
                (:user_id, :amount_cents, :currency, 'top_up',
                 :provider_reference, :description)"
        );
        $ledger->execute([
            'user_id' => $checkout['user_id'],
            'amount_cents' => $creditCents,
            'currency' => $currency !== '' ? $currency : ADS_CURRENCY,
            'provider_reference' => $sessionId,
            'description' => 'Stripe top-up',
        ]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Stripe webhook processing failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Processing error');
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['received' => true]);

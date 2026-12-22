<?php
/**
 * Family Market CMS - Client Ad Server
 * Shared helpers used by multiple pages.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/ads-config.php';

/**
 * HTML-escape a string for safe output.
 */
function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format integer cents as a currency string (e.g. 1234 → "12.34").
 */
function dollarsFromCents(int|string $cents): string
{
    return number_format(((int) $cents) / 100, 2);
}

/**
 * Return the configured list of ad zones.
 *
 * @return list<string>
 */
function adsZones(): array
{
    return ADS_ZONES;
}

/**
 * Build a public URL path for an uploaded image stored as "uploads/filename.ext".
 * Respects ADS_BASE_PATH so the app works in a subdirectory.
 */
function adImageUrl(string $imagePath): string
{
    $path = ltrim($imagePath, '/');
    $base = rtrim((string) ADS_BASE_PATH, '/');
    if ($base === '' || $base === '/') {
        return '/' . $path;
    }
    return $base . '/' . $path;
}

/**
 * Check and store one uploaded ad image.
 *
 * Returns the database path ("uploads/name.ext") when the file is good.
 * Returns null on failure and sets $error to a message for the user.
 *
 * @param array<string, mixed> $file One entry from $_FILES
 */
function adsStoreUploadedImage(array $file, ?string &$error = null): ?string
{
    $error = '';

    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Choose an image file smaller than 2 MB.';
        return null;
    }

    if ((int) ($file['size'] ?? 0) > ADS_MAX_UPLOAD_BYTES) {
        $error = 'The image must be no larger than 2 MB.';
        return null;
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $allowed = ADS_ALLOWED_IMAGE_TYPES;

    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        $error = 'Upload a valid JPEG, PNG, GIF, or WebP image.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmpPath);

    if (!is_string($mime) || !isset($allowed[$mime]) || @getimagesize($tmpPath) === false) {
        $error = 'Upload a valid JPEG, PNG, GIF, or WebP image.';
        return null;
    }

    $uploadDir = __DIR__ . '/uploads';

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        $error = 'Could not prepare the image upload directory.';
        return null;
    }

    if (!is_writable($uploadDir)) {
        $error = 'The image upload directory is not writable.';
        return null;
    }

    $filename = bin2hex(random_bytes(24)) . '.' . $allowed[$mime];

    if (!move_uploaded_file($tmpPath, $uploadDir . '/' . $filename)) {
        $error = 'The image could not be saved.';
        return null;
    }

    return 'uploads/' . $filename;
}

/**
 * Remove one stored ad image. Files outside the uploads folder are never touched.
 */
function adsDeleteImageFile(string $imagePath): void
{
    $uploadDir = realpath(__DIR__ . '/uploads');
    $target    = realpath(__DIR__ . '/' . ltrim($imagePath, '/'));

    if ($uploadDir === false || $target === false || !is_file($target)) {
        return;
    }

    if (!str_starts_with($target, $uploadDir . DIRECTORY_SEPARATOR)) {
        return;
    }

    @unlink($target);
}

/**
 * Build the click-tracking URL for an ad id.
 */
function adClickUrl(int $adId): string
{
    $base = rtrim((string) ADS_BASE_PATH, '/');
    $script = ($base === '' || $base === '/') ? '/click-ad.php' : $base . '/click-ad.php';
    return $script . '?id=' . $adId;
}

/**
 * Absolute public URL for a path under the ad-system (used by Stripe redirects).
 */
function adsPublicUrl(string $relativePath): string
{
    $origin = rtrim((string) ADS_SITE_ORIGIN, '/');
    $base = rtrim((string) ADS_BASE_PATH, '/');
    $rel = '/' . ltrim($relativePath, '/');
    if ($base === '' || $base === '/') {
        return $origin . $rel;
    }
    return $origin . $base . $rel;
}

/**
 * Simple boolean check that a value is a valid http(s) URL of reasonable length.
 */
function isValidHttpUrl(string $url, int $maxLen = 2048): bool
{
    if ($url === '' || strlen($url) > $maxLen) {
        return false;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $scheme = parse_url($url, PHP_URL_SCHEME);
    return in_array($scheme, ['http', 'https'], true);
}

/**
 * Wallet balance in cents for a user (sum of all ledger rows).
 */
function walletBalanceCents(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount_cents), 0) AS balance
         FROM wallet_transactions
         WHERE user_id = :user_id'
    );
    $stmt->execute(['user_id' => $userId]);
    $row = $stmt->fetch();
    return (int) ($row['balance'] ?? 0);
}

/**
 * Ad prices and the free impression allowance.
 *
 * Keys: cpc_cents (per click), cpm_cents (per 1,000 impressions),
 * free_impressions (free impressions for each ad).
 * Returns the defaults when the settings table does not exist yet.
 *
 * @return array{cpc_cents: int, cpm_cents: int, free_impressions: int}
 */
function adsPricing(PDO $pdo): array
{
    $pricing = [
        'cpc_cents'        => 0,
        'cpm_cents'        => 0,
        'free_impressions' => 1000,
    ];

    try {
        $stmt = $pdo->query(
            "SELECT setting_key, setting_value
             FROM settings
             WHERE setting_key IN ('cpc_cents', 'cpm_cents', 'free_impressions')"
        );
        foreach ($stmt->fetchAll() as $row) {
            $key = (string) $row['setting_key'];
            if (array_key_exists($key, $pricing) && ctype_digit((string) $row['setting_value'])) {
                $pricing[$key] = (int) $row['setting_value'];
            }
        }
    } catch (Throwable $e) {
        // Table not added yet: keep the defaults.
    }

    return $pricing;
}

/**
 * Save the ad prices.
 */
function adsSavePricing(PDO $pdo, int $cpcCents, int $cpmCents, int $freeImpressions): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = ?'
    );

    foreach ([['cpc_cents', $cpcCents], ['cpm_cents', $cpmCents], ['free_impressions', $freeImpressions]] as [$key, $value]) {
        $stmt->execute([$key, (string) $value, (string) $value]);
    }
}

/**
 * Read a dollar amount typed by an admin and return whole cents.
 * Returns null when the text is not a valid amount from 0.00 to 1000.00.
 */
function dollarsToCents(string $text): ?int
{
    $text = trim($text);

    if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $text)) {
        return null;
    }

    $cents = (int) round(((float) $text) * 100);

    if ($cents < 0 || $cents > 100000) {
        return null;
    }

    return $cents;
}

/**
 * One plain sentence about the current prices, for advertisers.
 *
 * @param array{cpc_cents: int, cpm_cents: int, free_impressions: int} $pricing
 */
function adsPricingSummary(array $pricing): string
{
    $free = max(0, (int) ($pricing['free_impressions'] ?? 0));
    $cpm  = max(0, (int) ($pricing['cpm_cents'] ?? 0));
    $cpc  = max(0, (int) ($pricing['cpc_cents'] ?? 0));

    $costs = [];

    if ($cpm > 0) {
        $costs[] = '1,000 impressions cost $' . dollarsFromCents($cpm);
    }
    if ($cpc > 0) {
        $costs[] = 'each click costs $' . dollarsFromCents($cpc);
    }

    if ($costs === []) {
        return $free > 0
            ? 'Each ad gets ' . number_format($free) . ' free impressions. Ads run free after that.'
            : 'Ads run free. There is no charge for impressions or clicks.';
    }

    $costText = count($costs) === 1
        ? $costs[0]
        : $costs[0] . ' and ' . $costs[1];

    $freeText = $free > 0
        ? 'Each ad gets ' . number_format($free) . ' free impressions. After that, '
        : '';

    return $freeText . ucfirst($costText) . '. These charges are paid from your wallet.';
}

/**
 * Add one charge to an advertiser wallet. The amount is stored as a negative
 * ad_charge row, which lowers the balance.
 */
function adsChargeWallet(PDO $pdo, int $userId, int $cents, string $description): void
{
    if ($cents <= 0) {
        return;
    }

    $stmt = $pdo->prepare(
        "INSERT INTO wallet_transactions
            (user_id, amount_cents, currency, transaction_type, description)
         VALUES
            (:user_id, :amount_cents, :currency, 'ad_charge', :description)"
    );
    $stmt->execute([
        'user_id'      => $userId,
        'amount_cents' => -abs($cents),
        'currency'     => ADS_CURRENCY,
        'description'  => mb_substr($description, 0, 255),
    ]);
}

/**
 * Whether Stripe secret key is configured.
 */
function stripeIsConfigured(): bool
{
    return STRIPE_SECRET_KEY !== '';
}

/**
 * Call the Stripe API with form-encoded body. Returns decoded array or throws.
 *
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function stripeRequest(string $method, string $path, array $params = []): array
{
    if (!stripeIsConfigured()) {
        throw new RuntimeException('Stripe is not configured.');
    }

    $url = 'https://api.stripe.com/v1/' . ltrim($path, '/');
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Could not initialize HTTP client.');
    }

    $headers = [
        'Authorization: Bearer ' . STRIPE_SECRET_KEY,
        'Content-Type: application/x-www-form-urlencoded',
    ];

    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
    ];

    $method = strtoupper($method);
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
    } elseif ($method !== 'GET') {
        $opts[CURLOPT_CUSTOMREQUEST] = $method;
        if ($params !== []) {
            $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
        }
    } elseif ($params !== []) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        curl_setopt($ch, CURLOPT_URL, $url);
    }

    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0 || $body === false) {
        throw new RuntimeException('Stripe request failed (network error).');
    }

    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new RuntimeException('Stripe returned an invalid response.');
    }

    if ($status >= 400) {
        $message = $data['error']['message'] ?? ('Stripe HTTP ' . $status);
        throw new RuntimeException((string) $message);
    }

    return $data;
}

/**
 * Verify Stripe webhook signature (compatible with Stripe-Signature header).
 * Returns the decoded event array or throws on failure.
 *
 * @return array<string, mixed>
 */
function stripeVerifyAndParseWebhook(string $payload, string $sigHeader, string $secret, int $toleranceSeconds = 300): array
{
    if ($secret === '') {
        throw new RuntimeException('Webhook secret is not configured.');
    }

    $parts = [];
    foreach (explode(',', $sigHeader) as $item) {
        $item = trim($item);
        if ($item === '' || !str_contains($item, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $item, 2);
        $parts[$k][] = $v;
    }

    $timestamp = isset($parts['t'][0]) ? (int) $parts['t'][0] : 0;
    $signatures = $parts['v1'] ?? [];

    if ($timestamp <= 0 || $signatures === []) {
        throw new RuntimeException('Invalid Stripe-Signature header.');
    }

    if (abs(time() - $timestamp) > $toleranceSeconds) {
        throw new RuntimeException('Webhook timestamp outside tolerance.');
    }

    $signedPayload = $timestamp . '.' . $payload;
    $expected = hash_hmac('sha256', $signedPayload, $secret);

    $match = false;
    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) {
            $match = true;
            break;
        }
    }

    if (!$match) {
        throw new RuntimeException('Webhook signature verification failed.');
    }

    $event = json_decode($payload, true);
    if (!is_array($event)) {
        throw new RuntimeException('Invalid webhook JSON.');
    }

    return $event;
}

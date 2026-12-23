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
 * Read one ad server setting from the settings table.
 */
function adsSettingGet(PDO $pdo, string $key, string $default = ''): string
{
    try {
        $stmt = $pdo->prepare(
            'SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1'
        );
        $stmt->execute(['key' => $key]);
        $row = $stmt->fetch();
        if ($row !== false && isset($row['setting_value'])) {
            return (string) $row['setting_value'];
        }
    } catch (Throwable $e) {
        // Table not available yet.
    }
    return $default;
}

/**
 * Save one ad server setting.
 */
function adsSettingSet(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)
         ON DUPLICATE KEY UPDATE setting_value = :value2'
    );
    $stmt->execute([
        'key' => $key,
        'value' => (string) $value,
        'value2' => (string) $value,
    ]);
}

/**
 * Ad prices and the free impression allowance.
 *
 * Image and video ads have separate CPU/CPM prices. The other settings
 * control budget alerts, expiry alerts and low wallet alerts.
 *
 * @return array<string, int>
 */
function adsPricing(PDO $pdo): array
{
    $pricing = [
        'cpc_cents'                => 0,
        'cpm_cents'                => 0,
        'video_cpc_cents'          => 0,
        'video_cpm_cents'          => 0,
        'free_impressions'         => 1000,
        'low_budget_alert_percent' => 20,
        'expiry_alert_days'        => 3,
        'wallet_low_alert_cents'   => 500,
    ];

    try {
        $stmt = $pdo->query(
            "SELECT setting_key, setting_value
             FROM settings
             WHERE setting_key IN ('cpc_cents', 'cpm_cents', 'video_cpc_cents', 'video_cpm_cents',
                                   'free_impressions', 'low_budget_alert_percent',
                                   'expiry_alert_days', 'wallet_low_alert_cents')"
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
 * Save the ad prices and alert settings.
 */
function adsSavePricing(
    PDO $pdo,
    int $cpcCents,
    int $cpmCents,
    int $freeImpressions,
    int $videoCpcCents = 0,
    int $videoCpmCents = 0,
    int $lowBudgetPercent = 20,
    int $expiryAlertDays = 3,
    int $walletLowAlertCents = 500
): void {
    adsSettingSet($pdo, 'cpc_cents', (string) $cpcCents);
    adsSettingSet($pdo, 'cpm_cents', (string) $cpmCents);
    adsSettingSet($pdo, 'video_cpc_cents', (string) $videoCpcCents);
    adsSettingSet($pdo, 'video_cpm_cents', (string) $videoCpmCents);
    adsSettingSet($pdo, 'free_impressions', (string) $freeImpressions);
    adsSettingSet($pdo, 'low_budget_alert_percent', (string) max(0, min(100, $lowBudgetPercent)));
    adsSettingSet($pdo, 'expiry_alert_days', (string) max(0, min(365, $expiryAlertDays)));
    adsSettingSet($pdo, 'wallet_low_alert_cents', (string) max(0, $walletLowAlertCents));
}

/**
 * Click and impression prices for one ad type.
 *
 * @param array<string, int> $pricing
 * @return array{cpc_cents: int, cpm_cents: int}
 */
function adsAdRates(array $pricing, string $adType): array
{
    if ($adType === 'video') {
        return [
            'cpc_cents' => max(0, (int) ($pricing['video_cpc_cents'] ?? 0)),
            'cpm_cents' => max(0, (int) ($pricing['video_cpm_cents'] ?? 0)),
        ];
    }

    return [
        'cpc_cents' => max(0, (int) ($pricing['cpc_cents'] ?? 0)),
        'cpm_cents' => max(0, (int) ($pricing['cpm_cents'] ?? 0)),
    ];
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
 * @param array<string, int> $pricing
 */
function adsPricingSummary(array $pricing): string
{
    $free = max(0, (int) ($pricing['free_impressions'] ?? 0));
    $parts = [];

    foreach (['image' => 'Image ads', 'video' => 'Video ads'] as $type => $label) {
        $rates = adsAdRates($pricing, $type);
        $costs = [];
        if ($rates['cpm_cents'] > 0) {
            $costs[] = '$' . dollarsFromCents($rates['cpm_cents']) . ' per 1,000 impressions';
        }
        if ($rates['cpc_cents'] > 0) {
            $costs[] = '$' . dollarsFromCents($rates['cpc_cents']) . ' per click';
        }
        if ($costs !== []) {
            $parts[] = $label . ': ' . implode(' and ', $costs);
        }
    }

    if ($parts === []) {
        return $free > 0
            ? 'Each ad gets ' . number_format($free) . ' free impressions. Ads run free after that.'
            : 'Ads run free. There is no charge for impressions or clicks.';
    }

    $freeText = $free > 0
        ? 'Each ad gets ' . number_format($free) . ' free impressions. After that, '
        : '';

    return $freeText . implode('; ', $parts) . '. These charges are paid from your wallet.';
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
function stripeRequest(string $method, string $path, array $params = [], array $extraHeaders = []): array
{
    if (!stripeIsConfigured()) {
        throw new RuntimeException('Stripe is not configured.');
    }

    $url = 'https://api.stripe.com/v1/' . ltrim($path, '/');
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Could not initialize HTTP client.');
    }

    $headers = array_merge([
        'Authorization: Bearer ' . STRIPE_SECRET_KEY,
        'Content-Type: application/x-www-form-urlencoded',
    ], $extraHeaders);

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

// ---------------------------------------------------------------------------
// Video upload helpers
// ---------------------------------------------------------------------------

/**
 * Check and store one uploaded ad video (MP4 or WebM).
 * Returns the database path ("uploads/name.ext") when the file is good.
 */
function adsStoreUploadedVideo(array $file, ?string &$error = null): ?string
{
    $error = '';

    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Choose a video file smaller than 25 MB.';
        return null;
    }

    if ((int) ($file['size'] ?? 0) > ADS_MAX_VIDEO_UPLOAD_BYTES) {
        $error = 'The video must be no larger than 25 MB.';
        return null;
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $allowed = ADS_ALLOWED_VIDEO_TYPES;

    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        $error = 'Upload a valid MP4 or WebM video.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmpPath);

    if (!is_string($mime) || !isset($allowed[$mime])) {
        $error = 'Upload a valid MP4 or WebM video.';
        return null;
    }

    $uploadDir = __DIR__ . '/uploads';

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        $error = 'Could not prepare the upload directory.';
        return null;
    }

    if (!is_writable($uploadDir)) {
        $error = 'The upload directory is not writable.';
        return null;
    }

    $filename = bin2hex(random_bytes(24)) . '.' . $allowed[$mime];

    if (!move_uploaded_file($tmpPath, $uploadDir . '/' . $filename)) {
        $error = 'The video could not be saved.';
        return null;
    }

    return 'uploads/' . $filename;
}

/**
 * Read the duration of an MP4 file from its mvhd or mdhd box.
 * Returns seconds, or null when the length cannot be read.
 */
function adsMp4DurationFromString(string $data): ?float
{
    $len = strlen($data);
    $found = [];

    $walk = function (int $start, int $end, int $depth) use (&$walk, $data, &$found): void {
        $pos = $start;
        while ($pos + 8 <= $end) {
            $size = unpack('N', substr($data, $pos, 4))[1];
            $type = substr($data, $pos + 4, 4);
            $header = 8;
            if ($size === 1) {
                if ($pos + 16 > $end) {
                    return;
                }
                $hi = unpack('N', substr($data, $pos + 8, 4))[1];
                $lo = unpack('N', substr($data, $pos + 12, 4))[1];
                $size = ($hi * 4294967296) + $lo;
                $header = 16;
            } elseif ($size === 0) {
                $size = $end - $pos;
            }
            if ($size < $header || $pos + $size > $end) {
                return;
            }
            $payload = $pos + $header;
            $payloadEnd = $pos + $size;

            if ($type === 'mvhd' || $type === 'mdhd') {
                $p = substr($data, $payload, min($payloadEnd - $payload, 32));
                if (strlen($p) >= 20) {
                    if (ord($p[0]) === 1 && strlen($p) >= 32) {
                        $scale = unpack('N', substr($p, 20, 4))[1];
                        $hi = unpack('N', substr($p, 24, 4))[1];
                        $lo = unpack('N', substr($p, 28, 4))[1];
                        $dur = ($hi * 4294967296) + $lo;
                    } else {
                        $scale = unpack('N', substr($p, 12, 4))[1];
                        $dur = unpack('N', substr($p, 16, 4))[1];
                    }
                    if ($scale > 0 && $dur > 0) {
                        $found[] = $dur / $scale;
                    }
                }
            } elseif ($depth < 3 && in_array($type, ['moov', 'trak', 'mdia', 'mvex'], true)) {
                $walk($payload, $payloadEnd, $depth + 1);
            }

            $pos = $payloadEnd;
        }
    };

    $walk(0, $len, 0);

    return $found === [] ? null : max($found);
}

/**
 * Read an EBML element id or size. Returns [value, length] or null.
 */
function adsEbmlRead(string $data, int $pos, bool $isId): ?array
{
    if ($pos >= strlen($data)) {
        return null;
    }
    $first = ord($data[$pos]);
    $length = 0;
    for ($i = 0; $i < 8; $i++) {
        if ($first & (1 << (7 - $i))) {
            $length = $i + 1;
            break;
        }
    }
    if ($length === 0 || $pos + $length > strlen($data)) {
        return null;
    }
    if ($isId) {
        return [substr($data, $pos, $length), $length];
    }
    $mask = (1 << (8 - $length)) - 1;
    $value = $first & $mask;
    $allOnes = $mask;
    for ($i = 1; $i < $length; $i++) {
        $value = ($value * 256) + ord($data[$pos + $i]);
        $allOnes = ($allOnes * 256) + 255;
    }
    return [$value === $allOnes ? -1 : $value, $length];
}

/**
 * Read the duration of a WebM file from its Info element.
 * Returns seconds, or null when the length cannot be read.
 */
function adsWebmDurationFromString(string $data): ?float
{
    $len = strlen($data);
    $pos = 0;
    while ($pos < $len) {
        $id = adsEbmlRead($data, $pos, true);
        if ($id === null) {
            return null;
        }
        $size = adsEbmlRead($data, $pos + $id[1], false);
        if ($size === null) {
            return null;
        }
        $dataStart = $pos + $id[1] + $size[1];

        if ($id[0] === "\x18\x53\x80\x67") {
            $segEnd = $size[0] < 0 ? $len : min($len, $dataStart + $size[0]);
            $p = $dataStart;
            while ($p < $segEnd) {
                $cid = adsEbmlRead($data, $p, true);
                if ($cid === null) {
                    return null;
                }
                $csize = adsEbmlRead($data, $p + $cid[1], false);
                if ($csize === null) {
                    return null;
                }
                $cstart = $p + $cid[1] + $csize[1];
                if ($cid[0] === "\x15\x49\xA9\x66") {
                    if ($csize[0] < 0 || $cstart + $csize[0] > $segEnd) {
                        return null;
                    }
                    $infoEnd = $cstart + $csize[0];
                    $scale = 1000000;
                    $duration = null;
                    $q = $cstart;
                    while ($q < $infoEnd) {
                        $eid = adsEbmlRead($data, $q, true);
                        if ($eid === null) {
                            break;
                        }
                        $esize = adsEbmlRead($data, $q + $eid[1], false);
                        if ($esize === null || $esize[0] < 0) {
                            break;
                        }
                        $estart = $q + $eid[1] + $esize[1];
                        $raw = substr($data, $estart, $esize[0]);
                        if ($eid[0] === "\x2A\xD7\xB1" && $esize[0] >= 1 && $esize[0] <= 8) {
                            $scale = 0;
                            for ($i = 0; $i < $esize[0]; $i++) {
                                $scale = ($scale * 256) + ord($raw[$i]);
                            }
                        } elseif ($eid[0] === "\x44\x89" && $esize[0] === 4) {
                            $duration = unpack('G', $raw)[1];
                        } elseif ($eid[0] === "\x44\x89" && $esize[0] === 8) {
                            $duration = unpack('E', $raw)[1];
                        }
                        $q = $estart + $esize[0];
                    }
                    if ($duration === null || $scale <= 0 || !is_finite($duration) || $duration <= 0) {
                        return null;
                    }
                    $seconds = ($duration * $scale) / 1000000000.0;
                    return $seconds > 0 ? $seconds : null;
                }
                if ($cid[0] === "\x1F\x43\xB6\x75" || $csize[0] < 0) {
                    return null;
                }
                $p = $cstart + $csize[0];
            }
            return null;
        }

        if ($size[0] < 0 || $dataStart + $size[0] > $len) {
            return null;
        }
        $pos = $dataStart + $size[0];
    }
    return null;
}

/**
 * Check the uploaded video length on the server and return whole seconds.
 * Returns null and sets $error when the file has no readable length or is too long.
 */
function adsVideoDurationSeconds(string $uploadPath, ?string &$error = null): ?int
{
    $error = '';
    $base = realpath(__DIR__ . '/uploads');
    if ($base === false) {
        $error = 'The uploaded video could not be found.';
        return null;
    }
    $rel = ltrim($uploadPath, '/');
    if (stripos($rel, 'uploads/') === 0) {
        $rel = substr($rel, 8);
    }
    $file = realpath($base . DIRECTORY_SEPARATOR . $rel);
    if ($file === false || !is_file($file) || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
        $error = 'The uploaded video could not be found.';
        return null;
    }

    $data = file_get_contents($file);
    if ($data === false || $data === '') {
        $error = 'The uploaded video could not be read.';
        return null;
    }

    $seconds = str_starts_with($data, "\x1A\x45\xDF\xA3")
        ? adsWebmDurationFromString($data)
        : adsMp4DurationFromString($data);

    if ($seconds === null || !is_finite($seconds) || $seconds <= 0) {
        $error = 'Could not read the video length. Use a standard MP4 or WebM file.';
        return null;
    }

    if ($seconds > ADS_MAX_VIDEO_DURATION + 0.05) {
        $error = 'The video is ' . (int) round($seconds) . ' seconds long. The limit is 60 seconds.';
        return null;
    }

    return max(1, min(ADS_MAX_VIDEO_DURATION, (int) round($seconds)));
}

// ---------------------------------------------------------------------------
// Daily stats
// ---------------------------------------------------------------------------

/**
 * Add one impression or click to the event log and the daily totals.
 */
/**
 * US states and Canadian provinces that ads can target.
 * Returns [country code => [region code => name]].
 */
function adsGeoRegions(): array
{
    return [
        'US' => [
            'US-AL' => 'Alabama', 'US-AK' => 'Alaska', 'US-AZ' => 'Arizona', 'US-AR' => 'Arkansas',
            'US-CA' => 'California', 'US-CO' => 'Colorado', 'US-CT' => 'Connecticut', 'US-DE' => 'Delaware',
            'US-DC' => 'District of Columbia', 'US-FL' => 'Florida', 'US-GA' => 'Georgia', 'US-HI' => 'Hawaii',
            'US-ID' => 'Idaho', 'US-IL' => 'Illinois', 'US-IN' => 'Indiana', 'US-IA' => 'Iowa',
            'US-KS' => 'Kansas', 'US-KY' => 'Kentucky', 'US-LA' => 'Louisiana', 'US-ME' => 'Maine',
            'US-MD' => 'Maryland', 'US-MA' => 'Massachusetts', 'US-MI' => 'Michigan', 'US-MN' => 'Minnesota',
            'US-MS' => 'Mississippi', 'US-MO' => 'Missouri', 'US-MT' => 'Montana', 'US-NE' => 'Nebraska',
            'US-NV' => 'Nevada', 'US-NH' => 'New Hampshire', 'US-NJ' => 'New Jersey', 'US-NM' => 'New Mexico',
            'US-NY' => 'New York', 'US-NC' => 'North Carolina', 'US-ND' => 'North Dakota', 'US-OH' => 'Ohio',
            'US-OK' => 'Oklahoma', 'US-OR' => 'Oregon', 'US-PA' => 'Pennsylvania', 'US-RI' => 'Rhode Island',
            'US-SC' => 'South Carolina', 'US-SD' => 'South Dakota', 'US-TN' => 'Tennessee', 'US-TX' => 'Texas',
            'US-UT' => 'Utah', 'US-VT' => 'Vermont', 'US-VA' => 'Virginia', 'US-WA' => 'Washington',
            'US-WV' => 'West Virginia', 'US-WI' => 'Wisconsin', 'US-WY' => 'Wyoming',
        ],
        'CA' => [
            'CA-AB' => 'Alberta', 'CA-BC' => 'British Columbia', 'CA-MB' => 'Manitoba',
            'CA-NB' => 'New Brunswick', 'CA-NL' => 'Newfoundland and Labrador', 'CA-NS' => 'Nova Scotia',
            'CA-NT' => 'Northwest Territories', 'CA-NU' => 'Nunavut', 'CA-ON' => 'Ontario',
            'CA-PE' => 'Prince Edward Island', 'CA-QC' => 'Quebec', 'CA-SK' => 'Saskatchewan',
            'CA-YT' => 'Yukon',
        ],
    ];
}

/**
 * All allowed target codes: country codes plus state and province codes.
 */
function adsGeoRegionsFlat(): array
{
    $flat = ['US' => 'All United States', 'CA' => 'All Canada'];
    foreach (adsGeoRegions() as $list) {
        foreach ($list as $code => $name) {
            $flat[$code] = $name;
        }
    }
    return $flat;
}

/**
 * Clean a list of selected target codes into a sorted comma-separated string.
 */
function adsGeoFormatTargets(mixed $selected): string
{
    $allowed = adsGeoRegionsFlat();
    $keep = [];
    foreach ((is_array($selected) ? $selected : []) as $code) {
        $code = strtoupper(trim((string) $code));
        if (isset($allowed[$code])) {
            $keep[$code] = true;
        }
    }
    $codes = array_keys($keep);
    sort($codes);
    return implode(',', $codes);
}

/**
 * Multi-select form field for state and province targeting.
 */
function adsGeoSelectForm(string $selectedCsv): string
{
    $selected = [];
    foreach (explode(',', strtoupper($selectedCsv)) as $code) {
        $code = trim($code);
        if ($code !== '') {
            $selected[$code] = true;
        }
    }
    $html = '<label for="target_states">Target states and provinces (optional)</label>';
    $html .= '<select id="target_states" name="target_states[]" multiple size="10">';
    $html .= '<optgroup label="Whole country">';
    foreach (['US' => 'All United States (US)', 'CA' => 'All Canada (CA)'] as $code => $label) {
        $html .= '<option value="' . h($code) . '"' . (isset($selected[$code]) ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    $html .= '</optgroup>';
    foreach (adsGeoRegions() as $country => $list) {
        $html .= '<optgroup label="' . h($country === 'US' ? 'United States' : 'Canada') . '">';
        foreach ($list as $code => $name) {
            $html .= '<option value="' . h($code) . '"' . (isset($selected[$code]) ? ' selected' : '') . '>' . h($name) . '</option>';
        }
        $html .= '</optgroup>';
    }
    $html .= '</select>';
    $html .= '<p class="note">Leave empty to show the ad to everyone. Hold Ctrl (Windows) or Command (Mac) to choose more than one. Visitors outside the chosen states or provinces do not see the ad.</p>';
    return $html;
}

/**
 * Find a region code by its full name (used when a geo source gives a name only).
 */
function adsGeoCodeFromName(string $country, string $name): ?string
{
    $name = trim($name);
    if ($name === '') {
        return null;
    }
    $list = adsGeoRegions()[$country] ?? [];
    foreach ($list as $code => $label) {
        if (strcasecmp($label, $name) === 0) {
            return $code;
        }
    }
    return null;
}

/**
 * True when a comma-separated target list accepts the visitor region.
 * Empty target list means the ad shows everywhere. A region code like "US-CA"
 * also matches a whole-country target "US". An unknown region matches only
 * ads with no target.
 */
function adsAdMatchesRegion(string $targetStates, ?string $region): bool
{
    $targets = [];
    foreach (explode(',', strtoupper($targetStates)) as $code) {
        $code = trim($code);
        if ($code !== '') {
            $targets[] = $code;
        }
    }
    if ($targets === []) {
        return true;
    }
    if ($region === null || trim($region) === '') {
        return false;
    }
    $region = strtoupper(trim($region));
    if (in_array($region, $targets, true)) {
        return true;
    }
    if (strlen($region) > 2 && in_array(substr($region, 0, 2), $targets, true)) {
        return true;
    }
    return false;
}

/**
 * True when the database table has the named column.
 * Uses SHOW COLUMNS so it works on MySQL and MariaDB.
 */
function adsColumnExists(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = spl_object_id($pdo) . ':' . $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    try {
        $safeTable = str_replace('`', '', $table);
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . $safeTable . '`');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((string) ($row['Field'] ?? '') === $column) {
                return $cache[$key] = true;
            }
        }
        return $cache[$key] = false;
    } catch (Throwable $e) {
        error_log('Ad server preflight check failed for ' . $table . '.' . $column . ': ' . $e->getMessage());
        return $cache[$key] = false;
    }
}

/**
 * Clear message shown to admins (and on create/edit) when the target_states
 * column is missing from the ads table.
 */
function adsPreflightMissingTargetStatesMessage(): string
{
    return <<<'MSG'
Database update needed: the ads table is missing the target_states column. Run ad-system/update-adserver.sql on the ad database, or run: ALTER TABLE ads ADD COLUMN target_states VARCHAR(255) NOT NULL DEFAULT '' AFTER expires_at; Then reload this page.
MSG;
}

/**
 * Run ad-server preflight checks. Returns a list of problems for the admin.
 */
function adsPreflightIssues(PDO $pdo): array
{
    $issues = [];
    if (!adsColumnExists($pdo, 'ads', 'target_states')) {
        $issues[] = adsPreflightMissingTargetStatesMessage();
    }
    return $issues;
}

/**
 * Visitor IP address. Uses CF-Connecting-IP when the site runs behind
 * Cloudflare (ADS_BEHIND_CLOUDFLARE) and the header holds a valid IP.
 * Otherwise uses REMOTE_ADDR.
 */
function adsClientIp(): string
{
    $behindCloudflare = defined('ADS_BEHIND_CLOUDFLARE') && ADS_BEHIND_CLOUDFLARE;
    if ($behindCloudflare) {
        $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
            return $cf;
        }
    }
    return trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}

/**
 * Find the visitor's US state, Canadian province, or country code (US/CA).
 * Uses Cloudflare headers when present, then the free ipwho.is lookup with
 * a one-day cache per IP. Returns null for local IPs, other countries, or
 * when the lookup fails.
 */
function adsVisitorRegion(): ?string
{
    static $done = false;
    static $region = null;
    if ($done) {
        return $region;
    }
    $done = true;

    $mode = strtolower(trim((string) ADS_GEO_LOOKUP));
    if ($mode === 'none') {
        return null;
    }

    $behindCloudflare = defined('ADS_BEHIND_CLOUDFLARE') && ADS_BEHIND_CLOUDFLARE;

    if ($behindCloudflare && ($mode === 'auto' || $mode === 'cloudflare')) {
        $cfCountry = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
        if (in_array($cfCountry, ['US', 'CA'], true)) {
            $cfCode = strtoupper(trim((string) ($_SERVER['HTTP_CF_REGION_CODE'] ?? '')));
            if ($cfCode !== '' && isset(adsGeoRegionsFlat()[$cfCountry . '-' . $cfCode])) {
                $region = $cfCountry . '-' . $cfCode;
                return $region;
            }
            $cfName = trim((string) ($_SERVER['HTTP_CF_REGION'] ?? ''));
            $mapped = $cfName !== '' ? adsGeoCodeFromName($cfCountry, $cfName) : null;
            $region = $mapped ?? $cfCountry;
            return $region;
        }
    }

    if ($mode === 'cloudflare') {
        return null;
    }

    if ($mode !== 'auto' && $mode !== 'ipwhois') {
        return null;
    }

    $ip = adsClientIp();
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return null;
    }

    $cacheFile = '';
    $cacheDir = (string) ADS_GEO_CACHE_DIR;
    if ($cacheDir !== '') {
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheFile = rtrim($cacheDir, '/\\') . DIRECTORY_SEPARATOR . 'geo-' . sha1($ip) . '.json';
        if (is_file($cacheFile)) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && (int) ($cached['ts'] ?? 0) + ADS_GEO_CACHE_SECONDS > time()) {
                $region = isset($cached['code']) && is_string($cached['code']) ? $cached['code'] : null;
                return $region;
            }
        }
    }

    $data = null;
    $url = 'https://ipwho.is/' . rawurlencode($ip);
    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 3,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_USERAGENT      => 'FM-CMS-AdServer/1.0',
            ]);
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (is_string($raw) && $status === 200) {
                $data = json_decode($raw, true);
            }
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 3, 'header' => "User-Agent: FM-CMS-AdServer/1.0\r\n"]]);
            $raw = @file_get_contents($url, false, $ctx);
            if (is_string($raw)) {
                $data = json_decode($raw, true);
            }
        }
    } catch (Throwable $e) {
        $data = null;
    }

    $code = null;
    if (is_array($data) && !empty($data['success'])) {
        $country = strtoupper(trim((string) ($data['country_code'] ?? '')));
        if (in_array($country, ['US', 'CA'], true)) {
            $rc = strtoupper(trim((string) ($data['region_code'] ?? '')));
            $candidate = $country . '-' . $rc;
            if ($rc !== '' && isset(adsGeoRegionsFlat()[$candidate])) {
                $code = $candidate;
            } else {
                $code = adsGeoCodeFromName($country, (string) ($data['region'] ?? '')) ?? $country;
            }
        }
    }

    if ($cacheFile !== '') {
        @file_put_contents($cacheFile, json_encode(['code' => $code, 'ts' => time()]), LOCK_EX);
    }
    $region = $code;
    return $region;
}
/**
 * True when the visitor looks like a bot or crawler, or has no user agent.
 */
function adsIsBot(): bool
{
    $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        return true;
    }
    return preg_match(ADS_BOT_UA_PATTERN, $ua) === 1;
}

/**
 * Per-visitor daily impression cap for one ad (session based).
 */
function adsVisitorImpressionAllowed(int $adId): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    $day = date('Y-m-d');
    if (($_SESSION['fmads_ad_view_day'] ?? '') !== $day) {
        $_SESSION['fmads_ad_view_day'] = $day;
        $_SESSION['fmads_ad_views'] = [];
    }
    $key = (string) $adId;
    $count = (int) ($_SESSION['fmads_ad_views'][$key] ?? 0);
    if ($count >= ADS_VISITOR_DAILY_IMPRESSION_LIMIT) {
        return false;
    }
    $_SESSION['fmads_ad_views'][$key] = $count + 1;
    return true;
}

/**
 * Per-visitor daily click cap across all ads (session based).
 */
function adsVisitorClickAllowed(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    $day = date('Y-m-d');
    if (($_SESSION['fmads_click_day'] ?? '') !== $day) {
        $_SESSION['fmads_click_day'] = $day;
        $_SESSION['fmads_click_count'] = 0;
    }
    if ((int) ($_SESSION['fmads_click_count'] ?? 0) >= ADS_VISITOR_DAILY_CLICK_LIMIT) {
        return false;
    }
    $_SESSION['fmads_click_count'] = (int) ($_SESSION['fmads_click_count'] ?? 0) + 1;
    return true;
}

/**
 * Email the site admin(s) about a new advertiser account or a new ad for review.
 */
function adsNotifyAdmin(string $subject, string $bodyHtml): void
{
    $recipients = [];
    foreach (preg_split('/[,;\s]+/', (string) ADS_ADMIN_EMAIL) ?: [] as $email) {
        $email = trim($email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $recipients[$email] = true;
        }
    }
    if ($recipients === []) {
        try {
            global $pdo;
            if ($pdo instanceof PDO) {
                $stmt = $pdo->query("SELECT email FROM users WHERE role = 'admin' AND status = 'active'");
                foreach ($stmt->fetchAll() as $row) {
                    $email = trim((string) ($row['email'] ?? ''));
                    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $recipients[$email] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('Admin notice lookup failed: ' . $e->getMessage());
        }
    }
    foreach (array_keys($recipients) as $email) {
        try {
            adsSendAlertEmail($email, $subject, $bodyHtml);
        } catch (Throwable $e) {
            error_log('Admin notice failed: ' . $e->getMessage());
        }
    }
}

function adsRecordAdEvent(PDO $pdo, int $adId, string $eventType): void
{
    $columns = ['impression' => 'impressions', 'click' => 'clicks'];
    if (!isset($columns[$eventType])) {
        return;
    }

    $event = $pdo->prepare(
        "INSERT INTO ad_events (ad_id, event_type) VALUES (:ad_id, :type)"
    );
    $event->execute(['ad_id' => $adId, 'type' => $eventType]);

    $column = $columns[$eventType];
    $daily = $pdo->prepare(
        "INSERT INTO ad_daily_stats (ad_id, stat_date, {$column})
         VALUES (:ad_id, :stat_date, 1)
         ON DUPLICATE KEY UPDATE {$column} = {$column} + 1"
    );
    $daily->execute(['ad_id' => $adId, 'stat_date' => date('Y-m-d')]);
}

/**
 * Daily impression and click counts for one ad, oldest day first.
 *
 * @return list<array{date: string, impressions: int, clicks: int}>
 */
function adsAdDailyStats(PDO $pdo, int $adId, int $days = 14): array
{
    $days = max(1, min(90, $days));
    $start = new DateTimeImmutable('today -' . ($days - 1) . ' days');
    $byDate = [];

    try {
        $stmt = $pdo->prepare(
            'SELECT stat_date, impressions, clicks
             FROM ad_daily_stats
             WHERE ad_id = :ad_id AND stat_date >= :start
             ORDER BY stat_date ASC'
        );
        $stmt->execute(['ad_id' => $adId, 'start' => $start->format('Y-m-d')]);
        foreach ($stmt->fetchAll() as $row) {
            $byDate[(string) $row['stat_date']] = $row;
        }
    } catch (Throwable $e) {
        // Show zero counts when the statistics table is not ready.
    }

    $rows = [];
    for ($i = 0; $i < $days; $i++) {
        $date = $start->modify('+' . $i . ' days')->format('Y-m-d');
        $rows[] = [
            'date' => $date,
            'impressions' => isset($byDate[$date]) ? (int) $byDate[$date]['impressions'] : 0,
            'clicks' => isset($byDate[$date]) ? (int) $byDate[$date]['clicks'] : 0,
        ];
    }

    return $rows;
}

/**
 * Small bar chart for one daily count column. Works with CSS only.
 *
 * @param list<array{date: string, impressions: int, clicks: int}> $rows
 */
function adsDailyChartHtml(array $rows, string $key, string $title, string $unit): string
{
    $max = 0;
    $total = 0;
    foreach ($rows as $row) {
        $value = (int) ($row[$key] ?? 0);
        $max = max($max, $value);
        $total += $value;
    }

    $html = '<div class="stat-chart-block">'
        . '<h3>' . h($title) . ' <span class="note">(last ' . count($rows)
        . ' days · total ' . number_format($total) . ')</span></h3>'
        . '<div class="stat-chart-scroll"><div class="stat-chart" role="img" aria-label="'
        . h($title) . '">';

    foreach ($rows as $row) {
        $value = (int) ($row[$key] ?? 0);
        $height = $max > 0 ? (int) round($value / $max * 100) : 0;
        $date = new DateTimeImmutable((string) $row['date']);
        $tip = $date->format('M j, Y') . ': ' . number_format($value) . ' ' . $unit;
        $html .= '<div class="stat-chart-col" title="' . h($tip) . '">'
            . '<div class="stat-chart-bar" style="height:' . $height . '%"></div>'
            . '<span class="stat-chart-label">' . h($date->format('M j')) . '</span>'
            . '</div>';
    }

    $html .= '</div></div></div>';
    return $html;
}

// ---------------------------------------------------------------------------
// Budgets, expiry and alerts
// ---------------------------------------------------------------------------

/**
 * Read a budget typed by an advertiser. Returns cents, or null when invalid.
 * An empty field or 0 means no limit.
 */
function adsBudgetToCents(string $text): ?int
{
    $text = trim($text);
    if ($text === '') {
        return 0;
    }
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $text)) {
        return null;
    }
    $cents = (int) round(((float) $text) * 100);
    if ($cents < 0 || $cents > 100000000) {
        return null;
    }
    return $cents;
}

/**
 * Read an optional end date typed by an advertiser. Empty means no end date.
 * Returns YYYY-MM-DD, an empty string, or null when invalid or in the past.
 */
function adsExpiresDateToDb(string $text): ?string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
        return null;
    }
    try {
        $date = new DateTimeImmutable($text);
    } catch (Throwable $e) {
        return null;
    }
    if ($date->format('Y-m-d') !== $text || $text < date('Y-m-d')) {
        return null;
    }
    return $text;
}

/**
 * Money spent so far on one ad. Set $todayOnly to true for today only.
 */
function adsAdSpendCents(PDO $pdo, int $adId, bool $todayOnly = false): int
{
    try {
        $sql = 'SELECT COALESCE(SUM(spend_cents), 0) FROM ad_daily_stats WHERE ad_id = :ad_id';
        $params = ['ad_id' => $adId];
        if ($todayOnly) {
            $sql .= ' AND stat_date = :today';
            $params['today'] = date('Y-m-d');
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Charge an ad owner wallet and add the charge to the ad daily spend.
 */
function adsChargeAdWallet(PDO $pdo, int $userId, int $adId, int $cents, string $description): void
{
    $cents = (int) $cents;
    if ($cents <= 0) {
        return;
    }

    adsChargeWallet($pdo, $userId, $cents, $description);

    $stmt = $pdo->prepare(
        "INSERT INTO ad_daily_stats (ad_id, stat_date, spend_cents)
         VALUES (:ad_id, :stat_date, :cents)
         ON DUPLICATE KEY UPDATE spend_cents = spend_cents + VALUES(spend_cents)"
    );
    $stmt->execute(['ad_id' => $adId, 'stat_date' => date('Y-m-d'), 'cents' => $cents]);
}

/**
 * True when this impression number reaches a paid 1,000-impression step.
 */
function adsImpressionChargeDue(int $impressionNumber, int $freeLimit, int $cpmCents): bool
{
    $billable = $impressionNumber - max(0, $freeLimit);
    return $cpmCents > 0 && $billable > 0 && $billable % 1000 === 0;
}

/**
 * Budget, expiry, and pause state for one ad.
 *
 * @param array<string, int> $pricing
 * @param array<string, mixed> $ad
 * @return array<string, mixed>
 */
function adsAdAlertState(array $pricing, array $ad, int $totalSpent, int $todaySpent, string $today = ''): array
{
    $today = $today !== '' ? $today : date('Y-m-d');
    $totalBudget = max(0, (int) ($ad['total_budget_cents'] ?? 0));
    $dailyBudget = max(0, (int) ($ad['daily_budget_cents'] ?? 0));
    $totalSpent = max(0, $totalSpent);
    $todaySpent = max(0, $todaySpent);

    $lowPercent = max(0, min(100, (int) ($pricing['low_budget_alert_percent'] ?? 20)));
    $expiryDays = max(0, min(365, (int) ($pricing['expiry_alert_days'] ?? 3)));

    $expiresAt = '';
    if (!empty($ad['expires_at']) && (string) $ad['expires_at'] !== '0000-00-00') {
        $expiresAt = substr((string) $ad['expires_at'], 0, 10);
    }

    $daysLeft = null;
    if ($expiresAt !== '') {
        try {
            $dateToday = new DateTimeImmutable($today);
            $dateExpires = new DateTimeImmutable($expiresAt);
            $daysLeft = (int) $dateToday->diff($dateExpires)->format('%r%a');
        } catch (Throwable $e) {
            $expiresAt = '';
            $daysLeft = null;
        }
    }

    $totalRemaining = $totalBudget > 0 ? max(0, $totalBudget - $totalSpent) : 0;
    $dailyRemaining = $dailyBudget > 0 ? max(0, $dailyBudget - $todaySpent) : 0;
    $totalThreshold = ($lowPercent > 0 && $totalBudget > 0) ? max(1, (int) round($totalBudget * $lowPercent / 100)) : 0;
    $dailyThreshold = ($lowPercent > 0 && $dailyBudget > 0) ? max(1, (int) round($dailyBudget * $lowPercent / 100)) : 0;

    return [
        'today' => $today,
        'total_budget' => $totalBudget,
        'daily_budget' => $dailyBudget,
        'total_spent' => $totalSpent,
        'today_spent' => $todaySpent,
        'total_remaining' => $totalRemaining,
        'daily_remaining' => $dailyRemaining,
        'total_reached' => ($totalBudget > 0 && $totalSpent >= $totalBudget),
        'daily_reached' => ($dailyBudget > 0 && $todaySpent >= $dailyBudget),
        'expired' => ($expiresAt !== '' && $daysLeft !== null && $daysLeft < 0),
        'expires_at' => $expiresAt,
        'days_left' => $daysLeft,
        'low_budget' => ($totalThreshold > 0 && $totalBudget > 0 && $totalRemaining > 0 && $totalRemaining <= $totalThreshold),
        'low_daily_budget' => ($dailyThreshold > 0 && $dailyBudget > 0 && $dailyRemaining > 0 && $dailyRemaining <= $dailyThreshold),
        'expiring' => ($expiresAt !== '' && $daysLeft !== null && $expiryDays > 0 && $daysLeft >= 0 && $daysLeft <= $expiryDays),
        'low_budget_percent' => $lowPercent,
        'expiry_alert_days' => $expiryDays,
    ];
}

/**
 * Alert items for one ad: low budget, low daily budget, and ending soon.
 *
 * @param array<string, int> $pricing
 * @param array<string, mixed> $ad
 * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
 */
function adsAdAlertItems(array $pricing, array $ad, int $totalSpent, int $todaySpent, string $today = ''): array
{
    $state = adsAdAlertState($pricing, $ad, $totalSpent, $todaySpent, $today);
    $items = [];

    if ($state['low_budget']) {
        $items[] = [
            'type' => 'low_budget',
            'key' => 'total:' . $state['total_budget'],
            'top_up' => true,
            'remaining' => $state['total_remaining'],
            'budget' => $state['total_budget'],
            'message' => 'Total budget is low: $' . dollarsFromCents($state['total_remaining'])
                . ' left of $' . dollarsFromCents($state['total_budget']) . '.',
        ];
    }

    if ($state['low_daily_budget']) {
        $items[] = [
            'type' => 'low_daily_budget',
            'key' => 'daily:' . $state['today'] . ':' . $state['daily_budget'],
            'top_up' => true,
            'remaining' => $state['daily_remaining'],
            'budget' => $state['daily_budget'],
            'message' => 'Today’s budget is low: $' . dollarsFromCents($state['daily_remaining'])
                . ' left of $' . dollarsFromCents($state['daily_budget']) . '.',
        ];
    }

    if ($state['expiring']) {
        $date = new DateTimeImmutable($state['expires_at']);
        $expiresOn = $date->format('M j, Y');
        $daysLeft = (int) $state['days_left'];
        $expireText = $daysLeft === 0 ? 'today' : 'in ' . $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's');
        $items[] = [
            'type' => 'expiry',
            'key' => 'expiry:' . $state['expires_at'],
            'expires_on' => $expiresOn,
            'expire_text' => $expireText,
            'message' => $daysLeft === 0
                ? 'This ad ends today and pauses after today.'
                : 'This ad ends on ' . $expiresOn . ' (' . $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' left).',
        ];
    }

    return [$state, $items];
}

function adsPauseReasonShort(string $reason): string
{
    return match ($reason) {
        'total_budget' => 'Total budget reached',
        'daily_budget' => 'Daily budget reached (starts again tomorrow)',
        'expiry' => 'End date passed',
        'wallet' => 'Wallet empty (pauses until you add funds)',
        default => '',
    };
}

function adsPauseReasonText(string $reason): string
{
    return match ($reason) {
        'total_budget' => 'This ad is paused because it reached its total budget. Raise the total budget and send the ad for review to start it again.',
        'daily_budget' => 'This ad is paused because it reached today’s budget. It starts again tomorrow.',
        'expiry' => 'This ad is paused because its end date has passed. Change the end date and send the ad for review to start it again.',
        'wallet' => 'This ad is paused because your wallet is empty. Add funds to start it again. It starts again automatically after a top-up.',
        default => 'This ad is paused, so it does not show on the site.',
    };
}

function adsClaimAdAlert(PDO $pdo, int $adId, string $type, string $key): bool
{
    $check = $pdo->prepare(
        'SELECT id FROM ad_alerts WHERE ad_id = :ad_id AND alert_type = :type AND alert_key = :key LIMIT 1'
    );
    $check->execute(['ad_id' => $adId, 'type' => $type, 'key' => $key]);
    if ($check->fetchColumn()) {
        return false;
    }
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO ad_alerts (ad_id, alert_type, alert_key)
         VALUES (:ad_id, :type, :key)'
    );
    $stmt->execute(['ad_id' => $adId, 'type' => $type, 'key' => $key]);
    return true;
}

function adsReleaseAdAlert(PDO $pdo, int $adId, string $type, string $key): void
{
    $stmt = $pdo->prepare(
        'DELETE FROM ad_alerts WHERE ad_id = :ad_id AND alert_type = :type AND alert_key = :key'
    );
    $stmt->execute(['ad_id' => $adId, 'type' => $type, 'key' => $key]);
}

/**
 * Send one plain HTML alert email with PHP mail(). Returns true when accepted.
 */
function adsSendAlertEmail(string $to, string $subject, string $bodyHtml): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $from = trim(ADS_MAIL_FROM);
    if ($from === '') {
        $host = (string) parse_url((string) ADS_SITE_ORIGIN, PHP_URL_HOST);
        if ($host === '') {
            $host = 'localhost';
        }
        $from = 'no-reply@' . $host;
    }

    $html = '<!doctype html><html><body style="font-family:Arial,sans-serif;font-size:14px;color:#333;">'
        . $bodyHtml . '</body></html>';

    if (ADS_SMTP_HOST !== '') {
        $mailer = __DIR__ . '/../includes/mailer.php';
        if (is_file($mailer)) {
            require_once $mailer;
            return fm_smtp_send([
                'host'       => ADS_SMTP_HOST,
                'port'       => ADS_SMTP_PORT,
                'secure'     => ADS_SMTP_SECURE,
                'user'       => ADS_SMTP_USER,
                'pass'       => ADS_SMTP_PASS,
                'from_email' => $from,
                'from_name'  => 'FM Ad Server',
            ], $to, $subject, $html);
        }
    }

    $headers = [
        'From: FM Ad Server <' . $from . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
    ];

    return @mail($to, $subject, $html, implode("\r\n", $headers));
}

/**
 * Auto-pause ads for budget, expiry or an empty wallet, resume the automatic
 * pauses when the blocker clears, and send the related email notices once.
 */
function adsProcessAdAlerts(PDO $pdo): int
{
    $pricing = adsPricing($pdo);
    $today = date('Y-m-d');
    $freeLimit = max(0, (int) $pricing['free_impressions']);
    $lowWalletCents = max(0, (int) ($pricing['wallet_low_alert_cents'] ?? 500));

    try {
        $stmt = $pdo->query(
            "SELECT a.id, a.owner_user_id, a.name, a.status, a.pause_reason, a.ad_type,
                    a.daily_budget_cents, a.total_budget_cents, a.expires_at,
                    u.email AS owner_email, u.display_name AS owner_name,
                    u.status AS owner_status,
                    (SELECT COUNT(*) FROM ad_events AS e
                      WHERE e.ad_id = a.id AND e.event_type = 'impression') AS impression_count
             FROM ads AS a
             JOIN users AS u ON u.id = a.owner_user_id
             WHERE a.status IN ('active', 'paused')"
        );
    } catch (Throwable $e) {
        error_log('Ad alert scan failed: ' . $e->getMessage());
        return 0;
    }

    $rows = $stmt->fetchAll();
    if (!$rows) {
        return 0;
    }

    $sent = 0;
    $ownerCache = [];
    $walletNeededOwners = [];

    foreach ($rows as $ad) {
        $adId = (int) $ad['id'];
        $ownerId = (int) $ad['owner_user_id'];
        $ownerEmail = trim((string) $ad['owner_email']);
        $ownerName = (string) $ad['owner_name'];
        $ownerStatus = (string) $ad['owner_status'];

        if (!isset($ownerCache[$ownerId])) {
            $ownerCache[$ownerId] = [
                'balance' => walletBalanceCents($pdo, $ownerId),
                'email' => $ownerEmail,
                'display_name' => $ownerName,
                'status' => $ownerStatus,
            ];
        }

        $ownerData = $ownerCache[$ownerId];
        $totalSpent = adsAdSpendCents($pdo, $adId, false);
        $todaySpent = adsAdSpendCents($pdo, $adId, true);
        [$state, $items] = adsAdAlertItems($pricing, $ad, $totalSpent, $todaySpent, $today);

        $adType = ((string) ($ad['ad_type'] ?? 'image') === 'video') ? 'video' : 'image';
        $rates = adsAdRates($pricing, $adType);
        $hasPrices = ($rates['cpm_cents'] > 0 || $rates['cpc_cents'] > 0);
        $walletBlocked = $hasPrices
            && (int) ($ad['impression_count'] ?? 0) >= $freeLimit
            && (int) $ownerData['balance'] <= 0;

        $status = (string) $ad['status'];
        $reason = (string) $ad['pause_reason'];
        $pausedNow = false;
        $resumedNow = false;

        $newReason = '';
        if ($state['expired']) {
            $newReason = 'expiry';
        } elseif ($state['total_reached']) {
            $newReason = 'total_budget';
        } elseif ($state['daily_reached']) {
            $newReason = 'daily_budget';
        } elseif ($walletBlocked) {
            $newReason = 'wallet';
        }

        if ($status === 'active' && $newReason !== '') {
            $update = $pdo->prepare(
                "UPDATE ads SET status = 'paused', pause_reason = :reason
                 WHERE id = :id AND status = 'active'"
            );
            $update->execute(['reason' => $newReason, 'id' => $adId]);
            if ($update->rowCount() === 1) {
                $status = 'paused';
                $reason = $newReason;
                $pausedNow = true;
            }
        } elseif ($status === 'paused' && in_array($reason, ['daily_budget', 'wallet'], true)) {
            if ($newReason === '') {
                $update = $pdo->prepare(
                    "UPDATE ads SET status = 'active', pause_reason = ''
                     WHERE id = :id AND status = 'paused' AND pause_reason = :old_reason"
                );
                $update->execute(['id' => $adId, 'old_reason' => $reason]);
                if ($update->rowCount() === 1) {
                    $status = 'active';
                    $reason = '';
                    $resumedNow = true;
                }
            } elseif ($newReason !== $reason) {
                $update = $pdo->prepare(
                    "UPDATE ads SET pause_reason = :reason
                     WHERE id = :id AND status = 'paused' AND pause_reason = :old_reason"
                );
                $update->execute(['reason' => $newReason, 'id' => $adId, 'old_reason' => $reason]);
                if ($update->rowCount() === 1) {
                    $reason = $newReason;
                }
            }
        }

        $canEmail = ($ownerStatus === 'active' && $ownerEmail !== '');

        if ($pausedNow && $canEmail) {
            $body = '<p><b>Hello ' . h($ownerName) . '</b>,</p>'
                . '<p>Your ad <b>' . h((string) $ad['name']) . '</b> is paused.</p>'
                . '<p>' . h(adsPauseReasonText($reason)) . '</p>'
                . '<p><a href="' . h(adsPublicUrl('top-up.php')) . '">Add funds to your wallet</a></p>'
                . '<p><a href="' . h(adsPublicUrl('edit-ad.php?id=' . $adId)) . '">Edit your ad</a>'
                . ' · <a href="' . h(adsPublicUrl('ad.php?id=' . $adId)) . '">Open your ad</a></p>';
            if (adsSendAlertEmail($ownerEmail, 'Your ad is paused', $body)) {
                $sent++;
            }
        }

        if ($resumedNow && $canEmail) {
            $body = '<p><b>Hello ' . h($ownerName) . '</b>,</p>'
                . '<p>Your ad <b>' . h((string) $ad['name']) . '</b> is active again.</p>'
                . '<p><a href="' . h(adsPublicUrl('ad.php?id=' . $adId)) . '">Open your ad</a></p>'
                . '<p><a href="' . h(adsPublicUrl('dashboard.php')) . '">Open your dashboard</a></p>';
            if (adsSendAlertEmail($ownerEmail, 'Your ad is running again', $body)) {
                $sent++;
            }
        }

        if ($hasPrices && (int) ($ad['impression_count'] ?? 0) >= $freeLimit && $status === 'active') {
            $walletNeededOwners[$ownerId] = true;
        }

        if ($state['expired']) {
            continue;
        }
        if (!($status === 'active' || ($status === 'paused' && $reason === 'daily_budget'))) {
            continue;
        }
        if (!$canEmail) {
            continue;
        }

        foreach ($items as $item) {
            if (!adsClaimAdAlert($pdo, $adId, (string) $item['type'], (string) $item['key'])) {
                continue;
            }

            if ($item['type'] === 'expiry') {
                $subject = 'Your ad ends soon';
                $body = '<p><b>Hello ' . h($ownerName) . '</b>,</p>'
                    . '<p>Your ad <b>' . h((string) $ad['name']) . '</b> ends on '
                    . h((string) $item['expires_on']) . ' (' . h((string) $item['expire_text']) . ').</p>'
                    . '<p>When it ends, the ad pauses and stops showing.</p>'
                    . '<p><a href="' . h(adsPublicUrl('ad.php?id=' . $adId)) . '">Open your ad</a></p>';
            } elseif ($item['type'] === 'low_daily_budget') {
                $subject = 'Today’s ad budget is low';
                $body = '<p><b>Hello ' . h($ownerName) . '</b>,</p>'
                    . '<p>Your ad <b>' . h((string) $ad['name']) . '</b> has $' . h(dollarsFromCents((int) $item['remaining']))
                    . ' left in today’s budget of $' . h(dollarsFromCents((int) $item['budget'])) . '.</p>'
                    . '<p>When today’s budget reaches zero, the ad pauses for the rest of the day and starts again tomorrow.</p>'
                    . '<p><a href="' . h(adsPublicUrl('top-up.php')) . '">Add funds to your wallet</a></p>'
                    . '<p><a href="' . h(adsPublicUrl('ad.php?id=' . $adId)) . '">Open your ad</a></p>';
            } else {
                $subject = 'Your ad budget is low';
                $body = '<p><b>Hello ' . h($ownerName) . '</b>,</p>'
                    . '<p>Your ad <b>' . h((string) $ad['name']) . '</b> has $' . h(dollarsFromCents((int) $item['remaining']))
                    . ' left in its total budget of $' . h(dollarsFromCents((int) $item['budget'])) . '.</p>'
                    . '<p>When the budget reaches zero, the ad pauses and stops showing.</p>'
                    . '<p><a href="' . h(adsPublicUrl('top-up.php')) . '">Add funds to your wallet</a></p>'
                    . '<p><a href="' . h(adsPublicUrl('ad.php?id=' . $adId)) . '">Open your ad</a></p>';
            }

            if (!adsSendAlertEmail($ownerEmail, $subject, $body)) {
                adsReleaseAdAlert($pdo, $adId, (string) $item['type'], (string) $item['key']);
            } else {
                $sent++;
            }
        }
    }

    // Low wallet warnings: one email per low-balance period.
    if ($lowWalletCents > 0) {
        foreach ($ownerCache as $ownerId => $ownerData) {
            $balance = (int) $ownerData['balance'];

            if ($balance > $lowWalletCents) {
                adsClearUserAlert($pdo, $ownerId, 'low_wallet');
                continue;
            }
            if ($balance <= 0 || empty($walletNeededOwners[$ownerId])) {
                continue;
            }
            if ((string) $ownerData['status'] !== 'active') {
                continue;
            }

            $email = trim((string) $ownerData['email']);
            if ($email === '') {
                continue;
            }

            $alertKey = 'threshold:' . $lowWalletCents;
            if (!adsClaimUserAlert($pdo, $ownerId, 'low_wallet', $alertKey)) {
                continue;
            }

            $body = '<p><b>Hello ' . h((string) $ownerData['display_name']) . '</b>,</p>'
                . '<p>Your ad wallet balance is $' . h(dollarsFromCents($balance))
                . '. This is at or below the low balance warning of $' . h(dollarsFromCents($lowWalletCents)) . '.</p>'
                . '<p>An ad pauses when it reaches the free impression limit and the wallet is empty. Add funds to keep it running.</p>'
                . '<p><a href="' . h(adsPublicUrl('top-up.php')) . '">Add funds to your wallet</a></p>'
                . '<p><a href="' . h(adsPublicUrl('dashboard.php')) . '">Open your dashboard</a></p>';

            if (!adsSendAlertEmail($email, 'Your ad wallet balance is low', $body)) {
                adsReleaseUserAlert($pdo, $ownerId, 'low_wallet', $alertKey);
            } else {
                $sent++;
            }
        }
    }

    return $sent;
}

function adsClaimUserAlert(PDO $pdo, int $userId, string $type, string $key): bool
{
    try {
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO user_alerts (user_id, alert_type, alert_key)
             VALUES (:user_id, :type, :key)'
        );
        $stmt->execute(['user_id' => $userId, 'type' => $type, 'key' => $key]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function adsReleaseUserAlert(PDO $pdo, int $userId, string $type, string $key): void
{
    try {
        $stmt = $pdo->prepare(
            'DELETE FROM user_alerts WHERE user_id = :user_id AND alert_type = :type AND alert_key = :key'
        );
        $stmt->execute(['user_id' => $userId, 'type' => $type, 'key' => $key]);
    } catch (Throwable $e) {
        // Keep going when the alert table is not ready.
    }
}

function adsClearUserAlert(PDO $pdo, int $userId, string $type): void
{
    try {
        $stmt = $pdo->prepare(
            'DELETE FROM user_alerts WHERE user_id = :user_id AND alert_type = :type'
        );
        $stmt->execute(['user_id' => $userId, 'type' => $type]);
    } catch (Throwable $e) {
        // Keep going when the alert table is not ready.
    }
}

/**
 * Send one weekly performance summary to each active user with ads.
 * The week key prevents duplicate emails for the same ISO week.
 */
function adsSendWeeklySummaries(PDO $pdo): int
{
    $weekKey = 'week:' . date('o-\WW');
    $startDate = date('Y-m-d', strtotime('today -6 days'));
    $endDate = date('Y-m-d');

    $weeklyFilter = '';
    try {
        if (adsColumnExists($pdo, 'users', 'weekly_summary_enabled')) {
            $weeklyFilter = ' AND u.weekly_summary_enabled = 1';
        }
    } catch (Throwable $e) {
        $weeklyFilter = '';
    }
    try {
        $stmt = $pdo->query(
            "SELECT u.id, u.email, u.display_name
             FROM users AS u
             WHERE u.status = 'active'" . $weeklyFilter . "
               AND EXISTS (SELECT 1 FROM ads AS a WHERE a.owner_user_id = u.id)"
        );
        $users = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('Weekly summary user scan failed: ' . $e->getMessage());
        return 0;
    }

    if (!$users) {
        return 0;
    }

    $sent = 0;

    foreach ($users as $user) {
        $userId = (int) $user['id'];
        $email = trim((string) $user['email']);
        if ($email === '') {
            continue;
        }

        if (!adsClaimUserAlert($pdo, $userId, 'weekly_summary', $weekKey)) {
            continue;
        }

        try {
            $statStmt = $pdo->prepare(
                "SELECT a.id, a.name, a.status,
                        COALESCE(SUM(s.impressions), 0) AS impressions,
                        COALESCE(SUM(s.clicks), 0) AS clicks,
                        COALESCE(SUM(s.spend_cents), 0) AS spend_cents
                 FROM ads AS a
                 LEFT JOIN ad_daily_stats AS s
                        ON s.ad_id = a.id AND s.stat_date >= :start_date AND s.stat_date <= :end_date
                 WHERE a.owner_user_id = :user_id
                 GROUP BY a.id, a.name, a.status
                 ORDER BY a.created_at DESC"
            );
            $statStmt->execute([
                'start_date' => $startDate,
                'end_date' => $endDate,
                'user_id' => $userId,
            ]);
            $ads = $statStmt->fetchAll();
        } catch (Throwable $e) {
            adsReleaseUserAlert($pdo, $userId, 'weekly_summary', $weekKey);
            error_log('Weekly summary stats failed: ' . $e->getMessage());
            continue;
        }

        if (!$ads) {
            adsReleaseUserAlert($pdo, $userId, 'weekly_summary', $weekKey);
            continue;
        }

        $rowsHtml = '';
        $totalImpressions = 0;
        $totalClicks = 0;
        $totalSpend = 0;
        foreach ($ads as $ad) {
            $imp = (int) $ad['impressions'];
            $clk = (int) $ad['clicks'];
            $spend = (int) $ad['spend_cents'];
            $totalImpressions += $imp;
            $totalClicks += $clk;
            $totalSpend += $spend;
            $rowsHtml .= '<tr>'
                . '<td>' . h((string) $ad['name']) . '</td>'
                . '<td>' . h((string) $ad['status']) . '</td>'
                . '<td align="right">' . number_format($imp) . '</td>'
                . '<td align="right">' . number_format($clk) . '</td>'
                . '<td align="right">$' . h(dollarsFromCents($spend)) . '</td>'
                . '</tr>';
        }

        $balance = walletBalanceCents($pdo, $userId);
        $body = '<p><b>Hello ' . h((string) $user['display_name']) . '</b>,</p>'
            . '<p>Here is your ad performance for ' . h($startDate) . ' to ' . h($endDate) . ':</p>'
            . '<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;font-size:13px;">'
            . '<thead><tr><th align="left">Ad</th><th align="left">Status</th>'
            . '<th align="right">Impressions</th><th align="right">Clicks</th><th align="right">Spend</th></tr></thead>'
            . '<tbody>' . $rowsHtml . '</tbody></table>'
            . '<p>Total impressions: ' . number_format($totalImpressions)
            . '<br>Total clicks: ' . number_format($totalClicks)
            . '<br>Total spend: $' . h(dollarsFromCents($totalSpend)) . '</p>'
            . '<p>Wallet balance: $' . h(dollarsFromCents($balance)) . '</p>'
            . '<p><a href="' . h(adsPublicUrl('top-up.php')) . '">Add funds</a>'
            . ' · <a href="' . h(adsPublicUrl('dashboard.php')) . '">Open your dashboard</a></p>';

        if (!adsSendAlertEmail($email, 'Your weekly ad performance summary', $body)) {
            adsReleaseUserAlert($pdo, $userId, 'weekly_summary', $weekKey);
        } else {
            $sent++;
        }
    }

    return $sent;
}

// ---------------------------------------------------------------------------
// Automatic top-up
// ---------------------------------------------------------------------------

/**
 * Mark an automatic reload as paid and credit the wallet once.
 */
function adsAutoReloadComplete(PDO $pdo, string $attemptKey, int $userId, int $amountCents, string $currency, string $paymentIntentId): bool
{
    $attemptKey = trim($attemptKey);
    $paymentIntentId = trim($paymentIntentId);
    if ($attemptKey === '' || $paymentIntentId === '' || $userId <= 0 || $amountCents <= 0) {
        return false;
    }
    $currency = strtoupper(trim($currency));
    if (strlen($currency) !== 3) {
        $currency = ADS_CURRENCY;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT id, status FROM auto_reload_log
             WHERE attempt_key = :attempt_key AND user_id = :user_id
             LIMIT 1 FOR UPDATE"
        );
        $stmt->execute(['attempt_key' => $attemptKey, 'user_id' => $userId]);
        $log = $stmt->fetch();

        if (!$log) {
            $pdo->rollBack();
            return false;
        }

        $upd = $pdo->prepare(
            "UPDATE auto_reload_log
             SET status = 'succeeded', payment_intent_id = :pi, error_message = ''
             WHERE id = :id AND status <> 'succeeded'"
        );
        $upd->execute(['pi' => $paymentIntentId, 'id' => $log['id']]);

        if ($upd->rowCount() === 1) {
            $ledger = $pdo->prepare(
                "INSERT IGNORE INTO wallet_transactions
                    (user_id, amount_cents, currency, transaction_type,
                     provider_reference, description)
                 VALUES
                    (:user_id, :amount_cents, :currency, 'top_up',
                     :provider_reference, 'Automatic top-up')"
            );
            $ledger->execute([
                'user_id' => $userId,
                'amount_cents' => $amountCents,
                'currency' => $currency,
                'provider_reference' => $paymentIntentId,
            ]);
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Auto-reload completion failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Charge saved cards off-session when a wallet is at or below the low threshold.
 */
function adsProcessAutoReloads(PDO $pdo): int
{
    if (!stripeIsConfigured()) {
        return 0;
    }

    $pricing = adsPricing($pdo);
    $threshold = max(0, (int) ($pricing['wallet_low_alert_cents'] ?? 500));

    try {
        $stmt = $pdo->query(
            "SELECT id, auto_reload_amount_cents, stripe_customer_id, stripe_payment_method_id
             FROM users
             WHERE status = 'active'
               AND auto_reload_enabled = 1
               AND auto_reload_amount_cents > 0
               AND stripe_customer_id IS NOT NULL AND stripe_customer_id <> ''
               AND stripe_payment_method_id IS NOT NULL AND stripe_payment_method_id <> ''"
        );
        $users = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('Auto-reload scan failed: ' . $e->getMessage());
        return 0;
    }

    if (!$users) {
        return 0;
    }

    $charged = 0;

    foreach ($users as $user) {
        $userId = (int) $user['id'];
        $amount = (int) $user['auto_reload_amount_cents'];
        if (!in_array($amount, ADS_TOPUP_PRESETS_CENTS, true)) {
            continue;
        }
        if (walletBalanceCents($pdo, $userId) > $threshold) {
            continue;
        }

        try {
            $recent = $pdo->prepare(
                'SELECT id FROM auto_reload_log
                 WHERE user_id = :user_id AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
                 LIMIT 1'
            );
            $recent->execute(['user_id' => $userId]);
            if ($recent->fetchColumn()) {
                continue;
            }
        } catch (Throwable $e) {
            continue;
        }

        $attemptKey = 'ar_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(8));

        try {
            $insert = $pdo->prepare(
                "INSERT INTO auto_reload_log
                    (user_id, attempt_key, amount_cents, currency, status, error_message)
                 VALUES
                    (:user_id, :attempt_key, :amount_cents, :currency, 'pending', '')"
            );
            $insert->execute([
                'user_id' => $userId,
                'attempt_key' => $attemptKey,
                'amount_cents' => $amount,
                'currency' => ADS_CURRENCY,
            ]);
        } catch (Throwable $e) {
            error_log('Auto-reload log insert failed: ' . $e->getMessage());
            continue;
        }

        try {
            $pi = stripeRequest('POST', 'payment_intents', [
                'amount' => (string) $amount,
                'currency' => strtolower(ADS_CURRENCY),
                'customer' => (string) $user['stripe_customer_id'],
                'payment_method' => (string) $user['stripe_payment_method_id'],
                'off_session' => 'true',
                'confirm' => 'true',
                'description' => 'Automatic wallet top-up',
                'metadata[user_id]' => (string) $userId,
                'metadata[auto_reload]' => '1',
                'metadata[attempt_key]' => $attemptKey,
            ], ['Idempotency-Key: ' . $attemptKey]);

            $piId = (string) ($pi['id'] ?? '');
            $piStatus = (string) ($pi['status'] ?? '');
            $piCurrency = strtoupper((string) ($pi['currency'] ?? ADS_CURRENCY));

            if ($piStatus === 'succeeded') {
                if ($piId !== '' && adsAutoReloadComplete($pdo, $attemptKey, $userId, $amount, $piCurrency, $piId)) {
                    $charged++;
                } else {
                    $upd = $pdo->prepare(
                        "UPDATE auto_reload_log
                         SET status = 'failed', payment_intent_id = :pi, error_message = :err
                         WHERE attempt_key = :attempt_key AND status = 'pending'"
                    );
                    $upd->execute([
                        'pi' => $piId,
                        'err' => 'Could not record the wallet credit.',
                        'attempt_key' => $attemptKey,
                    ]);
                }
            } elseif ($piStatus === 'processing' || $piStatus === 'requires_capture') {
                $upd = $pdo->prepare(
                    "UPDATE auto_reload_log SET payment_intent_id = :pi
                     WHERE attempt_key = :attempt_key AND status = 'pending'"
                );
                $upd->execute(['pi' => $piId, 'attempt_key' => $attemptKey]);
            } elseif ($piStatus === 'requires_action') {
                $upd = $pdo->prepare(
                    "UPDATE auto_reload_log
                     SET status = 'requires_action', payment_intent_id = :pi, error_message = :err
                     WHERE attempt_key = :attempt_key AND status = 'pending'"
                );
                $upd->execute([
                    'pi' => $piId,
                    'err' => 'The card needs authentication.',
                    'attempt_key' => $attemptKey,
                ]);
            } else {
                $upd = $pdo->prepare(
                    "UPDATE auto_reload_log
                     SET status = 'failed', payment_intent_id = :pi, error_message = :err
                     WHERE attempt_key = :attempt_key AND status = 'pending'"
                );
                $upd->execute([
                    'pi' => $piId,
                    'err' => mb_substr('Stripe status: ' . ($piStatus !== '' ? $piStatus : 'unknown'), 0, 255),
                    'attempt_key' => $attemptKey,
                ]);
            }
        } catch (Throwable $e) {
            try {
                $upd = $pdo->prepare(
                    "UPDATE auto_reload_log
                     SET status = 'failed', error_message = :err
                     WHERE attempt_key = :attempt_key AND status = 'pending'"
                );
                $upd->execute([
                    'err' => mb_substr($e->getMessage(), 0, 255),
                    'attempt_key' => $attemptKey,
                ]);
            } catch (Throwable $ignore) {
            }
            error_log('Auto-reload failed for user ' . $userId . ': ' . $e->getMessage());
        }
    }

    return $charged;
}

// ---------------------------------------------------------------------------
// Rate limits, URL safety, audit log, password resets, cron status and health
// ---------------------------------------------------------------------------

function adsRateLimitFile(): string
{
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-ads-throttle.json';
}

/** @return array<string, list<int>> */
function adsRateLimitData(): array
{
    $raw = @file_get_contents(adsRateLimitFile());
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

/** @param array<string, list<int>> $data */
function adsRateLimitSave(array $data): void
{
    @file_put_contents(adsRateLimitFile(), json_encode($data), LOCK_EX);
}

/** Seconds until the bucket is allowed again, or 0 when not blocked. */
function adsRateLimitBlockedFor(string $bucket, int $max, int $window): int
{
    $now = time();
    $data = adsRateLimitData();
    $entries = array_values(array_filter(
        array_map('intval', $data[$bucket] ?? []),
        static fn(int $ts): bool => $ts > $now - $window
    ));
    $data[$bucket] = $entries;
    adsRateLimitSave($data);
    if (count($entries) >= $max) {
        return max(1, ((int) $entries[0] + $window) - $now);
    }
    return 0;
}

function adsRateLimitRecord(string $bucket, int $window = 86400): void
{
    $now = time();
    $data = adsRateLimitData();
    foreach ($data as $key => $entries) {
        $data[$key] = array_values(array_filter(
            array_map('intval', (array) $entries),
            static fn(int $ts): bool => $ts > $now - 86400
        ));
        if (!$data[$key]) {
            unset($data[$key]);
        }
    }
    $data[$bucket][] = $now;
    $data[$bucket] = array_slice($data[$bucket], -100);
    adsRateLimitSave($data);
}

function adsRateLimitClear(string $bucket): void
{
    $data = adsRateLimitData();
    unset($data[$bucket]);
    adsRateLimitSave($data);
}

/**
 * Reject URLs that are not public http(s) addresses.
 * Returns an error message, or null when the URL is allowed.
 */
function adsDestinationUrlError(string $url): ?string
{
    if (!isValidHttpUrl($url)) {
        return 'Enter a valid http or https destination URL (up to 2048 characters).';
    }
    $parts = parse_url($url);
    if (!is_array($parts)) {
        return 'Enter a valid destination URL.';
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return 'The destination URL cannot include a user name or password.';
    }
    $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
    if ($host === '' || str_contains($host, '%') || str_contains($host, ' ')) {
        return 'Enter a valid destination URL.';
    }
    $localNames = ['localhost', 'localhost.localdomain', 'ip6-localhost'];
    $localEndings = ['.localhost', '.local', '.internal', '.home.arpa'];
    if (in_array($host, $localNames, true)) {
        return 'Use a public website address, not a local or private network address.';
    }
    foreach ($localEndings as $ending) {
        if (str_ends_with($host, $ending)) {
            return 'Use a public website address, not a local or private network address.';
        }
    }
    $ip = filter_var($host, FILTER_VALIDATE_IP);
    if ($ip !== false) {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return 'Use a public website address, not a local or private network address.';
        }
        return null;
    }
    if (!str_contains($host, '.')) {
        return 'Enter the full website address, for example https://example.com.';
    }
    return null;
}

/** @return list<string> */
function adsDestinationWarnings(string $url): array
{
    $warnings = [];
    if (!isValidHttpUrl($url)) {
        return ['The destination URL is not valid.'];
    }
    $parts = parse_url($url);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
    if ($scheme !== 'https') {
        $warnings[] = 'The link uses plain http, not https.';
    }
    $shorteners = [
        'bit.ly', 'tinyurl.com', 't.co', 'goo.gl', 'is.gd', 'ow.ly', 'buff.ly',
        'rebrand.ly', 'cutt.ly', 'shorturl.at', 'rb.gy', 'tiny.cc', 'bit.do',
        'tr.im', 'v.gd', 'lnkd.in',
    ];
    if (in_array($host, $shorteners, true)) {
        $warnings[] = 'The link uses a URL shortener (' . $host . '). Check where it really goes.';
    }
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        $warnings[] = 'The link points directly to an IP address.';
    }
    return $warnings;
}

/** @return list<array{ok: bool, label: string, detail: string}> */
function adsAdSafetyChecklist(array $ad): array
{
    $items = [];
    $url = (string) ($ad['destination_url'] ?? '');
    $urlError = adsDestinationUrlError($url);
    $items[] = [
        'ok' => $urlError === null,
        'label' => 'Destination link',
        'detail' => $urlError ?? 'Public http(s) address.',
    ];
    foreach (adsDestinationWarnings($url) as $warning) {
        $items[] = ['ok' => false, 'label' => 'Link warning', 'detail' => $warning];
    }

    $type = (string) ($ad['ad_type'] ?? 'image');
    $media = $type === 'video' ? (string) ($ad['video_path'] ?? '') : (string) ($ad['image_path'] ?? '');
    $mediaOk = $media !== '' && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $media));
    $items[] = [
        'ok' => $mediaOk,
        'label' => $type === 'video' ? 'Video file' : 'Image file',
        'detail' => $mediaOk ? 'Media file is present.' : 'Media file is missing.',
    ];
    if ($type === 'video') {
        $duration = (int) ($ad['duration_seconds'] ?? 0);
        $items[] = [
            'ok' => $duration >= 1 && $duration <= 60,
            'label' => 'Video length',
            'detail' => $duration >= 1 && $duration <= 60 ? $duration . ' seconds.' : 'Video length is not 1 to 60 seconds.',
        ];
    }
    $alt = trim((string) ($ad['alt_text'] ?? ''));
    $items[] = [
        'ok' => $alt !== '',
        'label' => 'Alt text',
        'detail' => $alt !== '' ? 'Alt text is set.' : 'No alt text.',
    ];
    return $items;
}

function adsEnsureAuditTable(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ad_admin_audit (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            admin_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
            action VARCHAR(64) NOT NULL,
            details VARCHAR(1000) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ad_audit_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $done = true;
}

function adsAuditLog(PDO $pdo, string $action, string $details = '', ?int $adminId = null): void
{
    try {
        adsEnsureAuditTable($pdo);
        if ($adminId === null) {
            $adminId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO ad_admin_audit (admin_user_id, action, details) VALUES (:admin_id, :action, :details)'
        );
        $stmt->execute([
            'admin_id' => $adminId && $adminId > 0 ? $adminId : null,
            'action' => mb_substr($action, 0, 64),
            'details' => mb_substr($details, 0, 1000),
        ]);
    } catch (Throwable $e) {
        error_log('Ad audit log failed: ' . $e->getMessage());
    }
}

/** @return list<string> */
function adsAdminEmails(PDO $pdo): array
{
    $recipients = [];
    foreach (preg_split('/[,;\s]+/', (string) ADS_ADMIN_EMAIL) ?: [] as $email) {
        $email = trim($email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $recipients[$email] = true;
        }
    }
    if ($recipients === []) {
        try {
            $stmt = $pdo->query("SELECT email FROM users WHERE role = 'admin' AND status = 'active'");
            foreach ($stmt->fetchAll() as $row) {
                $email = trim((string) ($row['email'] ?? ''));
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $recipients[$email] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('Admin email lookup failed: ' . $e->getMessage());
        }
    }
    return array_keys($recipients);
}

function adsEnsurePasswordResetsTable(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS password_resets (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_reset_token (token_hash),
            KEY idx_reset_user (user_id),
            KEY idx_reset_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $done = true;
}

function adsCreatePasswordReset(PDO $pdo, int $userId): string
{
    adsEnsurePasswordResetsTable($pdo);
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $expires = date('Y-m-d H:i:s', time() + 3600);
    $pdo->prepare('DELETE FROM password_resets WHERE user_id = :uid')->execute(['uid' => $userId]);
    $stmt = $pdo->prepare(
        'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (:uid, :hash, :expires)'
    );
    $stmt->execute(['uid' => $userId, 'hash' => $hash, 'expires' => $expires]);
    return $token;
}

/** @return array<string, mixed>|null */
function adsPasswordResetLookup(PDO $pdo, string $token): ?array
{
    $token = trim($token);
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    adsEnsurePasswordResetsTable($pdo);
    $hash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        "SELECT r.id, r.user_id, r.expires_at, u.email, u.display_name, u.status
         FROM password_resets AS r
         JOIN users AS u ON u.id = r.user_id
         WHERE r.token_hash = :hash AND r.used_at IS NULL
           AND r.expires_at >= NOW() AND u.status = 'active'
         LIMIT 1"
    );
    $stmt->execute(['hash' => $hash]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function adsConsumePasswordReset(PDO $pdo, int $resetId, int $userId, string $newPassword): bool
{
    if ($resetId < 1 || $userId < 1 || strlen($newPassword) < 12) {
        return false;
    }
    try {
        $pdo->beginTransaction();
        $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id AND status = :status');
        $upd->execute([
            'hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id' => $userId,
            'status' => 'active',
        ]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id AND user_id = :uid')
            ->execute(['id' => $resetId, 'uid' => $userId]);
        $pdo->prepare('DELETE FROM password_resets WHERE user_id = :uid AND id <> :id')
            ->execute(['uid' => $userId, 'id' => $resetId]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Password reset failed: ' . $e->getMessage());
        return false;
    }
}

function adsCronStatusFile(): string
{
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-ads-cron-status.json';
}

/** @return array<string, mixed> */
function adsCronStatusRead(): array
{
    $raw = @file_get_contents(adsCronStatusFile());
    $data = json_decode($raw ?: '[]', true);
    return is_array($data) ? $data : [];
}

/** @param array<string, mixed> $status */
function adsCronStatusWrite(array $status): void
{
    $current = adsCronStatusRead();
    @file_put_contents(adsCronStatusFile(), json_encode(array_merge($current, $status)), LOCK_EX);
}

/** @return array{last_run: int, age: ?int, status: string, stale: bool, summary: array<string, mixed>} */
function adsCronStatusSummary(): array
{
    $status = adsCronStatusRead();
    $lastRun = (int) ($status['last_run'] ?? 0);
    $age = $lastRun > 0 ? max(0, time() - $lastRun) : null;
    $state = (string) ($status['status'] ?? 'never');
    $stale = $age === null || $age > 900;
    return [
        'last_run' => $lastRun,
        'age' => $age,
        'status' => $state,
        'stale' => $stale,
        'summary' => $status,
    ];
}

function adsCronWatchdogCheck(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $cron = adsCronStatusSummary();
    if ($cron['last_run'] < 1) {
        return;
    }
    $status = $cron['summary'];
    if (!$cron['stale'] && $cron['status'] !== 'error') {
        return;
    }
    $lastAlert = (int) ($status['watchdog_at'] ?? 0);
    if ($lastAlert > 0 && time() - $lastAlert < 21600) {
        return;
    }
    $reason = $cron['status'] === 'error'
        ? 'The last cron run reported an error: ' . (string) ($status['last_error'] ?? 'Unknown error')
        : 'The cron has not run for ' . (int) floor(((int) $cron['age']) / 60) . ' minutes.';
    try {
        adsNotifyAdmin(
            'Ad server cron needs attention',
            '<p>' . h($reason) . '</p>'
            . '<p>Run the cron task or check <a href="' . h(adsPublicUrl('admin-health.php')) . '">Admin health</a>.</p>'
        );
        adsCronStatusWrite(['watchdog_at' => time()]);
    } catch (Throwable $e) {
        error_log('Cron watchdog email failed: ' . $e->getMessage());
    }
}

/**
 * Run a .sql file with simple statements (comments and semicolons at line ends).
 */
function adsRunSqlFile(PDO $pdo, string $path): int
{
    if (!is_file($path)) {
        throw new RuntimeException('SQL file not found: ' . basename($path));
    }
    $sql = (string) file_get_contents($path);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
    $count = 0;
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $pdo->exec($part);
        $count++;
    }
    return $count;
}

/** @return array{ok: bool, detail: string} */
function adsHealthCronCheck(): array
{
    $cron = adsCronStatusSummary();
    if ($cron['last_run'] < 1) {
        return ['ok' => false, 'detail' => 'Cron has not recorded a run yet.'];
    }
    $status = $cron['summary'];
    $when = date('Y-m-d H:i:s', $cron['last_run']);
    $ago = (int) floor($cron['age'] / 60);
    $ok = !$cron['stale'] && $cron['status'] !== 'error';
    $detail = 'Last run: ' . $when . ' (' . $ago . ' min ago), status: ' . $cron['status'] . '.';
    if ($cron['status'] === 'error' && !empty($status['last_error'])) {
        $detail .= ' Error: ' . (string) $status['last_error'];
    }
    if ($cron['stale']) {
        $detail .= ' The cron looks overdue (more than 15 minutes).';
    }
    return ['ok' => $ok, 'detail' => $detail];
}

/** @return list<array{label: string, ok: bool, detail: string}> */
function adsHealthChecks(PDO $pdo): array
{
    adsEnsurePasswordResetsTable($pdo);
    adsEnsureAuditTable($pdo);

    $checks = [];
    $checks[] = ['label' => 'Database connection', 'ok' => true, 'detail' => 'Connected to the ad server database.'];

    $required = ['users', 'ads', 'ad_events', 'ad_daily_stats', 'wallet_transactions', 'ad_alerts',
        'auto_reload_log', 'password_resets', 'ad_admin_audit'];
    $missing = [];
    try {
        $tableRows = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
        $tables = array_map(static fn(array $row): string => (string) ($row[0] ?? ''), $tableRows);
        foreach ($required as $table) {
            if (!in_array($table, $tables, true)) {
                $missing[] = $table;
            }
        }
        $checks[] = [
            'label' => 'Database tables',
            'ok' => $missing === [],
            'detail' => $missing === [] ? 'All required tables exist.' : 'Missing tables: ' . implode(', ', $missing) . '.',
        ];
    } catch (Throwable $e) {
        $checks[] = ['label' => 'Database tables', 'ok' => false, 'detail' => 'Could not list tables.'];
    }

    $issues = adsPreflightIssues($pdo);
    $checks[] = [
        'label' => 'Database column target_states',
        'ok' => $issues === [],
        'detail' => $issues === [] ? 'The target_states column exists.' : implode(' ', $issues),
    ];

    $cron = adsHealthCronCheck();
    $checks[] = ['label' => 'Cron job', 'ok' => $cron['ok'], 'detail' => $cron['detail']];

    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
    $uploadOk = is_dir($uploadDir) && is_writable($uploadDir);
    $checks[] = ['label' => 'Uploads folder', 'ok' => $uploadOk,
        'detail' => $uploadOk ? 'Writable.' : 'The ad-system/uploads folder is missing or not writable.'];

    $tempDir = sys_get_temp_dir();
    $tempOk = is_dir($tempDir) && is_writable($tempDir);
    $checks[] = ['label' => 'Temp folder', 'ok' => $tempOk,
        'detail' => $tempOk ? 'Writable.' : 'The system temp folder is not writable.'];

    $admins = adsAdminEmails($pdo);
    $checks[] = ['label' => 'Admin email', 'ok' => $admins !== [],
        'detail' => $admins !== [] ? 'Admin notices go to: ' . implode(', ', $admins) : 'No admin email found. Set ADS_ADMIN_EMAIL or add an active admin.'];

    return $checks;
}

/**
 * Add a missing column on an existing table (simple database upgrade helper).
 */
function adsEnsureColumn(PDO $pdo, string $table, string $column, string $definition): bool
{
    if (adsColumnExists($pdo, $table, $column)) {
        return true;
    }
    $safeTable = str_replace('`', '', $table);
    $safeColumn = str_replace('`', '', $column);
    try {
        $pdo->exec('ALTER TABLE `' . $safeTable . '` ADD COLUMN `' . $safeColumn . '` ' . $definition);
        return true;
    } catch (Throwable $e) {
        error_log('Ad server column update failed for ' . $table . '.' . $column . ': ' . $e->getMessage());
        return false;
    }
}

<?php
/**
 * Family Market CMS - HTTP endpoint checks for the ad server.
 *
 * Uses the shared ad test kit, a temporary database, and PHP's built-in HTTP
 * server. Run from tests/run-tests.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/ad-test-kit.php';

/** @return array{proc: resource, port: int, log: string, docRoot: string} */
function adEndpointStartServer(string $docRoot): array
{
    for ($try = 0; $try < 8; $try++) {
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if (!$socket) {
            continue;
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $pos = strrpos($name, ':');
        $port = $pos === false ? 0 : (int) substr($name, $pos + 1);
        if ($port < 1) {
            continue;
        }
        $log = tempnam(sys_get_temp_dir(), 'fmcms-http-log-');
        if ($log === false) {
            continue;
        }
        $pipes = [];
        $proc = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-S', '127.0.0.1:' . $port, '-t', $docRoot],
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes
        );
        if (!is_resource($proc)) {
            @unlink($log);
            continue;
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        $ready = false;
        for ($i = 0; $i < 80; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $e, $s, 0.2);
            if ($fp) {
                fclose($fp);
                $ready = true;
                break;
            }
            usleep(50000);
        }
        if ($ready) {
            return ['proc' => $proc, 'port' => $port, 'log' => $log, 'docRoot' => $docRoot];
        }
        @proc_terminate($proc);
        @proc_close($proc);
        @unlink($log);
    }
    throw new RuntimeException('Could not start the PHP endpoint test server.');
}

/** @param array{proc: resource, port: int, log: string, docRoot: string} $server */
function adEndpointStopServer(array $server): void
{
    if (isset($server['proc']) && is_resource($server['proc'])) {
        @proc_terminate($server['proc']);
        @proc_close($server['proc']);
    }
    if (!empty($server['log'])) {
        @unlink((string) $server['log']);
    }
}

/**
 * @param array{headers?: list<string>, ua?: string, cookieFile?: string} $options
 * @return array{status: int, location: string, body: string, headers: string}
 */
function adEndpointHttp(int $port, string $path, array $options = []): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP curl extension is required for endpoint tests.');
    }
    $headers = $options['headers'] ?? [];
    $headers[] = 'User-Agent: ' . ($options['ua'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0');
    $headers[] = 'Connection: close';

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $ch = curl_init('http://127.0.0.1:' . $port . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if (!empty($options['cookieFile'])) {
            curl_setopt($ch, CURLOPT_COOKIEJAR, (string) $options['cookieFile']);
            curl_setopt($ch, CURLOPT_COOKIEFILE, (string) $options['cookieFile']);
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            $error = curl_error($ch);
            curl_close($ch);
            if ($attempt === 0) {
                usleep(150000);
                continue;
            }
            throw new RuntimeException('HTTP test request failed: ' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headerText = substr((string) $raw, 0, $headerSize);
        $body = substr((string) $raw, $headerSize);
        $location = '';
        if (preg_match('/^Location:\s*(.+)$/mi', $headerText, $m)) {
            $location = trim($m[1]);
        }
        return ['status' => $status, 'location' => $location, 'body' => $body, 'headers' => $headerText];
    }
    throw new RuntimeException('HTTP test request failed.');
}

function runAdEndpointTests(): void
{
    $kit = null;
    $server = null;
    $docRoot = '';
    $cookieFiles = [];

    try {
        $docRoot = rtrim((string) sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fmcms-endpoint-web-' . bin2hex(random_bytes(4));
        if (!mkdir($docRoot, 0777, true) && !is_dir($docRoot)) {
            throw new RuntimeException('Could not create endpoint test web root.');
        }
        $kit = adTestKitCreate([
            'webRoot' => $docRoot,
            'clickLimit' => 2,
            'settings' => [
                'cpc_cents' => 25,
                'cpm_cents' => 0,
                'video_cpc_cents' => 0,
                'video_cpm_cents' => 0,
                'free_impressions' => 1000,
            ],
            'balanceCents' => 1000,
        ]);
        $pdo = $kit['pdo'];
        $server = adEndpointStartServer((string) $kit['webRoot']);
        $base = '/' . $kit['folderName'] . '/ad-system';

        $newCookie = static function () use (&$cookieFiles): string {
            $file = tempnam(sys_get_temp_dir(), 'fmcms-cookie-');
            if ($file === false) {
                throw new RuntimeException('Could not create cookie file.');
            }
            $cookieFiles[] = $file;
            return $file;
        };
        $getClick = static function (int $adId, string $cookieFile, string $ua = '') use ($server, $base): array {
            $options = ['cookieFile' => $cookieFile];
            if ($ua !== '') {
                $options['ua'] = $ua;
            }
            return adEndpointHttp((int) $server['port'], $base . '/click-ad.php?id=' . $adId, $options);
        };

        // Positive path: public destination, click tracking, 302 redirect and CPC charge.
        $adId = adTestKitAddAd($pdo, [
            'destination_url' => 'https://example.com/landing-page',
            'alt_text' => 'Positive click test ad',
        ]);
        $cookie = $newCookie();
        $response = $getClick($adId, $cookie);
        check(
            'click-ad redirects a public destination with 302',
            $response['status'] === 302 && $response['location'] === 'https://example.com/landing-page',
            'status=' . $response['status'] . ', location=' . $response['location']
        );
        $state = adTestKitAdState($pdo, $adId) ?? [];
        check(
            'click-ad positive click records event and daily click',
            ($state['clicks'] ?? -1) === 1 && ($state['dailyClicks'] ?? -1) === 1,
            json_encode($state)
        );
        check(
            'click-ad positive click charges CPC once',
            ($state['chargeCount'] ?? -1) === 1 && ($state['dailySpendCents'] ?? -1) === 25 && ($state['balanceCents'] ?? -1) === 975,
            json_encode($state)
        );

        // Duplicate click in the same browser session must still redirect but not count or charge.
        $duplicate = $getClick($adId, $cookie);
        $state = adTestKitAdState($pdo, $adId) ?? [];
        check(
            'click-ad duplicate session click redirects without extra click or charge',
            $duplicate['status'] === 302
                && $duplicate['location'] === 'https://example.com/landing-page'
                && ($state['clicks'] ?? -1) === 1
                && ($state['dailyClicks'] ?? -1) === 1
                && ($state['chargeCount'] ?? -1) === 1
                && ($state['balanceCents'] ?? -1) === 975,
            json_encode($state)
        );

        // Bot user agent must redirect but not count or charge.
        $botAd = adTestKitAddAd($pdo, ['destination_url' => 'https://example.com/bot-destination']);
        $botCookie = $newCookie();
        $botResponse = $getClick($botAd, $botCookie, 'Mozilla/5.0 HeadlessChrome/120.0.0.0 Safari/537.36');
        $botState = adTestKitAdState($pdo, $botAd) ?? [];
        check(
            'click-ad bot user agent redirects without click tracking or charge',
            $botResponse['status'] === 302
                && $botResponse['location'] === 'https://example.com/bot-destination'
                && ($botState['clicks'] ?? -1) === 0
                && ($botState['chargeCount'] ?? -1) === 0,
            json_encode($botState)
        );

        // Daily visitor click cap: clickLimit is 2 in this test kit.
        $capAd1 = adTestKitAddAd($pdo, ['destination_url' => 'https://example.com/cap-1']);
        $capAd2 = adTestKitAddAd($pdo, ['destination_url' => 'https://example.com/cap-2']);
        $capAd3 = adTestKitAddAd($pdo, ['destination_url' => 'https://example.com/cap-3']);
        $capCookie = $newCookie();
        $cap1 = $getClick($capAd1, $capCookie);
        $cap2 = $getClick($capAd2, $capCookie);
        $cap3 = $getClick($capAd3, $capCookie);
        $capState1 = adTestKitAdState($pdo, $capAd1) ?? [];
        $capState2 = adTestKitAdState($pdo, $capAd2) ?? [];
        $capState3 = adTestKitAdState($pdo, $capAd3) ?? [];
        check(
            'click-ad daily visitor cap redirects extra click without tracking or charge',
            $cap1['status'] === 302 && $cap2['status'] === 302 && $cap3['status'] === 302
                && ($capState1['clicks'] ?? -1) === 1 && ($capState2['clicks'] ?? -1) === 1
                && ($capState3['clicks'] ?? -1) === 0 && ($capState3['chargeCount'] ?? -1) === 0
                && ($capState3['balanceCents'] ?? -1) === 925,
            json_encode(['ad1' => $capState1, 'ad2' => $capState2, 'ad3' => $capState3])
        );

        // Daily budget reached: click is tracked, but CPC charge is skipped.
        $dailyAd = adTestKitAddAd($pdo, [
            'destination_url' => 'https://example.com/daily-budget',
            'daily_budget_cents' => 25,
        ]);
        $dailyCookie1 = $newCookie();
        $dailyFirst = $getClick($dailyAd, $dailyCookie1);
        $dailyState = adTestKitAdState($pdo, $dailyAd) ?? [];
        $dailyCookie2 = $newCookie();
        $dailySecond = $getClick($dailyAd, $dailyCookie2);
        $dailyStateAfter = adTestKitAdState($pdo, $dailyAd) ?? [];
        check(
            'click-ad daily budget reached skips extra charge but still counts click',
            $dailyFirst['status'] === 302 && $dailySecond['status'] === 302
                && ($dailyState['chargeCount'] ?? -1) === 1 && ($dailyState['dailySpendCents'] ?? -1) === 25
                && ($dailyStateAfter['clicks'] ?? -1) === 2 && ($dailyStateAfter['dailyClicks'] ?? -1) === 2
                && ($dailyStateAfter['chargeCount'] ?? -1) === 1 && ($dailyStateAfter['dailySpendCents'] ?? -1) === 25
                && ($dailyStateAfter['balanceCents'] ?? -1) === 900,
            json_encode(['first' => $dailyState, 'after' => $dailyStateAfter])
        );

        // Total budget reached: existing spend blocks charge.
        $totalAd = adTestKitAddAd($pdo, [
            'destination_url' => 'https://example.com/total-budget',
            'total_budget_cents' => 100,
        ]);
        $seedSpend = $pdo->prepare(
            'INSERT INTO ad_daily_stats (ad_id, stat_date, spend_cents) VALUES (:id, :day, 100)'
        );
        $seedSpend->execute(['id' => $totalAd, 'day' => date('Y-m-d')]);
        $totalCookie = $newCookie();
        $totalResponse = $getClick($totalAd, $totalCookie);
        $totalState = adTestKitAdState($pdo, $totalAd) ?? [];
        check(
            'click-ad total budget reached skips charge but still counts click',
            $totalResponse['status'] === 302
                && ($totalState['clicks'] ?? -1) === 1
                && ($totalState['dailyClicks'] ?? -1) === 1
                && ($totalState['chargeCount'] ?? -1) === 0
                && ($totalState['dailySpendCents'] ?? -1) === 100
                && ($totalState['balanceCents'] ?? -1) === 900,
            json_encode($totalState)
        );

        // Inactive and expired ads return 404.
        $pausedAd = adTestKitAddAd($pdo, [
            'destination_url' => 'https://example.com/paused',
            'status' => 'paused',
        ]);
        $expiredAd = adTestKitAddAd($pdo, [
            'destination_url' => 'https://example.com/expired',
            'expires_at' => date('Y-m-d', strtotime('-1 day')),
        ]);
        $pausedResponse = $getClick($pausedAd, $newCookie());
        $expiredResponse = $getClick($expiredAd, $newCookie());
        $missingResponse = $getClick(999999, $newCookie());
        check(
            'click-ad rejects paused, expired and missing ads with 404',
            $pausedResponse['status'] === 404 && str_contains($pausedResponse['body'], 'Ad not found.')
                && $expiredResponse['status'] === 404 && str_contains($expiredResponse['body'], 'Ad not found.')
                && $missingResponse['status'] === 404 && str_contains($missingResponse['body'], 'Ad not found.'),
            'paused=' . $pausedResponse['status'] . ', expired=' . $expiredResponse['status'] . ', missing=' . $missingResponse['status']
        );

        // A private destination is a valid http URL but fails the full safety check.
        $unsafeAd = adTestKitAddAd($pdo, [
            'destination_url' => 'http://127.0.0.1/private-admin',
        ]);
        $unsafeResponse = $getClick($unsafeAd, $newCookie());
        $unsafeState = adTestKitAdState($pdo, $unsafeAd) ?? [];
        check(
            'click-ad HTTP endpoint rejects private destination with 400',
            $unsafeResponse['status'] === 400
                && str_contains($unsafeResponse['body'], 'Invalid destination.')
                && ($unsafeState['clicks'] ?? -1) === 0
                && ($unsafeState['chargeCount'] ?? -1) === 0,
            'status=' . $unsafeResponse['status'] . ', state=' . json_encode($unsafeState)
        );
    } finally {
        if ($server !== null) {
            adEndpointStopServer($server);
        }
        if ($kit !== null) {
            adTestKitDestroy($kit);
        }
        foreach ($cookieFiles as $file) {
            @unlink($file);
        }
        if ($docRoot !== '') {
            adTestKitDeleteDirectory($docRoot);
        }
    }
}

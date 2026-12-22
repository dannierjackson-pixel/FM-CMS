<?php
/**
 * Family Market CMS - Path honeypot trap and decoy handler
 * Logs requests to logs/path-honeypot.log inside the CMS folder.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

declare(strict_types=1);

class PathHoneypot
{
    private const MAX_LOG_BYTES = 2097152; // 2 MB per log file
    private const MAX_STORED_LINES = 2000;

    /** Paths that should trigger the trap (normalized, lowercase). */
    private static array $trapPaths = [
        '/.env', '/.env.local', '/.env.production', '/.env.bak',
        '/.git/config', '/.git/head', '/.svn/entries',
        '/wp-config.php', '/wp-config.php.bak', '/wp-login.php', '/xmlrpc.php',
        '/phpmyadmin', '/pma', '/adminer.php',
        '/phpinfo.php', '/info.php', '/test.php',
        '/shell.php', '/c99.php', '/r57.php', '/eval-stdin.php', '/up.php',
    ];

    /**
     * Run the trap for the current request. Returns without sending output
     * when the request path is not a trap path.
     */
    public static function handle(): void
    {
        $rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $matchUri = self::requestPath();
        $matched = self::matchPath($matchUri);
        if ($matched === null) {
            return;
        }

        $ip = self::clientIp();
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $loginUser = '';
        $loginPass = '';

        if (self::isLoginPath($matched) && $method === 'POST') {
            $loginUser = self::firstPost(['pma_username', 'log', 'username']);
            $loginPass = self::firstPost(['pma_password', 'pwd', 'password']);
        }

        $event = [
            'time' => date('Y-m-d H:i:s'),
            'kind' => ($loginUser !== '' || $loginPass !== '') ? 'login_attempt' : 'hit',
            'ip' => $ip,
            'method' => $method,
            'uri' => self::cleanText($rawUri, 2000),
            'path' => self::normalizePath($matchUri),
            'trap' => $matched,
            'ua' => self::cleanText((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 500),
            'ref' => self::cleanText((string) ($_SERVER['HTTP_REFERER'] ?? ''), 1000),
            'headers' => self::safeHeaders(),
        ];
        if ($event['kind'] === 'login_attempt') {
            $event['username'] = self::cleanText($loginUser, 255);
            $event['password'] = self::cleanText($loginPass, 255);
        }

        self::appendLine(
            self::eventsPath(),
            (string) json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        );

        self::serveDecoy($matched, $ip, $method);
        exit;
    }

    public static function logDir(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs';
    }

    public static function eventsPath(): string
    {
        return self::logDir() . DIRECTORY_SEPARATOR . 'path-honeypot.log';
    }

    public static function canariesPath(): string
    {
        return self::logDir() . DIRECTORY_SEPARATOR . 'path-honeypot-canaries.jsonl';
    }


    /**
     * Request path with the install folder removed (works at a domain root
     * or in a subfolder such as /FM-CMS).
     */
    public static function requestPath(): string
    {
        $raw = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($raw, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $parts = explode('?', $raw, 2);
            $path = $parts[0] ?? '/';
        }
        $path = rawurldecode($path);
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
        $base = rtrim(str_replace('\\', '/', dirname($script)), '/');
        if ($base !== '' && $base !== '.' && $base !== '/') {
            if (strcasecmp($path, $base) === 0) {
                $path = '/';
            } elseif (stripos($path, $base . '/') === 0) {
                $path = substr($path, strlen($base));
            }
        }
        return $path === '' ? '/' : $path;
    }
    /** Normalize a URI path for matching and logs. */
    public static function normalizePath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $parts = explode('?', $uri, 2);
            $path = $parts[0] ?? '/';
        }
        $path = rawurldecode($path);
        $path = strtolower($path);
        $path = preg_replace('/[\x00-\x1F\x7F]/', '', $path) ?? $path;
        return $path === '' ? '/' : $path;
    }

    /** Return the matching trap path, or null when the URI is not a trap. */
    public static function matchPath(string $uri): ?string
    {
        $path = self::normalizePath($uri);
        foreach (self::$trapPaths as $trap) {
            $base = rtrim($trap, '/');
            if ($path === $base || str_starts_with($path, $base . '/')) {
                return $trap;
            }
        }
        return null;
    }

    public static function isLoginPath(string $path): bool
    {
        return str_contains($path, 'phpmyadmin')
            || str_contains($path, 'pma')
            || str_contains($path, 'adminer')
            || str_contains($path, 'wp-login');
    }

    public static function logWritable(): bool
    {
        $dir = self::logDir();
        if (is_dir($dir)) {
            return is_writable($dir);
        }
        return is_writable(dirname($dir));
    }

    /** @return list<array<string, mixed>> newest first */
    public static function readEvents(int $limit = 200): array
    {
        return self::decodeLines(self::readLines(self::eventsPath()), $limit);
    }

    /** @return list<array<string, mixed>> newest first */
    public static function readCanaries(int $limit = 100): array
    {
        return self::decodeLines(self::readLines(self::canariesPath()), $limit);
    }

    /** @return array{events: int, canaries: int, last: ?array<string, mixed>} */
    public static function stats(): array
    {
        $eventLines = self::readLines(self::eventsPath());
        $canaryLines = self::readLines(self::canariesPath());
        $last = self::decodeLines($eventLines, 1);
        return [
            'events' => count($eventLines),
            'canaries' => count($canaryLines),
            'last' => $last[0] ?? null,
        ];
    }

    private static function serveDecoy(string $path, string $ip, string $method): void
    {
        header('X-Robots-Tag: noindex, nofollow');

        if (str_contains($path, '.env')) {
            $canaryUser = 'app_user_' . substr(hash('sha256', $ip . '|salt1'), 0, 8);
            $canaryPass = 'CanaryPass_' . substr(hash('sha256', $ip . '|salt2'), 0, 12);
            $canaryKey = 'fmcanary_' . bin2hex(random_bytes(16));
            $awsSecret = bin2hex(random_bytes(20));

            header('Content-Type: text/plain; charset=utf-8');
            echo "# Application Environment\n";
            echo "APP_ENV=production\n";
            echo "APP_DEBUG=false\n";
            echo "DB_HOST=127.0.0.1\n";
            echo "DB_DATABASE=app_prod\n";
            echo "DB_USERNAME={$canaryUser}\n";
            echo "DB_PASSWORD={$canaryPass}\n";
            echo "AWS_ACCESS_KEY_ID=AKIA" . strtoupper(bin2hex(random_bytes(8))) . "\n";
            echo "AWS_SECRET_ACCESS_KEY={$awsSecret}\n";
            echo "APP_KEY=base64:" . base64_encode(random_bytes(32)) . "\n";
            echo "HONEYPOT_CANARY={$canaryKey}\n";
            self::storeCanary($ip, $canaryUser, $canaryPass, $awsSecret);
            return;
        }

        if (str_contains($path, '.git')) {
            header('Content-Type: text/plain; charset=utf-8');
            if (str_ends_with($path, '/config')) {
                echo "[core]\n\trepositoryformatversion = 0\n\tfilemode = true\n";
                echo "[remote \"origin\"]\n\turl = https://github.com/example/private-repo.git\n";
            } else {
                echo "ref: refs/heads/main\n";
            }
            return;
        }

        if (self::isLoginPath($path)) {
            header('Content-Type: text/html; charset=utf-8');
            if ($method === 'POST') {
                echo '<!DOCTYPE html><html><head><title>Access denied</title></head><body>'
                    . '<h1>Access denied</h1><p>Invalid credentials.</p></body></html>';
                return;
            }
            echo self::fakeLoginHtml($path);
            return;
        }

        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Forbidden\n";
    }

    private static function fakeLoginHtml(string $path): string
    {
        $title = str_contains($path, 'wp-') ? 'WordPress' : (str_contains($path, 'adminer') ? 'Adminer' : 'phpMyAdmin');
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return <<<HTML
<!DOCTYPE html>
<html><head><title>{$safeTitle} Login</title></head>
<body>
<form method="post">
    <h2>{$safeTitle}</h2>
    <label>Username <input name="username" type="text" autocomplete="off"></label><br>
    <label>Password <input name="password" type="password" autocomplete="off"></label><br>
    <button type="submit">Log In</button>
</form>
</body></html>
HTML;
    }


    /** @param list<string> $keys */
    private static function firstPost(array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($_POST[$key]) && is_string($_POST[$key]) && $_POST[$key] !== '') {
                return $_POST[$key];
            }
        }
        return '';
    }

    private static function clientIp(): string
    {
        if (function_exists('cms_client_ip')) {
            try {
                $ip = trim((string) cms_client_ip());
                if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                    return $ip;
                }
            } catch (Throwable $e) {
                // Fall back to the request address below.
            }
        }
        $env = getenv('FM_ADS_BEHIND_CLOUDFLARE');
        if ($env !== false && trim((string) $env) !== '' && filter_var($env, FILTER_VALIDATE_BOOLEAN)) {
            $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
                return $cf;
            }
        }
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        return ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP) !== false) ? $remote : '0.0.0.0';
    }

    /** @return array<string, string> */
    private static function safeHeaders(): array
    {
        $safe = [];
        $count = 0;
        foreach ($_SERVER as $key => $value) {
            if (!str_starts_with((string) $key, 'HTTP_')) {
                continue;
            }
            if ($count >= 50) {
                break;
            }
            $safe[(string) $key] = self::cleanText(is_string($value) ? $value : '', 300);
            $count++;
        }
        if (isset($_SERVER['CONTENT_TYPE']) && is_string($_SERVER['CONTENT_TYPE'])) {
            $safe['CONTENT_TYPE'] = self::cleanText($_SERVER['CONTENT_TYPE'], 300);
        }
        return $safe;
    }

    private static function cleanText(string $value, int $maxLength): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $maxLength, 'UTF-8');
        }
        return substr($value, 0, $maxLength);
    }

    private static function appendLine(string $file, string $line): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $handle = @fopen($file, 'ab');
        if ($handle === false) {
            return;
        }
        if (flock($handle, LOCK_EX)) {
            fwrite($handle, $line);
            fflush($handle);
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        clearstatcache(true, $file);
        if ((int) @filesize($file) > self::MAX_LOG_BYTES) {
            $lines = self::readLines($file);
            $lines = array_slice($lines, -self::MAX_STORED_LINES);
            @file_put_contents($file, $lines ? implode("\n", $lines) . "\n" : '', LOCK_EX);
        }
    }

    private static function storeCanary(string $ip, string $user, string $pass, string $key): void
    {
        $data = [
            'time' => date('Y-m-d H:i:s'),
            'ip' => $ip,
            'user' => $user,
            'pass' => $pass,
            'key' => $key,
        ];
        self::appendLine(
            self::canariesPath(),
            (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        );
    }

    /** @return list<string> */
    private static function readLines(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return is_array($lines) ? $lines : [];
    }

    /**
     * @param list<string> $lines
     * @return list<array<string, mixed>>
     */
    private static function decodeLines(array $lines, int $limit): array
    {
        if ($limit > 0) {
            $lines = array_slice($lines, -$limit);
        }
        $out = [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $decoded = json_decode($lines[$i], true);
            if (is_array($decoded)) {
                $out[] = $decoded;
            }
        }
        return $out;
    }
}

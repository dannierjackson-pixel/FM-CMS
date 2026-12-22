<?php
/**
 * Family Market CMS - Mail sending (SMTP or PHP mail)
 * Uses the SMTP settings from Admin > Settings when a host is set.
 * Without SMTP settings it falls back to PHP mail().
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

// Local mail secret (not tracked by git): putenv('FM_CMS_SMTP_PASS=...');
if (is_file(__DIR__ . '/mail-config.local.php')) {
    require __DIR__ . '/mail-config.local.php';
}

/**
 * Read one SMTP reply (handles multi-line replies). Returns [code, lines].
 */
function fm_smtp_read($fp): array
{
    $lines = [];
    $code = 0;
    while (($line = fgets($fp, 2048)) !== false) {
        $lines[] = rtrim($line, "\r\n");
        if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
            $code = (int) $m[1];
            if ($m[2] === ' ') {
                break;
            }
        }
    }
    return [$code, $lines];
}

/**
 * Send an SMTP command and check the reply code.
 */
function fm_smtp_command($fp, string $command, array $expect): void
{
    if ($command !== '') {
        fwrite($fp, $command . "\r\n");
    }
    [$code, $lines] = fm_smtp_read($fp);
    if (!in_array($code, $expect, true)) {
        throw new RuntimeException('SMTP error ' . $code . ': ' . implode(' ', array_slice($lines, -1)));
    }
}

/**
 * Send one HTML email through an SMTP server.
 * $cfg keys: host, port, secure (tls|ssl|none), user, pass, from_email, from_name
 */
function fm_smtp_send(array $cfg, string $to, string $subject, string $html, string $replyTo = ''): bool
{
    $host = trim((string) ($cfg['host'] ?? ''));
    if ($host === '') {
        return false;
    }
    $secure = strtolower(trim((string) ($cfg['secure'] ?? 'tls')));
    $port = (int) ($cfg['port'] ?? ($secure === 'ssl' ? 465 : 587));
    $user = trim((string) ($cfg['user'] ?? ''));
    $pass = (string) ($cfg['pass'] ?? '');
    $fromEmail = trim((string) ($cfg['from_email'] ?? ''));
    $fromName = trim((string) ($cfg['from_name'] ?? ''));
    if ($fromEmail === '') {
        $fromEmail = 'no-reply@' . $host;
    }

    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $context = stream_context_create([
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host],
    ]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$fp) {
        error_log('SMTP connect failed: ' . $errstr . ' (' . $errno . ')');
        return false;
    }
    stream_set_timeout($fp, 15);

    try {
        fm_smtp_command($fp, '', [220]);
        $ehloHost = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? ''));
        if ($ehloHost === '' || strpos($ehloHost, '.') === false) {
            $fromDomain = substr(strrchr($fromEmail, '@') ?: '', 1);
            $ehloHost = ($fromDomain !== '' && strpos($fromDomain, '.') !== false) ? 'mail.' . $fromDomain : 'fmcms.local';
        }
        fm_smtp_command($fp, 'EHLO ' . $ehloHost, [250]);

        if ($secure === 'tls') {
            fm_smtp_command($fp, 'STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP STARTTLS failed.');
            }
            fm_smtp_command($fp, 'EHLO ' . $ehloHost, [250]);
        }

        if ($user !== '') {
            fm_smtp_command($fp, 'AUTH LOGIN', [334]);
            fm_smtp_command($fp, base64_encode($user), [334]);
            fm_smtp_command($fp, base64_encode($pass), [235]);
        }

        fm_smtp_command($fp, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        fm_smtp_command($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        fm_smtp_command($fp, 'DATA', [354]);

        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . ($fromName !== '' ? '"' . addcslashes($fromName, '"\\') . '" ' : '') . '<' . $fromEmail . '>',
            'To: <' . $to . '>',
        ];
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }
        $headers[] = 'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>';
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: text/html; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';

        $body = chunk_split(base64_encode($html), 76, "\r\n");
        $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        // Dot-stuff lines that start with a period.
        $data = preg_replace('/^\./m', '..', $data) ?? $data;
        if (substr($data, -2) !== "\r\n") {
            $data .= "\r\n";
        }
        fwrite($fp, $data . ".\r\n");
        fm_smtp_command($fp, '', [250]);
        fm_smtp_command($fp, 'QUIT', [221]);
        fclose($fp);
        return true;
    } catch (Throwable $e) {
        error_log('SMTP send failed: ' . $e->getMessage());
        @fclose($fp);
        return false;
    }
}

/**
 * Send an HTML email from the CMS. Uses SMTP settings when set, else PHP mail().
 */
function cms_send_mail(string $to, string $subject, string $html, string $replyTo = ''): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $host = trim((string) get_setting('smtp_host', ''));
    $from = trim((string) get_setting('mail_from_email', ''));
    if ($from === '') {
        $siteHost = (string) parse_url(SITE_URL ?? '', PHP_URL_HOST);
        $from = 'no-reply@' . ($siteHost !== '' ? $siteHost : 'localhost');
    }
    $fromName = trim((string) get_setting('mail_from_name', ''));
    if ($fromName === '') {
        $fromName = (string) get_setting('site_name', 'Family Market CMS');
    }

    $doc = '<!doctype html><html><body style="font-family:Arial,sans-serif;font-size:14px;color:#333;">'
        . $html . '</body></html>';

    if ($host !== '') {
        return fm_smtp_send([
            'host'       => $host,
            'port'       => (int) get_setting('smtp_port', 587),
            'secure'     => (string) get_setting('smtp_secure', 'tls'),
            'user'       => (string) get_setting('smtp_user', ''),
            'pass'       => getenv('FM_CMS_SMTP_PASS') !== false ? (string) getenv('FM_CMS_SMTP_PASS') : (string) get_setting('smtp_pass', ''),
            'from_email' => $from,
            'from_name'  => $fromName,
        ], $to, $subject, $doc, $replyTo);
    }

    $headers = [
        'From: ' . $fromName . ' <' . $from . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
    ];
    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: ' . $replyTo;
    }
    return @mail($to, $subject, $doc, implode("\r\n", $headers));
}

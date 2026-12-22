<?php
/**
 * Family Market CMS - Automated checks for ad money and targeting logic.
 * Run: php tests/run-tests.php
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/../ad-system/lib.php';
require_once __DIR__ . '/../includes/path-honeypot.php';

$passed = 0;
$failed = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

function checkSame(string $name, mixed $expected, mixed $actual): void
{
    check($name, $expected === $actual, 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

// Money formatting and parsing
checkSame('cents to dollars 0', '0.00', dollarsFromCents(0));
checkSame('cents to dollars 1234', '12.34', dollarsFromCents(1234));
checkSame('cents to dollars negative', '-0.50', dollarsFromCents(-50));
checkSame('dollars to cents whole', 1000, dollarsToCents('10.00'));
checkSame('dollars to cents decimal', 1099, dollarsToCents('10.99'));
checkSame('dollars to cents reject letters', null, dollarsToCents('abc'));
checkSame('dollars to cents reject negative', null, dollarsToCents('-5.00'));

// Budget inputs
checkSame('budget blank means 0', 0, adsBudgetToCents(''));
checkSame('budget 25', 2500, adsBudgetToCents('25'));
checkSame('budget 12.50', 1250, adsBudgetToCents('12.50'));
checkSame('budget rejects negative', null, adsBudgetToCents('-1'));
checkSame('budget rejects letters', null, adsBudgetToCents('ten'));
checkSame('budget rejects too many decimals', null, adsBudgetToCents('1.234'));

// End dates
$future = date('Y-m-d', strtotime('+5 days'));
$past = date('Y-m-d', strtotime('-1 day'));
checkSame('empty end date allowed', '', adsExpiresDateToDb(''));
checkSame('future end date allowed', $future, adsExpiresDateToDb($future));
checkSame('past end date rejected', null, adsExpiresDateToDb($past));
checkSame('bad end date rejected', null, adsExpiresDateToDb('2026-13-40'));

// State and region targeting
check('no targets matches everyone', adsAdMatchesRegion('', null));
check('exact region matches', adsAdMatchesRegion('US-CA', 'US-CA'));
check('country target matches state', adsAdMatchesRegion('US', 'US-CA'));
check('multi target matches second', adsAdMatchesRegion('US-CA,CA', 'CA'));
check('unknown region blocked for targeted ad', !adsAdMatchesRegion('US', null));
check('other country blocked', !adsAdMatchesRegion('US', 'GB'));
check('lowercase targets match', adsAdMatchesRegion('us-ca', 'US-CA'));

// Destination URL safety
checkSame('https URL allowed', null, adsDestinationUrlError('https://example.com/page'));
checkSame('http public URL allowed', null, adsDestinationUrlError('http://example.com'));
checkSame('public IP allowed', null, adsDestinationUrlError('https://8.8.8.8/'));
check('no scheme rejected', adsDestinationUrlError('example.com') !== null);
check('javascript scheme rejected', adsDestinationUrlError('javascript:alert(1)') !== null);
check('ftp scheme rejected', adsDestinationUrlError('ftp://example.com') !== null);
check('localhost rejected', adsDestinationUrlError('http://localhost/admin') !== null);
check('.local host rejected', adsDestinationUrlError('http://printer.local') !== null);
check('loopback IPv4 rejected', adsDestinationUrlError('http://127.0.0.1/') !== null);
check('private 192.168 rejected', adsDestinationUrlError('http://192.168.1.20/') !== null);
check('private 10.x rejected', adsDestinationUrlError('http://10.0.0.5/') !== null);
check('metadata IP rejected', adsDestinationUrlError('http://169.254.169.254/latest') !== null);
check('IPv6 loopback rejected', adsDestinationUrlError('http://[::1]/') !== null);
check('URL with user name and password rejected', adsDestinationUrlError('https://user:pass@example.com/') !== null);
check('short host without dot rejected', adsDestinationUrlError('https://example') !== null);
check('overlong URL rejected', adsDestinationUrlError('https://example.com/' . str_repeat('a', 2100)) !== null);

// URL warnings
checkSame('https clean URL has no warning', [], adsDestinationWarnings('https://example.com/'));
$httpWarnings = adsDestinationWarnings('http://example.com/');
check('http URL warns', count($httpWarnings) === 1 && str_contains($httpWarnings[0], 'http'));
$shortWarnings = adsDestinationWarnings('https://bit.ly/abc');
check('shortener URL warns', count($shortWarnings) === 1 && str_contains(strtolower($shortWarnings[0]), 'shortener'));
$ipWarnings = adsDestinationWarnings('http://8.8.8.8/');
check('direct IP URL warns', count($ipWarnings) === 2);

// Rate limit buckets (uses a unique test bucket and clears it)
$bucket = 'test-bucket-' . bin2hex(random_bytes(4));
try {
    adsRateLimitClear($bucket);
    checkSame('fresh bucket is open', 0, adsRateLimitBlockedFor($bucket, 2, 3600));
    adsRateLimitRecord($bucket, 3600);
    checkSame('bucket open after one hit', 0, adsRateLimitBlockedFor($bucket, 2, 3600));
    adsRateLimitRecord($bucket, 3600);
    check('bucket blocked after limit', adsRateLimitBlockedFor($bucket, 2, 3600) > 0);
    adsRateLimitClear($bucket);
    checkSame('cleared bucket is open again', 0, adsRateLimitBlockedFor($bucket, 2, 3600));
} finally {
    adsRateLimitClear($bucket);
}

// Safety checklist
$checklist = adsAdSafetyChecklist([
    'destination_url' => 'https://example.com/',
    'ad_type' => 'image',
    'image_path' => 'uploads/does-not-exist.png',
    'alt_text' => 'Example ad',
]);
$checkByLabel = [];
foreach ($checklist as $item) {
    $checkByLabel[$item['label']] = $item['ok'];
}
check('checklist passes public destination', $checkByLabel['Destination link'] ?? false);
check('checklist flags missing image', !($checkByLabel['Image file'] ?? true));
check('checklist passes alt text', $checkByLabel['Alt text'] ?? false);

// SQL file runner using in-memory SQLite
$sqlFile = tempnam(sys_get_temp_dir(), 'fmcms-sql-test-');
file_put_contents($sqlFile, "-- comment\nCREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT);\nINSERT INTO t (name) VALUES ('a');\nINSERT INTO t (name) VALUES ('b');\n");
try {
    $mem = new PDO('sqlite::memory:');
    $count = adsRunSqlFile($mem, $sqlFile);
    checkSame('sql file statement count', 3, $count);
    $rows = $mem->query('SELECT COUNT(*) FROM t')->fetchColumn();
    checkSame('sql file rows created', 2, (int) $rows);
} finally {
    @unlink($sqlFile);
}

// Pricing rates sanity (pure function on pricing array)
$pricing = [
    'cpc_cents' => 25,
    'cpm_cents' => 500,
    'video_cpc_cents' => 50,
    'video_cpm_cents' => 800,
];
$imageRates = adsAdRates($pricing, 'image');
$videoRates = adsAdRates($pricing, 'video');
checkSame('image click rate', 25, (int) $imageRates['cpc_cents']);
checkSame('image impression rate', 500, (int) $imageRates['cpm_cents']);
checkSame('video click rate', 50, (int) $videoRates['cpc_cents']);
checkSame('video impression rate', 800, (int) $videoRates['cpm_cents']);



// Honeypot path matching
checkSame('honeypot matches .env', '/.env', PathHoneypot::matchPath('/.env'));
checkSame('honeypot matches .env.local', '/.env.local', PathHoneypot::matchPath('/.env.local'));
checkSame('honeypot matches encoded .env', '/.env', PathHoneypot::matchPath('/%2eenv'));
checkSame('honeypot matches .git config', '/.git/config', PathHoneypot::matchPath('/.git/config'));
checkSame('honeypot matches wp-login case', '/wp-login.php', PathHoneypot::matchPath('/WP-LOGIN.PHP'));
checkSame('honeypot matches phpmyadmin subpath', '/phpmyadmin', PathHoneypot::matchPath('/phpmyadmin/index.php'));
checkSame('honeypot matches adminer query', '/adminer.php', PathHoneypot::matchPath('/adminer.php?x=1'));
check('honeypot ignores normal path', PathHoneypot::matchPath('/contact') === null);
check('honeypot ignores home', PathHoneypot::matchPath('/') === null);
check('honeypot ignores admin', PathHoneypot::matchPath('/admin/') === null);
check('honeypot login path detects wp-login', PathHoneypot::isLoginPath('/wp-login.php'));
check('honeypot login path detects phpmyadmin', PathHoneypot::isLoginPath('/phpmyadmin'));
check('honeypot login path rejects .env', !PathHoneypot::isLoginPath('/.env'));
$_SERVER['REQUEST_URI'] = '/FM-CMS/.env?x=1';
$_SERVER['SCRIPT_NAME'] = '/FM-CMS/honeypot.php';
checkSame('honeypot strips install folder', '/.env', PathHoneypot::requestPath());
$_SERVER['REQUEST_URI'] = '/.env?x=1';
$_SERVER['SCRIPT_NAME'] = '/honeypot.php';
checkSame('honeypot root path works', '/.env', PathHoneypot::requestPath());
// Password reset input checks
$memPdo = new PDO('sqlite::memory:');
check('bad reset token rejected', adsPasswordResetLookup($memPdo, 'bad-token') === null);
check('short reset password rejected', !adsConsumePasswordReset($memPdo, 1, 1, 'short'));
echo "\nPassed: $passed, Failed: $failed\n";
exit($failed === 0 ? 0 : 1);

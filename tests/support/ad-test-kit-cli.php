<?php
/**
 * CLI bridge for tests/support/ad-test-kit.php (used by the optional browser tests).
 *
 * Usage: php tests/support/ad-test-kit-cli.php <command> '<json>'
 * Commands: create, reset, add-ad, update-ad, ad-state, credit-wallet, destroy
 */
declare(strict_types=1);

require_once __DIR__ . '/ad-test-kit.php';

function adTestKitCliOut(mixed $data): void
{
    fwrite(STDOUT, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}

function adTestKitCliFail(string $message): void
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$command = (string) ($argv[1] ?? '');
$raw = (string) ($argv[2] ?? '{}');
$input = json_decode($raw, true);
if (!is_array($input)) {
    adTestKitCliFail('Invalid JSON input.');
}

try {
    switch ($command) {
        case 'create':
            $options = [];
            if (isset($input['webRoot']) && is_string($input['webRoot']) && $input['webRoot'] !== '') {
                $options['webRoot'] = $input['webRoot'];
            }
            if (isset($input['clickLimit'])) {
                $options['clickLimit'] = (int) $input['clickLimit'];
            }
            if (isset($input['impressionLimit'])) {
                $options['impressionLimit'] = (int) $input['impressionLimit'];
            }
            if (isset($input['settings']) && is_array($input['settings'])) {
                $options['settings'] = $input['settings'];
            }
            if (isset($input['balanceCents'])) {
                $options['balanceCents'] = (int) $input['balanceCents'];
            }
            $env = adTestKitCreate($options);
            adTestKitCliOut(adTestKitPublicEnv($env));
            break;

        case 'reset':
            $pdo = adTestKitConnectDb((string) ($input['dbName'] ?? ''));
            adTestKitReset($pdo, $input);
            adTestKitCliOut(['ok' => true]);
            break;

        case 'add-ad':
            $pdo = adTestKitConnectDb((string) ($input['dbName'] ?? ''));
            $fields = is_array($input['fields'] ?? null) ? $input['fields'] : [];
            $id = adTestKitAddAd($pdo, $fields);
            adTestKitCliOut(['id' => $id]);
            break;

        case 'update-ad':
            $pdo = adTestKitConnectDb((string) ($input['dbName'] ?? ''));
            adTestKitUpdateAd($pdo, (int) ($input['adId'] ?? 0), is_array($input['fields'] ?? null) ? $input['fields'] : []);
            adTestKitCliOut(['ok' => true]);
            break;

        case 'ad-state':
            $pdo = adTestKitConnectDb((string) ($input['dbName'] ?? ''));
            adTestKitCliOut(adTestKitAdState($pdo, (int) ($input['adId'] ?? 0)));
            break;

        case 'credit-wallet':
            $pdo = adTestKitConnectDb((string) ($input['dbName'] ?? ''));
            adTestKitCreditWallet($pdo, (int) ($input['cents'] ?? 0), (int) ($input['userId'] ?? 1));
            adTestKitCliOut(['ok' => true]);
            break;

        case 'destroy':
            adTestKitDestroy($input);
            adTestKitCliOut(['ok' => true]);
            break;

        default:
            adTestKitCliFail('Unknown command.');
    }
} catch (Throwable $e) {
    adTestKitCliFail($e->getMessage());
}

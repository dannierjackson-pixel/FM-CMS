<?php
/**
 * Family Market CMS - Honeypot trap log viewer
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

require_once __DIR__ . '/../includes/path-honeypot.php';

$events = PathHoneypot::readEvents(250);
$canaries = PathHoneypot::readCanaries(100);
$stats = PathHoneypot::stats();
$logWritable = PathHoneypot::logWritable();

$pageTitle = 'Honeypot';
require __DIR__ . '/admin-header.php';
?>
<h1>Honeypot log</h1>

<p class="help" style="margin-bottom:16px;">
    Probe requests to decoy paths such as <code>/.env</code>, <code>/.git/config</code>, <code>/wp-login.php</code> and <code>/phpmyadmin</code>.
    Logs are stored inside the site at <code>logs/path-honeypot.log</code> and <code>logs/path-honeypot-canaries.jsonl</code>. Web access to the logs folder is blocked.
</p>

<?php if (!$logWritable): ?>
    <div class="flash flash-error">The <code>logs/</code> folder is not writable by PHP. New honeypot hits may not be saved.</div>
<?php endif; ?>

<div class="card">
    <h2>Summary</h2>
    <table>
        <tr><th>Recorded events</th><td><?= (int) $stats['events'] ?></td></tr>
        <tr><th>Canary records</th><td><?= (int) $stats['canaries'] ?></td></tr>
        <tr>
            <th>Last hit</th>
            <td>
                <?php if (is_array($stats['last'])): ?>
                    <?= e((string) ($stats['last']['time'] ?? '')) ?>
                    — <?= e((string) ($stats['last']['ip'] ?? '')) ?>
                    — <?= e((string) ($stats['last']['method'] ?? '')) ?>
                    <code><?= e((string) ($stats['last']['path'] ?? '')) ?></code>
                <?php else: ?>
                    No hits yet.
                <?php endif; ?>
            </td>
        </tr>
    </table>
    <p class="help" style="margin-top:12px;">Showing the last 250 events and 100 canary records. The log files keep at most about 2 MB each.</p>
</div>

<div class="card">
    <h2>Recent trap events</h2>
    <?php if (empty($events)): ?>
        <p>No honeypot events have been logged yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>IP</th>
                    <th>Type</th>
                    <th>Request</th>
                    <th>Login attempt</th>
                    <th>Client</th>
                    <th>Headers</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($events as $event): ?>
                    <?php
                        $kind = (string) ($event['kind'] ?? 'hit');
                        $headers = is_array($event['headers'] ?? null) ? $event['headers'] : [];
                    ?>
                    <tr>
                        <td><?= e((string) ($event['time'] ?? '')) ?></td>
                        <td><?= e((string) ($event['ip'] ?? '')) ?></td>
                        <td><?= $kind === 'login_attempt' ? 'Login attempt' : 'Probe' ?></td>
                        <td>
                            <?= e((string) ($event['method'] ?? '')) ?>
                            <code><?= e((string) ($event['path'] ?? '')) ?></code>
                            <?php if (!empty($event['uri']) && $event['uri'] !== ($event['path'] ?? '')): ?>
                                <br><small><?= e((string) $event['uri']) ?></small>
                            <?php endif; ?>
                            <?php if (!empty($event['trap'])): ?>
                                <br><small>Trap: <?= e((string) $event['trap']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($kind === 'login_attempt'): ?>
                                User: <code><?= e((string) ($event['username'] ?? '')) ?></code><br>
                                Pass: <code><?= e((string) ($event['password'] ?? '')) ?></code>
                            <?php else: ?>
                                <span class="help">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= e((string) ($event['ua'] ?? '')) ?>
                            <?php if (!empty($event['ref'])): ?>
                                <br><small>Ref: <?= e((string) $event['ref']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($headers): ?>
                                <details>
                                    <summary><?= count($headers) ?> header<?= count($headers) === 1 ? '' : 's' ?></summary>
                                    <pre style="white-space:pre-wrap; word-break:break-word; margin-top:6px; font-size:0.8rem;"><?php
                                        foreach ($headers as $headerName => $headerValue) {
                                            echo e((string) $headerName . ': ' . (string) $headerValue) . "\n";
                                        }
                                    ?></pre>
                                </details>
                            <?php else: ?>
                                <span class="help">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Canary values</h2>
    <p class="help" style="margin-top:0;">Fake values given to attackers in decoy <code>.env</code> files. Watch for these values if an attacker reuses them.</p>
    <?php if (empty($canaries)): ?>
        <p>No canary records yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Time</th><th>IP</th><th>Fake user</th><th>Fake password</th><th>Fake key</th></tr>
            </thead>
            <tbody>
                <?php foreach ($canaries as $canary): ?>
                    <tr>
                        <td><?= e((string) ($canary['time'] ?? '')) ?></td>
                        <td><?= e((string) ($canary['ip'] ?? '')) ?></td>
                        <td><code><?= e((string) ($canary['user'] ?? '')) ?></code></td>
                        <td><code><?= e((string) ($canary['pass'] ?? '')) ?></code></td>
                        <td><code><?= e((string) ($canary['key'] ?? '')) ?></code></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

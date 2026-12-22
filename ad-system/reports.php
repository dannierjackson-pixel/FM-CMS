<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser reports: date range, per-zone breakdown and budget pacing.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user = requireLogin($pdo);
$userId = (int) $user['id'];

$allowedRanges = ['7' => 7, '30' => 30, '90' => 90];
$rangeKey = (string) ($_GET['range'] ?? '30');
if (!isset($allowedRanges[$rangeKey])) {
    $rangeKey = '30';
}
$days = $allowedRanges[$rangeKey];
$endDate = date('Y-m-d');
$startDate = date('Y-m-d', strtotime('today -' . ($days - 1) . ' days'));

$stmt = $pdo->prepare(
    "SELECT a.id, a.name, a.zone, a.ad_type, a.status,
            a.daily_budget_cents, a.total_budget_cents, a.expires_at,
            COALESCE((SELECT SUM(s.impressions) FROM ad_daily_stats AS s
                      WHERE s.ad_id = a.id AND s.stat_date BETWEEN :start_imp AND :end_imp), 0) AS range_impressions,
            COALESCE((SELECT SUM(s.clicks) FROM ad_daily_stats AS s
                      WHERE s.ad_id = a.id AND s.stat_date BETWEEN :start_clk AND :end_clk), 0) AS range_clicks,
            COALESCE((SELECT SUM(s.spend_cents) FROM ad_daily_stats AS s
                      WHERE s.ad_id = a.id AND s.stat_date BETWEEN :start_sp AND :end_sp), 0) AS range_spend_cents,
            COALESCE((SELECT SUM(s.spend_cents) FROM ad_daily_stats AS s
                      WHERE s.ad_id = a.id), 0) AS total_spend_cents
     FROM ads AS a
     WHERE a.owner_user_id = :user_id
     ORDER BY a.created_at DESC"
);
$stmt->execute([
    'start_imp' => $startDate,
    'end_imp' => $endDate,
    'start_clk' => $startDate,
    'end_clk' => $endDate,
    'start_sp' => $startDate,
    'end_sp' => $endDate,
    'user_id' => $userId,
]);$ads = $stmt->fetchAll();

$zoneTotals = [];
$totalImp = 0;
$totalClicks = 0;
$totalSpend = 0;
foreach ($ads as $ad) {
    $zone = (string) $ad['zone'];
    if (!isset($zoneTotals[$zone])) {
        $zoneTotals[$zone] = ['impressions' => 0, 'clicks' => 0, 'spend_cents' => 0];
    }
    $imp = (int) $ad['range_impressions'];
    $clk = (int) $ad['range_clicks'];
    $spend = (int) $ad['range_spend_cents'];
    $zoneTotals[$zone]['impressions'] += $imp;
    $zoneTotals[$zone]['clicks'] += $clk;
    $zoneTotals[$zone]['spend_cents'] += $spend;
    $totalImp += $imp;
    $totalClicks += $clk;
    $totalSpend += $spend;
}
ksort($zoneTotals);

function reportMoney(int $cents): string
{
    return ($cents < 0 ? '-$' : '$') . dollarsFromCents(abs($cents));
}

$pageTitle  = 'Reports';
$activePage = 'reports.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1>Reports</h1>

    <div class="card">
        <form method="get">
            <label for="range">Date range</label>
            <select id="range" name="range" onchange="this.form.submit()">
                <?php foreach (['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'] as $key => $label): ?>
                    <option value="<?= h((string) $key) ?>" <?= $rangeKey === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit">Show report</button></noscript>
        </form>
        <p class="note">Showing <?= h($startDate) ?> to <?= h($endDate) ?> (<?= (int) $days ?> days).</p>
        <p><strong>Total:</strong> <?= number_format($totalImp) ?> impressions,
            <?= number_format($totalClicks) ?> clicks,
            <?= h(reportMoney($totalSpend)) ?> spend.</p>
    </div>

    <?php if (!$ads): ?>
        <p>You have no ads yet. <a href="create-ad.php">Create an ad</a> to start a campaign.</p>
    <?php else: ?>
        <h2>Per-zone breakdown</h2>
        <div class="card">
            <table>
                <thead>
                    <tr><th>Zone</th><th>Impressions</th><th>Clicks</th><th>Spend</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($zoneTotals as $zone => $totals): ?>
                        <tr>
                            <td><?= h((string) $zone) ?></td>
                            <td><?= number_format($totals['impressions']) ?></td>
                            <td><?= number_format($totals['clicks']) ?></td>
                            <td><?= h(reportMoney($totals['spend_cents'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2>Ads and budget pacing</h2>
        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>Ad</th><th>Zone</th><th>Status</th><th>Impressions</th><th>Clicks</th>
                        <th>Spend in range</th><th>Budget left</th><th>Pacing</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ads as $ad): ?>
                        <?php
                            $totalBudget = (int) ($ad['total_budget_cents'] ?? 0);
                            $dailyBudget = (int) ($ad['daily_budget_cents'] ?? 0);
                            $totalSpent = (int) $ad['total_spend_cents'];
                            $remaining = $totalBudget > 0 ? max(0, $totalBudget - $totalSpent) : null;

                            $expiresRaw = trim((string) ($ad['expires_at'] ?? ''));
                            $daysLeft = null;
                            if ($expiresRaw !== '') {
                                $expiresTs = strtotime($expiresRaw);
                                if ($expiresTs !== false) {
                                    $daysLeft = max(0, (int) ceil(($expiresTs - time()) / 86400));
                                }
                            }

                            if ($remaining === null) {
                                $pacing = 'No total budget limit.';
                            } elseif ($remaining === 0) {
                                $pacing = 'Total budget is used up.';
                            } elseif ($daysLeft !== null && $daysLeft <= 0) {
                                $pacing = 'End date reached. ' . reportMoney($remaining) . ' unused.';
                            } else {
                                $divisor = $daysLeft !== null ? max(1, $daysLeft) : max(1, 30);
                                $suggested = (int) round($remaining / $divisor);
                                $pacing = 'About ' . reportMoney($suggested) . ' per day'
                                    . ($daysLeft !== null ? ' for ' . $daysLeft . ' more day' . ($daysLeft === 1 ? '' : 's') . '.' : ' (no end date, 30-day guide).');
                                if ($dailyBudget > 0 && $suggested > $dailyBudget) {
                                    $pacing .= ' This is above the daily limit of ' . reportMoney($dailyBudget) . '.';
                                }
                            }
                        ?>
                        <tr>
                            <td><a href="ad.php?id=<?= (int) $ad['id'] ?>"><?= h((string) $ad['name']) ?></a></td>
                            <td><?= h((string) $ad['zone']) ?></td>
                            <td><?= h((string) $ad['status']) ?></td>
                            <td><?= number_format((int) $ad['range_impressions']) ?></td>
                            <td><?= number_format((int) $ad['range_clicks']) ?></td>
                            <td><?= h(reportMoney((int) $ad['range_spend_cents'])) ?></td>
                            <td>
                                <?= $remaining === null ? 'No limit' : h(reportMoney($remaining)) ?>
                                <?php if ($totalBudget > 0): ?>
                                    <br><span class="note">Total budget <?= h(reportMoney($totalBudget)) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= h($pacing) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

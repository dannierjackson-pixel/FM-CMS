<?php
/**
 * Family Market CMS - Client Ad Server
 * Admin: approve or reject pending ads.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$admin = requireAdmin($pdo);

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Invalid request token.');
    }

    $adId = filter_input(INPUT_POST, 'ad_id', FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');

    if (!$adId || !in_array($action, ['approve', 'reject'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }

    $newStatus = $action === 'approve' ? 'active' : 'rejected';

    $stmt = $pdo->prepare(
        "UPDATE ads
         SET status = :status, pause_reason = ''
         WHERE id = :id AND status = 'pending'"
    );
    $stmt->execute(['status' => $newStatus, 'id' => $adId]);

    if ($stmt->rowCount() === 1) {
        $message = 'Ad updated.';
        adsAuditLog($pdo, 'ad_' . $action, 'Ad #' . (int) $adId . ' was ' . ($action === 'approve' ? 'approved' : 'rejected') . '.', (int) $admin['id']);

        try {
            $ownerStmt = $pdo->prepare(
                "SELECT a.name, u.email, u.display_name, u.status AS owner_status
                 FROM ads AS a
                 JOIN users AS u ON u.id = a.owner_user_id
                 WHERE a.id = :id
                 LIMIT 1"
            );
            $ownerStmt->execute(['id' => $adId]);
            $ownerRow = $ownerStmt->fetch();

            if ($ownerRow
                && (string) $ownerRow['owner_status'] === 'active'
                && trim((string) $ownerRow['email']) !== ''
            ) {
                $name = h((string) $ownerRow['display_name']);
                $adName = h((string) $ownerRow['name']);
                $adLink = h(adsPublicUrl('ad.php?id=' . $adId));
                $editLink = h(adsPublicUrl('edit-ad.php?id=' . $adId));
                $dashLink = h(adsPublicUrl('dashboard.php'));

                if ($action === 'approve') {
                    $subject = 'Your ad is approved';
                    $body = '<p><b>Hello ' . $name . '</b>,</p>'
                        . '<p>Your ad <b>' . $adName . '</b> was approved and is active.</p>'
                        . '<p><a href="' . $adLink . '">Open your ad</a></p>'
                        . '<p><a href="' . $dashLink . '">Open your dashboard</a></p>';
                } else {
                    $subject = 'Your ad was not approved';
                    $body = '<p><b>Hello ' . $name . '</b>,</p>'
                        . '<p>Your ad <b>' . $adName . '</b> was not approved. Change the ad or the media and send it for review again.</p>'
                        . '<p><a href="' . $editLink . '">Edit your ad</a></p>'
                        . '<p><a href="' . $dashLink . '">Open your dashboard</a></p>';
                }

                adsSendAlertEmail(trim((string) $ownerRow['email']), $subject, $body);
            }
        } catch (Throwable $e) {
            error_log('Ad review email failed: ' . $e->getMessage());
        }
    } else {
        $message = 'That ad was not pending or could not be found.';
    }
}

$stmt = $pdo->query(
    "SELECT a.id, a.name, a.zone, a.ad_type, a.destination_url, a.image_path,
            a.video_path, a.duration_seconds, a.alt_text, a.created_at, a.expires_at,
            u.email, u.display_name
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.status = 'pending'
     ORDER BY a.created_at ASC"
);
$ads = $stmt->fetchAll();

$pageTitle  = 'Pending ads';
$activePage = 'admin-ads.php';
$pageUser   = $admin;
require __DIR__ . '/header.php';
?>
    <h1>Pending ads</h1>

    <?php if ($message !== ''): ?>
        <p class="ok"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if (!$ads): ?>
        <p>No ads are waiting for review.</p>
    <?php else: ?>
        <?php foreach ($ads as $ad): ?>
            <article>
                <h2><?= h((string) $ad['name']) ?></h2>
                <p>
                    Advertiser:
                    <?= h((string) ($ad['display_name'] ?: $ad['email'])) ?>
                    (<?= h((string) $ad['email']) ?>)
                </p>
                <p>Type: <?= ($ad['ad_type'] ?? 'image') === 'video'
                    ? 'Video, ' . (int) $ad['duration_seconds'] . ' seconds'
                    : 'Image' ?></p>
                <p>Zone: <?= h((string) $ad['zone']) ?></p>
                <p>Submitted: <?= h((string) $ad['created_at']) ?></p>
                <?php if (!empty($ad['expires_at'])): ?>
                    <p>End date: <?= h((string) $ad['expires_at']) ?></p>
                <?php endif; ?>
                <p>
                    <a href="ad.php?id=<?= (int) $ad['id'] ?>">
                        <?php if (($ad['ad_type'] ?? 'image') === 'video'): ?>
                            <video controls muted playsinline preload="metadata"
                                   src="<?= h(adImageUrl((string) $ad['video_path'])) ?>"></video>
                        <?php else: ?>
                            <img src="<?= h(adImageUrl((string) $ad['image_path'])) ?>"
                                 alt="<?= h((string) $ad['alt_text']) ?>">
                        <?php endif; ?>
                    </a>
                </p>
                <p><a href="ad.php?id=<?= (int) $ad['id'] ?>">See this ad full size</a></p>
                <p>
                    Destination:
                    <a href="<?= h((string) $ad['destination_url']) ?>"
                       target="_blank" rel="noopener noreferrer">
                        <?= h((string) $ad['destination_url']) ?>
                    </a>
                </p>

                <div class="note" style="margin:8px 0;">
                    <strong>Review checklist:</strong>
                    <ul style="margin:4px 0 8px 18px;">
                        <?php foreach (adsAdSafetyChecklist($ad) as $check): ?>
                            <li><?= $check['ok'] ? 'OK' : 'CHECK' ?> — <?= h($check['label']) ?>: <?= h($check['detail']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <?php foreach (['approve', 'reject'] as $action): ?>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="ad_id" value="<?= (int) $ad['id'] ?>">
                        <button type="submit" name="action" value="<?= h($action) ?>">
                            <?= $action === 'approve' ? 'Approve' : 'Reject' ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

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
         SET status = :status
         WHERE id = :id AND status = 'pending'"
    );
    $stmt->execute(['status' => $newStatus, 'id' => $adId]);

    $message = $stmt->rowCount() === 1
        ? 'Ad updated.'
        : 'That ad was not pending or could not be found.';
}

$stmt = $pdo->query(
    "SELECT a.id, a.name, a.zone, a.destination_url, a.image_path,
            a.alt_text, a.created_at, u.email, u.display_name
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
                <p>Zone: <?= h((string) $ad['zone']) ?></p>
                <p>Submitted: <?= h((string) $ad['created_at']) ?></p>
                <p>
                    <a href="ad.php?id=<?= (int) $ad['id'] ?>">
                        <img src="<?= h(adImageUrl((string) $ad['image_path'])) ?>"
                             alt="<?= h((string) $ad['alt_text']) ?>">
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

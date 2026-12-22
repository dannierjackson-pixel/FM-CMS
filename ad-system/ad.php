<?php
/**
 * Family Market CMS - Client Ad Server
 * One ad in detail: large image preview, destination, stats and actions.
 * The owner can edit or delete it. An admin can delete it.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user     = requireLogin($pdo);
$isAdmin  = ($user['role'] ?? '') === 'admin';
$viewerId = (int) $user['id'];

$adId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$adId || $adId < 1) {
    http_response_code(404);
    exit('Ad not found.');
}

$stmt = $pdo->prepare(
    "SELECT a.id, a.owner_user_id, a.zone, a.name, a.destination_url,
            a.image_path, a.alt_text, a.status, a.created_at, a.updated_at,
            u.display_name, u.email, u.status AS owner_status,
            (SELECT COUNT(*) FROM ad_events AS e
              WHERE e.ad_id = a.id AND e.event_type = 'impression') AS impressions,
            (SELECT COUNT(*) FROM ad_events AS e
              WHERE e.ad_id = a.id AND e.event_type = 'click') AS clicks
     FROM ads AS a
     JOIN users AS u ON u.id = a.owner_user_id
     WHERE a.id = :id
     LIMIT 1"
);
$stmt->execute(['id' => $adId]);
$ad = $stmt->fetch();

$isOwner = $ad !== false && (int) $ad['owner_user_id'] === $viewerId;

if (!$ad || (!$isAdmin && !$isOwner)) {
    http_response_code(404);
    exit('Ad not found.');
}

$message    = '';
$statusNote = '';

if (($_GET['saved'] ?? '') === '1') {
    $message = 'Your ad was saved. It is waiting for review and will not show until it is approved.';
}

if ($ad['status'] === 'pending') {
    $statusNote = 'This ad is waiting for review, so it does not show on the site yet.';
} elseif ($ad['status'] === 'rejected') {
    $statusNote = 'This ad was rejected. Change the ad or the image and send it for review again.';
} elseif ($ad['status'] === 'paused') {
    $statusNote = 'This ad is paused, so it does not show on the site.';
} elseif ($ad['owner_status'] !== 'active') {
    $statusNote = 'The advertiser account is suspended, so this ad does not show on the site.';
}

$imageUrl = adImageUrl((string) $ad['image_path']);

$pageTitle  = 'Ad: ' . (string) $ad['name'];
$activePage = 'ads.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1><?= h((string) $ad['name']) ?></h1>
    <p class="note">
        <?= $isAdmin
            ? h((string) ($ad['display_name'] ?: $ad['email'])) . ' (' . h((string) $ad['email']) . ')'
            : 'Your ad' ?>
        · Status:
        <span class="status-<?= h((string) $ad['status']) ?>"><?= h(ucfirst((string) $ad['status'])) ?></span>
    </p>

    <?php if ($message !== ''): ?>
        <p class="ok"><?= h($message) ?></p>
    <?php endif; ?>

    <?php if ($statusNote !== ''): ?>
        <p class="wait"><?= h($statusNote) ?></p>
    <?php endif; ?>

    <h2>Preview</h2>
    <p>
        <a href="<?= h($imageUrl) ?>" target="_blank" rel="noopener noreferrer">
            <img class="ad-preview" src="<?= h($imageUrl) ?>"
                 alt="<?= h((string) $ad['alt_text']) ?>">
        </a>
    </p>
    <p class="note"><a href="<?= h($imageUrl) ?>" target="_blank"
        rel="noopener noreferrer">Open the image at full size</a></p>

    <h2>Details</h2>
    <div class="card">
        <dl>
            <dt>Ad name</dt>
            <dd><?= h((string) $ad['name']) ?></dd>

            <dt>Zone</dt>
            <dd><?= h((string) $ad['zone']) ?></dd>

            <dt>Destination URL</dt>
            <dd>
                <a href="<?= h((string) $ad['destination_url']) ?>" target="_blank"
                   rel="noopener noreferrer"><?= h((string) $ad['destination_url']) ?></a>
            </dd>

            <dt>Alt text</dt>
            <dd>
                <?= $ad['alt_text'] !== ''
                    ? h((string) $ad['alt_text'])
                    : '<span class="note">Not set</span>' ?>
            </dd>

            <?php if ($isAdmin): ?>
                <dt>Advertiser</dt>
                <dd>
                    <a href="admin-user.php?id=<?= (int) $ad['owner_user_id'] ?>">
                        <?= h((string) $ad['display_name']) ?>
                    </a>
                    <div class="note">
                        <?= h((string) $ad['email']) ?>
                        · <?= $ad['owner_status'] === 'active' ? 'Active account' : 'Suspended account' ?>
                    </div>
                </dd>
            <?php endif; ?>

            <dt>Impressions</dt>
            <dd><?= (int) $ad['impressions'] ?></dd>

            <dt>Clicks</dt>
            <dd><?= (int) $ad['clicks'] ?></dd>

            <dt>Created</dt>
            <dd><?= h((string) $ad['created_at']) ?></dd>

            <dt>Last changed</dt>
            <dd><?= h((string) $ad['updated_at']) ?></dd>
        </dl>
    </div>

    <h2>Actions</h2>

    <div class="nav">
        <?php if ($isOwner): ?>
            <a href="edit-ad.php?id=<?= (int) $ad['id'] ?>">Edit this ad</a>
        <?php endif; ?>

        <a href="ads.php">Back to <?= $isAdmin ? 'all ads' : 'my ads' ?></a>
    </div>

    <h2>Delete</h2>
    <p class="note">
        Deleting removes the ad, its image file and its impression / click history.
        This cannot be undone.
    </p>

    <form method="post" action="delete-ad.php">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="ad_id" value="<?= (int) $ad['id'] ?>">
        <button type="submit"
            onclick="return confirm('Delete this ad and its image? This cannot be undone.');">
            Delete this ad
        </button>
    </form>

<?php require __DIR__ . '/footer.php'; ?>

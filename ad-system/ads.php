<?php
/**
 * Family Market CMS - Client Ad Server
 * Ads list with search. An advertiser sees their own ads; an admin sees every ad
 * and can narrow the list to one advertiser with ?user=ID.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user     = requireLogin($pdo);
$isAdmin  = ($user['role'] ?? '') === 'admin';
$viewerId = (int) $user['id'];

$message = '';

if (($_GET['deleted'] ?? '') === '1') {
    $message = 'The ad, its media and its impression / click history were deleted.';
}

$q      = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$statuses = ['pending', 'active', 'paused', 'rejected'];

if (!in_array($status, $statuses, true)) {
    $status = '';
}

$ownerFilter = 0;
if ($isAdmin) {
    $ownerFilter = (int) (filter_input(INPUT_GET, 'user', FILTER_VALIDATE_INT) ?: 0);
    if ($ownerFilter < 1) {
        $ownerFilter = 0;
    }
}

$ownerRow = null;
if ($ownerFilter > 0) {
    $ownerStmt = $pdo->prepare(
        'SELECT id, display_name, email, status FROM users WHERE id = :id LIMIT 1'
    );
    $ownerStmt->execute(['id' => $ownerFilter]);
    $ownerRow = $ownerStmt->fetch();

    if (!$ownerRow) {
        http_response_code(404);
        exit('Account not found.');
    }
}

$where  = [];
$params = [];

if ($isAdmin) {
    if ($ownerFilter > 0) {
        $where[] = 'a.owner_user_id = :owner';
        $params['owner'] = $ownerFilter;
    }
} else {
    $where[] = 'a.owner_user_id = :me';
    $params['me'] = $viewerId;
}

if ($status !== '') {
    $where[] = 'a.status = :status';
    $params['status'] = $status;
}

if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';

    // One placeholder per column: named params cannot repeat with native prepares.
    $where[] = '(a.name LIKE :q_name
                 OR a.destination_url LIKE :q_destination
                 OR u.display_name LIKE :q_owner_name
                 OR u.email LIKE :q_owner_email)';

    $params['q_name']        = $like;
    $params['q_destination'] = $like;
    $params['q_owner_name']  = $like;
    $params['q_owner_email'] = $like;
}

$sqlWhere = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT a.id,
               a.name,
               a.zone,
               a.status,
               a.pause_reason,
               a.ad_type,
               a.image_path,
               a.video_path,
               a.duration_seconds,
               a.alt_text,
               a.created_at,
               a.updated_at,
               u.id AS owner_id,
               u.display_name,
               u.email,
               COALESCE(SUM(CASE WHEN e.event_type = 'impression' THEN 1 ELSE 0 END), 0)
                   AS impressions,
               COALESCE(SUM(CASE WHEN e.event_type = 'click' THEN 1 ELSE 0 END), 0)
                   AS clicks
        FROM ads AS a
        JOIN users AS u ON u.id = a.owner_user_id
        LEFT JOIN ad_events AS e ON e.ad_id = a.id
        {$sqlWhere}
        GROUP BY a.id, a.name, a.zone, a.status, a.pause_reason, a.ad_type, a.image_path,
                 a.video_path, a.duration_seconds, a.alt_text,
                 a.created_at, a.updated_at, u.id, u.display_name, u.email
        ORDER BY a.created_at DESC, a.id DESC
        LIMIT 200";

$adsStmt = $pdo->prepare($sql);
$adsStmt->execute($params);
$ads = $adsStmt->fetchAll();

$pageTitle  = $isAdmin ? ($ownerRow ? 'Ads: ' . (string) $ownerRow['display_name'] : 'All ads') : 'My ads';
$activePage = 'ads.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1><?= h($pageTitle) ?></h1>
    <p class="note">
        <?php if ($ownerRow): ?>
            <?= h((string) $ownerRow['email']) ?>
            · <a href="admin-user.php?id=<?= (int) $ownerRow['id'] ?>">Account details</a>
        <?php else: ?>
            <?= $isAdmin
                ? 'Every ad from every advertiser. Open an ad to see it full size.'
                : 'Open an ad to see it full size, change it, or delete it.' ?>
        <?php endif; ?>
    </p>

    <?php if ($message !== ''): ?>
        <p class="ok"><?= h($message) ?></p>
    <?php endif; ?>

    <form class="search" method="get" action="ads.php">
        <?php if ($ownerFilter > 0): ?>
            <input type="hidden" name="user" value="<?= $ownerFilter ?>">
        <?php endif; ?>

        <label for="q" class="note">Search</label>
        <input id="q" type="search" name="q" value="<?= h($q) ?>"
               placeholder="<?= $isAdmin ? 'Ad name, advertiser, email, or URL' : 'Ad name or URL' ?>">

        <label for="status" class="note">Status</label>
        <select id="status" name="status">
            <option value="">Any status</option>
            <?php foreach ($statuses as $option): ?>
                <option value="<?= h($option) ?>"<?= $status === $option ? ' selected' : '' ?>>
                    <?= h(ucfirst($option)) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Search</button>

        <?php if ($q !== '' || $status !== ''): ?>
            <a class="note" href="ads.php<?= $ownerFilter > 0 ? '?user=' . $ownerFilter : '' ?>">Clear</a>
        <?php endif; ?>
    </form>

    <p class="note">
        <?= count($ads) ?> ad<?= count($ads) === 1 ? '' : 's' ?>
        <?php if ($q !== ''): ?> matching “<?= h($q) ?>”<?php endif; ?>
        <?php if ($status !== ''): ?> with status <?= h($status) ?><?php endif; ?>
        <?php if (count($ads) === 200): ?> (the first 200 — search to narrow it)<?php endif; ?>
    </p>

    <?php if (!$ads): ?>
        <p>
            <?php if ($q !== '' || $status !== ''): ?>
                No ads match that search.
            <?php elseif ($isAdmin): ?>
                No ads have been submitted yet.
            <?php else: ?>
                You haven’t created any ads yet. <a href="create-ad.php">Create your first ad</a>.
            <?php endif; ?>
        </p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Media</th>
                    <th>Ad</th>
                    <th>Zone</th>
                    <?php if ($isAdmin && $ownerFilter < 1): ?>
                        <th>Advertiser</th>
                    <?php endif; ?>
                    <th>Status</th>
                    <th>Impressions</th>
                    <th>Clicks</th>
                    <th>Updated</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ads as $ad): ?>
                    <tr>
                        <td class="thumb-cell">
                            <a href="ad.php?id=<?= (int) $ad['id'] ?>">
                                <?php if (($ad['ad_type'] ?? 'image') === 'video'): ?>
                                    <video class="ad-thumb" muted playsinline preload="metadata"
                                           src="<?= h(adImageUrl((string) $ad['video_path'])) ?>"></video>
                                <?php else: ?>
                                    <img class="ad-thumb"
                                         src="<?= h(adImageUrl((string) $ad['image_path'])) ?>"
                                         alt="<?= h((string) $ad['alt_text']) ?>">
                                <?php endif; ?>
                            </a>
                        </td>
                        <td>
                            <a href="ad.php?id=<?= (int) $ad['id'] ?>">
                                <?= h((string) $ad['name']) ?>
                            </a>
                            <?php if (($ad['ad_type'] ?? 'image') === 'video'): ?>
                                <div class="note">Video, <?= (int) $ad['duration_seconds'] ?>s</div>
                            <?php endif; ?>
                        </td>
                        <td><?= h((string) $ad['zone']) ?></td>
                        <?php if ($isAdmin && $ownerFilter < 1): ?>
                            <td>
                                <a href="admin-user.php?id=<?= (int) $ad['owner_id'] ?>">
                                    <?= h((string) ($ad['display_name'] ?: $ad['email'])) ?>
                                </a>
                                <div class="note"><?= h((string) $ad['email']) ?></div>
                            </td>
                        <?php endif; ?>
                        <td class="status-<?= h((string) $ad['status']) ?>">
                            <?= h(ucfirst((string) $ad['status'])) ?>
                            <?php if ($ad['status'] === 'paused' && (string) $ad['pause_reason'] !== ''): ?>
                                <div class="note"><?= h(adsPauseReasonShort((string) $ad['pause_reason'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= (int) $ad['impressions'] ?></td>
                        <td class="num"><?= (int) $ad['clicks'] ?></td>
                        <td class="note"><?= h((string) $ad['updated_at']) ?></td>
                        <td>
                            <div class="row-actions">
                                <a href="ad.php?id=<?= (int) $ad['id'] ?>">View</a>
                                <?php if ((int) $ad['owner_id'] === $viewerId): ?>
                                    <a href="edit-ad.php?id=<?= (int) $ad['id'] ?>">Edit</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>

<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser changes one of their ads: name, type, zone, destination, media,
 * alt text, budgets and end date. The ad keeps its stats but goes back for review.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user = requireLogin($pdo);
$hasTargetStates = adsColumnExists($pdo, 'ads', 'target_states');
$targetStatesSelect = $hasTargetStates ? 'target_states' : "'' AS target_states";
$adId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$adId || $adId < 1) {
    http_response_code(400);
    exit('Choose an ad to edit. Open My ads and click Edit next to the ad.');
}

$stmt = $pdo->prepare(
    "SELECT id, owner_user_id, zone, name, ad_type, destination_url,
            image_path, video_path, duration_seconds, alt_text, status,
            daily_budget_cents, total_budget_cents, expires_at, " . $targetStatesSelect . ", pause_reason
     FROM ads
     WHERE id = :id
     LIMIT 1"
);
$stmt->execute(['id' => $adId]);
$ad = $stmt->fetch();

if (!$ad) {
    http_response_code(404);
    exit('Ad not found.');
}

$isOwner = (int) $ad['owner_user_id'] === (int) $user['id'];

// Only the owner changes an ad. An admin sees why, instead of a silent redirect.
if (!$isOwner) {
    http_response_code(403);
    $pageTitle  = 'Ad cannot be changed';
    $activePage = 'ads.php';
    $pageUser   = $user;
    require __DIR__ . '/header.php';
    ?>
        <h1>Ad cannot be changed</h1>
        <p>Only the owner of this ad can change it. Sign in as that advertiser to edit it.</p>
        <p>You can approve or reject the ad, or delete it.</p>
        <div class="nav">
            <a href="ad.php?id=<?= (int) $ad['id'] ?>">Back to the ad</a>
            <a href="admin-ads.php">Review ads</a>
            <a href="ads.php">All ads</a>
        </div>
    <?php
    require __DIR__ . '/footer.php';
    exit;
}

$allowedZones = adsZones();
$oldType    = in_array((string) $ad['ad_type'], ['image', 'video'], true) ? (string) $ad['ad_type'] : 'image';
$oldImage   = (string) $ad['image_path'];
$oldVideo   = (string) $ad['video_path'];
$oldDuration = max(0, (int) $ad['duration_seconds']);

$error          = '';
$name           = (string) $ad['name'];
$adType         = $oldType;
$zone           = (string) $ad['zone'];
$destinationUrl = (string) $ad['destination_url'];
$altText        = (string) $ad['alt_text'];
$dailyBudgetText = (int) $ad['daily_budget_cents'] > 0 ? dollarsFromCents((int) $ad['daily_budget_cents']) : '';
$totalBudgetText = (int) $ad['total_budget_cents'] > 0 ? dollarsFromCents((int) $ad['total_budget_cents']) : '';
$expiresText = !empty($ad['expires_at']) ? substr((string) $ad['expires_at'], 0, 10) : '';
$targetStates = (string) ($ad['target_states'] ?? '');
$hasCurrentImage = ($oldType === 'image' && $oldImage !== '');
$hasCurrentVideo = ($oldType === 'video' && $oldVideo !== '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name           = trim((string) ($_POST['name'] ?? ''));
    $adType         = (string) ($_POST['ad_type'] ?? 'image');
    $zone           = (string) ($_POST['zone'] ?? '');
    $destinationUrl = trim((string) ($_POST['destination_url'] ?? ''));
    $altText        = trim((string) ($_POST['alt_text'] ?? ''));
    $dailyBudgetText = trim((string) ($_POST['daily_budget'] ?? ''));
    $totalBudgetText = trim((string) ($_POST['total_budget'] ?? ''));
    $expiresText = trim((string) ($_POST['expires_at'] ?? ''));
    $dailyBudgetCents = adsBudgetToCents($dailyBudgetText);
    $totalBudgetCents = adsBudgetToCents($totalBudgetText);
    $expiresAt = adsExpiresDateToDb($expiresText);
    $targetStates = adsGeoFormatTargets($_POST['target_states'] ?? []);

    $imageFile  = $_FILES['image'] ?? [];
    $imageSent  = ((int) ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE)) !== UPLOAD_ERR_NO_FILE;
    $videoFile  = $_FILES['video'] ?? [];
    $videoSent  = ((int) ($videoFile['error'] ?? UPLOAD_ERR_NO_FILE)) !== UPLOAD_ERR_NO_FILE;

    $newImage = null;
    $newVideo = null;
    $newDuration = $oldType === 'video' ? $oldDuration : 0;

    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } elseif (!adsColumnExists($pdo, 'ads', 'target_states')) {
        $error = adsPreflightMissingTargetStatesMessage();
    } elseif (!in_array($adType, ['image', 'video'], true)) {
        $error = 'Choose an ad type.';
    } elseif ($name === '' || strlen($name) > 160) {
        $error = 'Enter an ad name of 1–160 characters.';
    } elseif (!in_array($zone, $allowedZones, true) || ($adType === 'video') !== ($zone === 'video')) {
        $error = $adType === 'video'
            ? 'Video ads use the video zone. Choose the video zone.'
            : 'Choose a valid ad zone.';
    } elseif (!isValidHttpUrl($destinationUrl)) {
        $error = 'Enter a valid http or https destination URL (up to 2048 characters).';
    } elseif (strlen($altText) > 255) {
        $error = 'Alt text must be 255 characters or fewer.';
    } elseif ($dailyBudgetCents === null) {
        $error = 'Enter a daily budget from 0.00 to 1000000.00, or leave it blank.';
    } elseif ($totalBudgetCents === null) {
        $error = 'Enter a total budget from 0.00 to 1000000.00, or leave it blank.';
    } elseif ($expiresAt === null) {
        $error = 'Enter today or a future end date, or leave it blank.';
    } elseif ($adType === 'image') {
        if ($imageSent) {
            $newImage = adsStoreUploadedImage($imageFile, $error);
        } elseif (!$hasCurrentImage) {
            $error = 'Upload a JPEG, PNG, GIF, or WebP image (maximum 2 MB).';
        }
    } else {
        if ($videoSent) {
            $newVideo = adsStoreUploadedVideo($videoFile, $error);

            if ($newVideo !== null) {
                $duration = adsVideoDurationSeconds($newVideo, $error);

                if ($duration === null) {
                    adsDeleteImageFile($newVideo);
                    $newVideo = null;
                } else {
                    $newDuration = $duration;
                }
            }
        } elseif (!$hasCurrentVideo) {
            $error = 'Upload an MP4 or WebM video (maximum 25 MB; 1 to 60 seconds).';
        } elseif ($oldType !== 'video') {
            $error = 'Upload an MP4 or WebM video (maximum 25 MB; 1 to 60 seconds).';
        }
    }

    if ($error === '') {
        $finalImage = $adType === 'image'
            ? ($newImage !== null ? $newImage : ($oldType === 'image' ? $oldImage : ''))
            : '';
        $finalVideo = $adType === 'video'
            ? ($newVideo !== null ? $newVideo : ($oldType === 'video' ? $oldVideo : ''))
            : '';
        $finalDuration = $adType === 'video'
            ? ($newVideo !== null ? $newDuration : ($oldType === 'video' ? $oldDuration : 0))
            : 0;

        try {
            $update = $pdo->prepare(
                "UPDATE ads
                 SET name = :name,
                     ad_type = :ad_type,
                     zone = :zone,
                     destination_url = :destination_url,
                     image_path = :image_path,
                     video_path = :video_path,
                     duration_seconds = :duration_seconds,
                     alt_text = :alt_text,
                     daily_budget_cents = :daily_budget,
                     total_budget_cents = :total_budget,
                     expires_at = :expires_at,
                     target_states = :target_states,
                     pause_reason = '',
                     status = 'pending'
                 WHERE id = :id AND owner_user_id = :owner"
            );
            $update->execute([
                'name'             => $name,
                'ad_type'          => $adType,
                'zone'             => $zone,
                'destination_url'  => $destinationUrl,
                'image_path'       => $finalImage,
                'video_path'       => $finalVideo,
                'duration_seconds' => $finalDuration,
                'alt_text'         => $altText,
                'daily_budget'     => $dailyBudgetCents,
                'total_budget'     => $totalBudgetCents,
                'expires_at'       => $expiresAt === '' ? null : $expiresAt,
                'target_states'    => $targetStates,
                'id'               => $adId,
                'owner'            => (int) $user['id'],
            ]);

            if ($oldImage !== '' && $oldImage !== $finalImage) {
                adsDeleteImageFile($oldImage);
            }
            if ($oldVideo !== '' && $oldVideo !== $finalVideo) {
                adsDeleteImageFile($oldVideo);
            }

            header('Location: ad.php?id=' . $adId . '&saved=1');
            exit;
        } catch (Throwable $e) {
            if ($newImage !== null) {
                adsDeleteImageFile($newImage);
            }
            if ($newVideo !== null) {
                adsDeleteImageFile($newVideo);
            }
            error_log('Ad update failed: ' . $e->getMessage());
            $error = 'The ad could not be saved. Please try again.';
        }
    } else {
        if ($newImage !== null) {
            adsDeleteImageFile($newImage);
        }
        if ($newVideo !== null) {
            adsDeleteImageFile($newVideo);
        }
    }
}

$currentImageUrl = $hasCurrentImage ? adImageUrl($oldImage) : '';
$currentVideoUrl = $hasCurrentVideo ? adImageUrl($oldVideo) : '';
$formDuration = $oldType === 'video' ? $oldDuration : 0;

$pageTitle  = 'Edit ad: ' . (string) $ad['name'];
$activePage = 'ads.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1>Edit ad</h1>
    <p class="note">
        Saving any change sends this ad for review again. It does not show on the site
        until an admin approves it. Its impression and click counts stay the same.
    </p>

    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <h2>Current media</h2>
    <p>
        <?php if ($hasCurrentVideo): ?>
            <video class="ad-preview ad-preview-sm" controls muted playsinline preload="metadata"
                   src="<?= h($currentVideoUrl) ?>"></video>
            <span class="note">Video, <?= (int) $oldDuration ?> seconds</span>
        <?php elseif ($hasCurrentImage): ?>
            <a href="<?= h($currentImageUrl) ?>" target="_blank" rel="noopener noreferrer">
                <img class="ad-preview ad-preview-sm" src="<?= h($currentImageUrl) ?>"
                     alt="<?= h((string) $ad['alt_text']) ?>">
            </a>
        <?php endif; ?>
    </p>

    <form id="fm-ad-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">

        <fieldset>
            <legend>Ad type</legend>
            <label><input type="radio" name="ad_type" value="image"
                <?= $adType !== 'video' ? 'checked' : '' ?>> Image ad (standard zone ad)</label>
            <label><input type="radio" name="ad_type" value="video"
                <?= $adType === 'video' ? 'checked' : '' ?>> Video ad (up to 1 minute, video zone)</label>
        </fieldset>

        <label for="name">Ad name</label>
        <input id="name" type="text" name="name" maxlength="160" required
               value="<?= h($name) ?>">

        <label for="zone">Zone</label>
        <select id="zone" name="zone" required>
            <?php foreach ($allowedZones as $option): ?>
                <option value="<?= h($option) ?>"<?= $zone === $option ? ' selected' : '' ?>>
                    <?= h($option) ?><?= $option === 'video' ? ' (video ads)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="destination_url">Destination URL</label>
        <input id="destination_url" type="url" name="destination_url" maxlength="2048"
               placeholder="https://example.com/" required
               value="<?= h($destinationUrl) ?>">

        <div id="fm-type-image"<?= $adType === 'video' ? ' style="display:none"' : '' ?>>
            <label for="image"><?= $hasCurrentImage && $oldType === 'image' ? 'Replace the image (optional)' : 'Image (JPEG, PNG, GIF, or WebP; maximum 2 MB)' ?></label>
            <input id="image" type="file" name="image"
                   accept="image/jpeg,image/png,image/gif,image/webp">
            <?php if ($hasCurrentImage && $oldType === 'image'): ?>
                <p class="note">Leave this empty to keep the current image.</p>
            <?php endif; ?>

            <label for="alt_text">Image alt text</label>
            <input id="alt_text" type="text" name="alt_text" maxlength="255"
                   value="<?= h($altText) ?>">
        </div>

        <div id="fm-type-video"<?= $adType === 'video' ? '' : ' style="display:none"' ?>>
            <label for="video"><?= $hasCurrentVideo && $oldType === 'video' ? 'Replace the video (optional)' : 'Video (MP4 or WebM; maximum 25 MB; 1 to 60 seconds)' ?></label>
            <input id="video" type="file" name="video"
                   accept="video/mp4,video/webm">
            <input id="video_duration" type="hidden" value="<?= $formDuration > 0 ? (int) $formDuration : '' ?>">
            <p id="video_note" class="note">
                <?php if ($hasCurrentVideo && $oldType === 'video'): ?>
                    Current video: <?= (int) $oldDuration ?> seconds. Leave the file empty to keep it, or choose a new file.
                <?php else: ?>
                    Choose a video file. The ad opens with sound off.
                <?php endif; ?>
            </p>
        </div>

        <label for="daily_budget">Daily budget in <?= h(ADS_CURRENCY) ?> (optional)</label>
        <input id="daily_budget" type="text" name="daily_budget" inputmode="decimal"
               placeholder="No limit" value="<?= h($dailyBudgetText) ?>">
        <p class="note">The ad stops for the rest of the day when spending reaches this amount.
            Leave it blank for no limit.</p>

        <label for="total_budget">Total budget in <?= h(ADS_CURRENCY) ?> (optional)</label>
        <input id="total_budget" type="text" name="total_budget" inputmode="decimal"
               placeholder="No limit" value="<?= h($totalBudgetText) ?>">
        <p class="note">The ad stops when total spending reaches this amount.
            Leave it blank for no limit.</p>

        <label for="expires_at">End date (optional)</label>
        <input id="expires_at" type="date" name="expires_at" min="<?= date('Y-m-d') ?>"
               value="<?= h($expiresText) ?>">
        <p class="note">The ad pauses after this date. Leave it blank for no end date.</p>

        <?= adsGeoSelectForm($targetStates) ?>

        <button type="submit">Save changes and send for review</button>
    </form>

    <p><a href="ad.php?id=<?= (int) $ad['id'] ?>">Cancel and go back to the ad</a></p>

    <script>
    (function () {
        var form = document.getElementById('fm-ad-form');
        var imageBox = document.getElementById('fm-type-image');
        var videoBox = document.getElementById('fm-type-video');
        var imageInput = document.getElementById('image');
        var videoInput = document.getElementById('video');
        var durationInput = document.getElementById('video_duration');
        var note = document.getElementById('video_note');
        var zone = document.getElementById('zone');
        var maxBytes = <?= (int) ADS_MAX_VIDEO_UPLOAD_BYTES ?>;
        var hasCurrentImage = <?= ($hasCurrentImage && $oldType === 'image') ? 'true' : 'false' ?>;
        var hasCurrentVideo = <?= ($hasCurrentVideo && $oldType === 'video') ? 'true' : 'false' ?>;
        var existingVideoDuration = <?= (int) $formDuration ?>;

        function selectedType() {
            var checked = form.querySelector('input[name="ad_type"]:checked');
            return checked ? checked.value : 'image';
        }

        function syncType() {
            var isVideo = selectedType() === 'video';
            imageBox.style.display = isVideo ? 'none' : 'block';
            videoBox.style.display = isVideo ? 'block' : 'none';
            imageInput.required = !isVideo && !hasCurrentImage;
            videoInput.required = isVideo && !hasCurrentVideo;

            for (var i = 0; i < zone.options.length; i++) {
                var opt = zone.options[i];
                if (!opt.value) continue;
                var hide = isVideo ? opt.value !== 'video' : opt.value === 'video';
                opt.hidden = hide;
                opt.disabled = hide;
            }

            if (isVideo)
                zone.value = 'video';
            else if (zone.value === 'video')
                zone.value = '';
        }

        Array.prototype.forEach.call(form.querySelectorAll('input[name="ad_type"]'), function (radio) {
            radio.addEventListener('change', syncType);
        });

        videoInput.addEventListener('change', function () {
            note.textContent = '';
            var file = videoInput.files && videoInput.files[0];

            if (!file) {
                durationInput.value = hasCurrentVideo ? existingVideoDuration : '';
                return;
            }

            durationInput.value = '';

            if (file.size > maxBytes) {
                note.textContent = 'The video is larger than 25 MB. Choose a smaller file.';
                videoInput.value = '';
                return;
            }

            note.textContent = 'Reading video length…';
            var probe = document.createElement('video');
            probe.preload = 'metadata';
            var url = URL.createObjectURL(file);

            probe.onloadedmetadata = function () {
                var seconds = probe.duration;
                URL.revokeObjectURL(url);
                if (!isFinite(seconds) || seconds <= 0) {
                    note.textContent = 'Could not read the video length. Try an MP4 file.';
                    videoInput.value = '';
                    return;
                }
                if (seconds > 60.05) {
                    note.textContent = 'The video is ' + Math.round(seconds) + ' seconds long. The limit is 60 seconds.';
                    videoInput.value = '';
                    return;
                }
                durationInput.value = Math.max(1, Math.round(seconds));
                note.textContent = 'Video length: ' + durationInput.value + ' seconds.';
            };

            probe.onerror = function () {
                URL.revokeObjectURL(url);
                note.textContent = 'Could not read this video file. Choose an MP4 or WebM file.';
                videoInput.value = '';
            };

            probe.src = url;
        });

        form.addEventListener('submit', function (e) {
            if (selectedType() === 'video' && !durationInput.value) {
                e.preventDefault();
                note.textContent = 'Choose a valid MP4 or WebM video that is 1 to 60 seconds long.';
                return;
            }
        });

        syncType();
    })();
    </script>

<?php require __DIR__ . '/footer.php'; ?>

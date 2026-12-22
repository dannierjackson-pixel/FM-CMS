<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser submits a new ad (image or video + destination) for review.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user = requireLogin($pdo);

$allowedZones = adsZones();
$pricing = adsPricing($pdo);

$error = '';
$name = '';
$adType = 'image';
$zone = '';
$destinationUrl = '';
$altText = '';
$dailyBudgetText = '';
$totalBudgetText = '';
$expiresText = '';
$targetStates = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $adType = (string) ($_POST['ad_type'] ?? 'image');
    $zone = (string) ($_POST['zone'] ?? '');
    $destinationUrl = trim((string) ($_POST['destination_url'] ?? ''));
    $altText = trim((string) ($_POST['alt_text'] ?? ''));
    $dailyBudgetText = trim((string) ($_POST['daily_budget'] ?? ''));
    $totalBudgetText = trim((string) ($_POST['total_budget'] ?? ''));
    $expiresText = trim((string) ($_POST['expires_at'] ?? ''));
    $dailyBudgetCents = adsBudgetToCents($dailyBudgetText);
    $totalBudgetCents = adsBudgetToCents($totalBudgetText);
    $expiresAt = adsExpiresDateToDb($expiresText);
    $targetStates = adsGeoFormatTargets($_POST['target_states'] ?? []);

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
    } elseif ($adType === 'video') {
        $dbVideoPath = adsStoreUploadedVideo($_FILES['video'] ?? [], $error);

        if ($dbVideoPath !== null) {
            $duration = adsVideoDurationSeconds($dbVideoPath, $error);

            if ($duration === null) {
                adsDeleteImageFile($dbVideoPath);
            } else {
                try {
                    $stmt = $pdo->prepare(
                        "INSERT INTO ads
                            (owner_user_id, zone, name, ad_type, destination_url,
                             image_path, video_path, duration_seconds, alt_text,
                             daily_budget_cents, total_budget_cents, expires_at, target_states, status)
                         VALUES
                            (:owner_id, :zone, :name, 'video', :destination_url,
                             '', :video_path, :duration_seconds, :alt_text,
                             :daily_budget, :total_budget, :expires_at, :target_states, 'pending')"
                    );
                    $stmt->execute([
                        'owner_id' => $user['id'],
                        'zone' => $zone,
                        'name' => $name,
                        'destination_url' => $destinationUrl,
                        'video_path' => $dbVideoPath,
                        'duration_seconds' => (int) $duration,
                        'alt_text' => $altText,
                        'daily_budget' => $dailyBudgetCents,
                        'total_budget' => $totalBudgetCents,
                        'expires_at' => $expiresAt === '' ? null : $expiresAt,
                        'target_states' => $targetStates,
                    ]);

                    try {
                        $newAdId = (int) $pdo->lastInsertId();
                        adsNotifyAdmin('New ad waiting for review', '<p>A new video ad was submitted for review.</p>'
                            . '<p><b>Ad:</b> ' . h($name) . ' (#' . $newAdId . ')<br>'
                            . '<b>Zone:</b> ' . h($zone) . '<br>'
                            . '<b>Advertiser:</b> ' . h((string) ($user['email'] ?? '')) . '</p>'
                            . '<p><a href="' . h(adsPublicUrl('admin-ads.php')) . '">Review ads</a></p>');
                    } catch (Throwable $e) {
                        error_log('New ad notice failed: ' . $e->getMessage());
                    }

                    header('Location: dashboard.php');
                    exit;
                } catch (Throwable $e) {
                    adsDeleteImageFile($dbVideoPath);
                    error_log('Ad creation failed: ' . $e->getMessage());
                    $error = 'The ad could not be saved. Please try again.';
                }
            }
        }
    } else {
        $dbImagePath = adsStoreUploadedImage($_FILES['image'] ?? [], $error);

        if ($dbImagePath !== null) {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO ads
                        (owner_user_id, zone, name, ad_type, destination_url,
                         image_path, video_path, duration_seconds, alt_text,
                         daily_budget_cents, total_budget_cents, expires_at, target_states, status)
                     VALUES
                        (:owner_id, :zone, :name, 'image', :destination_url,
                         :image_path, '', 0, :alt_text,
                         :daily_budget, :total_budget, :expires_at, :target_states, 'pending')"
                );
                $stmt->execute([
                    'owner_id' => $user['id'],
                    'zone' => $zone,
                    'name' => $name,
                    'destination_url' => $destinationUrl,
                    'image_path' => $dbImagePath,
                    'alt_text' => $altText,
                    'daily_budget' => $dailyBudgetCents,
                    'total_budget' => $totalBudgetCents,
                    'expires_at' => $expiresAt === '' ? null : $expiresAt,
                    'target_states' => $targetStates,
                ]);

                try {
                    $newAdId = (int) $pdo->lastInsertId();
                    adsNotifyAdmin('New ad waiting for review', '<p>A new image ad was submitted for review.</p>'
                        . '<p><b>Ad:</b> ' . h($name) . ' (#' . $newAdId . ')<br>'
                        . '<b>Zone:</b> ' . h($zone) . '<br>'
                        . '<b>Advertiser:</b> ' . h((string) ($user['email'] ?? '')) . '</p>'
                        . '<p><a href="' . h(adsPublicUrl('admin-ads.php')) . '">Review ads</a></p>');
                } catch (Throwable $e) {
                    error_log('New ad notice failed: ' . $e->getMessage());
                }

                header('Location: dashboard.php');
                exit;
            } catch (Throwable $e) {
                adsDeleteImageFile($dbImagePath);
                error_log('Ad creation failed: ' . $e->getMessage());
                $error = 'The ad could not be saved. Please try again.';
            }
        }
    }
}

$pageTitle  = 'Create an ad';
$activePage = 'create-ad.php';
$pageUser   = $user;
require __DIR__ . '/header.php';
?>
    <h1>Create an ad</h1>
    <p class="note"><?= h(adsPricingSummary($pricing)) ?></p>

    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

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
            <option value="">Choose a zone</option>
            <?php foreach ($allowedZones as $option): ?>
                <option value="<?= h($option) ?>"
                    <?= $zone === $option ? 'selected' : '' ?>>
                    <?= h($option) ?><?= $option === 'video' ? ' (video ads)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="destination_url">Destination URL</label>
        <input id="destination_url" type="url" name="destination_url" maxlength="2048"
               placeholder="https://example.com/" required
               value="<?= h($destinationUrl) ?>">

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

        <div id="fm-type-image"<?= $adType === 'video' ? ' style="display:none"' : '' ?>>
            <label for="image">Image (JPEG, PNG, GIF, or WebP; maximum 2 MB)</label>
            <input id="image" type="file" name="image"
                   accept="image/jpeg,image/png,image/gif,image/webp" required>

            <label for="alt_text">Image alt text</label>
            <input id="alt_text" type="text" name="alt_text" maxlength="255"
                   value="<?= h($altText) ?>">
        </div>

        <div id="fm-type-video"<?= $adType === 'video' ? '' : ' style="display:none"' ?>>
            <label for="video">Video (MP4 or WebM; maximum 25 MB; 1 to 60 seconds)</label>
            <input id="video" type="file" name="video"
                   accept="video/mp4,video/webm">
            <input id="video_duration" type="hidden" value="">
            <p id="video_note" class="note">Choose a video file. The ad opens with sound off.</p>
        </div>

        <button type="submit">Submit ad for review</button>
    </form>

    <p><a href="dashboard.php">Back to dashboard</a></p>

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

        function selectedType() {
            var checked = form.querySelector('input[name="ad_type"]:checked');
            return checked ? checked.value : 'image';
        }

        function syncType() {
            var isVideo = selectedType() === 'video';
            imageBox.style.display = isVideo ? 'none' : 'block';
            videoBox.style.display = isVideo ? 'block' : 'none';
            imageInput.required = !isVideo;
            videoInput.required = isVideo;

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
            durationInput.value = '';
            note.textContent = '';
            var file = videoInput.files && videoInput.files[0];
            if (!file) return;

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
                    durationInput.value = '';
                    return;
                }
                if (seconds > 60.05) {
                    note.textContent = 'The video is ' + Math.round(seconds) + ' seconds long. The limit is 60 seconds.';
                    videoInput.value = '';
                    durationInput.value = '';
                    return;
                }
                durationInput.value = Math.max(1, Math.round(seconds));
                note.textContent = 'Video length: ' + durationInput.value + ' seconds.';
            };

            probe.onerror = function () {
                URL.revokeObjectURL(url);
                note.textContent = 'Could not read this video file. Choose an MP4 or WebM file.';
                videoInput.value = '';
                durationInput.value = '';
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

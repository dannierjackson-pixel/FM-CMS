<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser submits a new ad (image + destination) for review.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib.php';

$user = requireLogin($pdo);

$allowedZones = adsZones();

$error = '';
$name = '';
$zone = '';
$destinationUrl = '';
$altText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $zone = (string) ($_POST['zone'] ?? '');
    $destinationUrl = trim((string) ($_POST['destination_url'] ?? ''));
    $altText = trim((string) ($_POST['alt_text'] ?? ''));

    if (!verifyCsrfToken($_POST['csrf'] ?? null)) {
        $error = 'Please reload the page and try again.';
    } elseif ($name === '' || strlen($name) > 160) {
        $error = 'Enter an ad name of 1–160 characters.';
    } elseif (!in_array($zone, $allowedZones, true)) {
        $error = 'Choose a valid ad zone.';
    } elseif (!isValidHttpUrl($destinationUrl)) {
        $error = 'Enter a valid http or https destination URL (up to 2048 characters).';
    } elseif (strlen($altText) > 255) {
        $error = 'Alt text must be 255 characters or fewer.';
    } else {
        $dbImagePath = adsStoreUploadedImage($_FILES['image'] ?? [], $error);

        if ($dbImagePath !== null) {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO ads
                        (owner_user_id, zone, name, destination_url,
                         image_path, alt_text, status)
                     VALUES
                        (:owner_id, :zone, :name, :destination_url,
                         :image_path, :alt_text, 'pending')"
                );
                $stmt->execute([
                    'owner_id' => $user['id'],
                    'zone' => $zone,
                    'name' => $name,
                    'destination_url' => $destinationUrl,
                    'image_path' => $dbImagePath,
                    'alt_text' => $altText,
                ]);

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
    <p class="note"><?= h(adsPricingSummary(adsPricing($pdo))) ?></p>

    <?php if ($error !== ''): ?>
        <p class="err"><?= h($error) ?></p>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) ADS_MAX_UPLOAD_BYTES ?>">

        <label for="name">Ad name</label>
        <input id="name" type="text" name="name" maxlength="160" required
               value="<?= h($name) ?>">

        <label for="zone">Zone</label>
        <select id="zone" name="zone" required>
            <option value="">Choose a zone</option>
            <?php foreach ($allowedZones as $option): ?>
                <option value="<?= h($option) ?>"
                    <?= $zone === $option ? 'selected' : '' ?>>
                    <?= h($option) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="destination_url">Destination URL</label>
        <input id="destination_url" type="url" name="destination_url" maxlength="2048"
               placeholder="https://example.com/" required
               value="<?= h($destinationUrl) ?>">

        <label for="image">Image (JPEG, PNG, GIF, or WebP; maximum 2 MB)</label>
        <input id="image" type="file" name="image"
               accept="image/jpeg,image/png,image/gif,image/webp" required>

        <label for="alt_text">Image alt text</label>
        <input id="alt_text" type="text" name="alt_text" maxlength="255"
               value="<?= h($altText) ?>">

        <button type="submit">Submit ad for review</button>
    </form>

    <p><a href="dashboard.php">Back to dashboard</a></p>

<?php require __DIR__ . '/footer.php'; ?>

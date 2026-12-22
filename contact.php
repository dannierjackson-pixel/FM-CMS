<?php
/**
 * Family Market CMS - Contact form with honeypot spam trap
 * Saves each message to the admin log, sends it to the owner, and sends the
 * visitor a short copy. Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

if (!file_exists(__DIR__ . '/includes/config.php')) {
    $bp = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    header('Location: ' . $bp . '/install.php');
    exit;
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/template.php';

if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => $https,
        'samesite' => 'Lax',
    ]);
    session_name('fmcms_public');
    session_start();
}

if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}
if (empty($_SESSION['contact_started'])) {
    $_SESSION['contact_started'] = time();
}

$name = '';
$email = '';
$subject = '';
$message = '';
$errors = [];
$sent = false;
$spamNotice = false;

// Gentle per-visitor limit: 5 messages in 15 minutes.
$contactRateLimitMax = 5;
$contactRateLimitWindow = 15 * 60;

ensure_contact_messages_table();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));

    $honeypot = trim((string) ($_POST['website'] ?? ''));
    $started = (int) ($_SESSION['contact_started'] ?? 0);
    $tooFast = $started > 0 && (time() - $started) < 3;
    $csrf = (string) ($_POST['csrf'] ?? '');
    $csrfOk = $csrf !== '' && hash_equals((string) $_SESSION['contact_csrf'], $csrf);

    if ($honeypot !== '' || $tooFast) {
        // Spam bot: pretend the message was sent, but do not send it.
        $spamNotice = true;
    } elseif (!$csrfOk) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Enter your name (1 to 100 characters).';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($subject === '' || mb_strlen($subject) > 150) {
            $errors[] = 'Enter a subject (1 to 150 characters).';
        }
        if (mb_strlen($message) < 5 || mb_strlen($message) > 5000) {
            $errors[] = 'Enter a message (5 to 5000 characters).';
        }

        $ip = cms_client_ip();
        if (!$errors) {
            $rateDb = get_db();
            $rateStmt = $rateDb->prepare(
                "SELECT COUNT(*) FROM contact_messages
                 WHERE ip = ? AND created_at >= datetime('now', ?)"
            );
            $rateStmt->execute([$ip, '-' . $contactRateLimitWindow . ' seconds']);
            if ((int) $rateStmt->fetchColumn() >= $contactRateLimitMax) {
                $waitMinutes = (int) ceil($contactRateLimitWindow / 60);
                $errors[] = 'You have sent several messages in a short time. Please wait about '
                    . $waitMinutes . ' minutes before sending another.';
            }
        }

        if (!$errors) {
            $safe = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
            $ownerTo = trim((string) get_setting('contact_email', ''));

            // Save the message first, so the owner can read it even if email fails.
            $db = get_db();
            $ins = $db->prepare('INSERT INTO contact_messages (name, email, subject, message, ip, email_sent) VALUES (?,?,?,?,?,0)');
            $ins->execute([$name, $email, $subject, $message, $ip]);
            $messageId = (int) $db->lastInsertId();

            $sentOk = false;
            if ($ownerTo !== '' && filter_var($ownerTo, FILTER_VALIDATE_EMAIL)) {
                $html = '<p><strong>Name:</strong> ' . $safe($name) . '</p>'
                    . '<p><strong>Email:</strong> ' . $safe($email) . '</p>'
                    . '<p><strong>Subject:</strong> ' . $safe($subject) . '</p>'
                    . '<p><strong>Message:</strong><br>' . nl2br($safe($message)) . '</p>'
                    . '<hr><p style="color:#777;font-size:12px;">Sent from the contact form on '
                    . $safe(absolute_url('contact')) . ' · IP ' . $safe($ip) . '</p>';
                $sentOk = cms_send_mail($ownerTo, 'Contact form: ' . $subject, $html, $email);
            }

            $db->prepare('UPDATE contact_messages SET email_sent = ? WHERE id = ?')
               ->execute([$sentOk ? 1 : 0, $messageId]);

            if ($sentOk) {
                // Send the visitor a short copy. A copy failure does not block the message.
                $copyHtml = '<p>Thank you for contacting ' . $safe((string) get_setting('site_name', 'our site')) . '.</p>'
                    . '<p>Here is a copy of your message:</p>'
                    . '<p><strong>Subject:</strong> ' . $safe($subject) . '</p>'
                    . '<p>' . nl2br($safe($message)) . '</p>'
                    . '<p style="color:#777;font-size:12px;">We will reply to this email address.</p>';
                cms_send_mail($email, 'Copy of your message: ' . $subject, $copyHtml, $ownerTo);

                $sent = true;
                $name = $email = $subject = $message = '';
                $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
                $_SESSION['contact_started'] = time();
            } else {
                $errors[] = 'Sorry, the message could not be sent right now. The site owner can still read it.';
            }
        }
    }
}

$pageTitle = 'Contact';
$meta = [
    'title'       => 'Contact – ' . get_setting('site_name'),
    'description' => 'Send a message to ' . get_setting('site_name') . '.',
    'canonical'   => absolute_url('contact'),
];

render_header($pageTitle, $meta);
?>
<div class="page-layout">
    <main>
        <h1>Contact</h1>

        <?php if ($sent || $spamNotice): ?>
            <p style="color:#137333; margin:12px 0 18px;">Thank you. Your message was sent.</p>
        <?php else: ?>
            <p style="margin:8px 0 18px;">Send a message using the form below.</p>

            <?php if ($errors): ?>
                <div style="background:#fde8e8; color:#9b1c1c; padding:10px 14px; border-radius:5px; margin-bottom:16px;">
                    <?php foreach ($errors as $err): ?>
                        <p><?= e($err) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('contact')) ?>" style="max-width:620px;" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['contact_csrf']) ?>">

                <p style="margin-bottom:12px;">
                    <label for="contact-name">Your name</label>
                    <input id="contact-name" type="text" name="name" maxlength="100" required
                           value="<?= e($name) ?>"
                           style="width:100%; padding:10px 12px; border:1px solid #ccc; border-radius:5px; font-size:1rem;">
                </p>

                <p style="margin-bottom:12px;">
                    <label for="contact-email">Your email</label>
                    <input id="contact-email" type="email" name="email" maxlength="200" required
                           value="<?= e($email) ?>"
                           style="width:100%; padding:10px 12px; border:1px solid #ccc; border-radius:5px; font-size:1rem;">
                </p>

                <p style="margin-bottom:12px;">
                    <label for="contact-subject">Subject</label>
                    <input id="contact-subject" type="text" name="subject" maxlength="150" required
                           value="<?= e($subject) ?>"
                           style="width:100%; padding:10px 12px; border:1px solid #ccc; border-radius:5px; font-size:1rem;">
                </p>

                <p style="margin-bottom:12px;">
                    <label for="contact-message">Message</label>
                    <textarea id="contact-message" name="message" rows="7" maxlength="5000" required
                              style="width:100%; padding:10px 12px; border:1px solid #ccc; border-radius:5px; font-size:1rem;"><?= e($message) ?></textarea>
                </p>

                <!-- Honeypot: real visitors leave this empty. -->
                <div style="position:absolute; left:-9999px; top:-9999px;" aria-hidden="true">
                    <label for="contact-website">Website</label>
                    <input id="contact-website" type="text" name="website" tabindex="-1" autocomplete="off">
                </div>

                <button type="submit" style="padding:10px 18px; background:#8B0000; color:#fff; border:0; border-radius:5px; cursor:pointer; font-size:1rem;">Send message</button>
            </form>
        <?php endif; ?>
    </main>
    <?php render_sidebar(); ?>
</div>
<?php
render_footer();

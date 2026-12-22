<?php
/**
 * Family Market CMS - Contact form message log
 * Shows contact form messages that were saved, even when email failed.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

ensure_contact_messages_table();
$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (!verify_csrf()) {
        set_flash('error', 'Invalid request.');
        redirect('/admin/messages.php');
    }
    $id = (int) $_POST['delete_id'];
    $db->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$id]);
    cms_audit_log('message_delete', 'Deleted contact message #' . $id . '.');
    set_flash('success', 'Message deleted.');
    redirect('/admin/messages.php');
}

$messages = $db->query('SELECT * FROM contact_messages ORDER BY created_at DESC, id DESC LIMIT 200')->fetchAll();

$pageTitle = 'Contact Messages';
require __DIR__ . '/admin-header.php';
?>
<h1>Contact Messages</h1>
<p class="help" style="margin-bottom:16px;">Messages from the contact form at <code>/contact</code>. Each message is saved here before the email is sent.</p>

<div class="card">
    <?php if (empty($messages)): ?>
        <p>No contact messages yet.</p>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Received</th>
                <th>From</th>
                <th>Subject</th>
                <th>Message</th>
                <th>Email</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($messages as $m): ?>
            <tr>
                <td><?= e(date('M j, Y g:i A', strtotime($m['created_at']))) ?></td>
                <td>
                    <strong><?= e($m['name']) ?></strong><br>
                    <small><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></small>
                </td>
                <td><?= e($m['subject']) ?></td>
                <td style="white-space:pre-wrap; max-width:420px;"><?= e($m['message']) ?></td>
                <td><?= (int) $m['email_sent'] === 1 ? 'Sent' : 'Not sent' ?></td>
                <td>
                    <form method="post" onsubmit="return confirm('Delete this message?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="delete_id" value="<?= (int) $m['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/admin-footer.php'; ?>

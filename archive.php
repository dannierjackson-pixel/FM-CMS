<?php
/**
 * Family Market CMS - Posts by month archive
 * Lists only the months that hold published posts. A chosen month shows its posts.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

if (!file_exists(__DIR__ . '/includes/config.php')) {
    $bp = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    header('Location: ' . $bp . '/install.php');
    exit;
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/template.php';

$month = trim((string) ($_GET['month'] ?? ''));
$months = get_post_months();
$posts = [];
$currentLabel = '';

if ($month !== '') {
    $valid = preg_match('/^(\d{4})-(\d{2})$/', $month, $m) === 1
        && (int) $m[2] >= 1 && (int) $m[2] <= 12;
    if ($valid) {
        $ts = strtotime($month . '-01 00:00:00');
        if ($ts !== false) {
            $currentLabel = date('F Y', $ts);
            $posts = get_posts_by_month($month);
        } else {
            $month = '';
        }
    } else {
        $month = '';
    }
}

if ($month !== '') {
    $pageTitle = 'Posts from ' . $currentLabel;
    $meta = [
        'title'       => 'Posts from ' . $currentLabel . ' – ' . get_setting('site_name'),
        'description' => 'Published posts from ' . $currentLabel . '.',
        'canonical'   => absolute_url('archive/' . $month),
    ];
} else {
    $pageTitle = 'Posts by Month';
    $meta = [
        'title'       => 'Posts by Month – ' . get_setting('site_name'),
        'description' => 'Browse published posts by month and year.',
        'canonical'   => absolute_url('archive'),
    ];
}

render_header($pageTitle, $meta);
?>
<div class="page-layout">
    <main>
        <?php if ($month !== ''): ?>
            <h1>Posts from <?= e($currentLabel) ?></h1>
            <p style="margin:8px 0 24px;">
                <a href="<?= e(url('archive')) ?>">&larr; All months</a>
            </p>

            <?php if (empty($posts)): ?>
                <p>No posts in this month yet.</p>
            <?php else: ?>
                <div class="post-list">
                    <?php foreach ($posts as $post): ?>
                        <article>
                            <h2><a href="<?= e(url($post['slug'])) ?>"><?= e($post['title']) ?></a></h2>
                            <p class="post-meta">Post · <?= e(date('F j, Y', strtotime($post['created_at']))) ?></p>
                            <?php if (!empty($post['excerpt'])): ?>
                                <p><?= e($post['excerpt']) ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <h1>Posts by Month</h1>
            <p style="margin:8px 0 24px;">
                <a href="<?= e(url('recent')) ?>">&larr; Recent Posts</a>
            </p>

            <?php if (empty($months)): ?>
                <p>No published posts yet.</p>
            <?php else: ?>
                <?php
                $currentYear = '';
                foreach ($months as $row):
                    $ts = strtotime($row['month'] . '-01 00:00:00');
                    if ($ts === false) {
                        continue;
                    }
                    $label = date('F', $ts);
                    $year = date('Y', $ts);
                    $count = (int) $row['post_count'];
                    if ($year !== $currentYear):
                        if ($currentYear !== '') {
                            echo '</ul>';
                        }
                        $currentYear = $year;
                        echo '<h2 style="margin-top:18px;">' . e($year) . '</h2>';
                        echo '<ul style="list-style:none; padding:0; margin:8px 0 0;">';
                    endif;
                ?>
                    <li style="margin-bottom:8px;">
                        <a href="<?= e(url('archive/' . $row['month'])) ?>"><?= e($label . ' ' . $year) ?></a>
                        <span style="color:#888; font-size:0.85rem;">(<?= $count ?> post<?= $count === 1 ? '' : 's' ?>)</span>
                    </li>
                <?php endforeach; ?>
                <?php if ($currentYear !== '') { echo '</ul>'; } ?>
            <?php endif; ?>
        <?php endif; ?>
    </main>
    <?php render_sidebar(); ?>
</div>
<?php
render_footer();

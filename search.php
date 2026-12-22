<?php
/**
 * Family Market CMS - Simple search results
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

$query = trim($_GET['q'] ?? '');
$results = $query !== '' ? search_content($query) : [];

$pageTitle = $query !== '' ? 'Search: ' . $query : 'Search';
$meta = ['title' => $pageTitle];

render_header($pageTitle, $meta);
?>
<div class="page-layout">
    <main>
        <h1>Search Results</h1>
        <?php if ($query === ''): ?>
            <p>Enter a search term in the sidebar.</p>
        <?php elseif (empty($results)): ?>
            <p>No results found for “<?= e($query) ?>”.</p>
        <?php else: ?>
            <p><?= count($results) ?> result(s) for “<?= e($query) ?>”:</p>
            <div class="post-list" style="margin-top:24px;">
                <?php foreach ($results as $r): ?>
                    <article>
                        <h2><a href="<?= e(url($r['slug'])) ?>"><?= e($r['title']) ?></a></h2>
                        <p class="post-meta"><?= e(ucfirst($r['type'])) ?></p>
                        <?php if ($r['excerpt']): ?>
                            <p><?= e($r['excerpt']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
    <?php render_sidebar(); ?>
</div>
<?php
render_footer();

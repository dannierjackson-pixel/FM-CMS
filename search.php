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
$meta = ['title' => $pageTitle, 'robots' => 'noindex, follow'];

render_header($pageTitle, $meta);
?>
<div class="page-layout">
    <main>
        <h1>Search</h1>
        <form method="get" action="<?= e(url('search.php')) ?>" style="display:flex; gap:8px; flex-wrap:wrap; margin:16px 0 24px; max-width:560px;">
            <input type="search" name="q" placeholder="Search…" value="<?= e($query) ?>" required
                   style="flex:1; min-width:200px; padding:10px 12px; border:1px solid #ccc; border-radius:5px; font-size:1rem;">
            <button type="submit" style="padding:10px 18px; background:#8B0000; color:#fff; border:0; border-radius:5px; cursor:pointer; font-size:1rem;">Search</button>
        </form>

        <?php if ($query === ''): ?>
            <p>Enter a word or phrase above to search the site.</p>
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

<?php
/**
 * Family Market CMS – Category archive
 * URL: /category/slug   (via .htaccess rewrite)  or  /category.php?slug=...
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

$slug = trim($_GET['slug'] ?? '', '/');
$category = $slug ? get_category_by_slug($slug) : null;

if (!$category) {
    http_response_code(404);
    $pageTitle = 'Category Not Found';
    $meta = ['title' => 'Category Not Found'];
    render_header($pageTitle, $meta);
    echo '<div class="page-layout"><main><div class="hero"><h1>Category not found</h1><p><a href="' . e(url('')) . '">Return home</a></p></div></main>';
    render_sidebar();
    echo '</div>';
    render_footer();
    exit;
}

$items = get_content_by_category((int)$category['id']);
$pageTitle = $category['name'];
$meta = [
    'title'       => $category['name'] . ' – ' . get_setting('site_name'),
    'description' => $category['description'] ?: 'Posts and pages in the ' . $category['name'] . ' category.',
    'canonical'   => absolute_url('category/' . $category['slug']),
];

render_header($pageTitle, $meta);
?>
<div class="page-layout">
    <main>
        <h1><?= e($category['name']) ?></h1>
        <?php if ($category['description']): ?>
            <p style="color:#666; margin-bottom:24px;"><?= e($category['description']) ?></p>
        <?php endif; ?>

        <?php if (empty($items)): ?>
            <p>No published content in this category yet.</p>
        <?php else: ?>
            <div class="post-list">
                <?php foreach ($items as $item): ?>
                    <article>
                        <h2><a href="<?= e(url($item['slug'])) ?>"><?= e($item['title']) ?></a></h2>
                        <p class="post-meta">
                            <?= e(ucfirst($item['type'])) ?>
                            · <?= date('F j, Y', strtotime($item['created_at'])) ?>
                        </p>
                        <?php if ($item['excerpt']): ?>
                            <p><?= e($item['excerpt']) ?></p>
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

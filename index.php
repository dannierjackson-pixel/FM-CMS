<?php
/**
 * Family Market CMS - Public front controller
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

// Check if installed
if (!file_exists(__DIR__ . '/includes/config.php')) {
    $bp = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    header('Location: ' . $bp . '/install.php');
    exit;
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/template.php';

// Determine which content to show
$slug = trim($_GET['slug'] ?? '', '/');

if ($slug === '' || $slug === 'home') {
    // Home page
    $content = get_content_by_slug('home');
    if (!$content) {
        // Fallback if home was deleted
        $pageTitle = get_setting('site_name', 'Home');
        $body = '<div class="hero"><h1>Welcome</h1><p>No home page content yet. Create one in the admin.</p></div>';
        $meta = [];
    } else {
        $pageTitle = $content['title'];
        $body = $content['content'];
        $meta = [
            'title'       => $content['meta_title'] ?: $content['title'],
            'description' => $content['meta_description'] ?: $content['excerpt'],
            'keywords'    => $content['meta_keywords'] ?? '',
            'og_image'    => $content['og_image'] ?? '',
        ];
    }
} else {
    $content = get_content_by_slug($slug);
    if (!$content) {
        http_response_code(404);
        $pageTitle = 'Page Not Found';
        $body = '<div class="hero"><h1>404</h1><p>Sorry, that page does not exist.</p><p><a href="' . e(url('')) . '">Return home</a></p></div>';
        $meta = ['title' => '404 – Page Not Found'];
    } else {
        $pageTitle = $content['title'];
        $body = $content['content'];
        $meta = [
            'title'       => $content['meta_title'] ?: $content['title'],
            'description' => $content['meta_description'] ?: $content['excerpt'],
            'keywords'    => $content['meta_keywords'] ?? '',
            'og_image'    => $content['og_image'] ?? '',
        ];
    }
}

// Render
render_header($pageTitle, $meta);
?>
<div class="page-layout">
    <main>
        <article class="content">
            <?php if (!empty($content)): ?>
                <div class="post-header" style="margin-bottom:20px;">
                    <?php if ($content['type'] === 'post'): ?>
                        <h1><?= e($content['title']) ?></h1>
                        <p class="post-meta"><?= date('F j, Y', strtotime($content['created_at'])) ?></p>
                    <?php endif; ?>
                    <?php
                    $contentCats = get_content_categories((int)$content['id']);
                    if ($contentCats):
                    ?>
                        <p class="post-meta" style="margin-top:6px;">
                            Categories:
                            <?php
                            $links = [];
                            foreach ($contentCats as $c) {
                                $links[] = '<a href="' . e(url('category/' . $c['slug'])) . '">' . e($c['name']) . '</a>';
                            }
                            echo implode(', ', $links);
                            ?>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?= render_content((string) $body) /* trusted admin content + ad shortcode */ ?>
        </article>
    </main>
    <?php render_sidebar(); ?>
</div>
<?php
render_footer();

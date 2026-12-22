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
            'canonical'   => absolute_url(''),
        ];
    }
} else {
    $content = get_content_by_slug($slug);
    if (!$content) {
        http_response_code(404);
        $pageTitle = 'Page Not Found';
        $body = '<div class="hero"><h1>404</h1><p>Sorry, that page does not exist.</p><p><a href="' . e(url('')) . '">Return home</a></p></div>';
        $meta = ['title' => '404 – Page Not Found', 'robots' => 'noindex, follow'];
    } else {
        $pageTitle = $content['title'];
        $body = $content['content'];
        $meta = [
            'title'       => $content['meta_title'] ?: $content['title'],
            'description' => $content['meta_description'] ?: $content['excerpt'],
            'keywords'    => $content['meta_keywords'] ?? '',
            'og_image'    => $content['og_image'] ?? '',
            'canonical'   => absolute_url($slug),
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
            <?php if (!empty($content)): ?>
                <div class="entry-content" data-video-ad-src="<?= e(url('ad-system/serve-ad.php?zone=video&overlay=1')) ?>">
                    <?= render_content((string) $body) /* trusted admin content + ad shortcode */ ?>
                </div>
                <?php
                if (($content['type'] ?? '') === 'post'):
                    $relatedPosts = get_related_posts((int) $content['id'], 4);
                    if ($relatedPosts):
                ?>
                <div class="related-posts" style="margin:28px 0 20px;">
                    <h2 style="font-size:1.25rem; margin-bottom:12px;">Related Posts</h2>
                    <ul style="list-style:none; padding:0;">
                        <?php foreach ($relatedPosts as $rp): ?>
                            <li style="margin-bottom:8px;"><a href="<?= e(url($rp['slug'])) ?>"><?= e($rp['title']) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; endif; ?>
                <?php
                $shareSlug = (string) ($content['slug'] ?? '');
                $isListingPage = in_array($shareSlug, ['recent', 'categories'], true)
                    || stripos((string) $body, '[recent-posts]') !== false
                    || stripos((string) $body, '[categories]') !== false;
                if (!$isListingPage):
                ?>
                <div class="share-buttons">
                    <div class="ats_kit ats_kit_size_24 ats_default_style">
                        <a class="ats_btn_facebook"></a>
                        <a class="ats_btn_x"></a>
                        <a class="ats_btn_linkedin"></a>
                        <a class="ats_btn_whatsapp"></a>
                        <a class="ats_btn_telegram"></a>
                        <a class="ats_dd"></a>
                    </div>
                    <script async src="<?= e(url('assets/scripts/widget.js')) ?>"></script>
                </div>
                <?php endif; ?>
            <?php else: ?>
                <?= render_content((string) $body) ?>
            <?php endif; ?>
        </article>
    </main>
    <?php render_sidebar(); ?>
</div>
<?php
render_footer();

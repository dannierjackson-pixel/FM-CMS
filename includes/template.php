<?php
/**
 * Family Market CMS - Frontend template renderer
 * Uses the cleaned sticky header / sidebar / footer layout
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

require_once __DIR__ . '/pwa.php';

function render_header(string $pageTitle = '', array $meta = []): void {
    $siteName   = get_setting('site_name', 'My Website');
    $logoPath   = get_setting('logo_path', '');
    $headerBg   = get_setting('header_bg', '#8B0000');
    $headerText = get_setting('header_text', '#ffffff');
    $headerLink = get_setting('header_link', '#ffffff');
    $menuItems  = get_menu_items();

    $title = $meta['title'] ?? ($pageTitle ? $pageTitle . ' – ' . $siteName : $siteName);
    $desc  = $meta['description'] ?? get_setting('meta_description', '');
    $keys  = $meta['keywords'] ?? '';
    $ogImg = $meta['og_image'] ?? '';
    $canonical = $meta['canonical'] ?? '';
    $robots = $meta['robots'] ?? '';

    // CSS variables for dynamic colors
    $cssVars = "--header-bg: {$headerBg}; --header-text: {$headerText}; --header-link: {$headerLink};";
    $pwaManifest = cms_pwa_read_manifest();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <?php if ($desc): ?><meta name="description" content="<?= e($desc) ?>"><?php endif; ?>
    <?php if ($keys): ?><meta name="keywords" content="<?= e($keys) ?>"><?php endif; ?>
    <?php if ($robots): ?><meta name="robots" content="<?= e($robots) ?>"><?php endif; ?>
    <?php if ($canonical): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>

    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($title) ?>">
    <?php if ($canonical): ?><meta property="og:url" content="<?= e($canonical) ?>"><?php endif; ?>
    <?php if ($desc): ?><meta property="og:description" content="<?= e($desc) ?>"><?php endif; ?>
    <?php if ($ogImg): ?><meta property="og:image" content="<?= e($ogImg) ?>"><?php endif; ?>

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($title) ?>">
    <?php if ($desc): ?><meta name="twitter:description" content="<?= e($desc) ?>"><?php endif; ?>
    <?php if ($ogImg): ?><meta name="twitter:image" content="<?= e($ogImg) ?>"><?php endif; ?>

    <link rel="stylesheet" href="<?= e(url('assets/css/styles.css')) ?>">
    <link rel="alternate" type="application/rss+xml" title="<?= e($siteName) ?> RSS Feed" href="<?= e(absolute_url('feed')) ?>">
    <script src="<?= e(url('ad-system/ad-slot.js')) ?>" defer></script>
    <script src="<?= e(url('assets/js/video-overlay.js')) ?>" defer></script>
    <style>:root { <?= $cssVars ?> }</style>
    <?php if ($pwaManifest !== null): ?>
    <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
    <meta name="theme-color" content="<?= e((string) ($pwaManifest['theme_color'] ?? $headerBg)) ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?= e((string) ($pwaManifest['short_name'] ?? $siteName)) ?>">
    <?php foreach ([16, 32, 48, 192, 512] as $pwaSize): if (is_file(cms_pwa_icon_dir() . '/icon-' . $pwaSize . '.png')): ?>
    <link rel="icon" type="image/png" sizes="<?= $pwaSize ?>x<?= $pwaSize ?>" href="<?= e(url('pwa-icons/icon-' . $pwaSize . '.png')) ?>">
    <?php endif; endforeach; ?>
    <?php foreach (cms_pwa_apple_icon_sizes() as $pwaSize): if (is_file(cms_pwa_icon_dir() . '/icon-' . $pwaSize . '.png')): ?>
    <link rel="apple-touch-icon" sizes="<?= $pwaSize ?>x<?= $pwaSize ?>" href="<?= e(url('pwa-icons/icon-' . $pwaSize . '.png')) ?>">
    <?php endif; endforeach; ?>
    <?php endif; ?>
    <?php if ($logoPath): ?>
    <link rel="icon" href="<?= e($logoPath) ?>">
    <?php endif; ?>
</head>
<body>
<header class="site-header">
    <div class="site-branding">
        <?php if ($logoPath): ?>
            <a href="<?= e(url('')) ?>"><img src="<?= e($logoPath) ?>" alt="<?= e($siteName) ?>" class="site-logo"></a>
        <?php endif; ?>
        <h1 class="site-name"><a href="<?= e(url('')) ?>"><?= e($siteName) ?></a></h1>
    </div>

    <button class="nav-toggle" aria-label="Toggle menu" onclick="document.querySelector('nav').classList.toggle('open')">
        <svg viewBox="0 0 24 24"><path d="M3 6h18v2H3V6zm0 5h18v2H3v-2zm0 5h18v2H3v-2z"/></svg>
    </button>

    <nav>
        <ul>
            <?php foreach ($menuItems as $item): ?>
                <li><a href="<?= e(menu_url($item['url'])) ?>"><?= e($item['label']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
</header>

<?php
    // Optional top ad
    if (get_setting('ad_top_enabled') === '1' && get_setting('ad_top_code')) {
        echo '<div class="ad-slot-top">' . get_setting('ad_top_code') . '</div>';
    }
}

function render_footer(): void {
    $footerBg   = get_setting('footer_bg', '#D2B48C');
    $footerText = get_setting('footer_text', '© ' . date('Y') . ' All Rights Reserved.');
    ?>
<footer style="--footer-bg: <?= e($footerBg) ?>; background-color: <?= e($footerBg) ?>;">
    <p><?= $footerText /* allows simple HTML if wanted */ ?></p>
</footer>
<script>
// Close mobile nav when clicking a link
document.querySelectorAll('nav a').forEach(a => {
    a.addEventListener('click', () => document.querySelector('nav').classList.remove('open'));
});
</script>
<?php if (cms_pwa_read_manifest() !== null && is_file(cms_pwa_service_worker_path())): ?>
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('<?= e(url('sw.js')) ?>').catch(function () {});
    });
}
</script>
<?php endif; ?>
</body>
</html>
<?php
}

function render_sidebar(): void {
    $sidebarHtml = get_setting('sidebar_html', '');
    $searchQuery = $_GET['q'] ?? '';
    ?>
<aside class="sidebar">
    <div class="sidebar-inner">
        <!-- Search -->
        <div class="sidebar-search">
            <form action="<?= e(url('search.php')) ?>" method="get">
                <input type="search" name="q" placeholder="Search…" value="<?= e($searchQuery) ?>" required>
                <button type="submit">Go</button>
            </form>
        </div>

        <?php
        // Sidebar ad
        if (get_setting('ad_sidebar_enabled') === '1') {
            echo '<div class="ad-slot-sidebar">';
            echo get_setting('ad_sidebar_before', '');
            echo get_setting('ad_sidebar_code', '');
            echo get_setting('ad_sidebar_after', '');
            echo '</div>';
        }

        // Custom HTML
        echo $sidebarHtml;

        // Categories
        $cats = get_all_categories();
        if ($cats): ?>
            <h3 style="margin-top:20px;">Categories</h3>
            <ul style="list-style:none; padding:0;">
                <?php foreach ($cats as $cat): 
                    $count = count_category_content((int)$cat['id']);
                    if ($count === 0) continue; // only show categories that have published content
                ?>
                    <li style="margin-bottom:6px;">
                        <a href="<?= e(url('category/' . $cat['slug'])) ?>"><?= e($cat['name']) ?></a>
                        <span style="color:#888; font-size:0.85rem;">(<?= $count ?>)</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif;

        // Recent posts
        $recent = get_recent_posts(5);
        if ($recent): ?>
            <h3 style="margin-top:20px;">Recent Posts</h3>
            <ul style="list-style:none; padding:0;">
                <?php foreach ($recent as $p): ?>
                    <li style="margin-bottom:8px;">
                        <a href="<?= e(url($p['slug'])) ?>"><?= e($p['title']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</aside>
<?php
}

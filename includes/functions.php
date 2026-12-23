<?php
/**
 * Family Market CMS - Helper functions
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

require_once __DIR__ . '/db.php';

/**
 * Get a single setting value
 */
function get_setting(string $key, $default = '') {
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $db = get_db();
    $stmt = $db->prepare('SELECT value FROM settings WHERE key = ?');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    $cache[$key] = $row ? $row['value'] : $default;
    return $cache[$key];
}

/**
 * Set a setting value
 */
function set_setting(string $key, $value): void {
    $db = get_db();
    $stmt = $db->prepare('INSERT INTO settings (key, value) VALUES (?, ?)
                          ON CONFLICT(key) DO UPDATE SET value = excluded.value');
    $stmt->execute([$key, $value]);
}

/**
 * True when the site runs behind Cloudflare.
 * Uses the CMS_BEHIND_CLOUDFLARE constant, the FM_ADS_BEHIND_CLOUDFLARE
 * environment variable, or the "Site runs behind Cloudflare" admin setting.
 */
function cms_behind_cloudflare(): bool {
    if (defined('CMS_BEHIND_CLOUDFLARE')) {
        return (bool) CMS_BEHIND_CLOUDFLARE;
    }
    $env = getenv('FM_ADS_BEHIND_CLOUDFLARE');
    if ($env !== false && trim((string) $env) !== '') {
        return filter_var($env, FILTER_VALIDATE_BOOLEAN);
    }
    return get_setting('behind_cloudflare', '0') === '1';
}

/**
 * Visitor IP address. Uses Cloudflare's CF-Connecting-IP header only when the
 * site runs behind Cloudflare; otherwise uses REMOTE_ADDR.
 */
function cms_client_ip(): string {
    if (cms_behind_cloudflare()) {
        $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
            return $cf;
        }
    }
    return trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}
/**
 * Escape for HTML output
 */
function e(?string $str): string {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Generate a URL-friendly slug
 */
function slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-') ?: 'page';
}

/**
 * Create the permanent header menu items and their pages when missing.
 * Home, Recent Posts, and Categories stay locked in the first three positions.
 */
function ensure_permanent_menu_items(): void {
    static $done = false;
    if ($done) {
        return;
    }
    $db = get_db();

    $columns = $db->query('PRAGMA table_info(menu_items)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('is_permanent', $columns, true)) {
        $db->exec('ALTER TABLE menu_items ADD COLUMN is_permanent INTEGER NOT NULL DEFAULT 0');
    }

    $permanentPages = [
        'recent' => [
            'title' => 'Recent Posts',
            'content' => '[recent-posts]',
            'excerpt' => 'The newest published posts.',
            'meta_title' => 'Recent Posts',
            'meta_description' => 'The newest published posts.',
        ],
        'categories' => [
            'title' => 'Categories',
            'content' => '[categories]',
            'excerpt' => 'Browse published posts by category.',
            'meta_title' => 'Categories',
            'meta_description' => 'Browse published posts by category.',
        ],
    ];

    $pageIds = [];
    $selectPage = $db->prepare('SELECT id, status FROM content WHERE slug = ? LIMIT 1');
    $insertPage = $db->prepare('INSERT INTO content (title, slug, type, status, content, excerpt, meta_title, meta_description) VALUES (?,?,?,?,?,?,?,?)');
    $publishPage = $db->prepare('UPDATE content SET status = ? WHERE id = ?');
    foreach ($permanentPages as $slug => $page) {
        $selectPage->execute([$slug]);
        $row = $selectPage->fetch();
        if ($row) {
            $pageIds[$slug] = (int) $row['id'];
            if ($row['status'] !== 'published') {
                $publishPage->execute(['published', $pageIds[$slug]]);
            }
        } else {
            $insertPage->execute([
                $page['title'],
                $slug,
                'page',
                'published',
                $page['content'],
                $page['excerpt'],
                $page['meta_title'],
                $page['meta_description'],
            ]);
            $pageIds[$slug] = (int) $db->lastInsertId();
        }
    }

    $home = $db->query("SELECT id FROM content WHERE slug = 'home' LIMIT 1")->fetch();
    if ($home) {
        $pageIds['home'] = (int) $home['id'];
    }

    $permanentItems = [
        ['label' => 'Home', 'url' => '/', 'slug' => 'home', 'order' => 0],
        ['label' => 'Recent Posts', 'url' => '/recent', 'slug' => 'recent', 'order' => 1],
        ['label' => 'Categories', 'url' => '/categories', 'slug' => 'categories', 'order' => 2],
    ];
    $findItem = $db->prepare('SELECT id FROM menu_items WHERE url = ? ORDER BY is_permanent DESC, id ASC LIMIT 1');
    $updateItem = $db->prepare('UPDATE menu_items SET label = ?, url = ?, sort_order = ?, is_visible = 1, is_auto = 1, is_permanent = 1, content_id = ? WHERE id = ?');
    $insertItem = $db->prepare('INSERT INTO menu_items (label, url, sort_order, is_visible, is_auto, is_permanent, content_id) VALUES (?,?,?,1,1,1,?)');
    foreach ($permanentItems as $item) {
        $findItem->execute([$item['url']]);
        $menuId = $findItem->fetchColumn();
        $contentId = $pageIds[$item['slug']] ?? null;
        if ($menuId) {
            $updateItem->execute([$item['label'], $item['url'], $item['order'], $contentId, (int) $menuId]);
        } else {
            $insertItem->execute([$item['label'], $item['url'], $item['order'], $contentId]);
        }
    }

    // Keep all custom links after the three locked links, preserving their order.
    $others = $db->query('SELECT id, sort_order FROM menu_items WHERE is_permanent = 0 ORDER BY sort_order ASC, id ASC')->fetchAll();
    $needsShift = false;
    foreach ($others as $other) {
        if ((int) $other['sort_order'] < 3) {
            $needsShift = true;
            break;
        }
    }
    if ($needsShift) {
        $updateOrder = $db->prepare('UPDATE menu_items SET sort_order = ? WHERE id = ?');
        $order = 3;
        foreach ($others as $other) {
            $updateOrder->execute([$order++, (int) $other['id']]);
        }
    }

    $done = true;
}

/**
 * Get all published menu items ordered
 */
function get_menu_items(): array {
    ensure_permanent_menu_items();
    $db = get_db();
    $stmt = $db->query('SELECT * FROM menu_items WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC');
    return $stmt->fetchAll();
}

/**
 * Get a page/post by slug
 */
function get_content_by_slug(string $slug): ?array {
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM content WHERE slug = ? AND status = "published" LIMIT 1');
    $stmt->execute([$slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Get recent blog posts
 */
function get_recent_posts(int $limit = 5): array {
    $db = get_db();
    $stmt = $db->prepare('SELECT id, title, slug, excerpt, created_at 
                          FROM content 
                          WHERE type = "post" AND status = "published" 
                          ORDER BY created_at DESC LIMIT ?');
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Simple search
 */
function search_content(string $query, int $limit = 20): array {
    $db = get_db();
    $q = '%' . $query . '%';
    $stmt = $db->prepare('SELECT id, title, slug, type, excerpt 
                          FROM content 
                          WHERE status = "published" 
                            AND (title LIKE ? OR content LIKE ? OR excerpt LIKE ?)
                          ORDER BY created_at DESC LIMIT ?');
    $stmt->bindValue(1, $q);
    $stmt->bindValue(2, $q);
    $stmt->bindValue(3, $q);
    $stmt->bindValue(4, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * CSRF helpers
 */
function csrf_token(): string {
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? '';
    return !empty($token) && hash_equals($_SESSION[CSRF_TOKEN_NAME] ?? '', $token);
}

/**
 * Site base path taken from SITE_URL.
 * Works at a domain root (''), or in a subfolder (e.g. '/FM-CMS').
 */
function site_base_path(): string {
    $path = (string) parse_url(SITE_URL ?? '', PHP_URL_PATH);
    return $path === '/' ? '' : rtrim($path, '/');
}

/**
 * Build a site URL path that works at the root or in a subfolder.
 */
function url(string $path = ''): string {
    return site_base_path() . '/' . ltrim($path, '/');
}

/**
 * Build a menu link that works at the site root or in a subfolder.
 * Saved menu URLs may contain the old base path; it is removed and added again.
 */
function menu_url(string $url): string {
    $url = trim($url);
    if ($url === '') {
        return url('');
    }
    if ($url[0] === '#' || preg_match('~^(https?:)?//~i', $url) || preg_match('~^(mailto:|tel:)~i', $url)) {
        return $url;
    }
    $base = site_base_path();
    if ($base !== '') {
        if ($url === $base) {
            return $base . '/';
        }
        if (str_starts_with($url, $base . '/')) {
            $url = substr($url, strlen($base));
        }
    }
    return url($url === '/' ? '' : ltrim($url, '/'));
}

/**
 * Build a full URL from the configured site address and a site path.
 */
function absolute_url(string $path = ''): string {
    $origin = '';
    $parts = parse_url(SITE_URL ?? '');
    if (!empty($parts['scheme']) && !empty($parts['host'])) {
        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
    } elseif (!empty($_SERVER['HTTP_HOST'])) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $origin = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
    }
    return rtrim($origin, '/') . url($path);
}

/**
 * Maximum image upload size in bytes (5 MB).
 */
function cms_max_upload_bytes(): int {
    return 5 * 1024 * 1024;
}

/**
 * Add the media.alt_text column on older installations.
 */
function ensure_media_alt_column(): void {
    static $done = false;
    if ($done) {
        return;
    }
    $db = get_db();
    $cols = $db->query('PRAGMA table_info(media)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('alt_text', $cols, true)) {
        $db->exec('ALTER TABLE media ADD COLUMN alt_text TEXT DEFAULT ""');
    }
    $done = true;
}

/**
 * Render page/post content and expand simple shortcodes.
 *
 * [video-ad] shows one 16:9 video ad slot from the client ad server.
 * The slot removes itself when the ad ends, is skipped, or no ad is ready.
 * [recent-posts] shows a list of the newest published posts.
 * [categories] shows a list of categories that hold published content.
 */
function render_content(string $html): string {
    // Lazy-load content images that do not set a loading mode yet.
    $html = preg_replace_callback(
        '/<img\b(?![^>]*\bloading\s*=)([^>]*)>/i',
        static function (array $m): string {
            return '<img loading="lazy"' . $m[1] . '>';
        },
        $html
    ) ?? $html;

    $videoAdSlot = static function (string $tag = 'div'): string {
        $src = e(url('ad-system/serve-ad.php?zone=video&overlay=1'));
        // Inline use needs a span so it stays valid inside <p>; display:block keeps the box layout.
        $display = $tag === 'span' ? 'display:block;' : '';
        return '<' . $tag . ' class="fmads-video-ad-slot" style="' . $display . 'position:relative;width:100%;max-width:854px;aspect-ratio:16/9;margin:20px auto;background:#000;overflow:hidden;">'
            . '<iframe src="' . $src . '" title="Video advertisement" loading="lazy" allow="autoplay; fullscreen" allowfullscreen style="position:absolute;inset:0;width:100%;height:100%;border:0;"></iframe>'
            . '</' . $tag . '>';
    };

    // A shortcode that fills its own paragraph becomes a block, so no <div> sits inside <p>.
    $html = preg_replace_callback(
        '/<p\b[^>]*>\s*\[video-ad\]\s*<\/p>/i',
        static function () use ($videoAdSlot): string {
            return $videoAdSlot();
        },
        $html
    ) ?? $html;

    // An inline shortcode inside text uses a span so the paragraph stays valid HTML.
    $html = preg_replace_callback(
        '/\[video-ad\]/i',
        static function () use ($videoAdSlot): string {
            return $videoAdSlot('span');
        },
        $html
    ) ?? $html;

    $html = preg_replace_callback(
        '/\[recent-posts\]/i',
        static function (): string {
            return render_recent_posts();
        },
        $html
    ) ?? $html;

    return preg_replace_callback(
        '/\[categories\]/i',
        static function (): string {
            return render_categories();
        },
        $html
    ) ?? $html;
}

/**
 * Render the newest published posts as a list.
 */
function render_recent_posts(int $limit = 10): string {
    $posts = get_recent_posts($limit);
    $archiveLink = '<p class="post-archive-link" style="margin-top:12px;"><a href="' . e(url('archive')) . '">Browse posts by month</a> &middot; <a href="' . e(url('feed')) . '">RSS feed</a></p>';
    if (!$posts) {
        return '<p>No published posts yet.</p>' . $archiveLink;
    }

    $html = '<div class="post-list">';
    foreach ($posts as $post) {
        $html .= '<article>';
        $html .= '<h2><a href="' . e(url($post['slug'])) . '">' . e($post['title']) . '</a></h2>';
        $html .= '<p class="post-meta">Post · ' . e(date('F j, Y', strtotime($post['created_at']))) . '</p>';
        if (!empty($post['excerpt'])) {
            $html .= '<p>' . e($post['excerpt']) . '</p>';
        }
        $html .= '</article>';
    }
    $html .= '</div>';
    $html .= $archiveLink;
    return $html;
}

/**
 * Render categories that hold published content as a list.
 */
function render_categories(): string {
    $categories = get_all_categories();
    $shown = 0;
    $html = '<div class="post-list">';
    foreach ($categories as $cat) {
        $count = count_category_content((int) $cat['id']);
        if ($count === 0) {
            continue;
        }
        $shown++;
        $html .= '<article>';
        $html .= '<h2><a href="' . e(url('category/' . $cat['slug'])) . '">' . e($cat['name']) . '</a></h2>';
        $html .= '<p class="post-meta">' . $count . ' item' . ($count === 1 ? '' : 's') . '</p>';
        if (!empty($cat['description'])) {
            $html .= '<p>' . e($cat['description']) . '</p>';
        }
        $html .= '</article>';
    }
    if ($shown === 0) {
        return '<p>No categories yet.</p>';
    }
    return $html . '</div>';
}
/**
 * Redirect helper. Root-relative paths get the site base path added.
 */
function redirect(string $url): void {
    if ($url !== '' && $url[0] === '/' && !str_starts_with($url, '//')) {
        $base = site_base_path();
        if ($base !== '' && $url !== $base && !str_starts_with($url, $base . '/')) {
            $url = $base . $url;
        }
    }
    header('Location: ' . $url);
    exit;
}

/**
 * Flash messages
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * ========== Post archive ==========
 */

/**
 * Months that hold at least one published post. Newest month first.
 */
function get_post_months(): array {
    $db = get_db();
    return $db->query('SELECT strftime("%Y-%m", created_at) AS month, COUNT(*) AS post_count
                       FROM content
                       WHERE type = "post" AND status = "published"
                       GROUP BY month
                       ORDER BY month DESC')->fetchAll();
}

/**
 * Published posts from one month (format YYYY-MM). Newest post first.
 */
function get_posts_by_month(string $month, int $limit = 20, int $offset = 0): array {
    $db = get_db();
    $stmt = $db->prepare('SELECT id, title, slug, excerpt, created_at
                          FROM content
                          WHERE type = "post" AND status = "published"
                            AND strftime("%Y-%m", created_at) = ?
                          ORDER BY created_at DESC LIMIT ? OFFSET ?');
    $stmt->bindValue(1, $month);
    $stmt->bindValue(2, max(1, $limit), PDO::PARAM_INT);
    $stmt->bindValue(3, max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Count published posts in one month (format YYYY-MM).
 */
function count_posts_by_month(string $month): int {
    $db = get_db();
    $stmt = $db->prepare('SELECT COUNT(*) FROM content
                          WHERE type = "post" AND status = "published"
                            AND strftime("%Y-%m", created_at) = ?');
    $stmt->execute([$month]);
    return (int) $stmt->fetchColumn();
}

/**
 * Related published posts for one post. Uses shared categories first,
 * then fills with the newest other posts.
 */
function get_related_posts(int $contentId, int $limit = 4): array {
    $db = get_db();
    $limit = max(1, $limit);
    $rows = [];
    $seen = [$contentId => true];

    $stmt = $db->prepare('SELECT DISTINCT co.id, co.title, co.slug, co.excerpt, co.created_at
                          FROM content co
                          INNER JOIN content_categories cc ON cc.content_id = co.id
                          WHERE co.type = "post" AND co.status = "published" AND co.id <> ?
                            AND cc.category_id IN (SELECT category_id FROM content_categories WHERE content_id = ?)
                          ORDER BY co.created_at DESC LIMIT ?');
    $stmt->bindValue(1, $contentId, PDO::PARAM_INT);
    $stmt->bindValue(2, $contentId, PDO::PARAM_INT);
    $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    $stmt->execute();
    foreach ($stmt->fetchAll() as $row) {
        $id = (int) $row['id'];
        if (!isset($seen[$id])) {
            $seen[$id] = true;
            $rows[] = $row;
        }
    }

    if (count($rows) < $limit) {
        $fill = $db->prepare('SELECT id, title, slug, excerpt, created_at
                              FROM content
                              WHERE type = "post" AND status = "published" AND id <> ?
                              ORDER BY created_at DESC LIMIT ?');
        $fill->bindValue(1, $contentId, PDO::PARAM_INT);
        $fill->bindValue(2, $limit * 2, PDO::PARAM_INT);
        $fill->execute();
        foreach ($fill->fetchAll() as $row) {
            $id = (int) $row['id'];
            if (!isset($seen[$id])) {
                $seen[$id] = true;
                $rows[] = $row;
            }
            if (count($rows) >= $limit) {
                break;
            }
        }
    }

    return array_slice($rows, 0, $limit);
}

/**
 * Create the contact form message log table on older installations.
 */
function ensure_contact_messages_table(): void {
    static $done = false;
    if ($done) {
        return;
    }
    $db = get_db();
    $db->exec('CREATE TABLE IF NOT EXISTS contact_messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL,
        subject TEXT NOT NULL,
        message TEXT NOT NULL,
        ip TEXT DEFAULT "",
        email_sent INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
    $done = true;
}

/**
 * Store an uploaded image in a web-friendly size.
 * Shrinks large images to 1600 px on the long side and re-compresses JPEG, PNG, and WebP.
 * GIF and failed conversions fall back to the original upload.
 */
function cms_store_uploaded_image(string $tmpPath, string $dest, string $mime): bool {
    $max = 1600;
    if ($mime === 'image/gif' || !function_exists('imagecreatefromjpeg')) {
        return @move_uploaded_file($tmpPath, $dest);
    }
    $loaders = [
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png'  => 'imagecreatefrompng',
        'image/webp' => 'imagecreatefromwebp',
    ];
    if (!isset($loaders[$mime])) {
        return @move_uploaded_file($tmpPath, $dest);
    }
    $img = @$loaders[$mime]($tmpPath);
    if (!$img) {
        return @move_uploaded_file($tmpPath, $dest);
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if (max($w, $h) > $max) {
        $scale = $max / max($w, $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $new = imagecreatetruecolor($nw, $nh);
        if ($mime !== 'image/jpeg') {
            imagealphablending($new, false);
            imagesavealpha($new, true);
            $transparent = imagecolorallocatealpha($new, 0, 0, 0, 127);
            imagefilledrectangle($new, 0, 0, $nw, $nh, $transparent);
        }
        imagecopyresampled($new, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $img = $new;
    }
    if ($mime === 'image/jpeg') {
        imageinterlace($img, true);
        $ok = @imagejpeg($img, $dest, 82);
    } elseif ($mime === 'image/png') {
        $ok = @imagepng($img, $dest, 7);
    } else {
        $ok = @imagewebp($img, $dest, 82);
    }
    imagedestroy($img);
    if (!$ok || !is_file($dest) || filesize($dest) === 0) {
        return @move_uploaded_file($tmpPath, $dest);
    }
    return true;
}
/**
 * ========== Categories ==========
 */

/**
 * Get all categories ordered by name
 */
function get_all_categories(): array {
    $db = get_db();
    return $db->query('SELECT * FROM categories ORDER BY name ASC')->fetchAll();
}

/**
 * Get a category by slug
 */
function get_category_by_slug(string $slug): ?array {
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM categories WHERE slug = ? LIMIT 1');
    $stmt->execute([$slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Get categories assigned to a content item
 */
function get_content_categories(int $contentId): array {
    $db = get_db();
    $stmt = $db->prepare('SELECT c.* FROM categories c
                          INNER JOIN content_categories cc ON cc.category_id = c.id
                          WHERE cc.content_id = ?
                          ORDER BY c.name ASC');
    $stmt->execute([$contentId]);
    return $stmt->fetchAll();
}

/**
 * Set categories for a content item (replaces existing)
 */
function set_content_categories(int $contentId, array $categoryIds): void {
    $db = get_db();
    $db->prepare('DELETE FROM content_categories WHERE content_id = ?')->execute([$contentId]);
    $stmt = $db->prepare('INSERT INTO content_categories (content_id, category_id) VALUES (?, ?)');
    foreach ($categoryIds as $catId) {
        $catId = (int)$catId;
        if ($catId > 0) {
            $stmt->execute([$contentId, $catId]);
        }
    }
}

/**
 * Get published content that belongs to a category
 */
function get_content_by_category(int $categoryId, int $limit = 50): array {
    $db = get_db();
    $stmt = $db->prepare('SELECT co.* FROM content co
                          INNER JOIN content_categories cc ON cc.content_id = co.id
                          WHERE cc.category_id = ? AND co.status = "published"
                          ORDER BY co.created_at DESC LIMIT ?');
    $stmt->bindValue(1, $categoryId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Count how many published items are in a category
 */
function count_category_content(int $categoryId): int {
    $db = get_db();
    $stmt = $db->prepare('SELECT COUNT(*) FROM content_categories cc
                          INNER JOIN content co ON co.id = cc.content_id
                          WHERE cc.category_id = ? AND co.status = "published"');
    $stmt->execute([$categoryId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Create the CMS admin audit log table when it is missing.
 */
function cms_ensure_audit_table(): void {
    $db = get_db();
    $db->exec(
        "CREATE TABLE IF NOT EXISTS admin_audit_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_id INTEGER,
            action TEXT NOT NULL,
            details TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )"
    );
}

/**
 * Record one CMS admin action in the audit log.
 */
function cms_audit_log(string $action, string $details = ''): void {
    try {
        cms_ensure_audit_table();
        $db = get_db();
        $stmt = $db->prepare(
            'INSERT INTO admin_audit_log (admin_id, action, details, created_at) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null,
            substr($action, 0, 64),
            substr($details, 0, 1000),
            date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        error_log('CMS audit log failed: ' . $e->getMessage());
    }
}

<?php
/**
 * Family Market CMS - RSS feed for published posts
 * URL: /feed or /feed.xml
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */

if (!file_exists(__DIR__ . '/includes/config.php')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/rss+xml; charset=utf-8');

$siteName = (string) get_setting('site_name', 'FM CMS');
$siteDesc = (string) get_setting('meta_description', '');
$posts = get_recent_posts(20);

function feed_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function feed_cdata(string $value): string {
    return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $value) . ']]>';
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title><?= feed_escape($siteName) ?></title>
    <link><?= feed_escape(absolute_url('')) ?></link>
    <description><?= feed_escape($siteDesc !== '' ? $siteDesc : $siteName) ?></description>
    <language>en-us</language>
    <atom:link href="<?= feed_escape(absolute_url('feed')) ?>" rel="self" type="application/rss+xml"/>
<?php foreach ($posts as $post):
    $link = absolute_url($post['slug']);
    $ts = strtotime((string) $post['created_at']);
    $description = trim((string) ($post['excerpt'] ?? ''));
?>
    <item>
        <title><?= feed_escape((string) $post['title']) ?></title>
        <link><?= feed_escape($link) ?></link>
        <guid isPermaLink="true"><?= feed_escape($link) ?></guid>
        <?php if ($ts !== false): ?><pubDate><?= feed_escape(date(DATE_RSS, $ts)) ?></pubDate><?php endif; ?>
        <description><?= feed_cdata($description) ?></description>
    </item>
<?php endforeach; ?>
</channel>
</rss>

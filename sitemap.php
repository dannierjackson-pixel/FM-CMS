<?php
/**
 * Family Market CMS - XML sitemap
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/xml; charset=utf-8');

$db = get_db();
$urls = [];
$urls[] = ['loc' => absolute_url(''), 'lastmod' => null];

$stmt = $db->query('SELECT slug, updated_at FROM content WHERE status = "published" ORDER BY updated_at DESC');
foreach ($stmt as $row) {
    if ($row['slug'] === 'home') {
        continue;
    }
    $urls[] = ['loc' => absolute_url($row['slug']), 'lastmod' => $row['updated_at'] ?? null];
}

foreach (get_all_categories() as $cat) {
    if (count_category_content((int) $cat['id']) > 0) {
        $urls[] = [
            'loc'     => absolute_url('category/' . $cat['slug']),
            'lastmod' => $cat['created_at'] ?? null,
        ];
    }
}

function sitemap_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url><loc>' . sitemap_escape($u['loc']) . '</loc>';
    if (!empty($u['lastmod'])) {
        $time = strtotime((string) $u['lastmod']);
        if ($time !== false) {
            echo '<lastmod>' . sitemap_escape(date('c', $time)) . '</lastmod>';
        }
    }
    echo "</url>\n";
}
echo "</urlset>\n";

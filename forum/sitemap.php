<?php
declare(strict_types=1);

require __DIR__ . '/app/config.php';
require __DIR__ . '/app/db.php';

header('Content-Type: application/xml; charset=utf-8');

$base = 'https://' . SITE_HOST;

$urls = [
    ['loc' => $base . '/',              'changefreq' => 'weekly',  'priority' => '0.8'],
    ['loc' => $base . '/forum/',        'changefreq' => 'daily',   'priority' => '1.0'],
    ['loc' => $base . '/forum/?r=login','changefreq' => 'monthly', 'priority' => '0.5'],
    ['loc' => $base . '/about/',        'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $base . '/quake/',        'changefreq' => 'monthly', 'priority' => '0.6'],
];

$posts = all("SELECT id, created_at, updated_at FROM posts WHERE status = 'published' ORDER BY id DESC");
foreach ($posts as $p) {
    $urls[] = [
        'loc'        => $base . '/forum/?r=p&id=' . (int)$p['id'],
        'lastmod'    => substr((string)($p['updated_at'] ?? $p['created_at']), 0, 10),
        'changefreq' => 'weekly',
        'priority'    => '0.7',
    ];
}

$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . $e($u['loc']) . "</loc>\n";
    if (!empty($u['lastmod'])) echo '    <lastmod>' . $e($u['lastmod']) . "</lastmod>\n";
    echo '    <changefreq>' . $e($u['changefreq']) . "</changefreq>\n";
    echo '    <priority>' . $e($u['priority']) . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";

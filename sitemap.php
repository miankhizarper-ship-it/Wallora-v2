<?php
declare(strict_types=1);
// XML sitemap: home, explore, the first pages of each category and sample details.

require_once __DIR__ . '/inc/bootstrap.php';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600, stale-while-revalidate=600');

const SITEMAP_CATEGORY_PAGES = 5;
const SITEMAP_MAX_CATEGORIES = 40;

$entries = [];
$add = static function (string $loc, ?string $lastmod = null, string $priority = '0.6', string $changefreq = 'daily') use (&$entries): void {
    $entries[$loc] = [
        'loc' => $loc,
        'lastmod' => $lastmod ?? gmdate('Y-m-d'),
        'priority' => $priority,
        'changefreq' => $changefreq,
    ];
};

$add(absolute_url('index.php'), null, '1.0');
$add(absolute_url('explore.php'), null, '0.9');
$add(absolute_url('explore.php', ['provider' => 'wallpaperaccess']), null, '0.7');

$categoriesResult = api_categories('4kwallpapers');
if ($categoriesResult['ok'] && is_array($categoriesResult['data'])) {
    foreach (array_slice($categoriesResult['data'], 0, SITEMAP_MAX_CATEGORIES) as $category) {
        for ($page = 1; $page <= SITEMAP_CATEGORY_PAGES; $page++) {
            $add(
                absolute_url('explore.php', ['category' => $category['slug'], 'page' => $page > 1 ? $page : null]),
                null,
                $page === 1 ? '0.8' : '0.5',
                'daily'
            );
        }
    }
}

// WallpaperAccess has no category endpoint, so its curated collections are listed.
foreach (WA_COLLECTIONS as $collection) {
    $add(absolute_url('explore.php', ['provider' => 'wallpaperaccess', 'category' => $collection]), null, '0.4', 'weekly');
}

// A handful of detail pages from the cached first page of the main listing.
$listing = api_wallpapers('4kwallpapers', 1);
if ($listing['ok'] && is_array($listing['data'])) {
    foreach (array_slice($listing['data'], 0, 20) as $item) {
        $add(absolute_url(ltrim(details_url($item, '4kwallpapers'), '/')), null, '0.7', 'weekly');
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($entries as $entry): ?>
  <url>
    <loc><?= e($entry['loc']) ?></loc>
    <lastmod><?= e($entry['lastmod']) ?></lastmod>
    <changefreq><?= e($entry['changefreq']) ?></changefreq>
    <priority><?= e($entry['priority']) ?></priority>
  </url>
<?php endforeach; ?>
</urlset>

<?php
declare(strict_types=1);
// 404 page: real HTTP status, helpful suggestions, full shell.

require_once __DIR__ . '/inc/bootstrap.php';

http_response_code(404);

$categories = api_categories('4kwallpapers');
$suggestions = [];
if ($categories['ok'] && is_array($categories['data'])) {
    foreach (array_slice($categories['data'], 0, 6) as $category) {
        $suggestions[] = [
            'label' => (string) $category['name'],
            'href' => url('explore.php', ['category' => $category['slug']]),
        ];
    }
}
if ($suggestions === []) {
    foreach (array_slice(TRENDING_QUERIES, 0, 5) as $term) {
        $suggestions[] = ['label' => $term, 'href' => url('search.php', ['q' => $term])];
    }
}

$page = [
    'title' => 'Page not found',
    'description' => 'That page does not exist. Browse the wallpaper gallery or search for a specific wallpaper instead.',
    'canonical' => site_origin() . '/404',
    'nav' => '',
    'robots' => 'noindex, follow',
];

require __DIR__ . '/inc/partials/head.php';
require __DIR__ . '/inc/partials/header.php';
?>
<main id="main">
  <div class="container section">
    <?= render_view('breadcrumbs', ['crumbs' => [
        ['label' => 'Home', 'href' => url('index.php')],
        ['label' => 'Not found'],
    ]]) ?>
    <h1 class="section__title section__title--lg">404</h1>
    <?= render_view('empty-state', [
        'title' => 'We could not find that page',
        'copy' => 'The link may be out of date, or the wallpaper it pointed to may have been removed from its source.',
        'suggestions' => $suggestions,
        'actions' => [
            ['label' => 'Explore wallpapers', 'href' => url('explore.php'), 'primary' => true],
            ['label' => 'Search', 'href' => url('search.php')],
            ['label' => 'Back to home', 'href' => url('index.php')],
        ],
        'icon' => 'search',
    ]) ?>
  </div>
</main>
<?php require __DIR__ . '/inc/partials/footer.php'; ?>

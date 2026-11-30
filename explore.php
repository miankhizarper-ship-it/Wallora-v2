<?php
declare(strict_types=1);
// Explore page: provider and category filters, pagination, density and shuffle.

require_once __DIR__ . '/inc/bootstrap.php';

$providerInfo = provider_from_request();
$provider = $providerInfo['provider'];
$refresh = input_string('refresh', '') === '1';
$currentPage = input_page();
$categorySlug = sanitize_segment(input_string('category', '', 120));

/* WallpaperAccess is a single-page listing: page is always 1. */
if ($provider === 'wallpaperaccess') {
    $currentPage = 1;
}

$categoriesResult = api_categories($provider, $refresh);
$categories = $categoriesResult['ok'] && is_array($categoriesResult['data']) ? $categoriesResult['data'] : [];
if ($provider === 'wallpaperaccess' && $categories === []) {
    $categories = provider_categories('wallpaperaccess');
}

$activeCategory = null;
foreach ($categories as $category) {
    if (($category['slug'] ?? '') === $categorySlug) {
        $activeCategory = $category;
        break;
    }
}
$categoryName = $activeCategory['name'] ?? ($categorySlug !== '' ? ucwords(str_replace(['-', '_'], ' ', $categorySlug)) : '');

/* -------------------------------------------------------------------------
 * Listing
 * ---------------------------------------------------------------------- */

if ($provider === 'wallpaperaccess') {
    $result = api_wallpapers($provider, 1, $categorySlug, $refresh);
} elseif ($categorySlug !== '') {
    $result = api_category($provider, $categorySlug, $currentPage, $refresh);
} else {
    $result = api_wallpapers($provider, $currentPage, '', $refresh);
}

$items = $result['ok'] && is_array($result['data']) ? $result['data'] : [];
$totalPages = $result['total_pages'];

/**
 * URL builder that keeps provider + category while changing page.
 */
$pageUrl = static function (int $target) use ($provider, $categorySlug): string {
    if ($provider === 'wallpaperaccess') {
        return url('explore.php', ['provider' => $provider, 'category' => $categorySlug]);
    }
    return url('explore.php', [
        'provider' => $provider,
        'category' => $categorySlug,
        'page' => $target > 1 ? $target : null,
    ]);
};

$filterUrl = static function (array $overrides) use ($provider, $categorySlug): string {
    $params = array_merge([
        'provider' => $provider,
        'category' => $categorySlug,
    ], $overrides);
    return url('explore.php', array_filter($params, static fn ($value) => $value !== null && $value !== '' && $value !== 1));
};

$subtitleParts = [];
if ($categoryName !== '') {
    $subtitleParts[] = $categoryName;
}
if ($totalPages !== null && $totalPages > 0) {
    $subtitleParts[] = $totalPages . ' page' . ($totalPages === 1 ? '' : 's');
}
$subtitle = $subtitleParts !== [] ? implode(' · ', $subtitleParts) : 'Every wallpaper the API can list.';

$robots = $currentPage > 5 ? 'noindex, follow' : 'index, follow, max-image-preview:large';

$breadcrumbs = [
    ['label' => 'Home', 'href' => url('index.php')],
];
if ($categoryName !== '') {
    $breadcrumbs[] = ['label' => 'Explore', 'href' => url('explore.php', ['provider' => $provider])];
    $breadcrumbs[] = ['label' => $categoryName];
} else {
    $breadcrumbs[] = ['label' => 'Explore'];
}

$page = [
    'title' => $categoryName !== '' ? $categoryName . ' wallpapers' : 'Explore wallpapers',
    'description' => $categoryName !== ''
        ? 'Browse ' . $categoryName . ' wallpapers from ' . provider_name($provider) . ', page ' . $currentPage . '. Free downloads in every resolution the source offers.'
        : 'Explore the full wallpaper gallery: filter by source, browse categories, and download in any available resolution.',
    'canonical' => absolute_url('explore.php', [
        'provider' => $provider !== DEFAULT_PROVIDER ? $provider : null,
        'category' => $categorySlug !== '' ? $categorySlug : null,
        'page' => $currentPage > 1 ? $currentPage : null,
    ]),
    'og_image' => $items !== [] ? image_url((string) ($items[0]['thumb'] ?? ''), CARD_IMAGE_WIDTH) : '',
    'nav' => 'explore',
    'provider' => $provider,
    'robots' => $robots,
    'scripts' => ['grid.js', 'filters.js'],
    'structured_data' => [[
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => ($categoryName !== '' ? $categoryName : 'All') . ' wallpapers',
        'url' => absolute_url('explore.php'),
    ]],
];

require __DIR__ . '/inc/partials/head.php';
require __DIR__ . '/inc/partials/header.php';
?>
<main id="main">
  <div class="container">
    <?= render_view('breadcrumbs', ['crumbs' => $breadcrumbs]) ?>

    <div class="page-head">
      <h1 class="section__title section__title--lg"><?= e($categoryName !== '' ? $categoryName . ' wallpapers' : 'Explore') ?></h1>
      <p class="page-head__sub"><?= e($subtitle) ?></p>
    </div>

    <?php if ($providerInfo['invalid']): ?>
    <div class="notice notice--info" role="status">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5m0 3v.5"></path></svg>
      <span>Unknown source “<?= e($providerInfo['requested']) ?>”. Showing <?= e(provider_name($provider)) ?> instead.</span>
    </div>
    <?php endif; ?>

    <div class="filters">
      <form class="filters__bar" method="get" action="<?= e(url('explore.php')) ?>" data-filters>
        <input type="hidden" name="provider" value="<?= e($provider) ?>">

        <div class="row gap-2">
          <?php foreach (providers() as $id => $meta): ?>
          <a class="chip<?= $id === $provider ? ' chip--active' : '' ?>"
             href="<?= e(url('explore.php', ['provider' => $id, 'category' => $categorySlug])) ?>"
             <?= $id === $provider ? 'aria-current="true"' : '' ?>><?= e($meta['name']) ?></a>
          <?php endforeach; ?>
        </div>

        <details class="menu" data-category-menu>
          <summary class="menu__trigger" data-menu-trigger aria-expanded="false">
            <span><?= e($categoryName !== '' ? $categoryName : 'All categories') ?></span>
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
          </summary>
          <div class="menu__panel">
            <?php if (count($categories) > 15): ?>
            <label class="visually-hidden" for="category-filter">Filter categories</label>
            <input class="menu__search" id="category-filter" type="search" placeholder="Filter categories…" autocomplete="off" data-menu-search>
            <?php endif; ?>
            <ul class="menu__list">
              <li>
                <a class="menu__item" data-menu-item href="<?= e(url('explore.php', ['provider' => $provider])) ?>"
                   <?= $categorySlug === '' ? 'aria-current="true"' : '' ?>>All categories</a>
              </li>
              <?php foreach ($categories as $category): ?>
              <li>
                <a class="menu__item" data-menu-item
                   href="<?= e(url('explore.php', ['provider' => $provider, 'category' => $category['slug']])) ?>"
                   <?= $category['slug'] === $categorySlug ? 'aria-current="true"' : '' ?>><?= e($category['name']) ?></a>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </details>

        <div class="filters__spacer"></div>

        <div class="row gap-2" role="group" aria-label="Card density">
          <button class="chip" type="button" data-density-option="comfort" aria-pressed="true">Comfort</button>
          <button class="chip" type="button" data-density-option="compact" aria-pressed="false">Compact</button>
        </div>

        <?php if ($provider !== 'wallpaperaccess' && ($totalPages ?? 0) > 1): ?>
        <button class="btn btn--sm" type="button" data-shuffle>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h3l3 3m0 4 3 3h3M4 17h3l10-10h3m0 0-3-3m3 3-3 3"></path></svg>
          Shuffle
        </button>
        <?php endif; ?>

        <?php if ($provider === 'wallpaperaccess'): ?>
        <span class="segmented__note">Single-page collection · no pagination</span>
        <?php endif; ?>
      </form>
    </div>

    <div class="results-meta" aria-live="polite">
      <?php if ($result['ok']): ?>
        <span>Page <strong><?= e((string) ($provider === 'wallpaperaccess' ? 1 : $currentPage)) ?></strong>
          <?php if ($totalPages !== null && $totalPages > 0): ?>of <strong><?= e((string) $totalPages) ?></strong><?php endif; ?>
          · <strong><?= e((string) count($items)) ?></strong> items</span>
        <span class="meta-dot" aria-hidden="true">·</span>
        <span><?= e(provider_name($provider)) ?></span>
      <?php else: ?>
        <span>The listing could not be loaded.</span>
      <?php endif; ?>
    </div>

    <?php if (!$result['ok']): ?>
      <?= render_view('error-state', [
          'message' => (string) ($result['error'] ?? 'The listing could not be loaded.'),
          'status' => (int) ($result['status'] ?? 0),
          'detail' => isset($result['meta']['url']) ? (string) $result['meta']['url'] : null,
          'retryUrl' => $filterUrl(['refresh' => '1']),
      ]) ?>
    <?php elseif ($items === []): ?>
      <?= render_view('empty-state', [
          'title' => $currentPage > 1 ? 'No more wallpapers in this listing' : 'Nothing here yet',
          'copy' => $currentPage > 1
              ? 'This page is past the end of the listing. Head back to page one or pick another category.'
              : 'This listing came back empty. Try another category or the main gallery.',
          'suggestions' => array_map(
              static fn (array $category): array => ['label' => $category['name'], 'href' => url('explore.php', ['provider' => $provider, 'category' => $category['slug']])],
              array_slice($categories, 0, 6)
          ),
          'actions' => array_values(array_filter([
              ['label' => 'Back to page 1', 'href' => $pageUrl(1), 'primary' => true],
              ['label' => 'All categories', 'href' => url('explore.php', ['provider' => $provider])],
          ])),
          'icon' => 'image',
      ]) ?>
    <?php else: ?>
      <?= render_view('grid', [
          'items' => $items,
          'provider' => $provider,
          'page' => $provider === 'wallpaperaccess' ? 1 : $currentPage,
          'totalPages' => $totalPages,
          'ariaLabel' => ($categoryName !== '' ? $categoryName : 'All') . ' wallpapers',
          'loadMore' => false,
          // Density is a client preference: the grid is re-laid out by filters.js
          // from localStorage, so the server always renders the comfortable grid.
          'compact' => false,
          'collection' => $provider === 'wallpaperaccess' ? $categorySlug : '',
          'skeletonCount' => 8,
      ]) ?>

      <?= render_view('pagination', [
          'page' => $provider === 'wallpaperaccess' ? 1 : $currentPage,
          'totalPages' => $provider === 'wallpaperaccess' ? null : $totalPages,
          'pageUrl' => $pageUrl,
      ]) ?>
    <?php endif; ?>
  </div>
</main>
<?php require __DIR__ . '/inc/partials/footer.php'; ?>

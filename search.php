<?php
declare(strict_types=1);
// Search page: results, landing state and the "4KWallpapers only" explanation.

require_once __DIR__ . '/inc/bootstrap.php';

$providerInfo = provider_from_request();
$provider = $providerInfo['provider'];
$query = input_query();
$currentPage = input_page();
$refresh = input_string('refresh', '') === '1';

// Search exists for 4KWallpapers only; force it without erroring the page.
$searchProvider = '4kwallpapers';
$providerWasLocked = $provider !== $searchProvider;
$provider = $searchProvider;

$result = null;
$items = [];
$totalPages = null;

if ($query !== '') {
    $result = api_search($provider, $query, $currentPage, $refresh);
    if ($result['ok'] && is_array($result['data'])) {
        $items = $result['data'];
        $totalPages = $result['total_pages'];
    }
}

$pageUrl = static function (int $target) use ($query, $provider): string {
    return url('search.php', [
        'q' => $query,
        'provider' => $provider !== DEFAULT_PROVIDER ? $provider : null,
        'page' => $target > 1 ? $target : null,
    ]);
};

$hasQuery = $query !== '';
$pageTitle = $hasQuery ? 'Results for “' . $query . '”' : 'Search wallpapers';

$page = [
    'title' => $pageTitle,
    'description' => $hasQuery
        ? 'Wallpaper search results for ' . $query . ' from 4KWallpapers, page ' . $currentPage . '.'
        : 'Search more than a category at a time: type a name, series or mood and WallScape finds matching 4K wallpapers.',
    'canonical' => absolute_url('search.php', $hasQuery ? ['q' => $query, 'page' => $currentPage > 1 ? $currentPage : null] : []),
    'og_image' => $items !== [] ? image_url((string) ($items[0]['thumb'] ?? ''), CARD_IMAGE_WIDTH) : '',
    'nav' => 'search',
    'provider' => $provider,
    'robots' => $hasQuery ? 'noindex, follow' : 'index, follow, max-image-preview:large',
    'search_locked' => true,
    'search_value' => $query,
    'scripts' => ['search.js', 'grid.js'],
];

require __DIR__ . '/inc/partials/head.php';
require __DIR__ . '/inc/partials/header.php';
?>
<main id="main">
  <div class="container">
    <?php if (!$hasQuery): ?>
    <section class="search-landing" aria-labelledby="search-title">
      <h1 class="search-landing__title" id="search-title">Search the gallery</h1>
      <p class="text-muted">Type a name, a series or a mood. Results come from 4KWallpapers, which publishes a searchable index.</p>

      <form class="search search--hero mt-4" role="search" action="<?= e(url('search.php')) ?>" method="get" data-search-form data-search-variant="main">
        <svg class="search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path>
        </svg>
        <label class="visually-hidden" for="search-input">Search wallpapers</label>
        <input class="search__input" id="search-input" type="search" name="q" value=""
               placeholder="Search 4K wallpapers…" autocomplete="off" data-search-input aria-describedby="search-hint">
        <button class="search__clear" type="button" data-search-clear aria-label="Clear search">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
        </button>
        <button class="search__submit" type="submit">Search</button>
        <p class="search__hint" id="search-hint">Press <kbd>/</kbd> anywhere to jump here.</p>
      </form>

      <div class="mt-5" data-recent-searches>
        <h2 class="section__title">Recent searches</h2>
        <p class="text-dim" data-recent-empty hidden>No recent searches yet. Anything you search for shows up here.</p>
        <ul class="recent-list" data-recent-list></ul>
        <button class="btn btn--sm mt-4" type="button" data-recent-clear hidden>Clear recent searches</button>
      </div>

      <div class="mt-5">
        <h2 class="section__title">Trending searches</h2>
        <ul class="chip-row">
          <?php foreach (TRENDING_QUERIES as $term): ?>
          <li><a class="chip" href="<?= e(url('search.php', ['q' => $term])) ?>"><?= e($term) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div class="notice notice--info mt-5" role="note">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5m0 3v.5"></path></svg>
        <span>Search works with 4KWallpapers only. WallpaperAccess collections are browsable from <a href="<?= e(url('explore.php', ['provider' => 'wallpaperaccess'])) ?>">Explore</a>.</span>
      </div>
    </section>
    <?php else: ?>
    <div class="page-head">
      <h1 class="section__title section__title--lg">Results for “<?= e($query) ?>”</h1>
      <p class="page-head__sub">
        <?php if ($result !== null && $result['ok']): ?>
          Page <?= e((string) $currentPage) ?><?php if ($totalPages !== null && $totalPages > 0): ?> of <?= e((string) $totalPages) ?><?php endif; ?>
          · <?= e((string) count($items)) ?> items
        <?php else: ?>
          Search results from 4KWallpapers
        <?php endif; ?>
      </p>

      <form class="search mt-4" role="search" action="<?= e(url('search.php')) ?>" method="get" data-search-form data-search-variant="results">
        <svg class="search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path>
        </svg>
        <label class="visually-hidden" for="results-search-input">Search wallpapers</label>
        <input class="search__input" id="results-search-input" type="search" name="q" value="<?= e($query) ?>"
               placeholder="Search 4K wallpapers…" autocomplete="off" data-search-input>
        <button class="search__clear" type="button" data-search-clear aria-label="Clear search">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
        </button>
        <button class="search__submit" type="submit">Search</button>
      </form>
    </div>

    <?php if ($providerWasLocked): ?>
    <div class="notice notice--info" role="status">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5m0 3v.5"></path></svg>
      <span>Search is only available for 4KWallpapers, so we searched there. WallpaperAccess has no search index.</span>
    </div>
    <?php endif; ?>

    <div class="results-meta" aria-live="polite" data-search-results>
      <?php if ($result !== null && $result['ok']): ?>
        <span><strong><?= e((string) count($items)) ?></strong> items on this page</span>
        <span class="meta-dot" aria-hidden="true">·</span>
        <span>4KWallpapers</span>
        <?php if ($providerWasLocked): ?>
        <span class="badge badge--accent">Source switched</span>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <?php if ($result !== null && !$result['ok']): ?>
      <?= render_view('error-state', [
          'message' => (string) ($result['error'] ?? 'The search could not be completed.'),
          'status' => (int) ($result['status'] ?? 0),
          'detail' => isset($result['meta']['url']) ? (string) $result['meta']['url'] : null,
          'retryUrl' => url('search.php', ['q' => $query, 'refresh' => '1']),
      ]) ?>
    <?php elseif ($items === []): ?>
      <?= render_view('empty-state', [
          'title' => 'No wallpapers matched ' . $query,
          'copy' => 'Try a shorter term, a different spelling, or browse a category instead.',
          'suggestions' => array_map(
              static fn (string $term): array => ['label' => $term, 'href' => url('search.php', ['q' => $term])],
              TRENDING_QUERIES
          ),
          'actions' => [
              ['label' => 'Explore categories', 'href' => url('explore.php'), 'primary' => true],
              ['label' => 'Clear search', 'href' => url('search.php')],
          ],
          'icon' => 'search',
      ]) ?>
    <?php else: ?>
      <?= render_view('grid', [
          'items' => $items,
          'provider' => $provider,
          'page' => $currentPage,
          'totalPages' => $totalPages,
          'ariaLabel' => 'Search results for ' . $query,
          'loadMore' => false,
          'skeletonCount' => 8,
      ]) ?>

      <?= render_view('pagination', [
          'page' => $currentPage,
          'totalPages' => $totalPages,
          'pageUrl' => $pageUrl,
      ]) ?>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<?php require __DIR__ . '/inc/partials/footer.php'; ?>

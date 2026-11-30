<?php
declare(strict_types=1);
// Home page: hero search, trending grid, categories, WallpaperAccess collections.

require_once __DIR__ . '/inc/bootstrap.php';

$providerInfo = provider_from_request();
$provider = $providerInfo['provider'];
$refresh = input_string('refresh', '') === '1';

/* -------------------------------------------------------------------------
 * Data. Each section fails independently so one bad request cannot blank the
 * whole page.
 * ---------------------------------------------------------------------- */

$trending = api_wallpapers('4kwallpapers', 1, '', $refresh);
$trendingItems = $trending['ok'] && is_array($trending['data']) ? array_slice($trending['data'], 0, 12) : [];

$categories = api_categories('4kwallpapers', $refresh);
$categoryItems = $categories['ok'] && is_array($categories['data']) ? $categories['data'] : [];
$categoryCount = count($categoryItems);
$visibleCategories = array_slice($categoryItems, 0, 18);

$collections = [];
foreach (array_slice(WA_COLLECTIONS, 0, 3) as $slug) {
    $listing = api_wallpapers('wallpaperaccess', 1, $slug, $refresh);
    $first = $listing['ok'] && is_array($listing['data']) && $listing['data'] !== [] ? $listing['data'][0] : null;
    $collections[] = [
        'slug' => $slug,
        'label' => ucfirst($slug),
        'image' => $first !== null ? (string) ($first['thumb'] ?? '') : '',
        'count' => $listing['ok'] && is_array($listing['data']) ? count($listing['data']) : 0,
        'ok' => $listing['ok'],
        'error' => $listing['error'],
    ];
}

/* Hero collage: the first three thumbnails, blurred behind the headline. */
$collageItems = array_slice($trendingItems, 0, 3);
$heroImage = $collageItems !== [] ? image_url((string) ($collageItems[0]['thumb'] ?? ''), CARD_IMAGE_WIDTH) : '';
$preload = $collageItems !== [] ? [image_url((string) ($collageItems[0]['thumb'] ?? ''), 160)] : [];

$totalPagesTrending = $trending['total_pages'];

/* -------------------------------------------------------------------------
 * Page metadata
 * ---------------------------------------------------------------------- */

$page = [
    'title' => SITE_NAME,
    'description' => 'Browse 4K, 5K and 8K wallpapers for desktop and mobile. Trending anime, nature, cars, space and minimal wallpapers, free and without an account.',
    'canonical' => absolute_url('index.php'),
    'og_image' => $heroImage,
    'nav' => 'home',
    'provider' => $provider,
    'scripts' => ['grid.js', 'search.js', 'filters.js'],
    'preload' => $preload,
    'structured_data' => [
        [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => SITE_NAME . ' wallpapers',
            'description' => SITE_TAGLINE,
            'url' => absolute_url('index.php'),
        ],
    ],
];

if ($providerInfo['invalid']) {
    $notice = 'We could not find the source "' . $providerInfo['requested'] . '". Showing 4KWallpapers instead.';
}

require __DIR__ . '/inc/partials/head.php';
require __DIR__ . '/inc/partials/header.php';
?>
<main id="main">
  <?php if (isset($notice)): ?>
  <div class="container mt-4">
    <div class="notice" role="status">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5m0 3v.5"></path></svg>
      <span><?= e($notice) ?></span>
    </div>
  </div>
  <?php endif; ?>

  <section class="hero" aria-labelledby="hero-title">
    <?php if ($collageItems !== []): ?>
    <div class="hero__collage" aria-hidden="true">
      <?php foreach ($collageItems as $collage): ?>
      <img src="<?= e(image_url((string) ($collage['thumb'] ?? ''), 160)) ?>" alt="" width="160" height="100" loading="eager" decoding="async">
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="hero__veil" aria-hidden="true"></div>

    <div class="container hero__inner">
      <span class="hero__eyebrow">
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12 3 2.6 5.7 6.2.7-4.6 4.2 1.3 6.1L12 16.8 6.5 19.7l1.3-6.1L3.2 9.4l6.2-.7z"></path></svg>
        Curated wallpaper sources, one clean gallery
      </span>
      <h1 class="hero__title" id="hero-title">Wallpapers that make the screen disappear.</h1>
      <p class="hero__sub"><?= e(SITE_TAGLINE) ?></p>

      <div class="hero__search">
        <form class="search search--hero" role="search" action="<?= e(url('search.php')) ?>" method="get" data-search-form data-search-variant="hero">
          <svg class="search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path>
          </svg>
          <label class="visually-hidden" for="hero-search-input">Search wallpapers</label>
          <input class="search__input" id="hero-search-input" type="search" name="q" value=""
                 placeholder="Search 4K wallpapers…" autocomplete="off" aria-describedby="hero-search-hint"
                 data-search-input>
          <button class="search__clear" type="button" data-search-clear aria-label="Clear search">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
          </button>
          <button class="search__submit" type="submit">Search</button>
          <p class="visually-hidden" id="hero-search-hint">Press the slash key to focus this field. Search covers 4KWallpapers.</p>
        </form>
      </div>

      <ul class="chip-row" aria-label="Trending searches">
        <?php foreach (TRENDING_QUERIES as $term): ?>
        <li><a class="chip" href="<?= e(url('search.php', ['q' => $term])) ?>"><?= e($term) ?></a></li>
        <?php endforeach; ?>
      </ul>

      <ul class="hero__stats">
        <li><strong><?= e((string) max($categoryCount, 0)) ?></strong> categories</li>
        <li><strong>24</strong> wallpapers per page</li>
        <li>cached for <strong><?= e(human_duration(CACHE_TTL)) ?></strong></li>
      </ul>
    </div>
  </section>

  <section class="section" aria-labelledby="trending-title" data-reveal>
    <div class="container">
      <div class="section__head">
        <div>
          <h2 class="section__title" id="trending-title">Trending now</h2>
          <p class="section__sub">Fresh picks from 4KWallpapers, page one of the main listing.</p>
        </div>
        <a class="btn btn--ghost" href="<?= e(url('explore.php')) ?>">View all</a>
      </div>

      <?php if ($trendingItems !== []): ?>
        <?= render_view('grid', [
            'items' => $trendingItems,
            'provider' => '4kwallpapers',
            'page' => 1,
            'totalPages' => $totalPagesTrending,
            'ariaLabel' => 'Trending wallpapers',
            'loadMore' => $totalPagesTrending !== null && $totalPagesTrending > 1,
            'skeletonCount' => 8,
        ]) ?>
      <?php elseif ($trending['ok']): ?>
        <?= render_view('empty-state', [
            'title' => 'No trending wallpapers right now',
            'copy' => 'The listing came back empty. Browse a category or try a search instead.',
            'suggestions' => array_map(
                static fn (string $term): array => ['label' => $term, 'href' => url('search.php', ['q' => $term])],
                TRENDING_QUERIES
            ),
            'actions' => [['label' => 'Explore wallpapers', 'href' => url('explore.php'), 'primary' => true]],
            'icon' => 'image',
        ]) ?>
      <?php else: ?>
        <?= render_view('error-state', [
            'message' => (string) ($trending['error'] ?? 'The listing could not be loaded.'),
            'status' => (int) ($trending['status'] ?? 0),
            'detail' => isset($trending['meta']['url']) ? (string) $trending['meta']['url'] : null,
            'retryUrl' => url('index.php', ['refresh' => '1']),
        ]) ?>
      <?php endif; ?>
    </div>
  </section>

  <section class="section" aria-labelledby="categories-title" data-reveal>
    <div class="container">
      <div class="section__head">
        <div>
          <h2 class="section__title" id="categories-title">Browse by category</h2>
          <p class="section__sub">Every 4KWallpapers category the API publishes.</p>
        </div>
        <a class="btn btn--ghost" href="<?= e(url('explore.php')) ?>">All categories</a>
      </div>

      <?php if ($visibleCategories !== []): ?>
      <ul class="cat-grid">
        <?php foreach ($visibleCategories as $category): ?>
        <li>
          <a class="cat-tile" href="<?= e(url('explore.php', ['provider' => '4kwallpapers', 'category' => $category['slug']])) ?>">
            <span><?= e($category['name']) ?></span>
            <span class="cat-tile__arrow" aria-hidden="true">→</span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
        <?= render_view('empty-state', [
            'title' => 'Categories are unavailable',
            'copy' => 'The category list could not be loaded. You can still browse the main listing or search.',
            'suggestions' => array_map(
                static fn (string $term): array => ['label' => $term, 'href' => url('search.php', ['q' => $term])],
                TRENDING_QUERIES
            ),
            'actions' => [['label' => 'Browse listing', 'href' => url('explore.php'), 'primary' => true]],
            'icon' => 'search',
        ]) ?>
      <?php endif; ?>
    </div>
  </section>

  <section class="section" aria-labelledby="collections-title" data-reveal>
    <div class="container">
      <div class="section__head">
        <div>
          <h2 class="section__title" id="collections-title">Popular collections</h2>
          <p class="section__sub">Curated WallpaperAccess collections, each a single page of picks.</p>
        </div>
      </div>

      <div class="collection-row">
        <?php foreach ($collections as $collection): ?>
        <article class="collection-card">
          <?php if ($collection['image'] !== ''): ?>
          <img class="card__img" src="<?= e(image_url($collection['image'], CARD_IMAGE_WIDTH)) ?>"
               alt="" width="480" height="300" loading="lazy" decoding="async"
               data-fallback="<?= e(url('assets/img/placeholder.svg')) ?>">
          <?php endif; ?>
          <span class="badge badge--provider badge--wa">WallpaperAccess</span>
          <h3 class="collection-card__title"><?= e($collection['label']) ?> wallpapers</h3>
          <p class="collection-card__copy">
            <?php if ($collection['ok']): ?>
              <?= e((string) $collection['count']) ?> wallpapers on the first page of this collection.
            <?php else: ?>
              This collection could not be loaded right now.
            <?php endif; ?>
          </p>
          <a class="btn btn--sm collection-card__link"
             href="<?= e(url('explore.php', ['provider' => 'wallpaperaccess', 'category' => $collection['slug']])) ?>">
            Open collection
          </a>
        </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="section" data-reveal>
    <div class="container">
      <div class="cta-band">
        <h2 class="cta-band__title">Looking for something specific?</h2>
        <p class="cta-band__copy">Search across every 4KWallpapers category, or narrow the gallery down by category and page.</p>
        <div class="cta-band__actions">
          <form class="search" role="search" action="<?= e(url('search.php')) ?>" method="get" data-search-form data-search-variant="cta">
            <svg class="search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path>
            </svg>
            <label class="visually-hidden" for="cta-search-input">Search wallpapers</label>
            <input class="search__input" id="cta-search-input" type="search" name="q" placeholder="Try “naruto” or “mountains”"
                   autocomplete="off" data-search-input>
            <button class="search__clear" type="button" data-search-clear aria-label="Clear search">
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
            </button>
          </form>
          <a class="btn" href="<?= e(url('explore.php')) ?>">Explore the gallery</a>
        </div>
      </div>
    </div>
  </section>
</main>
<?php require __DIR__ . '/inc/partials/footer.php'; ?>

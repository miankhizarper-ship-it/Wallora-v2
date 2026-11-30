<?php
declare(strict_types=1);
// Site header: brand, primary nav, provider switch, compact search, drawer.

/** @var array<string,mixed> $page */
$activeNav = (string) ($page['nav'] ?? '');
$activeProvider = (string) ($page['provider'] ?? DEFAULT_PROVIDER);
$searchLocked = (bool) ($page['search_locked'] ?? false);
$compactQuery = (string) ($page['search_value'] ?? '');
$navItems = [
    'home' => ['label' => 'Home', 'href' => url('index.php')],
    'explore' => ['label' => 'Explore', 'href' => url('explore.php')],
    'search' => ['label' => 'Search', 'href' => url('search.php')],
];

/** Renders the provider switch markup; used in the header and the drawer. */
$renderProviderSwitch = static function (string $variant) use ($activeProvider, $searchLocked): string {
    $options = '';
    foreach (providers() as $id => $provider) {
        $isActive = $id === $activeProvider;
        $isDisabled = $searchLocked && $id !== DEFAULT_PROVIDER;
        $label = $provider['name'];
        $attributes = ' role="button" tabindex="0" data-provider="' . e($id) . '"'
            . ' aria-pressed="' . ($isActive ? 'true' : 'false') . '"';
        if ($isDisabled) {
            $attributes .= ' aria-disabled="true"';
        } else {
            $attributes .= ' href="' . e(url('explore.php', ['provider' => $id])) . '"';
        }
        $options .= '<a class="segmented__option" ' . ltrim($attributes) . '>' . e($label) . '</a>';
    }
    $note = $searchLocked
        ? 'Search is available with 4KWallpapers only'
        : 'WallpaperAccess has no search';
    return '<div class="segmented" data-segmented data-provider-switch="' . e($variant) . '" data-current="' . e($activeProvider) . '"'
        . ($searchLocked ? ' data-disabled="true"' : '') . '>'
        . '<span class="segmented__indicator" data-segmented-indicator aria-hidden="true"></span>'
        . $options
        . '</div>'
        . '<span class="segmented__note">' . e($note) . '</span>';
};
?>
<header class="site-header" data-site-header>
  <div class="container site-header__inner">
    <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="<?= e(SITE_NAME) ?> home">
      <svg class="brand__glyph" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
        <rect x="1" y="1" width="13" height="13" rx="3" fill="currentColor" opacity=".95"></rect>
        <rect x="18" y="1" width="13" height="13" rx="3" fill="currentColor" opacity=".55"></rect>
        <rect x="1" y="18" width="13" height="13" rx="3" fill="currentColor" opacity=".55"></rect>
        <rect x="18" y="18" width="13" height="13" rx="3" fill="currentColor" opacity=".95"></rect>
      </svg>
      <span><?= e(SITE_NAME) ?></span>
    </a>

    <nav class="site-nav" aria-label="Primary">
      <?php foreach ($navItems as $key => $item): ?>
      <a class="site-nav__link" href="<?= e($item['href']) ?>"<?= $activeNav === $key ? ' aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="header-search">
      <form class="search" role="search" action="<?= e(url('search.php')) ?>" method="get" data-search-form data-search-variant="compact">
        <svg class="search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
          <circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path>
        </svg>
        <label class="visually-hidden" for="header-search-input">Search wallpapers</label>
        <input class="search__input" id="header-search-input" type="search" name="q" value="<?= e($compactQuery) ?>"
               placeholder="Search 4K wallpapers…" autocomplete="off"
               data-search-input aria-describedby="header-search-hint">
        <button class="search__clear" type="button" data-search-clear aria-label="Clear search">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
        </button>
        <p class="visually-hidden" id="header-search-hint">Press slash to focus the search field.</p>
      </form>
    </div>

    <div class="site-header__tools">
      <?php if (ENABLE_PROVIDER_SWITCH): ?>
      <div class="header-source">
        <?= $renderProviderSwitch('header') ?>
      </div>
      <?php endif; ?>
      <button class="icon-btn" type="button" data-theme-toggle aria-label="Switch to light theme" aria-pressed="false">
        <svg data-theme-icon="dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
          <path d="M21 12.8A8.5 8.5 0 1 1 11.2 3a6.6 6.6 0 0 0 9.8 9.8Z"></path>
        </svg>
        <svg data-theme-icon="light" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" hidden>
          <circle cx="12" cy="12" r="4"></circle>
          <path d="M12 2v2m0 16v2M2 12h2m16 0h2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M19.1 4.9l-1.4 1.4M6.3 17.7l-1.4 1.4"></path>
        </svg>
      </button>
      <button class="icon-btn" type="button" data-drawer-open aria-expanded="false" aria-controls="site-drawer" aria-label="Open menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
          <path d="M4 7h16M4 12h16M4 17h16"></path>
        </svg>
      </button>
    </div>
  </div>
</header>

<div class="drawer" id="site-drawer" data-drawer data-open="false" role="dialog" aria-modal="true" aria-label="Site menu">
  <div class="drawer__panel">
    <div class="drawer__head">
      <a class="brand" href="<?= e(url('index.php')) ?>">
        <svg class="brand__glyph" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
          <rect x="1" y="1" width="13" height="13" rx="3" fill="currentColor"></rect>
          <rect x="18" y="1" width="13" height="13" rx="3" fill="currentColor" opacity=".55"></rect>
          <rect x="1" y="18" width="13" height="13" rx="3" fill="currentColor" opacity=".55"></rect>
          <rect x="18" y="18" width="13" height="13" rx="3" fill="currentColor"></rect>
        </svg>
        <span><?= e(SITE_NAME) ?></span>
      </a>
      <button class="icon-btn" type="button" data-drawer-close aria-label="Close menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
      </button>
    </div>

    <nav class="drawer__nav" aria-label="Mobile">
      <?php foreach ($navItems as $key => $item): ?>
      <a class="drawer__link" href="<?= e($item['href']) ?>"<?= $activeNav === $key ? ' aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if (ENABLE_PROVIDER_SWITCH): ?>
    <div class="drawer__section-label">Source</div>
    <div class="row gap-2"><?= $renderProviderSwitch('drawer') ?></div>
    <?php else: ?>
    <div class="drawer__section-label">Sources</div>
    <p class="text-dim">4KWallpapers powers search and downloads. WallpaperAccess collections open from Explore.</p>
    <?php endif; ?>
  </div>
</div>

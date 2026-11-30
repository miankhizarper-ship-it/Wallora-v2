<?php
declare(strict_types=1);
// Grid wrapper: server-rendered cards plus the data the JS layer needs.

/**
 * @var array      $items
 * @var string     $provider
 * @var int        $page
 * @var int|null   $totalPages
 * @var string|null $collection
 * @var bool       $compact
 * @var string     $ariaLabel
 * @var bool       $loadMore    render the Load more fallback button
 * @var int        $skeletonCount
 */
$items = is_array($items ?? null) ? $items : [];
$provider = (string) ($provider ?? DEFAULT_PROVIDER);
$page = (int) ($page ?? 1);
$totalPages = $totalPages ?? null;
$collection = isset($collection) && is_string($collection) ? $collection : '';
$compact = (bool) ($compact ?? false);
$ariaLabel = (string) ($ariaLabel ?? 'Wallpapers');
$loadMore = (bool) ($loadMore ?? false);
$skeletonCount = (int) ($skeletonCount ?? 8);

$hasMore = false;
if ($totalPages !== null && $totalPages > 0) {
    $hasMore = $page < $totalPages;
} elseif ($items !== []) {
    // Providers without X-Total-Pages are single-page listings.
    $hasMore = false;
}
$classes = 'grid' . ($compact ? ' grid--compact' : '');
?>
<ul class="<?= e($classes) ?>"
    data-grid
    data-provider="<?= e($provider) ?>"
    data-page="<?= e((string) $page) ?>"
    data-total-pages="<?= e($totalPages !== null ? (string) $totalPages : '0') ?>"
    data-has-more="<?= $hasMore ? 'true' : 'false' ?>"
    data-collection="<?= e($collection) ?>"
    aria-label="<?= e($ariaLabel) ?>"
    aria-busy="false">
  <?php foreach ($items as $index => $item): ?>
  <li class="grid__item">
    <?= render_view('wallpaper-card', [
        'item' => $item,
        'provider' => $provider,
        'index' => (int) $index,
        'compact' => $compact,
        'collection' => $collection !== '' ? $collection : null,
    ]) ?>
  </li>
  <?php endforeach; ?>
</ul>

<div class="grid-status" data-grid-status aria-live="polite" hidden></div>

<?php if ($loadMore && $hasMore): ?>
<div class="grid-status" data-grid-controls>
  <button class="btn" type="button" data-load-more>Load more wallpapers</button>
  <span class="text-dim">Page <span data-current-page><?= e((string) $page) ?></span> of <span data-total-pages-label><?= e((string) $totalPages) ?></span></span>
</div>
<?php endif; ?>

<div class="grid-end" data-grid-end hidden>You&rsquo;ve reached the end of this listing.</div>

<template data-skeleton-template>
  <?php for ($i = 0; $i < $skeletonCount; $i++): ?>
  <li class="grid__item" aria-hidden="true">
    <div class="skeleton-card">
      <div class="skeleton skeleton-card__media"></div>
      <div class="skeleton skeleton-card__line"></div>
      <div class="skeleton skeleton-card__line skeleton-card__line--short"></div>
    </div>
  </li>
  <?php endfor; ?>
</template>

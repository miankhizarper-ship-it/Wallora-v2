<?php
declare(strict_types=1);
// Single wallpaper card. The whole card is one link for accessible names.

/**
 * Expected variables (rendered through render_view):
 * @var array  $item            normalised wallpaper row
 * @var string $provider        provider id
 * @var int    $index           0-based position in the grid
 * @var bool   $compact         hide the text body
 * @var string|null $collection collection slug for WallpaperAccess links
 */
$item = $item ?? [];
$provider = $provider ?? DEFAULT_PROVIDER;
$index = isset($index) ? (int) $index : 0;
$compact = (bool) ($compact ?? false);
$collection = isset($collection) && is_string($collection) ? $collection : null;

$title = trim((string) ($item['title'] ?? ''));
$id = (string) ($item['id'] ?? '');
$resolution = isset($item['resolution']) && is_string($item['resolution']) ? $item['resolution'] : '';
$providerName = provider_name($provider);
$displayTitle = $title !== '' ? $title : 'Wallpaper ' . ($id !== '' ? $id : 'untitled');
$altText = $title !== '' ? $title : 'Wallpaper by ' . $providerName;
$labelParts = [$displayTitle];
$resolutionLabel = resolution_label($resolution);
if ($resolutionLabel !== '') {
    $labelParts[] = $resolutionLabel;
}
$ariaLabel = implode(', ', $labelParts);
$href = details_url($item, $provider, $collection);
$thumbUrl = image_url((string) ($item['thumb'] ?? ''), CARD_IMAGE_WIDTH);
$isPriority = $index < 4;
$classes = 'card' . ($compact ? ' card--compact' : '');
?>
<article class="<?= e($classes) ?>">
  <a class="card__link" href="<?= e($href) ?>" aria-label="<?= e($ariaLabel) ?>" data-card-link>
    <span class="card__media">
      <img class="card__img"
           src="<?= e($thumbUrl) ?>"
           alt="<?= e($altText) ?>"
           width="480" height="300"
           <?= $isPriority ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"' ?>
           decoding="async"
           data-card-image
           data-fallback="<?= e(url('assets/img/placeholder.svg')) ?>">
      <span class="card__view" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 12V5a1 1 0 0 1 1-1h7M20 12v7a1 1 0 0 1-1 1h-7M14 4h6v6M10 20H4v-6"></path></svg>
      </span>
    </span>
    <span class="card__body">
      <span class="card__title"><?= e($displayTitle) ?></span>
      <span class="card__meta">
        <span class="badge badge--provider<?= $provider === 'wallpaperaccess' ? ' badge--wa' : '' ?>"><?= e($providerName) ?></span>
        <?php if ($resolutionLabel !== ''): ?>
        <span class="nowrap"><?= e($resolutionLabel) ?></span>
        <?php endif; ?>
        <?php if ($id !== ''): ?>
        <span class="card__id nowrap">#<?= e($id) ?></span>
        <?php endif; ?>
      </span>
    </span>
  </a>
</article>

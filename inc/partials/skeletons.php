<?php
declare(strict_types=1);
// Skeleton markup: card grid, detail page and list rows (no layout shift).

/** @var int $count */
$count = isset($count) ? max(1, (int) $count) : 8;
/** @var string $variant  grid|detail|list */
$variant = isset($variant) ? (string) $variant : 'grid';
$variant = in_array($variant, ['grid', 'items', 'detail', 'list'], true) ? $variant : 'grid';
?>
<?php if ($variant === 'items'): ?>
<?php for ($i = 0; $i < $count; $i++): ?>
  <li class="grid__item" aria-hidden="true">
    <div class="skeleton-card">
      <div class="skeleton skeleton-card__media"></div>
      <div class="skeleton skeleton-card__line"></div>
      <div class="skeleton skeleton-card__line skeleton-card__line--short"></div>
    </div>
  </li>
<?php endfor; ?>
<?php elseif ($variant === 'grid'): ?>
<ul class="grid" aria-hidden="true" data-skeleton-grid>
  <?php for ($i = 0; $i < $count; $i++): ?>
  <li class="grid__item">
    <div class="skeleton-card">
      <div class="skeleton skeleton-card__media"></div>
      <div class="skeleton skeleton-card__line"></div>
      <div class="skeleton skeleton-card__line skeleton-card__line--short"></div>
    </div>
  </li>
  <?php endfor; ?>
</ul>
<?php elseif ($variant === 'detail'): ?>
<div class="detail-layout" aria-hidden="true" data-skeleton-detail>
  <div class="stack">
    <div class="skeleton skeleton-stage"></div>
    <div class="skeleton skeleton-card__line"></div>
    <div class="skeleton skeleton-card__line skeleton-card__line--short"></div>
  </div>
  <div class="panel">
    <div class="skeleton skeleton-card__line"></div>
    <div class="skeleton skeleton-card__line skeleton-card__line--short"></div>
    <div class="skeleton skeleton-card__line"></div>
    <div class="skeleton skeleton-card__line skeleton-card__line--short"></div>
  </div>
</div>
<?php else: ?>
<div class="stack" aria-hidden="true" data-skeleton-list>
  <?php for ($i = 0; $i < $count; $i++): ?>
  <div class="skeleton-row">
    <div class="skeleton skeleton-row__thumb"></div>
    <div class="skeleton skeleton-card__line skeleton-card__line--grow"></div>
  </div>
  <?php endfor; ?>
</div>
<?php endif; ?>

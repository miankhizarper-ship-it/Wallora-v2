<?php
declare(strict_types=1);
// Empty state: never a dead end, always offers suggestions.

/**
 * @var string $title
 * @var string $copy
 * @var array<int, array{label:string, href:string}> $suggestions
 * @var array<int, array{label:string, href:string}> $actions
 * @var string $icon
 */
$title = (string) ($title ?? 'Nothing here yet');
$copy = (string) ($copy ?? 'Try a different filter or start from the home page.');
$suggestions = is_array($suggestions ?? null) ? $suggestions : [];
$actions = is_array($actions ?? null) ? $actions : [];
/** @var string $icon */
$icon = isset($icon) ? (string) $icon : 'search';
?>
<div class="state">
  <span class="state__icon" aria-hidden="true">
    <?php if ($icon === 'image'): ?>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="3"></rect><path d="m7 16 4-4 3 3 2-2 3 3"></path><circle cx="9" cy="9" r="1.4"></circle></svg>
    <?php else: ?>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
    <?php endif; ?>
  </span>
  <h2 class="state__title"><?= e($title) ?></h2>
  <p class="state__copy"><?= e($copy) ?></p>

  <?php if ($suggestions !== []): ?>
  <ul class="empty-suggestions">
    <?php foreach ($suggestions as $suggestion): ?>
    <li><a class="chip" href="<?= e($suggestion['href']) ?>"><?= e($suggestion['label']) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <?php if ($actions !== []): ?>
  <div class="state__actions">
    <?php foreach ($actions as $action): ?>
    <a class="btn<?= !empty($action['primary']) ? ' btn--primary' : '' ?>" href="<?= e($action['href']) ?>"><?= e($action['label']) ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php
declare(strict_types=1);
// Numbered pagination with ellipses; hidden when there is a single page.

/**
 * @var int      $page
 * @var int|null $totalPages
 * @var callable $pageUrl   fn(int $page): string
 */
$page = (int) ($page ?? 1);
$totalPages = $totalPages ?? null;
$pageUrl = $pageUrl ?? null;

if ($totalPages === null || $totalPages <= 1 || !is_callable($pageUrl)) {
    return;
}
$totalPages = min($totalPages, MAX_PAGE);
$page = max(1, min($page, $totalPages));

/**
 * Page numbers with a 1 … 4 5 6 … 78 window.
 *
 * @return array<int, int|string>
 */
$buildWindow = static function (int $current, int $total): array {
    if ($total <= 7) {
        return range(1, $total);
    }
    $pages = [1];
    $start = max(2, $current - 1);
    $end = min($total - 1, $current + 1);
    if ($start > 2) {
        $pages[] = '…';
    }
    for ($i = $start; $i <= $end; $i++) {
        $pages[] = $i;
    }
    if ($end < $total - 1) {
        $pages[] = '…';
    }
    $pages[] = $total;
    return $pages;
};

$window = $buildWindow($page, $totalPages);
?>
<nav class="pagination" aria-label="Pagination">
  <?php if ($page > 1): ?>
  <a class="pagination__link" href="<?= e($pageUrl($page - 1)) ?>" rel="prev">
    <span aria-hidden="true">←</span><span class="nowrap">Prev</span>
  </a>
  <?php else: ?>
  <span class="pagination__link" aria-disabled="true" aria-hidden="true">←</span>
  <?php endif; ?>

  <?php foreach ($window as $entry): ?>
    <?php if ($entry === '…'): ?>
    <span class="pagination__gap" aria-hidden="true">…</span>
    <?php elseif ((int) $entry === $page): ?>
    <a class="pagination__link" href="<?= e($pageUrl((int) $entry)) ?>" aria-current="page"><?= e((string) $entry) ?></a>
    <?php else: ?>
    <a class="pagination__link" href="<?= e($pageUrl((int) $entry)) ?>"><?= e((string) $entry) ?></a>
    <?php endif; ?>
  <?php endforeach; ?>

  <?php if ($page < $totalPages): ?>
  <a class="pagination__link" href="<?= e($pageUrl($page + 1)) ?>" rel="next">
    <span class="nowrap">Next</span><span aria-hidden="true">→</span>
  </a>
  <?php else: ?>
  <span class="pagination__link" aria-disabled="true" aria-hidden="true">→</span>
  <?php endif; ?>

  <p class="pagination__summary" aria-live="polite">Page <?= e((string) $page) ?> of <?= e((string) $totalPages) ?></p>
</nav>

<?php
declare(strict_types=1);
// Breadcrumbs plus their BreadcrumbList JSON-LD.

/** @var array<int, array{label:string, href?:string}> $crumbs */
$crumbs = is_array($crumbs ?? null) ? $crumbs : [];

/** @var bool $withJsonLd */
$withJsonLd = (bool) ($withJsonLd ?? true);

if ($crumbs === []) {
    return;
}

$items = [];
foreach ($crumbs as $position => $crumb) {
    $entry = [
        '@type' => 'ListItem',
        'position' => $position + 1,
        'name' => (string) $crumb['label'],
    ];
    if (!empty($crumb['href'])) {
        $entry['item'] = str_starts_with((string) $crumb['href'], 'http')
            ? (string) $crumb['href']
            : site_origin() . (string) $crumb['href'];
    }
    $items[] = $entry;
}
?>
<nav aria-label="Breadcrumb">
  <ol class="breadcrumbs">
    <?php foreach ($crumbs as $index => $crumb): ?>
      <?php $isLast = $index === count($crumbs) - 1; ?>
      <li class="breadcrumbs__item">
        <?php if (!empty($crumb['href']) && !$isLast): ?>
        <a href="<?= e((string) $crumb['href']) ?>"><?= e((string) $crumb['label']) ?></a>
        <?php else: ?>
        <span<?= $isLast ? ' aria-current="page"' : '' ?>><?= e((string) $crumb['label']) ?></span>
        <?php endif; ?>
      </li>
      <?php if (!$isLast): ?>
      <li class="breadcrumbs__sep" aria-hidden="true">/</li>
      <?php endif; ?>
    <?php endforeach; ?>
  </ol>
</nav>
<?php if ($withJsonLd && $items !== []): ?>
<script type="application/ld+json" nonce="<?= e(csp_nonce()) ?>"><?= json_ld((string) json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => $items,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></script>
<?php endif; ?>

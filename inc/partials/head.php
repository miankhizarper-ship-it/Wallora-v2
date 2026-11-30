<?php
declare(strict_types=1);
// <head> block: meta, Open Graph, JSON-LD, preconnects and the stylesheet.

/** @var array<string,mixed> $page */
$metaTitle = (string) ($page['title'] ?? SITE_NAME);
$fullTitle = $metaTitle === SITE_NAME ? SITE_NAME . ' · Wallpapers for every screen' : $metaTitle . ' · ' . SITE_NAME;
$metaDescription = truncate((string) ($page['description'] ?? SITE_TAGLINE), 170);
$metaCanonical = (string) ($page['canonical'] ?? canonical_url());
$metaRobots = (string) ($page['robots'] ?? 'index, follow, max-image-preview:large');
$ogImage = (string) ($page['og_image'] ?? '');
if ($ogImage === '') {
    $ogImage = absolute_url('assets/img/og-default.jpg');
} elseif (!str_starts_with($ogImage, 'http')) {
    $ogImage = absolute_url(ltrim($ogImage, '/'));
}
$activeNav = (string) ($page['nav'] ?? '');
$bodyClass = (string) ($page['body_class'] ?? '');
$structured = $page['structured_data'] ?? [];
$apiHost = (string) parse_url(API_BASE, PHP_URL_HOST);
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($fullTitle) ?></title>
  <meta name="description" content="<?= e($metaDescription) ?>">
  <link rel="canonical" href="<?= e($metaCanonical) ?>">
  <meta name="robots" content="<?= e($metaRobots) ?>">
  <meta name="theme-color" content="#0a0b0f" media="(prefers-color-scheme: dark)">
  <meta name="theme-color" content="#f6f7fb" media="(prefers-color-scheme: light)">
  <meta name="color-scheme" content="dark light">

  <meta property="og:site_name" content="<?= e(SITE_NAME) ?>">
  <meta property="og:type" content="<?= e((string) ($page['og_type'] ?? 'website')) ?>">
  <meta property="og:title" content="<?= e($fullTitle) ?>">
  <meta property="og:description" content="<?= e($metaDescription) ?>">
  <meta property="og:url" content="<?= e($metaCanonical) ?>">
  <meta property="og:image" content="<?= e($ogImage) ?>">
  <meta property="og:image:alt" content="<?= e($metaTitle) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($fullTitle) ?>">
  <meta name="twitter:description" content="<?= e($metaDescription) ?>">
  <meta name="twitter:image" content="<?= e($ogImage) ?>">

  <link rel="preconnect" href="<?= e(API_BASE) ?>" crossorigin>
  <link rel="dns-prefetch" href="//<?= e($apiHost) ?>">
  <link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="apple-touch-icon" href="<?= e(url('assets/img/logo.svg')) ?>">
  <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <?php foreach (($page['preload'] ?? []) as $preloadUrl): ?>
  <link rel="preload" as="image" href="<?= e((string) $preloadUrl) ?>" fetchpriority="high">
  <?php endforeach; ?>

  <script nonce="<?= e(csp_nonce()) ?>">
    /* Apply the stored theme before first paint so there is no flash. */
    (function () {
      try {
        var stored = localStorage.getItem('wallscape:theme');
        var prefersLight = window.matchMedia('(prefers-color-scheme: light)').matches;
        var theme = stored === 'light' || stored === 'dark' ? stored : (prefersLight ? 'light' : 'dark');
        document.documentElement.setAttribute('data-theme', theme);
      } catch (error) {
        document.documentElement.setAttribute('data-theme', 'dark');
      }
    })();
  </script>

  <?php
  $websiteData = [
      '@context' => 'https://schema.org',
      '@type' => 'WebSite',
      'name' => SITE_NAME,
      'url' => site_origin() . '/',
      'description' => SITE_TAGLINE,
      'potentialAction' => [
          '@type' => 'SearchAction',
          'target' => [
              '@type' => 'EntryPoint',
              'urlTemplate' => absolute_url('search.php', ['q' => '{search_term_string}']),
          ],
          'query-input' => 'required name=search_term_string',
      ],
  ];
  $structured = array_merge([$websiteData], is_array($structured) ? $structured : []);
  foreach ($structured as $block) {
      $encoded = json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      if ($encoded === false) {
          continue;
      }
      echo '  <script type="application/ld+json" nonce="' . e(csp_nonce()) . '">' . json_ld($encoded) . '</script>' . PHP_EOL;
  }
  ?>
</head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?> data-base="<?= e(rtrim(url(''), '/')) ?>">
  <a class="skip-link" href="#main">Skip to content</a>
  <div class="toasts" id="toasts" role="status" aria-live="polite" aria-atomic="false"></div>

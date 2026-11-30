<?php
declare(strict_types=1);
// Details page: full resolution downloads (4K) or collection context (WA).

require_once __DIR__ . '/inc/bootstrap.php';

$providerInfo = provider_from_request();
$provider = $providerInfo['provider'];
$refresh = input_string('refresh', '') === '1';

$category = sanitize_segment(input_string('category', '', 120));
$slug = sanitize_segment(input_string('slug', '', 120));
$collection = sanitize_segment(input_string('collection', '', 120));
$id = sanitize_segment(input_string('id', '', 64));

$details = null;
$errorStatus = 0;
$errorMessage = '';
$errorDetail = null;
$listItem = null;

/* -------------------------------------------------------------------------
 * Resolve the wallpaper for each provider's contract.
 * ---------------------------------------------------------------------- */

if ($provider === 'wallpaperaccess') {
    if ($collection === '' || $id === '') {
        $errorStatus = 404;
        $errorMessage = 'That wallpaper link is incomplete. Open the collection and pick a wallpaper again.';
    } else {
        $listing = api_wallpapers('wallpaperaccess', 1, $collection, $refresh);
        if (!$listing['ok']) {
            $errorStatus = (int) $listing['status'];
            $errorMessage = (string) ($listing['error'] ?? 'The collection could not be loaded.');
            $errorDetail = isset($listing['meta']['url']) ? (string) $listing['meta']['url'] : null;
        } else {
            foreach ($listing['data'] as $candidate) {
                if ((string) ($candidate['id'] ?? '') === $id) {
                    $listItem = $candidate;
                    break;
                }
            }
            if ($listItem === null) {
                $errorStatus = 404;
                $errorMessage = 'That wallpaper is no longer part of the ' . $collection . ' collection.';
            } else {
                // Collection-level data: the details endpoint takes the slug 'x'.
                $collectionDetails = api_details('wallpaperaccess', 'x', $collection, $refresh);
                $collectionData = $collectionDetails['ok'] ? $collectionDetails['data'] : null;
                $details = [
                    'id' => $id,
                    'title' => (string) ($listItem['title'] ?? ''),
                    'description' => (string) ($collectionData['description'] ?? ''),
                    'download_links' => [[
                        'resolution' => (string) ($listItem['resolution'] ?? ''),
                        'url' => card_origin_url($listItem, 'wallpaperaccess'),
                    ]],
                    'tags' => [],
                    'image' => (string) ($listItem['thumb'] ?? ''),
                    'resolution' => (string) ($listItem['resolution'] ?? ''),
                    'page_url' => (string) ($collectionData['page_url'] ?? ''),
                    'provider' => 'wallpaperaccess',
                    'collection' => $collection,
                    'collection_title' => (string) ($collectionData['title'] ?? ucfirst($collection) . ' wallpapers'),
                    'collection_description' => (string) ($collectionData['description'] ?? ''),
                ];
            }
        }
    }
} else {
    if ($category === '' || $slug === '') {
        $errorStatus = 404;
        $errorMessage = 'That wallpaper link is incomplete. Browse the gallery to pick another one.';
    } else {
        $result = api_details($provider, $category, $slug, $refresh);
        if (!$result['ok']) {
            $errorStatus = (int) ($result['status'] ?: 502);
            $errorMessage = (string) ($result['error'] ?? 'The wallpaper could not be loaded.');
            $errorDetail = isset($result['meta']['url']) ? (string) $result['meta']['url'] : null;
        } else {
            $details = $result['data'];
            $details['category'] = $category;
            $details['slug'] = $slug;
        }
    }
}

/* -------------------------------------------------------------------------
 * 404 / error states still render the full page shell.
 * ---------------------------------------------------------------------- */

if ($details === null) {
    $isNotFound = $errorStatus === 404;
    http_response_code($isNotFound ? 404 : ($errorStatus >= 400 ? $errorStatus : 502));

    $page = [
        'title' => $isNotFound ? 'Wallpaper not found' : 'Wallpaper could not be loaded',
        'description' => $errorMessage !== '' ? $errorMessage : 'This wallpaper could not be loaded.',
        'canonical' => absolute_url('details.php', array_filter([
            'provider' => $provider,
            'category' => $category,
            'slug' => $slug,
            'collection' => $collection,
            'id' => $id,
        ])),
        'nav' => 'explore',
        'provider' => $provider,
        'robots' => 'noindex, follow',
        'scripts' => ['details.js'],
    ];

    require __DIR__ . '/inc/partials/head.php';
    require __DIR__ . '/inc/partials/header.php';
    ?>
    <main id="main">
      <div class="container section">
        <?= render_view('breadcrumbs', ['crumbs' => [
            ['label' => 'Home', 'href' => url('index.php')],
            ['label' => 'Explore', 'href' => url('explore.php')],
            ['label' => $isNotFound ? 'Not found' : 'Error'],
        ]]) ?>

        <?php if ($isNotFound): ?>
          <?= render_view('empty-state', [
              'title' => 'This wallpaper is gone',
              'copy' => $errorMessage !== '' ? $errorMessage : 'The source no longer lists this wallpaper. Try one of the suggestions below.',
              'suggestions' => array_map(
                  static fn (string $term): array => ['label' => $term, 'href' => url('search.php', ['q' => $term])],
                  TRENDING_QUERIES
              ),
              'actions' => [
                  ['label' => 'Explore wallpapers', 'href' => url('explore.php'), 'primary' => true],
                  ['label' => 'Back to home', 'href' => url('index.php')],
              ],
              'icon' => 'image',
          ]) ?>
        <?php else: ?>
          <?= render_view('error-state', [
              'message' => $errorMessage,
              'status' => $errorStatus,
              'detail' => $errorDetail,
              'retryUrl' => absolute_url('details.php', array_filter([
                  'provider' => $provider, 'category' => $category, 'slug' => $slug,
                  'collection' => $collection, 'id' => $id, 'refresh' => '1',
              ])),
          ]) ?>
        <?php endif; ?>
      </div>
    </main>
    <?php
    require __DIR__ . '/inc/partials/footer.php';
    exit;
}

/* -------------------------------------------------------------------------
 * Presentation data
 * ---------------------------------------------------------------------- */

$title = trim((string) ($details['title'] ?? ''));
$displayTitle = $title !== '' ? $title : 'Wallpaper ' . (string) ($details['id'] !== '' ? $details['id'] : 'untitled');
$description = trim((string) ($details['description'] ?? ''));
$tags = is_array($details['tags'] ?? null) ? $details['tags'] : [];
$links = is_array($details['download_links'] ?? null) ? $details['download_links'] : [];
$resolution = (string) ($details['resolution'] ?? '');
$isWa = $provider === 'wallpaperaccess';

/* Highest resolution first for the primary download button. */
usort($links, static function (array $a, array $b): int {
    $area = static function (array $link): int {
        return preg_match('/^(\d{2,5})\s*[x×]\s*(\d{2,5})$/', (string) ($link['resolution'] ?? ''), $m) === 1
            ? (int) $m[1] * (int) $m[2]
            : 0;
    };
    return $area($b) <=> $area($a);
});

$primaryLink = $links[0] ?? null;
$previewSource = (string) ($details['image'] ?? '');
if ($previewSource === '' && $primaryLink !== null) {
    $previewSource = (string) $primaryLink['url'];
}
$previewUrl = image_url($previewSource, HERO_IMAGE_WIDTH);
$originUrl = $isWa
    ? (string) ($details['page_url'] !== '' ? $details['page_url'] : provider_name($provider) . ' homepage')
    : (string) (providers()['4kwallpapers']['homepage'] . '/' . $category . '/' . $slug . '.html');
$fileNameBase = filename_slug($displayTitle) . '-' . filename_slug((string) ($details['id'] ?? ''), 12);

$primaryDownloadHref = $primaryLink !== null
    ? download_url(
        (string) $primaryLink['url'],
        $fileNameBase . (format_resolution($resolution) !== '' ? '-' . str_replace('×', 'x', format_resolution($resolution)) : '')
    )
    : '';

/* Related: first page of the same category, current id excluded (4K only). */
$related = [];
if (!$isWa && $category !== '') {
    $relatedResult = api_category('4kwallpapers', $category, 1, false);
    if ($relatedResult['ok'] && is_array($relatedResult['data'])) {
        foreach ($relatedResult['data'] as $item) {
            if ((string) ($item['id'] ?? '') !== (string) ($details['id'] ?? '')) {
                $related[] = $item;
            }
            if (count($related) >= 10) {
                break;
            }
        }
    }
}

/* The lightbox can page through the current wallpaper and its related items. */
$lightboxItems = [[
    'src' => $previewUrl,
    'title' => $displayTitle,
    'resolution' => resolution_label($resolution),
    'download' => $primaryLink !== null ? download_url((string) $primaryLink['url'], $fileNameBase) : '',
    'origin' => $originUrl,
]];
foreach ($related as $item) {
    $lightboxItems[] = [
        'src' => image_url((string) ($item['thumb'] ?? ''), HERO_IMAGE_WIDTH),
        'title' => (string) ($item['title'] !== '' ? $item['title'] : 'Wallpaper ' . $item['id']),
        'resolution' => resolution_label((string) ($item['resolution'] ?? '')),
        'download' => '',
        'origin' => details_url($item, '4kwallpapers'),
    ];
}

$breadcrumbs = [['label' => 'Home', 'href' => url('index.php')]];
if ($isWa) {
    $breadcrumbs[] = ['label' => 'Explore', 'href' => url('explore.php', ['provider' => $provider])];
    $breadcrumbs[] = ['label' => ucfirst($collection) . ' collection', 'href' => url('explore.php', ['provider' => $provider, 'category' => $collection])];
} else {
    $breadcrumbs[] = ['label' => 'Explore', 'href' => url('explore.php')];
    $breadcrumbs[] = ['label' => ucwords(str_replace(['-', '_'], ' ', $category)), 'href' => url('explore.php', ['category' => $category])];
}
$breadcrumbs[] = ['label' => truncate($displayTitle, 60)];

$canonical = absolute_url('details.php', $isWa
    ? ['provider' => $provider, 'collection' => $collection, 'id' => (string) $details['id']]
    : ['provider' => $provider, 'category' => $category, 'slug' => $slug]);

$page = [
    'title' => $displayTitle,
    'description' => $description !== ''
        ? truncate($description, 165)
        : truncate($displayTitle . ' — free wallpaper from ' . provider_name($provider) . ($resolution !== '' ? ' in ' . format_resolution($resolution) : '') . '.', 165),
    'canonical' => $canonical,
    'og_image' => $previewUrl,
    'og_type' => 'article',
    'nav' => 'explore',
    'provider' => $provider,
    'scripts' => ['details.js'],
    'preload' => [$previewUrl],
    'structured_data' => [
        [
            '@context' => 'https://schema.org',
            '@type' => 'ImageObject',
            'name' => $displayTitle,
            'description' => truncate($description !== '' ? $description : $displayTitle, 200),
            'contentUrl' => $previewUrl,
            'thumbnailUrl' => image_url((string) ($details['image'] ?? ''), CARD_IMAGE_WIDTH),
            'width' => preg_match('/^(\d{2,5})\s*[x×]/', format_resolution($resolution), $m) === 1 ? (int) $m[1] : null,
            'height' => preg_match('/[x×]\s*(\d{2,5})$/', format_resolution($resolution), $m) === 1 ? (int) $m[1] : null,
            'creditText' => provider_name($provider),
            'isFamilyFriendly' => true,
        ],
        [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(
                static fn (array $crumb, int $index): array => array_filter([
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $crumb['label'],
                    'item' => isset($crumb['href']) ? site_origin() . $crumb['href'] : null,
                ]),
                $breadcrumbs,
                array_keys($breadcrumbs)
            ),
        ],
    ],
];

require __DIR__ . '/inc/partials/head.php';
require __DIR__ . '/inc/partials/header.php';
?>
<div class="progress" aria-hidden="true"><div class="progress__bar" data-progress-bar></div></div>
<main id="main" data-detail>
  <div class="container detail-layout">
    <div class="stack">
      <?= render_view('breadcrumbs', ['crumbs' => $breadcrumbs, 'withJsonLd' => false]) ?>

      <section class="stage" aria-label="Wallpaper preview">
        <div class="stage__backdrop" aria-hidden="true">
          <img src="<?= e(image_url($previewSource, 160)) ?>" alt="" width="160" height="100" loading="eager" decoding="async">
        </div>
        <div class="stage__frame">
          <img class="stage__img"
               src="<?= e($previewUrl) ?>"
               alt="<?= e($displayTitle) ?>"
               width="1000" height="625"
               loading="eager" fetchpriority="high" decoding="async"
               tabindex="0" role="button"
               aria-label="Open <?= e($displayTitle) ?> in the preview lightbox"
               data-preview-trigger
               data-fallback="<?= e(url('assets/img/placeholder.svg')) ?>">
        </div>
      </section>

      <div class="stage__note">
        <?php if ($resolution !== ''): ?>
        <span><?= e(format_resolution($resolution)) ?><?= resolution_tier($resolution) !== '' ? ' · ' . e(resolution_tier($resolution)) : '' ?></span>
        <?php endif; ?>
        <span><?= e(provider_name($provider)) ?></span>
        <?php if ($isWa): ?>
        <span class="badge badge--accent">Collection</span>
        <?php endif; ?>
      </div>

      <?php if ($tags !== []): ?>
      <ul class="chip-row detail-tags" aria-label="Tags">
        <?php foreach ($tags as $tag): ?>
        <li><a class="chip chip--tag" href="<?= e(url('search.php', ['q' => $tag])) ?>"><?= e($tag) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>

      <?php if ($description !== ''): ?>
      <section aria-labelledby="about-title">
        <h2 class="section__title" id="about-title">About this wallpaper</h2>
        <p class="desc" data-desc data-collapsed="true" id="desc-body"><?= e($description) ?></p>
        <?php if (mb_strlen($description) > 220): ?>
        <button class="desc-toggle mt-4" type="button" data-desc-toggle aria-expanded="false" aria-controls="desc-body">Show more</button>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <?php if ($isWa): ?>
      <section class="collection-card" aria-labelledby="collection-title">
        <span class="badge badge--provider badge--wa">WallpaperAccess collection</span>
        <h2 class="collection-card__title" id="collection-title"><?= e((string) ($details['collection_title'] ?? ucfirst($collection) . ' wallpapers')) ?></h2>
        <p class="collection-card__copy"><?= e(truncate((string) ($details['collection_description'] ?? 'This wallpaper is part of a curated WallpaperAccess collection.'), 240)) ?></p>
        <a class="btn btn--sm collection-card__link" href="<?= e(url('explore.php', ['provider' => 'wallpaperaccess', 'category' => $collection])) ?>">
          Browse the collection
        </a>
      </section>
      <?php endif; ?>

      <?php if ($related !== []): ?>
      <section class="related-block" aria-labelledby="related-title">
        <div class="section__head">
          <h2 class="section__title" id="related-title">More in <?= e(ucwords(str_replace(['-', '_'], ' ', $category))) ?></h2>
          <a class="btn btn--ghost btn--sm" href="<?= e(url('explore.php', ['category' => $category])) ?>">View all</a>
        </div>
        <div class="rail">
          <?php foreach ($related as $item): ?>
            <?= render_view('wallpaper-card', [
                'item' => $item,
                'provider' => '4kwallpapers',
                'index' => 10,
                'compact' => false,
            ]) ?>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
    </div>

    <aside class="panel" aria-labelledby="detail-title">
      <div>
        <h1 class="panel__title" id="detail-title"><?= e($displayTitle) ?></h1>
        <p class="panel__meta">
          <span class="badge badge--provider<?= $isWa ? ' badge--wa' : '' ?>"><?= e(provider_name($provider)) ?></span>
          <?php if ((string) $details['id'] !== ''): ?><span>#<?= e((string) $details['id']) ?></span><?php endif; ?>
          <?php if ($resolution !== ''): ?><span><?= e(format_resolution($resolution)) ?></span><?php endif; ?>
          <span>Free to download</span>
        </p>
      </div>

      <?php if ($primaryLink !== null): ?>
      <?php $primaryLabel = format_resolution((string) ($primaryLink['resolution'] ?? '')); ?>
      <a class="btn btn--primary btn--block" href="<?= e($primaryDownloadHref) ?>"
         data-download-primary data-download data-download-label="Download <?= e($displayTitle) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v11m0 0 4-4m-4 4-4-4M5 20h14"></path></svg>
        Download<?= $primaryLabel !== '' ? ' ' . e($primaryLabel) : '' ?>
      </a>
      <?php endif; ?>

      <div class="panel__section">
        <h2 class="panel__label"><?= $isWa ? 'Available file' : 'All resolutions' ?></h2>
        <?php if ($links !== []): ?>
          <div class="res-grid" data-res-grid data-expanded="false">
            <?php foreach ($links as $index => $link): ?>
              <?php
              $label = format_resolution((string) ($link['resolution'] ?? ''));
              if ($label === '') {
                  $label = 'Original';
              }
              $downloadName = $fileNameBase . (format_resolution((string) ($link['resolution'] ?? '')) !== ''
                  ? '-' . str_replace('×', 'x', format_resolution((string) ($link['resolution'] ?? '')))
                  : '');
              ?>
            <a class="res-btn" href="<?= e(download_url((string) $link['url'], $downloadName)) ?>"
               data-download data-download-label="Download <?= e($label) ?>">
              <?= e($label) ?>
            </a>
            <?php endforeach; ?>
          </div>
          <?php if (count($links) > 9): ?>
          <button class="desc-toggle mt-4" type="button" data-res-toggle aria-expanded="false" aria-controls="res-panel"
                  data-more-label="Show all <?= e((string) count($links)) ?>">Show all <?= e((string) count($links)) ?></button>
          <?php endif; ?>
        <?php else: ?>
          <p class="fine-print">This source did not publish a direct file link. Use “Open original” below.</p>
        <?php endif; ?>
      </div>

      <div class="panel__section">
        <h2 class="panel__label">Actions</h2>
        <div class="panel__actions">
          <button class="btn" type="button" data-copy-link data-copy-value="<?= e($canonical) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"></rect><path d="M15 5.5A2.5 2.5 0 0 0 12.5 3H6a3 3 0 0 0-3 3v6.5A2.5 2.5 0 0 0 5.5 15"></path></svg>
            Copy link
          </button>
          <button class="btn" type="button" data-open-lightbox="0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 9V5h4M20 9V5h-4M4 15v4h4M20 15v4h-4"></path></svg>
            Preview
          </button>
          <a class="btn btn--block" href="<?= e($originUrl) ?>" rel="noopener noreferrer" target="_blank">
            Open original page
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 4h6v6M20 4l-8 8"></path><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"></path></svg>
          </a>
        </div>
        <p class="fine-print mt-4">Images belong to their original owners. Served via the WallScape API.</p>
      </div>
    </aside>
  </div>
</main>

<div class="mobile-bar" aria-label="Wallpaper actions">
  <?php if ($primaryLink !== null): ?>
  <a class="btn btn--primary" href="<?= e($primaryDownloadHref) ?>" data-download data-download-label="Download <?= e($displayTitle) ?>">Download</a>
  <?php endif; ?>
  <button class="btn" type="button" data-open-lightbox="0">Preview</button>
</div>

<div class="lightbox" data-lightbox data-open="false" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="lightbox-title">
  <div class="lightbox__bar">
    <span class="lightbox__title" id="lightbox-title"><?= e($displayTitle) ?></span>
    <span class="lightbox__sub" data-lightbox-sub></span>
    <button class="icon-btn" type="button" data-lightbox-close aria-label="Close preview">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
    </button>
  </div>
  <div class="lightbox__stage" data-lightbox-stage>
    <span class="lightbox__spinner" data-lightbox-spinner aria-hidden="true"></span>
    <img class="lightbox__img" data-lightbox-image alt="" loading="eager" decoding="async">
    <button class="lightbox__nav lightbox__nav--prev" type="button" data-lightbox-prev aria-label="Previous wallpaper">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m14 6-6 6 6 6"></path></svg>
    </button>
    <button class="lightbox__nav lightbox__nav--next" type="button" data-lightbox-next aria-label="Next wallpaper">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m10 6 6 6-6 6"></path></svg>
    </button>
  </div>
  <div class="lightbox__foot">
    <a class="btn btn--primary" href="#" data-lightbox-download data-download>Download</a>
    <a class="btn" href="#" data-lightbox-origin rel="noopener noreferrer" target="_blank">Open original</a>
  </div>
</div>

<script type="application/json" id="lightbox-data" nonce="<?= e(csp_nonce()) ?>"><?= json_ld((string) json_encode($lightboxItems, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></script>
<?php require __DIR__ . '/inc/partials/footer.php'; ?>

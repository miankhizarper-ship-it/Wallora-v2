<?php
declare(strict_types=1);
// Footer: navigation, attribution, API status and the module entry point.

$health = api_health();
$healthOk = (bool) ($health['ok'] ?? false);
$healthMs = (int) ($health['ms'] ?? 0);
?>
  <footer class="site-footer" data-site-footer>
    <div class="container">
      <div class="site-footer__grid">
        <div>
          <a class="brand" href="<?= e(url('index.php')) ?>">
            <svg class="brand__glyph" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
              <rect x="1" y="1" width="13" height="13" rx="3" fill="currentColor"></rect>
              <rect x="18" y="1" width="13" height="13" rx="3" fill="currentColor" opacity=".55"></rect>
              <rect x="1" y="18" width="13" height="13" rx="3" fill="currentColor" opacity=".55"></rect>
              <rect x="18" y="18" width="13" height="13" rx="3" fill="currentColor"></rect>
            </svg>
            <span><?= e(SITE_NAME) ?></span>
          </a>
          <p class="site-footer__copy"><?= e(SITE_TAGLINE) ?> Every wallpaper is fetched live from the WallScape API and cached for speed.</p>
        </div>

        <nav class="footer-nav" aria-label="Footer">
          <h2 class="footer-nav__title">Browse</h2>
          <ul>
            <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
            <li><a href="<?= e(url('explore.php')) ?>">Explore</a></li>
            <li><a href="<?= e(url('search.php')) ?>">Search</a></li>
            <li><a href="<?= e(API_BASE) ?>/api" rel="noopener noreferrer" target="_blank">API docs</a></li>
          </ul>
        </nav>

        <div class="footer-nav">
          <h2 class="footer-nav__title">Sources</h2>
          <ul>
            <?php foreach (providers() as $provider): ?>
            <li>
              <a href="<?= e($provider['homepage']) ?>" rel="noopener noreferrer" target="_blank"><?= e($provider['name']) ?></a>
            </li>
            <?php endforeach; ?>
            <li><span class="text-dim">Images © their respective owners</span></li>
          </ul>
        </div>
      </div>

      <div class="site-footer__base">
        <span>&copy; <?= e((string) date('Y')) ?> <?= e(SITE_NAME) ?>. Cached for <?= e(human_duration(CACHE_TTL)) ?>, images for <?= e(human_duration(IMAGE_CACHE_TTL)) ?>.</span>
        <span class="status-dot" data-state="<?= $healthOk ? 'ok' : 'down' ?>" data-api-status>
          <?= $healthOk ? 'API online' : 'API unreachable' ?><?= $healthOk && $healthMs > 0 ? ' · ' . e((string) $healthMs) . ' ms' : '' ?>
        </span>
      </div>
    </div>
  </footer>

  <button class="to-top" type="button" data-to-top aria-label="Back to top">
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
      <path d="M12 19V5m0 0-6 6m6-6 6 6"></path>
    </svg>
  </button>

  <script type="module" src="<?= e(url('assets/js/main.js')) ?>"></script>
  <?php foreach (($page['scripts'] ?? []) as $script): ?>
  <script type="module" src="<?= e(url('assets/js/' . $script)) ?>"></script>
  <?php endforeach; ?>
</body>
</html>

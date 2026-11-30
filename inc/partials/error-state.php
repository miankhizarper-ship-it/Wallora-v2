<?php
declare(strict_types=1);
// Error panel: human message per status, Retry action, collapsible details.

/**
 * @var string      $message
 * @var int         $status
 * @var string|null $detail
 * @var string      $retryUrl
 */
$message = (string) ($message ?? 'Something went wrong while loading wallpapers.');
$status = (int) ($status ?? 0);
$detail = isset($detail) && is_string($detail) && $detail !== '' ? $detail : null;
$retryUrl = (string) ($retryUrl ?? '');
$retryAfter = null;
if ($status === 429 && $detail !== null && preg_match('/retry[_ -]after[^0-9]*(\d{1,5})/i', $detail, $m) === 1) {
    $retryAfter = (int) $m[1];
}
$heading = match (true) {
    $status === 404 => 'We could not find that wallpaper',
    $status === 429 => 'Too many requests',
    $status === 502, $status === 504 => 'The source is busy',
    $status >= 500 => 'The source had a problem',
    default => 'That did not load',
};
?>
<div class="state" data-error-state data-status="<?= e((string) $status) ?>">
  <span class="state__icon" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v6m0 3.5v.5"></path></svg>
  </span>
  <h2 class="state__title"><?= e($heading) ?></h2>
  <p class="state__copy"><?= e($message) ?></p>
  <?php if ($retryAfter !== null): ?>
  <p class="state__copy" data-retry-countdown data-seconds="<?= e((string) $retryAfter) ?>">You can retry in <?= e((string) $retryAfter) ?> seconds.</p>
  <?php endif; ?>
  <div class="state__actions">
    <?php if ($retryUrl !== ''): ?>
    <a class="btn btn--primary" href="<?= e($retryUrl) ?>">Retry</a>
    <?php endif; ?>
    <a class="btn" href="<?= e(url('explore.php')) ?>">Browse everything</a>
    <a class="btn btn--ghost" href="<?= e(url('index.php')) ?>">Back to home</a>
  </div>
  <?php if ($detail !== null): ?>
  <details class="state__details">
    <summary>Technical detail</summary>
    <code><?= e($detail) ?></code>
  </details>
  <?php endif; ?>
</div>

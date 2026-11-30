<?php
declare(strict_types=1);
// Download proxy: allowlisted hosts, safe filenames, per-session rate limiting.

require_once __DIR__ . '/../inc/bootstrap.php';
require_once __DIR__ . '/../inc/proxy.php';

/** Stop with a friendly plain-text error page. */
function download_fail(int $status, string $message, array $headers = []): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }
    echo $message;
    exit;
}

$src = input_string('src', '', 2048);
$name = input_string('name', '', 120);

$validation = proxy_validate_url($src);
if (!$validation['ok']) {
    download_fail(403, (string) ($validation['error'] ?? 'Source not allowed.'));
}
$url = (string) $validation['url'];

/* -------------------------------------------------------------------------
 * Rate limit per session: sliding window stored in the session
 * ---------------------------------------------------------------------- */

$now = time();
$bucket = $_SESSION['downloads'] ?? [];
if (!is_array($bucket)) {
    $bucket = [];
}
$bucket = array_values(array_filter(
    $bucket,
    static fn ($stamp): bool => is_int($stamp) && ($now - $stamp) < DOWNLOAD_RATE_WINDOW
));
if (count($bucket) >= DOWNLOAD_RATE_LIMIT) {
    $retryAfter = max(1, DOWNLOAD_RATE_WINDOW - ($now - (int) $bucket[0]));
    download_fail(
        429,
        'Too many downloads in a short time. Please retry in ' . $retryAfter . ' seconds.',
        ['Retry-After' => (string) $retryAfter, 'RateLimit-Limit' => (string) DOWNLOAD_RATE_LIMIT]
    );
}
$bucket[] = $now;
$_SESSION['downloads'] = $bucket;

/* -------------------------------------------------------------------------
 * Filename handling
 * ---------------------------------------------------------------------- */

$extension = strtolower((string) pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'avif'], true)) {
    $extension = 'jpg';
}
$extension = $extension === 'jpeg' ? 'jpg' : $extension;

$safeName = preg_replace('/[^A-Za-z0-9._ -]/', '', $name) ?? '';
$safeName = trim(preg_replace('/\s+/', ' ', $safeName) ?? '');
$safeName = ltrim($safeName, '.');
if ($safeName === '') {
    $safeName = 'wallscape-wallpaper';
}
// Drop any extension the caller supplied; we append the verified one.
$base = preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $safeName) ?? $safeName;
$base = rtrim(substr($base, 0, 80), '. -');
if ($base === '') {
    $base = 'wallscape-wallpaper';
}
$filename = $base . '.' . $extension;

header('Cache-Control: private, max-age=0, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

/* -------------------------------------------------------------------------
 * Stream from the image cache when possible, otherwise straight from upstream
 * ---------------------------------------------------------------------- */

$cacheFile = IMAGE_CACHE_DIR . '/' . sha1($url) . '.bin';
$cacheMeta = IMAGE_CACHE_DIR . '/' . sha1($url) . '.json';
$mime = match ($extension) {
    'png' => 'image/png',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
    default => 'image/jpeg',
};

$disposition = 'attachment; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
header('Content-Disposition: ' . $disposition);

if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < IMAGE_CACHE_TTL) {
    $meta = json_decode((string) @file_get_contents($cacheMeta), true);
    if (is_array($meta) && isset($meta['mime']) && is_string($meta['mime'])) {
        $mime = $meta['mime'];
    }
    $size = @filesize($cacheFile);
    header('Content-Type: ' . $mime);
    if (is_int($size) && $size > 0) {
        header('Content-Length: ' . $size);
    }
    header('X-Cache: HIT');
    $handle = @fopen($cacheFile, 'rb');
    if ($handle !== false) {
        fpassthru($handle);
        fclose($handle);
    }
    exit;
}

/*
 * Stream upstream without buffering the whole file in memory. The first chunk
 * decides the outcome: if the source answered with an error or a non-image,
 * nothing has been echoed yet, so a real 502 can still be returned.
 */
$sent = 0;
$upstreamBad = false;
$response = http_request($url, [
    'headers' => ['Accept' => 'image/*', 'Referer' => ''],
    'timeout' => 60,
    'sink' => static function ($curl, string $chunk) use (&$sent, &$upstreamBad, &$mime): int {
        if ($sent === 0) {
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $contentType = strtolower(trim(explode(';', (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE))[0]));
            $validType = $contentType === '' || str_starts_with($contentType, 'image/');
            if ($status < 200 || $status >= 300 || !$validType) {
                // Abort the transfer before anything reaches the browser.
                $upstreamBad = true;
                return 0;
            }
            if ($contentType !== '') {
                $mime = $contentType;
            }
            header('Content-Type: ' . $mime);
        }
        echo $chunk;
        $sent += strlen($chunk);
        return strlen($chunk);
    },
]);

if ($sent === 0) {
    $status = $upstreamBad ? 502 : 504;
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    header('Content-Disposition: inline');
    echo $upstreamBad
        ? 'The source did not return a downloadable image. Please retry or open the original page.'
        : 'The wallpaper file could not be fetched from its source. Please retry.';
    exit;
}

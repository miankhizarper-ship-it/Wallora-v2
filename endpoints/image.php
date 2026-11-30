<?php
declare(strict_types=1);
// Image proxy: allowlisted hosts only, disk cache, optional GD downscale.

require_once __DIR__ . '/../inc/bootstrap.php';
require_once __DIR__ . '/../inc/proxy.php';
require_once __DIR__ . '/../inc/images.php';

/** Stop with a plain-text error (images are embedded, so keep it small). */
function image_fail(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $message;
    exit;
}

$src = input_string('src', '', 2048);
$width = (int) input_string('w', '', 8);
$allowedWidths = [160, CARD_IMAGE_WIDTH, HERO_IMAGE_WIDTH];
if (!in_array($width, $allowedWidths, true)) {
    $width = 0; // no resize requested
}

$validation = proxy_validate_url($src);
if (!$validation['ok']) {
    image_fail(403, (string) ($validation['error'] ?? 'Source not allowed.'));
}
$url = (string) $validation['url'];

/* -------------------------------------------------------------------------
 * Disk cache lookup
 * ---------------------------------------------------------------------- */

$keyBase = sha1($url);
$cacheDir = IMAGE_CACHE_DIR;
$sourcePath = $cacheDir . '/' . $keyBase . '.bin';
$metaPath = $cacheDir . '/' . $keyBase . '.json';
$resizedPath = $width > 0 ? $cacheDir . '/' . $keyBase . '-w' . $width . '.img' : '';

$etag = '"' . substr(sha1($url . '|' . $width), 0, 32) . '"';

header('Cache-Control: public, max-age=604416, stale-while-revalidate=86400');
header('ETag: ' . $etag);
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');

$ifNoneMatch = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
if ($ifNoneMatch !== '' && trim($ifNoneMatch) === $etag) {
    http_response_code(304);
    exit;
}

/** Send an image file from disk. */
function image_stream(string $path, string $mime): never
{
    $size = @filesize($path);
    header('Content-Type: ' . $mime);
    if (is_int($size) && $size > 0) {
        header('Content-Length: ' . $size);
    }
    header('X-Cache: HIT');
    $handle = @fopen($path, 'rb');
    if ($handle !== false) {
        fpassthru($handle);
        fclose($handle);
    }
    exit;
}

/* Serve the resized copy if we already have it. */
if ($resizedPath !== '' && is_file($resizedPath) && (time() - (int) filemtime($resizedPath)) < IMAGE_CACHE_TTL) {
    image_stream($resizedPath, 'image/jpeg');
}

/* -------------------------------------------------------------------------
 * Fetch (and cache) the upstream bytes
 * ---------------------------------------------------------------------- */

$mime = 'image/jpeg';
$haveSource = is_file($sourcePath) && is_file($metaPath) && (time() - (int) filemtime($sourcePath)) < IMAGE_CACHE_TTL;

if ($haveSource) {
    $meta = json_decode((string) @file_get_contents($metaPath), true);
    if (is_array($meta) && isset($meta['mime']) && is_string($meta['mime'])) {
        $mime = $meta['mime'];
    }
} else {
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0775, true);
    }
    $tmp = $cacheDir . '/' . $keyBase . '.' . bin2hex(random_bytes(4)) . '.part';
    $handle = @fopen($tmp, 'wb');
    if ($handle === false) {
        image_fail(500, 'Cache is not writable.');
    }

    $response = http_request($url, [
        'headers' => ['Accept' => 'image/*', 'Referer' => ''],
        'timeout' => 25,
        'sink' => static function ($curl, string $chunk) use ($handle): int {
            $written = fwrite($handle, $chunk);
            return $written === false ? 0 : $written;
        },
    ]);
    fclose($handle);

    if ($response['error'] !== null || $response['status'] < 200 || $response['status'] >= 300) {
        @unlink($tmp);
        image_fail(502, 'The image source did not respond.');
    }

    $mime = strtolower(trim(explode(';', (string) ($response['headers']['content-type'] ?? 'image/jpeg'))[0]));
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];
    if (!in_array($mime, $allowedMimes, true)) {
        @unlink($tmp);
        image_fail(403, 'The source did not return an image.');
    }

    // Guard against html/script payloads masquerading as images.
    $prefix = (string) @file_get_contents($tmp, false, null, 0, 12);
    if ($prefix === '' || preg_match('/^\x89PNG|^\xFF\xD8\xFF|^GIF8|^RIFF|^\x00\x00\x00.ftyp/i', $prefix) !== 1) {
        @unlink($tmp);
        image_fail(403, 'The source did not return a valid image.');
    }

    if (!@rename($tmp, $sourcePath)) {
        @unlink($tmp);
        image_fail(500, 'The image could not be cached.');
    }
    @file_put_contents($metaPath, json_encode(['mime' => $mime, 'url' => $url], JSON_UNESCAPED_SLASHES));
}

/* -------------------------------------------------------------------------
 * Optional downscale with GD (never upscales; falls back to the original)
 * ---------------------------------------------------------------------- */

if ($width > 0 && $resizedPath !== '' && gd_available() && $mime !== 'image/gif') {
    if (image_downscale($sourcePath, $resizedPath, $width)) {
        image_stream($resizedPath, 'image/jpeg');
    }
}

/* No resize (or GD missing): stream the original bytes. */
image_stream($sourcePath, $mime);

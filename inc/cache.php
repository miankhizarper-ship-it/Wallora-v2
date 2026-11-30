<?php
declare(strict_types=1);
// File-backed cache with TTL, atomic writes and stampede protection.

/** Whether the cache directory is usable (checked once per request). */
function cache_available(): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }

    if (!is_dir(CACHE_DIR)) {
        if (!@mkdir(CACHE_DIR, 0775, true) && !is_dir(CACHE_DIR)) {
            error_log('WallScape: cache directory is missing and could not be created; continuing without cache.');
            return $available = false;
        }
    }
    if (!is_writable(CACHE_DIR)) {
        error_log('WallScape: cache directory is not writable; continuing without cache.');
        return $available = false;
    }
    if (!is_dir(IMAGE_CACHE_DIR)) {
        @mkdir(IMAGE_CACHE_DIR, 0775, true);
    }
    return $available = true;
}

/** Path of the cache file for a key. */
function cache_path(string $key, string $extension = 'json'): string
{
    return CACHE_DIR . '/' . sha1($key) . '.' . $extension;
}

/** Read a cached value, returning null on miss/expiry/corruption. */
function cache_get(string $key): mixed
{
    if (!cache_available()) {
        return null;
    }
    $file = cache_path($key);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !array_key_exists('expires', $decoded)) {
        return null;
    }
    if ((int) $decoded['expires'] < time()) {
        return null;
    }
    return $decoded['value'] ?? null;
}

/** Store a value with a TTL. Returns false when caching is unavailable. */
function cache_set(string $key, mixed $value, int $ttl = CACHE_TTL): bool
{
    if (!cache_available()) {
        return false;
    }
    $file = cache_path($key);
    $payload = json_encode(
        ['expires' => time() + max(1, $ttl), 'value' => $value],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    if ($payload === false) {
        return false;
    }
    $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
    if (@file_put_contents($tmp, $payload) === false) {
        return false;
    }
    // rename() is atomic on the same filesystem, so readers never see partial JSON.
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/** Drop a cache entry (used by the manual refresh action). */
function cache_forget(string $key): void
{
    if (!cache_available()) {
        return;
    }
    $file = cache_path($key);
    if (is_file($file)) {
        @unlink($file);
    }
}

/**
 * Return the cached value or compute, store and return it.
 *
 * A per-key lock keeps concurrent requests from all hitting the API at once;
 * the losers of the race simply proceed uncached instead of queueing forever.
 */
function cache_remember(string $key, int $ttl, callable $producer): mixed
{
    $cached = cache_get($key);
    if ($cached !== null) {
        return $cached;
    }
    if (!cache_available()) {
        return $producer();
    }

    $lockFile = CACHE_DIR . '/' . sha1($key) . '.lock';
    $lock = @fopen($lockFile, 'c');
    $locked = false;
    if ($lock !== false) {
        // LOCK_NB: never let one slow upstream request stall the whole site.
        $locked = @flock($lock, LOCK_EX | LOCK_NB);
    }

    try {
        if (!$locked) {
            return $producer();
        }
        // Another process may have filled the cache while we waited.
        $cached = cache_get($key);
        if ($cached !== null) {
            return $cached;
        }
        $value = $producer();
        $ttlToUse = $ttl;
        if (is_array($value) && array_key_exists('ok', $value) && $value['ok'] === false) {
            $ttlToUse = min($ttl, ERROR_CACHE_TTL);
        }
        cache_set($key, $value, $ttlToUse);
        return $value;
    } finally {
        if ($locked && $lock !== false) {
            @flock($lock, LOCK_UN);
        }
        if ($lock !== false) {
            @fclose($lock);
        }
    }
}

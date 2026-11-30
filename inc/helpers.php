<?php
declare(strict_types=1);
// Shared helpers: escaping, URL building, input coercion and formatting.

/* -------------------------------------------------------------------------
 * Output escaping
 * ---------------------------------------------------------------------- */

/**
 * Escape any value for HTML output. The only escaping entry point the
 * templates are allowed to use.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Escape a value for a JSON-LD <script> block (prevents tag injection). */
function json_ld(string $value): string
{
    return str_replace(['<', '>', '&'], ['\u003C', '\u003E', '\u0026'], $value);
}

/**
 * Per-request CSP nonce for the two inline blocks we intentionally ship: the
 * pre-paint theme bootstrap in head.php and JSON-LD data. Everything else is
 * loaded from 'self', so no 'unsafe-inline' is needed anywhere.
 */
function csp_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }
    return $nonce;
}

/* -------------------------------------------------------------------------
 * Request / URL
 * ---------------------------------------------------------------------- */

/** True when the request was served over HTTPS. */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Auto-detected base path, used when BASE_PATH is left empty. */
function detected_base_path(): string
{
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }
    if (BASE_PATH !== '') {
        return $resolved = rtrim(BASE_PATH, '/');
    }
    // The app router rewrites every request to a .php entry point one level
    // below the install root, so the script directory is a safe base.
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = str_replace('\\', '/', dirname($script));
    if ($dir === '/' || $dir === '.' || $dir === '\\') {
        return $resolved = '';
    }
    // Endpoint scripts live in /endpoints, which is one level deeper than the
    // site root the public URLs are built from.
    if (str_ends_with($dir, '/endpoints')) {
        $dir = substr($dir, 0, -strlen('/endpoints'));
    }
    return $resolved = rtrim($dir, '/');
}

/** Absolute origin of the site, without trailing slash. */
function site_origin(): string
{
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }
    if (SITE_URL !== '') {
        return $resolved = rtrim(SITE_URL, '/');
    }
    $scheme = is_https() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    // Only keep characters valid in a host header; avoids header injection.
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?? 'localhost';
    return $resolved = $scheme . '://' . $host . detected_base_path();
}

/** Build a site-relative URL for a script, honouring PRETTY_URLS. */
function url(string $path = '', array $query = []): string
{
    $path = ltrim($path, '/');
    $mapped = $path;

    if (PRETTY_URLS && preg_match('#^([a-z0-9_-]+)\.php$#i', $path, $m) === 1) {
        // /index.php -> /, everything else loses its extension.
        $mapped = $m[1] === 'index' ? '' : $m[1];
    } elseif (PRETTY_URLS && preg_match('#^endpoints/([a-z0-9_-]+)\.php$#i', $path, $m) === 1) {
        $mapped = 'endpoints/' . $m[1];
    }

    $base = detected_base_path();
    $out = ($base === '' ? '' : $base) . '/' . $mapped;

    $query = array_filter(
        $query,
        static fn ($v): bool => $v !== null && $v !== ''
    );
    if ($query !== []) {
        $out .= '?' . http_build_query($query);
    }
    return $out;
}

/** Absolute version of url(). Used for canonicals and Open Graph images. */
function absolute_url(string $path = '', array $query = []): string
{
    return site_origin() . url($path, $query);
}

/** Current path relative to the install root, e.g. '/explore'. */
function current_path(): string
{
    $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $base = detected_base_path();
    if ($base !== '' && str_starts_with($uri, $base)) {
        $uri = substr($uri, strlen($base));
    }
    $uri = preg_replace('#/index\.php$#', '/', $uri) ?? $uri;
    if (preg_match('#^/(explore|search|details|404)\.php$#', $uri, $m) === 1) {
        $uri = '/' . $m[1];
    }
    return rtrim($uri, '/') === '' ? '/' : rtrim($uri, '/');
}

/** Canonical URL of the current page: absolute, without tracking params. */
function canonical_url(array $query = []): string
{
    $drop = ['refresh', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid'];
    $path = current_path();
    foreach ($query as $key => $value) {
        if (in_array($key, $drop, true) || $value === null || $value === '') {
            unset($query[$key]);
        }
    }
    // Default parameters are omitted so each listing has exactly one canonical.
    if ($path === '/' ) {
        $query = [];
    }
    return site_origin() . url(ltrim($path, '/'), $query);
}

/* -------------------------------------------------------------------------
 * Input coercion
 * ---------------------------------------------------------------------- */

/** Read a scalar query/post value as a trimmed string. */
function input_string(string $key, string $default = '', int $maxLength = 200): string
{
    $raw = $_GET[$key] ?? $_POST[$key] ?? null;
    if (!is_string($raw)) {
        return $default;
    }
    // Strip control characters, trim, and clamp the length.
    $raw = preg_replace('/[\x00-\x1F\x7F]/u', '', $raw) ?? '';
    $raw = trim($raw);
    if ($raw === '') {
        return $default;
    }
    return mb_substr($raw, 0, $maxLength, 'UTF-8');
}

/** Read a page number and clamp it to the API's supported window. */
function input_page(string $key = 'page'): int
{
    $raw = $_GET[$key] ?? null;
    if (!is_string($raw) && !is_int($raw)) {
        return 1;
    }
    $raw = trim((string) $raw);
    if (preg_match('/^\d+$/', $raw) !== 1) {
        return 1;
    }
    $page = (int) $raw;
    if ($page < 1) {
        return 1;
    }
    return min($page, MAX_PAGE);
}

/** Read a search query: control chars stripped, trimmed, capped at 80 chars. */
function input_query(string $key = 'q'): string
{
    return input_string($key, '', 80);
}

/* -------------------------------------------------------------------------
 * Formatting
 * ---------------------------------------------------------------------- */

/** Shorten plain text to a number of characters on a word boundary. */
function truncate(?string $text, int $limit = 160, string $suffix = '…'): string
{
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text) ?? '');
    if ($text === '' || mb_strlen($text, 'UTF-8') <= $limit) {
        return $text;
    }
    $cut = mb_substr($text, 0, $limit, 'UTF-8');
    $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
    if ($space !== false && $space > (int) ($limit * 0.6)) {
        $cut = mb_substr($cut, 0, $space, 'UTF-8');
    }
    return rtrim($cut, " ,.;:-") . $suffix;
}

/** Normalise "3840x2160" into "3840×2160". Returns '' when unusable. */
function format_resolution(?string $resolution): string
{
    if ($resolution === null) {
        return '';
    }
    if (preg_match('/^\s*(\d{2,5})\s*[x×*]\s*(\d{2,5})\s*$/u', $resolution, $m) !== 1) {
        return '';
    }
    return $m[1] . '×' . $m[2];
}

/** Label a resolution with its common marketing tier ("4K UHD"). */
function resolution_tier(?string $resolution): string
{
    if ($resolution === null || preg_match('/^\s*(\d{2,5})\s*[x×*]\s*(\d{2,5})\s*$/u', $resolution, $m) !== 1) {
        return '';
    }
    $widths = [(int) $m[1], (int) $m[2]];
    $longEdge = max($widths);
    return match (true) {
        $longEdge >= 7600 => '8K UHD',
        $longEdge >= 5000 => '5K',
        $longEdge >= 3800 => '4K UHD',
        $longEdge >= 2500 => 'QHD',
        $longEdge >= 1900 => 'Full HD',
        default => 'HD',
    };
}

/** Human-friendly percentage width description for a resolution chip. */
function resolution_label(?string $resolution): string
{
    $formatted = format_resolution($resolution);
    if ($formatted === '') {
        return '';
    }
    $tier = resolution_tier($resolution);
    return $tier === '' ? $formatted : $formatted . ' · ' . $tier;
}

/** Number of seconds as a compact relative phrase ("3 minutes"). */
function human_duration(int $seconds): string
{
    return match (true) {
        $seconds < 60 => $seconds . ' second' . ($seconds === 1 ? '' : 's'),
        $seconds < 3600 => (int) round($seconds / 60) . ' minutes',
        $seconds < 86400 => (int) round($seconds / 3600) . ' hours',
        default => (int) round($seconds / 86400) . ' days',
    };
}

/** JSON-encode a value for embedding in a data attribute. */
function attr_json(mixed $value): string
{
    return e(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT));
}

/* -------------------------------------------------------------------------
 * Misc
 * ---------------------------------------------------------------------- */

/** True when the request looks like a bot/social crawler (skip live data). */
function is_crawler(): bool
{
    $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        return false;
    }
    foreach (['bot', 'crawler', 'spider', 'facebookexternalhit', 'slack', 'twitterbot', 'whatsapp', 'discord'] as $needle) {
        if (str_contains($ua, $needle)) {
            return true;
        }
    }
    return false;
}

/**
 * Render a partial with a data array and return the produced HTML.
 *
 * Uses an isolated function scope (no extract(), so the template can only see
 * the variables explicitly passed in) and always restores the output buffer.
 */
function render_view(string $view, array $data = []): string
{
    $file = __DIR__ . '/partials/' . $view . '.php';
    if (!is_file($file)) {
        return '';
    }

    $level = ob_get_level();
    ob_start();
    try {
        (static function (string $__file, array $__data): void {
            foreach ($__data as $__key => $__value) {
                if (is_string($__key) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $__key) === 1) {
                    ${$__key} = $__value;
                }
            }
            include $__file;
        })($file, $data);
        return (string) ob_get_contents();
    } finally {
        // Drop any buffer the template may have left open.
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }
}

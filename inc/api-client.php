<?php
declare(strict_types=1);
// Typed API client: one function per endpoint, cached, with mapped errors.

/**
 * Result envelope shared by every api_* function.
 *
 * @return array{ok:bool, data:mixed, total_pages:int|null, status:int, error:string|null, meta:array<string,mixed>}
 */
function api_result(bool $ok, mixed $data, ?int $totalPages, int $status, ?string $error, array $meta = []): array
{
    return [
        'ok' => $ok,
        'data' => $data,
        'total_pages' => $totalPages,
        'status' => $status,
        'error' => $error,
        'meta' => $meta,
    ];
}

/** Map an upstream status code onto a message a visitor can understand. */
function api_error_message(int $status, ?string $upstream = null): string
{
    $upstream = $upstream !== null ? trim($upstream) : '';
    return match (true) {
        $status === 0 => 'The wallpaper service could not be reached.',
        $status === 400 => $upstream !== '' ? $upstream : 'That request was not accepted by the wallpaper service.',
        $status === 404 => 'That wallpaper does not exist.',
        $status === 429 => 'Too many requests — the wallpaper service needs a short break.',
        $status === 502, $status === 504 => 'The source site is busy right now. Please retry in a moment.',
        $status >= 500 => 'The wallpaper service hit an unexpected problem.',
        $upstream !== '' => $upstream,
        default => 'Something went wrong while loading wallpapers.',
    };
}

/** Build a fully qualified API URL with the base defined in config.php. */
function api_url(string $path, array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    $query = array_filter($query, static fn ($v): bool => $v !== null && $v !== '');
    $url = API_BASE . $path;
    if ($query !== []) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

/** Normalise one wallpaper row; every field is nullable upstream. */
function normalise_wallpaper(mixed $item, string $provider): ?array
{
    if (!is_array($item)) {
        return null;
    }
    $id = isset($item['id']) && $item['id'] !== '' ? (string) $item['id'] : '';
    $title = isset($item['title']) && is_string($item['title']) ? trim($item['title']) : '';
    $thumb = isset($item['thumb']) && is_string($item['thumb']) ? $item['thumb'] : '';
    $link = isset($item['link']) && is_string($item['link']) ? $item['link'] : '';
    if ($id === '' && $link === '') {
        return null;
    }
    $resolution = isset($item['resolution']) && is_string($item['resolution']) ? $item['resolution'] : null;
    return [
        'id' => $id,
        'title' => $title,
        'thumb' => $thumb,
        'link' => $link,
        'resolution' => $resolution,
        'provider' => $provider,
    ];
}

/** Normalise a wallpaper list payload. */
function normalise_wallpapers(mixed $items, string $provider): array
{
    if (!is_array($items)) {
        return [];
    }
    $out = [];
    foreach ($items as $item) {
        $normalised = normalise_wallpaper($item, $provider);
        if ($normalised !== null) {
            $out[] = $normalised;
        }
    }
    return $out;
}

/** Read X-Total-Pages as an integer, or null when the header is absent. */
function api_total_pages(array $headers): ?int
{
    $raw = $headers['x-total-pages'] ?? null;
    if ($raw === null || !is_string($raw)) {
        return null;
    }
    $raw = trim($raw);
    if (preg_match('/^\d+$/', $raw) !== 1) {
        return null;
    }
    return (int) $raw;
}

/**
 * Single cached request against the API.
 *
 * @return array{ok:bool, data:mixed, total_pages:int|null, status:int, error:string|null, meta:array<string,mixed>}
 */
function api_request(string $path, array $query, string $cacheKey, bool $refresh = false): array
{
    $url = api_url($path, $query);

    if ($refresh) {
        cache_forget($cacheKey);
    }

    $payload = cache_remember($cacheKey, CACHE_TTL, static function () use ($url): array {
        $response = http_json($url);
        $status = (int) $response['status'];
        $totalPages = api_total_pages($response['headers']);
        $json = $response['json'];
        $upstreamMessage = null;
        if (is_array($json) && isset($json['error']) && is_string($json['error'])) {
            $upstreamMessage = $json['error'];
        }

        if ($response['error'] !== null) {
            return [
                'status' => $status > 0 ? $status : 0,
                'json' => null,
                'error' => api_error_message($status > 0 ? $status : 0, $response['error']),
                'total_pages' => $totalPages,
                'ms' => $response['ms'],
                'cache' => $response['headers']['x-cache'] ?? null,
                'retry_after' => $response['headers']['retry-after'] ?? null,
            ];
        }

        if ($status < 200 || $status >= 300) {
            return [
                'status' => $status,
                'json' => null,
                'error' => api_error_message($status, $upstreamMessage),
                'total_pages' => $totalPages,
                'ms' => $response['ms'],
                'cache' => $response['headers']['x-cache'] ?? null,
                'retry_after' => $response['headers']['retry-after'] ?? null,
            ];
        }

        return [
            'status' => $status,
            'json' => $json,
            'error' => null,
            'total_pages' => $totalPages,
            'ms' => $response['ms'],
            'cache' => $response['headers']['x-cache'] ?? null,
            'retry_after' => $response['headers']['retry-after'] ?? null,
        ];
    });

    $status = (int) ($payload['status'] ?? 0);
    $error = $payload['error'] ?? null;
    $meta = [
        'ms' => (int) ($payload['ms'] ?? 0),
        'cache' => $payload['cache'] ?? null,
        'retry_after' => isset($payload['retry_after']) ? (int) $payload['retry_after'] : null,
        'url' => $url,
    ];

    if ($error !== null) {
        return api_result(false, null, $payload['total_pages'] ?? null, $status, (string) $error, $meta);
    }
    return api_result(true, $payload['json'] ?? null, $payload['total_pages'] ?? null, $status, null, $meta);
}

/** Categories for a provider (empty array for providers without support). */
function api_categories(string $provider, bool $refresh = false): array
{
    if (!in_array($provider, provider_ids(), true)) {
        return api_result(false, [], null, 400, 'Unknown provider.', ['url' => null]);
    }
    if (!provider_supports($provider, 'categories')) {
        return api_result(true, [], null, 200, null, ['url' => null, 'ms' => 0]);
    }

    $result = api_request('/api/categories', ['provider' => $provider], $provider . ':categories', $refresh);
    if (!$result['ok']) {
        return $result;
    }

    $rows = is_array($result['data']) ? $result['data'] : [];
    $categories = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $name = isset($row['name']) && is_string($row['name']) ? trim($row['name']) : '';
        $slug = isset($row['slug']) && is_string($row['slug']) ? sanitize_segment($row['slug']) : '';
        if ($slug === '') {
            continue;
        }
        $categories[] = [
            'name' => $name !== '' ? $name : ucfirst(str_replace(['-', '_'], ' ', $slug)),
            'slug' => $slug,
            'url' => isset($row['url']) && is_string($row['url']) ? $row['url'] : '/' . $slug . '/',
        ];
    }

    return api_result(true, $categories, $result['total_pages'], $result['status'], null, $result['meta']);
}

/** A page of the main listing, optionally scoped to a path/collection slug. */
function api_wallpapers(string $provider, int $page, string $path = '', bool $refresh = false): array
{
    if (!in_array($provider, provider_ids(), true)) {
        return api_result(false, [], null, 400, 'Unknown provider.', ['url' => null]);
    }
    $page = max(1, min($page, MAX_PAGE));
    $path = sanitize_segment($path);
    if ($provider === 'wallpaperaccess' && $page > 1) {
        // WallpaperAccess listings are single-page; page > 1 is a 400 upstream.
        $page = 1;
    }

    $query = ['provider' => $provider, 'page' => $page];
    if ($path !== '') {
        $query['slug'] = $path;
    }
    if ($refresh) {
        $query['refresh'] = '1';
    }

    $key = $provider . ':list:' . ($path !== '' ? $path : 'all') . ':p' . $page . ($refresh ? ':r' : '');
    $result = api_request('/api/wallpapers', $query, $key, $refresh);
    if (!$result['ok']) {
        return $result;
    }

    $items = normalise_wallpapers($result['data'], $provider);
    return api_result(true, $items, $result['total_pages'], $result['status'], null, $result['meta']);
}

/** A page of a 4KWallpapers category. */
function api_category(string $provider, string $slug, int $page, bool $refresh = false): array
{
    if (!in_array($provider, provider_ids(), true)) {
        return api_result(false, [], null, 400, 'Unknown provider.', ['url' => null]);
    }
    if ($provider === 'wallpaperaccess') {
        // WA has no category endpoint: its categories are collection slugs.
        return api_wallpapers($provider, 1, $slug, $refresh);
    }
    $slug = sanitize_segment($slug);
    if ($slug === '') {
        return api_result(false, [], null, 400, 'Missing category.', ['url' => null]);
    }
    $page = max(1, min($page, MAX_PAGE));

    $query = ['provider' => $provider, 'page' => $page];
    if ($refresh) {
        $query['refresh'] = '1';
    }
    $key = $provider . ':cat:' . $slug . ':p' . $page . ($refresh ? ':r' : '');
    $result = api_request('/api/category/' . rawurlencode($slug), $query, $key, $refresh);
    if (!$result['ok']) {
        return $result;
    }
    return api_result(true, normalise_wallpapers($result['data'], $provider), $result['total_pages'], $result['status'], null, $result['meta']);
}

/** Search results for a provider that supports search. */
function api_search(string $provider, string $query, int $page, bool $refresh = false): array
{
    if (!in_array($provider, provider_ids(), true)) {
        return api_result(false, [], null, 400, 'Unknown provider.', ['url' => null]);
    }
    if (!provider_supports($provider, 'search')) {
        return api_result(false, [], null, 400, 'Search is not available for this provider.', ['url' => null]);
    }
    $query = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $query) ?? '');
    $query = mb_substr($query, 0, 80, 'UTF-8');
    if ($query === '') {
        return api_result(false, [], null, 400, 'Enter a search term.', ['url' => null]);
    }
    $page = max(1, min($page, MAX_PAGE));

    $params = ['provider' => $provider, 'page' => $page];
    if ($refresh) {
        $params['refresh'] = '1';
    }
    $key = $provider . ':search:' . mb_strtolower($query, 'UTF-8') . ':p' . $page . ($refresh ? ':r' : '');
    $result = api_request('/api/search/' . rawurlencode($query), $params, $key, $refresh);
    if (!$result['ok']) {
        return $result;
    }
    return api_result(true, normalise_wallpapers($result['data'], $provider), $result['total_pages'], $result['status'], null, $result['meta']);
}

/** Full details for one wallpaper (provider-specific shape, normalised). */
function api_details(string $provider, string $category, string $slug, bool $refresh = false): array
{
    if (!in_array($provider, provider_ids(), true)) {
        return api_result(false, null, null, 400, 'Unknown provider.', ['url' => null]);
    }
    $category = sanitize_segment($category);
    $slug = sanitize_segment($slug);
    if ($category === '' || $slug === '') {
        return api_result(false, null, null, 400, 'Missing wallpaper identifier.', ['url' => null]);
    }

    $query = ['provider' => $provider];
    if ($refresh) {
        $query['refresh'] = '1';
    }
    $key = $provider . ':details:' . $category . '/' . $slug . ($refresh ? ':r' : '');
    $path = '/api/wallpaper/' . rawurlencode($category) . '/' . rawurlencode($slug);
    $result = api_request($path, $query, $key, $refresh);
    if (!$result['ok']) {
        return $result;
    }
    $details = normalise_details($result['data'], $provider);
    if ($details === null) {
        return api_result(false, null, null, 404, 'That wallpaper does not exist.', $result['meta']);
    }
    return api_result(true, $details, $result['total_pages'], $result['status'], null, $result['meta']);
}

/**
 * Normalise a details payload into one shape for both providers.
 *
 * 4K returns downloadLinks[] + tags[]; WallpaperAccess returns a single
 * image/downloadLink at collection level.
 */
function normalise_details(mixed $raw, string $provider): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $title = isset($raw['title']) && is_string($raw['title']) ? trim($raw['title']) : '';
    $description = isset($raw['description']) && is_string($raw['description']) ? trim($raw['description']) : '';
    $id = isset($raw['id']) && $raw['id'] !== '' ? (string) $raw['id'] : '';

    $links = [];
    if (isset($raw['downloadLinks']) && is_array($raw['downloadLinks'])) {
        foreach ($raw['downloadLinks'] as $entry) {
            if (!is_array($entry) || !isset($entry['url']) || !is_string($entry['url'])) {
                continue;
            }
            if (preg_match('#^https://#i', $entry['url']) !== 1) {
                continue;
            }
            $resolution = isset($entry['resolution']) && is_string($entry['resolution']) ? $entry['resolution'] : '';
            $links[] = ['resolution' => $resolution, 'url' => $entry['url']];
        }
    }

    $singleImage = isset($raw['image']) && is_string($raw['image']) ? $raw['image'] : '';
    $singleDownload = isset($raw['downloadLink']) && is_string($raw['downloadLink']) ? $raw['downloadLink'] : '';
    $resolution = isset($raw['resolution']) && is_string($raw['resolution']) ? $raw['resolution'] : '';

    if ($links === [] && $singleDownload !== '' && preg_match('#^https://#i', $singleDownload) === 1) {
        $links[] = ['resolution' => $resolution, 'url' => $singleDownload];
    }

    $tags = [];
    if (isset($raw['tags']) && is_array($raw['tags'])) {
        foreach ($raw['tags'] as $tag) {
            if (is_string($tag) && trim($tag) !== '') {
                $tags[] = trim($tag);
            }
        }
    }

    $pageUrl = isset($raw['pageUrl']) && is_string($raw['pageUrl']) ? $raw['pageUrl'] : '';

    if ($links === [] && $singleImage === '') {
        // Nothing usable to show or download.
        return null;
    }

    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'download_links' => $links,
        'tags' => array_values(array_unique($tags)),
        'image' => $singleImage !== '' ? $singleImage : ($links[0]['url'] ?? ''),
        'resolution' => $resolution,
        'page_url' => $pageUrl,
        'provider' => $provider,
    ];
}

/** Health probe used by the footer status line (cached briefly). */
function api_health(): array
{
    return cache_remember('api:health', 120, static function (): array {
        $response = http_json(API_BASE . '/', ['timeout' => 6, 'connect_timeout' => 4]);
        return [
            'ok' => $response['status'] >= 200 && $response['status'] < 300,
            'status' => $response['status'],
            'ms' => $response['ms'],
        ];
    });
}

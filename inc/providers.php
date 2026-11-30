<?php
declare(strict_types=1);
// Provider metadata, request resolution and URL mapping for both providers.

/**
 * Provider catalogue.
 *
 * @return array<string, array{id:string,name:string,short:string,homepage:string,note:string,
 *                             supports:array{categories:bool,list:bool,search:bool,details:bool}}>
 */
function providers(): array
{
    static $providers = null;
    if ($providers !== null) {
        return $providers;
    }
    return $providers = [
        '4kwallpapers' => [
            'id' => '4kwallpapers',
            'name' => '4KWallpapers',
            'short' => '4K',
            'homepage' => 'https://4kwallpapers.com',
            'note' => 'Full catalogue with categories, search and per-resolution downloads.',
            'supports' => ['categories' => true, 'list' => true, 'search' => true, 'details' => true],
        ],
        'wallpaperaccess' => [
            'id' => 'wallpaperaccess',
            'name' => 'WallpaperAccess',
            'short' => 'WA',
            'homepage' => 'https://wallpaperaccess.com',
            'note' => 'Curated single-page collections. No search and no per-resolution listing.',
            'supports' => ['categories' => false, 'list' => true, 'search' => false, 'details' => true],
        ],
    ];
}

/** Provider ids only, used for allowlist checks. */
function provider_ids(): array
{
    return array_keys(providers());
}

/** A provider's display name with a safe fallback. */
function provider_name(string $provider): string
{
    return providers()[$provider]['name'] ?? 'Wallpaper source';
}

/** Whether the given provider supports a capability. */
function provider_supports(string $provider, string $capability): bool
{
    return (bool) (providers()[$provider]['supports'][$capability] ?? false);
}

/**
 * Resolve the active provider from the request.
 *
 * Invalid values fall back to the default provider, but a flag is exposed so
 * the UI can show a non-fatal notice instead of failing the page.
 *
 * @return array{provider:string, requested:string, invalid:bool}
 */
function provider_from_request(): array
{
    $requested = input_string('provider', '', 64);
    if ($requested === '') {
        return ['provider' => DEFAULT_PROVIDER, 'requested' => '', 'invalid' => false];
    }
    if (in_array($requested, provider_ids(), true)) {
        return ['provider' => $requested, 'requested' => $requested, 'invalid' => false];
    }
    return ['provider' => DEFAULT_PROVIDER, 'requested' => $requested, 'invalid' => true];
}

/** Detail URL segments for a list item. */
function wallpaper_route(array $item, string $provider): array
{
    $link = (string) ($item['link'] ?? '');
    $id = (string) ($item['id'] ?? '');

    if ($provider === '4kwallpapers') {
        $path = (string) parse_url($link, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', $path), static fn ($s) => $s !== ''));
        $slug = '';
        if ($segments !== []) {
            $slug = (string) preg_replace('/\.html?$/i', '', (string) end($segments));
        }
        $category = count($segments) >= 2 ? $segments[0] : '';
        return [
            'category' => sanitize_segment($category),
            'slug' => sanitize_segment($slug) !== '' ? sanitize_segment($slug) : sanitize_segment($id),
        ];
    }

    // WallpaperAccess: links are absolute download URLs of the form
    // /download/{collection}-{id}; fall back to the item id alone.
    $collection = '';
    if (preg_match('#/download/([A-Za-z0-9._~-]+?)(?:-\d+)?/?$#', $link, $m) === 1) {
        $collection = $m[1];
    }
    return [
        'collection' => sanitize_segment($collection),
        'id' => sanitize_segment($id),
    ];
}

/** Keep only characters the API's slug grammar allows. */
function sanitize_segment(string $segment): string
{
    $segment = trim($segment);
    if ($segment === '') {
        return '';
    }
    $clean = preg_replace('/[^A-Za-z0-9._~%\-]/', '', $segment) ?? '';
    return mb_substr($clean, 0, 120, 'UTF-8');
}

/** Internal details URL for a list item (always built through this helper). */
function details_url(array $item, string $provider, ?string $collectionSlug = null): string
{
    if ($provider === 'wallpaperaccess') {
        $route = wallpaper_route($item, $provider);
        $collection = $collectionSlug !== null && $collectionSlug !== ''
            ? sanitize_segment($collectionSlug)
            : ($route['collection'] ?? '');
        return url('details.php', [
            'provider' => $provider,
            'collection' => $collection,
            'id' => (string) ($item['id'] ?? ''),
        ]);
    }

    $route = wallpaper_route($item, $provider);
    return url('details.php', [
        'provider' => $provider,
        'category' => $route['category'],
        'slug' => $route['slug'],
    ]);
}

/** Absolute original URL of the upstream page/image for a list item. */
function card_origin_url(array $item, string $provider): string
{
    $link = (string) ($item['link'] ?? '');
    if ($provider === '4kwallpapers') {
        if (preg_match('#^https?://#i', $link) === 1) {
            return $link;
        }
        if ($link !== '' && str_starts_with($link, '/')) {
            return providers()['4kwallpapers']['homepage'] . $link;
        }
        return providers()['4kwallpapers']['homepage'];
    }
    if (preg_match('#^https?://#i', $link) === 1) {
        return $link;
    }
    if ($link !== '' && str_starts_with($link, '/')) {
        return providers()['wallpaperaccess']['homepage'] . $link;
    }
    return providers()['wallpaperaccess']['homepage'];
}

/**
 * Proxied image URL for any upstream image.
 * Always goes through endpoints/image.php so the browser never hotlinks.
 */
function image_url(?string $src, int $width = CARD_IMAGE_WIDTH): string
{
    $src = trim((string) $src);
    if ($src === '' || !str_starts_with($src, 'https://')) {
        return url('assets/img/placeholder.svg');
    }
    return url('endpoints/image.php', ['src' => $src, 'w' => $width > 0 ? $width : null]);
}

/** Proxied download URL for an upstream file. */
function download_url(string $src, string $name): string
{
    return url('endpoints/download.php', ['src' => $src, 'name' => $name]);
}

/** A filename-safe slug for download names. */
function filename_slug(string $value, int $limit = 70): string
{
    $slug = strtolower(trim($value));
    $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'wallpaper';
    }
    return mb_substr($slug, 0, $limit, 'UTF-8');
}

/** Category/collection list used by the explore filter for a provider. */
function provider_categories(string $provider): array
{
    if ($provider === 'wallpaperaccess') {
        return array_map(
            static fn (string $slug): array => [
                'name' => ucfirst(str_replace(['-', '_'], ' ', $slug)),
                'slug' => $slug,
                'url' => '/',
            ],
            WA_COLLECTIONS
        );
    }
    $result = api_categories($provider);
    return $result['ok'] && is_array($result['data']) ? $result['data'] : [];
}

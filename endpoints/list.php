<?php
declare(strict_types=1);
// JSON endpoint: the next page of wallpapers, rendered with the shared card partial.

require_once __DIR__ . '/../inc/bootstrap.php';

/**
 * Emit a JSON payload and stop.
 *
 * @param array<string,mixed> $payload
 */
function list_respond(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: public, max-age=60, stale-while-revalidate=120');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$providerInfo = provider_from_request();
$provider = $providerInfo['provider'];
$page = input_page();
$query = input_query();
$category = sanitize_segment(input_string('category', '', 120));
$collection = sanitize_segment(input_string('collection', '', 120));
$slug = sanitize_segment(input_string('slug', '', 120));
$refresh = input_string('refresh', '') === '1';

/* WallpaperAccess listings are single-page: never ask for page > 1. */
if ($provider === 'wallpaperaccess') {
    $page = 1;
}

if ($query !== '') {
    if (!provider_supports($provider, 'search')) {
        list_respond(['html' => '', 'totalPages' => 0, 'page' => 1, 'count' => 0, 'hasMore' => false, 'error' => 'Search is available with 4KWallpapers only.'], 400);
    }
    $result = api_search($provider, $query, $page, $refresh);
} elseif ($provider === 'wallpaperaccess') {
    $scope = $collection !== '' ? $collection : $slug;
    $result = api_wallpapers($provider, 1, $scope, $refresh);
} elseif ($category !== '') {
    $result = api_category($provider, $category, $page, $refresh);
} elseif ($slug !== '') {
    $result = api_wallpapers($provider, $page, $slug, $refresh);
} else {
    $result = api_wallpapers($provider, $page, '', $refresh);
}

if (!$result['ok']) {
    list_respond([
        'html' => '',
        'totalPages' => 0,
        'page' => $page,
        'count' => 0,
        'hasMore' => false,
        'error' => (string) ($result['error'] ?? 'The listing could not be loaded.'),
    ], 200);
}

$items = is_array($result['data']) ? $result['data'] : [];
$totalPages = $result['total_pages'];

$html = '';
foreach ($items as $index => $item) {
    // Same partial as the first page, wrapped in the same <li> the grid uses.
    $html .= '<li class="grid__item">' . render_view('wallpaper-card', [
        'item' => $item,
        'provider' => $provider,
        'index' => $index,
        'compact' => false,
        'collection' => $provider === 'wallpaperaccess' ? ($collection !== '' ? $collection : $slug) : null,
    ]) . '</li>';
}

$hasMore = false;
if ($totalPages !== null && $totalPages > 0) {
    $hasMore = $page < $totalPages;
}

/* Preview dropdown payload: only built for the search form (small and cheap). */
$suggestions = [];
if ($query !== '') {
    foreach (array_slice($items, 0, 5) as $item) {
        $suggestions[] = [
            'title' => (string) ($item['title'] !== '' ? $item['title'] : 'Wallpaper ' . $item['id']),
            'href' => details_url($item, $provider),
            'thumb' => image_url((string) ($item['thumb'] ?? ''), 160),
            'meta' => provider_name($provider) . ($item['resolution'] !== null ? ' · ' . format_resolution($item['resolution']) : ''),
        ];
    }
}

list_respond([
    'html' => $html,
    'totalPages' => $totalPages ?? 0,
    'page' => $page,
    'count' => count($items),
    'hasMore' => $hasMore,
    'suggestions' => $suggestions,
    'error' => null,
]);

<?php
declare(strict_types=1);
// Router for `php -S localhost:8000 router.php` (built-in server only).

$uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$uri = rawurldecode($uri);
$root = __DIR__;

// Never serve the runtime cache directory or dotfiles.
if (preg_match('#^(/cache/|/\.)#', $uri) === 1) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not found';
    return true;
}

// Serve real static files as-is.
if ($uri !== '/' && is_file($root . $uri)) {
    return false;
}

/** Forward a request to a PHP entry point. */
$dispatch = static function (string $script) use ($root): bool {
    $target = $root . '/' . $script;
    if (!is_file($target)) {
        return false;
    }
    $_SERVER['SCRIPT_NAME'] = '/' . $script;
    $_SERVER['SCRIPT_FILENAME'] = $target;
    require $target;
    return true;
};

// Pretty URLs, mirroring .htaccess.
// 4K:   /wallpaper/4kwallpapers/anime/dandadan-season-3-27978
// WA:   /wallpaper/wallpaperaccess/anime/435
if (preg_match('#^/wallpaper/([^/]+)/([^/]+)/([^/]+)/?$#', $uri, $m) === 1) {
    $_GET['provider'] = $m[1];
    if (strtolower($m[1]) === 'wallpaperaccess') {
        $_GET['collection'] = $m[2];
        $_GET['id'] = $m[3];
    } else {
        $_GET['category'] = $m[2];
        $_GET['slug'] = $m[3];
    }
    return $dispatch('details.php');
}

if ($uri === '/explore' || $uri === '/explore/') {
    return $dispatch('explore.php');
}
if ($uri === '/search' || $uri === '/search/') {
    return $dispatch('search.php');
}
if ($uri === '/details' || $uri === '/details/') {
    return $dispatch('details.php');
}
if ($uri === '/sitemap.xml') {
    return $dispatch('sitemap.php');
}
if ($uri === '/robots.txt') {
    header('Content-Type: text/plain; charset=UTF-8');
    require $root . '/robots.txt';
    return true;
}
if ($uri === '/' || $uri === '/index.php') {
    return $dispatch('index.php');
}

// Plain script URLs keep working (/explore.php?category=anime).
if (preg_match('#^/([a-z0-9_-]+\.php)$#', $uri, $m) === 1 && is_file($root . '/' . $m[1])) {
    return $dispatch($m[1]);
}

http_response_code(404);
return $dispatch('404.php');

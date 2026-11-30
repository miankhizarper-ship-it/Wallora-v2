<?php
declare(strict_types=1);
// Request bootstrap: config, error handling, security headers, includes.

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'WallScape requires PHP 8.1 or newer. Running ' . PHP_VERSION . '.';
    exit;
}

require_once __DIR__ . '/../config.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');        // never leak stack traces to visitors
ini_set('log_errors', '1');
ini_set('default_charset', 'UTF-8');
mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/cache.php';
require_once __DIR__ . '/http.php';
require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/api-client.php';

/* -------------------------------------------------------------------------
 * Error handling: log everything, show a calm page instead of a stack trace.
 * ---------------------------------------------------------------------- */

set_exception_handler(static function (Throwable $e): void {
    error_log('WallScape: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Something went wrong · ' . e(SITE_NAME) . '</title>';
    echo '<link rel="stylesheet" href="' . e(url('assets/css/style.css')) . '"></head><body>';
    echo '<main id="main" class="container section"><h1>Something went wrong</h1>';
    echo '<p class="text-muted">The page could not be rendered. Please try again in a moment.</p>';
    echo '<p><a class="btn btn--primary" href="' . e(url('index.php')) . '">Back to home</a></p>';
    echo '</main></body></html>';
});

set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }
    error_log(sprintf('WallScape PHP[%d]: %s in %s:%d', $severity, $message, $file, $line));
    return true; // handled: keep the response clean of notices
});

/* -------------------------------------------------------------------------
 * Session (download rate limiting + small UI preferences)
 * ---------------------------------------------------------------------- */

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = is_https();
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => detected_base_path() === '' ? '/' : detected_base_path() . '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('wallscape');
    @session_start();
}

/* -------------------------------------------------------------------------
 * Security headers
 * ---------------------------------------------------------------------- */

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "img-src 'self' data:; "
        . "style-src 'self'; "
        . "script-src 'self' 'nonce-" . csp_nonce() . "'; "
        . "font-src 'self'; "
        . "connect-src 'self'; "
        . "media-src 'self'; "
        . "object-src 'none'; "
        . "frame-ancestors 'none'; "
        . "base-uri 'none'; "
        . "form-action 'self'"
    );
}


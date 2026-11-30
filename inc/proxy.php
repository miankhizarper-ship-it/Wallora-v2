<?php
declare(strict_types=1);
// Shared allowlist validation for the image and download proxies.

/**
 * Validate an upstream URL for proxying.
 *
 * Rules: absolute https URL, hostname in ALLOWED_IMAGE_HOSTS, no credentials,
 * no explicit port, no path traversal, no private ranges or IP literals.
 *
 * @return array{ok:bool, url?:string, host?:string, error?:string}
 */
function proxy_validate_url(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return ['ok' => false, 'error' => 'Missing source URL.'];
    }
    if (strlen($raw) > 2048) {
        return ['ok' => false, 'error' => 'Source URL is too long.'];
    }
    if (str_contains($raw, '..')) {
        return ['ok' => false, 'error' => 'Source URL contains an invalid path.'];
    }
    if (preg_match('/[\x00-\x20\x7F]/', $raw) === 1) {
        return ['ok' => false, 'error' => 'Source URL contains invalid characters.'];
    }
    if (filter_var($raw, FILTER_VALIDATE_URL) === false) {
        return ['ok' => false, 'error' => 'Source URL is not valid.'];
    }

    $parts = parse_url($raw);
    if (!is_array($parts)) {
        return ['ok' => false, 'error' => 'Source URL could not be parsed.'];
    }
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if ($scheme !== 'https') {
        return ['ok' => false, 'error' => 'Only https sources are allowed.'];
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return ['ok' => false, 'error' => 'Credentials in the source URL are not allowed.'];
    }
    if (isset($parts['port']) && (int) $parts['port'] !== 443) {
        return ['ok' => false, 'error' => 'Custom ports are not allowed.'];
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    if ($host === '') {
        return ['ok' => false, 'error' => 'Source URL has no host.'];
    }
    // Reject raw IP literals outright: the allowlist is hostname-based.
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return ['ok' => false, 'error' => 'IP addresses are not allowed.'];
    }
    if (!in_array($host, ALLOWED_IMAGE_HOSTS, true)) {
        return ['ok' => false, 'error' => 'That host is not allowed.'];
    }

    return ['ok' => true, 'url' => $raw, 'host' => $host];
}

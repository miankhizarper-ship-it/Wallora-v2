<?php
declare(strict_types=1);
// cURL transport: structured results, timeouts, one retry, never throws.

/**
 * cURL handle with the shared defaults applied (UA, gzip, timeouts).
 *
 * The protocol allowlist is https-only, except for a plain-http target, which
 * only happens when API_BASE points at a local/dev server. Proxied image and
 * download URLs are validated separately and are always https.
 */
function http_handle(string $url = ''): CurlHandle
{
    $ch = curl_init();
    if ($ch === false) {
        throw new RuntimeException('Unable to initialise cURL');
    }
    curl_setopt_array($ch, [
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; WallScape/1.0; +https://example.invalid/bot)',
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_ENCODING => '',          // lets cURL negotiate gzip/br and decode it
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => str_starts_with(strtolower($url), 'http://')
            ? CURLPROTO_HTTP | CURLPROTO_HTTPS
            : CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    return $ch;
}

/**
 * Normalise response headers into a lowercase-keyed map.
 *
 * @param array<string, string>|string $rawHeaders
 * @return array<string, string>
 */
function http_normalise_headers(array|string $rawHeaders): array
{
    $headers = [];
    if (!is_array($rawHeaders)) {
        return $headers;
    }
    foreach ($rawHeaders as $line) {
        $pos = strpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $pos)));
        $value = trim(substr($line, $pos + 1));
        if ($name !== '') {
            $headers[$name] = $value;
        }
    }
    return $headers;
}

/**
 * Perform one HTTP request.
 *
 * @param array<string, mixed> $opts
 *        - headers: array<string,string>
 *        - timeout: int seconds
 *        - connect_timeout: int seconds
 *        - sink: callable|resource receiving body chunks (streaming mode)
 *        - method: 'GET'|'HEAD'
 * @return array{status:int, headers:array<string,string>, body:string|null, raw:string, error:string|null, ms:int}
 */
function http_request(string $url, array $opts = []): array
{
    $started = hrtime(true);
    $handle = http_handle($url);

    $headers = $opts['headers'] ?? [];
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = $name . ': ' . $value;
    }

    $ch = $handle;
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headerLines);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, (int) ($opts['connect_timeout'] ?? 5));
    curl_setopt($ch, CURLOPT_TIMEOUT, (int) ($opts['timeout'] ?? 20));

    if (($opts['method'] ?? 'GET') === 'HEAD') {
        curl_setopt($ch, CURLOPT_NOBODY, true);
    }

    $received = [];
    curl_setopt(
        $ch,
        CURLOPT_HEADERFUNCTION,
        static function ($handle, string $line) use (&$received): int {
            $received[] = $line;
            return strlen($line);
        }
    );

    $body = '';
    $sink = $opts['sink'] ?? null;
    if ($sink !== null) {
        // Streaming mode: hand chunks to the caller instead of buffering.
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, $sink);
    }

    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = $errno === 0 ? null : curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $ms = (int) ((hrtime(true) - $started) / 1_000_000);

    if ($sink === null && is_string($response)) {
        $body = $response;
    }

    return [
        'status' => $status,
        'headers' => http_normalise_headers($received),
        'body' => $sink === null ? $body : null,
        'raw' => $sink === null ? $body : '',
        'error' => $error,
        'ms' => $ms,
    ];
}

/**
 * Fetch JSON, retrying once on transport errors and 5xx (never on 4xx).
 *
 * @param array<string, mixed> $opts passed to http_request()
 * @return array{status:int, headers:array<string,string>, json:mixed, raw:string, error:string|null, ms:int}
 */
function http_json(string $url, array $opts = []): array
{
    $opts['headers'] = array_merge(
        ['Accept' => 'application/json', 'Accept-Encoding' => 'gzip'],
        $opts['headers'] ?? []
    );

    $attempt = 0;
    $last = null;
    while ($attempt < 2) {
        $result = http_request($url, $opts);
        $last = $result;
        $isRetryable = $result['error'] !== null || $result['status'] >= 500;
        if (!$isRetryable || $attempt === 1) {
            break;
        }
        $attempt++;
        usleep(150_000);
    }

    $result = $last ?? ['status' => 0, 'headers' => [], 'body' => '', 'raw' => '', 'error' => 'no response', 'ms' => 0];
    $json = null;
    if ($result['error'] === null && $result['raw'] !== '') {
        $decoded = json_decode($result['raw'], true);
        if (is_array($decoded)) {
            $json = $decoded;
        } elseif ($result['status'] >= 200 && $result['status'] < 300) {
            // A 2xx body that is not JSON is a protocol error, not an API error.
            $result['error'] = 'Invalid JSON in response';
        }
    }

    return [
        'status' => (int) $result['status'],
        'headers' => $result['headers'],
        'json' => $json,
        'raw' => $result['raw'],
        'error' => $result['error'],
        'ms' => (int) $result['ms'],
    ];
}

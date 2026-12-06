<?php
/**
 * DNS-over-HTTPS (DoH) Resolver with TTL Caching and Circuit Breaker.
 * Designed for shared PHP hosting to resolve geo-blocked API hosts (e.g. Gemini)
 * via a custom DoH endpoint and pin the resolved IP via CURLOPT_RESOLVE.
 */

const DOH_DEFAULT_URL = 'https://dns.delusional.ir/dns-query';
const DOH_MIN_TTL_SECONDS = 300; // Minimum 5-minute DNS cache
const DOH_MAX_TTL_SECONDS = 1800; // Maximum 30-minute DNS cache
const DOH_CIRCUIT_BREAKER_FAILURES = 3; // Trip circuit breaker after 3 consecutive failures
const DOH_CIRCUIT_BREAKER_COOLDOWN = 300; // Disable requests for 5 minutes when tripped

/**
 * Build cache key for a given host and DoH endpoint.
 */
function dohCacheKey(string $host, string $dohUrl): string
{
    return 'absocks_doh_' . md5(strtolower(trim($host)) . '|' . trim($dohUrl));
}

/**
 * Resolve writable cache directory for DoH state, preferring system temp dir.
 */
function dohCacheDir(): string
{
    $sysTmp = rtrim((string) sys_get_temp_dir(), '/\\');
    if ($sysTmp !== '' && @is_dir($sysTmp) && @is_writable($sysTmp)) {
        $dir = $sysTmp . '/absocks_doh_cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            return $dir;
        }
    }

    $fallbackDir = APP_ROOT . '/cache/doh';
    if (!is_dir($fallbackDir)) {
        @mkdir($fallbackDir, 0755, true);
    }
    $htaccess = $fallbackDir . '/.htaccess';
    if (is_dir($fallbackDir) && !is_file($htaccess)) {
        @file_put_contents($htaccess, "Require all denied\n");
    }
    return $fallbackDir;
}

/**
 * Read cached DoH & circuit-breaker state from APCu or atomic file cache.
 *
 * @return array{ip: ?string, expires_at: int, failures: int, disabled_until: int}
 */
function dohCacheReadState(string $host, string $dohUrl = DOH_DEFAULT_URL): array
{
    $default = [
        'ip'             => null,
        'expires_at'     => 0,
        'failures'       => 0,
        'disabled_until' => 0,
    ];
    $key = dohCacheKey($host, $dohUrl);

    if (function_exists('apcu_enabled') && apcu_enabled()) {
        $ok = false;
        $data = apcu_fetch($key, $ok);
        if ($ok && is_array($data)) {
            return array_merge($default, $data);
        }
    }

    $file = dohCacheDir() . '/' . $key . '.json';
    if (!is_file($file)) {
        return $default;
    }

    $raw = @file_get_contents($file);
    if (!is_string($raw) || $raw === '') {
        return $default;
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? array_merge($default, $decoded) : $default;
}

/**
 * Persist DoH & circuit-breaker state to APCu and atomic file cache.
 */
function dohCacheWriteState(string $host, array $state, string $dohUrl = DOH_DEFAULT_URL): void
{
    $key = dohCacheKey($host, $dohUrl);

    if (function_exists('apcu_enabled') && apcu_enabled()) {
        apcu_store($key, $state, max(DOH_MAX_TTL_SECONDS, DOH_CIRCUIT_BREAKER_COOLDOWN) + 60);
    }

    $dir = dohCacheDir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return;
    }

    $file = $dir . '/' . $key . '.json';
    $json = json_encode($state, JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return;
    }

    $tmp = @tempnam($dir, 'doh_');
    if ($tmp !== false) {
        if (@file_put_contents($tmp, $json) !== false) {
            @chmod($tmp, 0644);
            if (!@rename($tmp, $file)) {
                @unlink($tmp);
            }
            return;
        }
        @unlink($tmp);
    }

    @file_put_contents($file, $json, LOCK_EX);
}

/**
 * Check whether the circuit breaker is currently open (requests temporarily disabled).
 *
 * @return array{open: bool, retry_after: int}
 */
function isDohCircuitOpen(string $host, string $dohUrl = DOH_DEFAULT_URL): array
{
    $state = dohCacheReadState($host, $dohUrl);
    $now = time();

    if ($state['disabled_until'] > $now) {
        return [
            'open'        => true,
            'retry_after' => $state['disabled_until'] - $now,
        ];
    }

    // Auto-reset expired cooldown
    if ($state['disabled_until'] > 0) {
        $state['disabled_until'] = 0;
        $state['failures'] = 0;
        dohCacheWriteState($host, $state, $dohUrl);
    }

    return ['open' => false, 'retry_after' => 0];
}

/**
 * Reset failure counter and circuit breaker after a successful upstream call.
 */
function recordDohSuccess(string $host, string $dohUrl = DOH_DEFAULT_URL): void
{
    $state = dohCacheReadState($host, $dohUrl);
    if ($state['failures'] === 0 && $state['disabled_until'] === 0) {
        return;
    }

    $state['failures'] = 0;
    $state['disabled_until'] = 0;
    dohCacheWriteState($host, $state, $dohUrl);
}

/**
 * Record a failed upstream call and trip the 5-minute circuit breaker after 3 failures.
 *
 * @return array{tripped: bool, failures: int, retry_after: int}
 */
function recordDohFailure(string $host, string $dohUrl = DOH_DEFAULT_URL): array
{
    $state = dohCacheReadState($host, $dohUrl);
    $state['failures'] = (int) $state['failures'] + 1;

    $tripped = false;
    $retryAfter = 0;

    if ($state['failures'] >= DOH_CIRCUIT_BREAKER_FAILURES) {
        $state['disabled_until'] = time() + DOH_CIRCUIT_BREAKER_COOLDOWN;
        $tripped = true;
        $retryAfter = DOH_CIRCUIT_BREAKER_COOLDOWN;
    }

    dohCacheWriteState($host, $state, $dohUrl);

    return [
        'tripped'     => $tripped,
        'failures'    => $state['failures'],
        'retry_after' => $retryAfter,
    ];
}

/**
 * Invalidate only the cached IP (preserving circuit-breaker failure counts).
 */
function invalidateDohHostCache(string $host, string $dohUrl = DOH_DEFAULT_URL): void
{
    $state = dohCacheReadState($host, $dohUrl);
    $state['ip'] = null;
    $state['expires_at'] = 0;
    dohCacheWriteState($host, $state, $dohUrl);
}

/**
 * Build an RFC 1035 / RFC 8484 binary DNS A-record query packet.
 */
function buildDnsQueryPacket(string $host): string
{
    $qname = '';
    foreach (explode('.', trim($host, '.')) as $label) {
        if ($label === '') {
            continue;
        }
        $qname .= chr(strlen($label)) . $label;
    }
    $qname .= "\x00";

    // Header: random 2-byte ID, standard query RD=1 (0x0100), QDCOUNT=1
    $id = random_bytes(2);
    return $id . "\x01\x00\x00\x01\x00\x00\x00\x00\x00\x00" . $qname . "\x00\x01\x00\x01";
}

/**
 * Skip a DNS wireformat domain name (supporting RFC 1035 0xC0 compression pointers).
 */
function skipDnsWireName(string $packet, int $offset): int
{
    $len = strlen($packet);
    while ($offset < $len) {
        $byte = ord($packet[$offset]);
        if ($byte === 0) {
            return $offset + 1;
        }
        if (($byte & 0xC0) === 0xC0) {
            return $offset + 2;
        }
        $offset += 1 + $byte;
    }
    return $len;
}

/**
 * Parse an RFC 8484 binary DNS response packet and extract the first valid IPv4 A record + TTL.
 *
 * @return array{ip: string, ttl: int}|null
 */
function parseDnsAResponse(string $packet): ?array
{
    $len = strlen($packet);
    if ($len < 12) {
        return null;
    }

    $header = unpack('nid/nflags/nqdcount/nancount/nnscount/narcount', substr($packet, 0, 12));
    if (!is_array($header)) {
        return null;
    }

    $rcode = $header['flags'] & 0x0F;
    if ($rcode !== 0 || $header['ancount'] < 1) {
        return null;
    }

    $offset = 12;
    for ($i = 0; $i < $header['qdcount']; $i++) {
        $offset = skipDnsWireName($packet, $offset) + 4; // QTYPE (2) + QCLASS (2)
        if ($offset > $len) {
            return null;
        }
    }

    for ($i = 0; $i < $header['ancount']; $i++) {
        $offset = skipDnsWireName($packet, $offset);
        if ($offset + 10 > $len) {
            return null;
        }

        $rr = unpack('ntype/nclass/Nttl/nrdlength', substr($packet, $offset, 10));
        $offset += 10;
        if (!is_array($rr) || $offset + $rr['rdlength'] > $len) {
            return null;
        }

        if ($rr['type'] === 1 && $rr['class'] === 1 && $rr['rdlength'] === 4) {
            $ip = @inet_ntop(substr($packet, $offset, 4));
            if ($ip !== false && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return ['ip' => $ip, 'ttl' => (int) $rr['ttl']];
            }
        }

        $offset += $rr['rdlength'];
    }

    return null;
}

/**
 * Encode binary DNS packet using unpadded base64url (RFC 8484 GET ?dns=).
 */
function base64UrlEncodeDoh(string $binary): string
{
    return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
}

/**
 * Query a DoH endpoint for an IPv4 A record, trying RFC 8484 GET (?dns=),
 * RFC 8484 binary POST, and JSON API fallback with tight timeouts.
 *
 * @return array{ip: string, ttl: int}|null
 */
function queryDohEndpointForA(string $host, string $dohUrl, ?array &$diagnostics = null): ?array
{
    $diagnostics = ['method' => '', 'error' => '', 'attempts' => []];
    if (!function_exists('curl_init')) {
        $diagnostics['error'] = 'افزونه cURL روی سرور فعال نیست.';
        return null;
    }

    $wirePacket = buildDnsQueryPacket($host);
    $sep = str_contains($dohUrl, '?') ? '&' : '?';
    $baseCurlOpts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
        CURLOPT_USERAGENT      => 'AB-Socks-DoH/1.0',
    ];

    // 1. Standard RFC 8484 GET (?dns=<base64url>) — fastest and most compatible
    $dnsGetUrl = $dohUrl . $sep . 'dns=' . base64UrlEncodeDoh($wirePacket);
    $chGet = curl_init($dnsGetUrl);
    curl_setopt_array($chGet, $baseCurlOpts + [
        CURLOPT_HTTPGET        => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 4,
        CURLOPT_HTTPHEADER     => ['Accept: application/dns-message'],
    ]);
    $rawGet = curl_exec($chGet);
    $getErrno = curl_errno($chGet);
    $getErr = curl_error($chGet);
    $getCode = (int) curl_getinfo($chGet, CURLINFO_HTTP_CODE);
    curl_close($chGet);

    $diagnostics['attempts'][] = [
        'method'    => 'GET_DNS',
        'http_code' => $getCode,
        'errno'     => $getErrno,
        'error'     => $getErr,
    ];
    if (is_string($rawGet) && $getCode === 200) {
        $parsed = parseDnsAResponse($rawGet);
        if ($parsed !== null) {
            $diagnostics['method'] = 'GET_DNS';
            return $parsed;
        }
    }

    // 2. Standard RFC 8484 binary POST (application/dns-message)
    $ch = curl_init($dohUrl);
    curl_setopt_array($ch, $baseCurlOpts + [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $wirePacket,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT        => 3,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/dns-message',
            'Accept: application/dns-message',
        ],
    ]);
    $raw = curl_exec($ch);
    $postErrno = curl_errno($ch);
    $postErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $diagnostics['attempts'][] = [
        'method'    => 'POST_DNS',
        'http_code' => $httpCode,
        'errno'     => $postErrno,
        'error'     => $postErr,
    ];
    if (is_string($raw) && $httpCode === 200) {
        $parsed = parseDnsAResponse($raw);
        if ($parsed !== null) {
            $diagnostics['method'] = 'POST_DNS';
            return $parsed;
        }
    }

    // 3. Fallback to DoH JSON API (application/dns-json)
    $jsonUrl = $dohUrl . $sep . 'name=' . rawurlencode($host) . '&type=A';
    $chJson = curl_init($jsonUrl);
    curl_setopt_array($chJson, $baseCurlOpts + [
        CURLOPT_HTTPGET        => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT        => 3,
        CURLOPT_HTTPHEADER     => ['Accept: application/dns-json'],
    ]);
    $rawJson = curl_exec($chJson);
    $jsonErrno = curl_errno($chJson);
    $jsonErr = curl_error($chJson);
    $jsonCode = (int) curl_getinfo($chJson, CURLINFO_HTTP_CODE);
    curl_close($chJson);

    $diagnostics['attempts'][] = [
        'method'    => 'GET_JSON',
        'http_code' => $jsonCode,
        'errno'     => $jsonErrno,
        'error'     => $jsonErr,
    ];
    if (is_string($rawJson) && $jsonCode === 200) {
        $decoded = json_decode($rawJson, true);
        if (is_array($decoded) && !empty($decoded['Answer']) && is_array($decoded['Answer'])) {
            foreach ($decoded['Answer'] as $ans) {
                $ip = (string) ($ans['data'] ?? '');
                if ((int) ($ans['type'] ?? 0) === 1 && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $diagnostics['method'] = 'GET_JSON';
                    return [
                        'ip'  => $ip,
                        'ttl' => (int) ($ans['TTL'] ?? DOH_MIN_TTL_SECONDS),
                    ];
                }
            }
        }
    }

    $last = end($diagnostics['attempts']);
    $first = $diagnostics['attempts'][0] ?? $last;
    $summarySource = ($first && ($first['errno'] !== 0 || $first['http_code'] !== 200)) ? $first : $last;
    if (is_array($summarySource)) {
        $diagnostics['error'] = $summarySource['errno'] !== 0
            ? 'cURL #' . $summarySource['errno'] . ($summarySource['error'] !== '' ? ': ' . $summarySource['error'] : '')
            : 'HTTP ' . $summarySource['http_code'];
    }

    return null;
}

/**
 * Resolve host IPv4 via DoH with detailed diagnostics and 5-30 minute TTL caching.
 *
 * @return array{ok: bool, ip: ?string, ttl: int, cached: bool, method: string, error: string, attempts: array}
 */
function resolveHostViaDohDetailed(string $host, bool $forceRefresh = false, string $dohUrl = DOH_DEFAULT_URL): array
{
    $state = dohCacheReadState($host, $dohUrl);
    $now = time();

    if (!$forceRefresh && !empty($state['ip']) && $state['expires_at'] > $now) {
        return [
            'ok'       => true,
            'ip'       => $state['ip'],
            'ttl'      => max(0, (int) $state['expires_at'] - $now),
            'cached'   => true,
            'method'   => 'cache',
            'error'    => '',
            'attempts' => [],
        ];
    }

    $diag = [];
    $resolved = queryDohEndpointForA($host, $dohUrl, $diag);
    if ($resolved === null) {
        return [
            'ok'       => false,
            'ip'       => null,
            'ttl'      => 0,
            'cached'   => false,
            'method'   => '',
            'error'    => (string) ($diag['error'] ?? 'پاسخی از سرور DoH دریافت نشد.'),
            'attempts' => $diag['attempts'] ?? [],
        ];
    }

    $ttl = max(DOH_MIN_TTL_SECONDS, min(DOH_MAX_TTL_SECONDS, $resolved['ttl']));
    $state['ip'] = $resolved['ip'];
    $state['expires_at'] = $now + $ttl;
    dohCacheWriteState($host, $state, $dohUrl);

    return [
        'ok'       => true,
        'ip'       => $resolved['ip'],
        'ttl'      => $ttl,
        'cached'   => false,
        'method'   => (string) ($diag['method'] ?? 'doh'),
        'error'    => '',
        'attempts' => $diag['attempts'] ?? [],
    ];
}

/**
 * Resolve host IPv4 via DoH with at least 5-minute caching.
 */
function resolveHostViaDoh(string $host, bool $forceRefresh = false, string $dohUrl = DOH_DEFAULT_URL): ?string
{
    $res = resolveHostViaDohDetailed($host, $forceRefresh, $dohUrl);
    return $res['ok'] ? $res['ip'] : null;
}

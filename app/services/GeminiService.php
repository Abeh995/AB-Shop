<?php
/**
 * Gemini Vision AI Product SEO & GEO Assistant Service.
 * Provides encrypted API key management, reverse-proxy endpoint resolution,
 * connection diagnostics, and multimodal product metadata extraction.
 */

const GEMINI_DEFAULT_MODEL = 'gemini-3.5-flash-lite';
const GEMINI_DEFAULT_IMAGE_MODEL = 'gemini-2.5-flash-image';
const GEMINI_OFFICIAL_BASE_URL = 'https://generativelanguage.googleapis.com';
const GEMINI_MAX_IMAGE_BYTES = 4194304; // 4 MB raw binary limit

/**
 * Return detailed Gemini configuration status for UI diagnostics.
 *
 * @return array{configured: bool, enabled: bool, has_key: bool}
 */
function getGeminiConfigurationStatus(): array
{
    $settings = getGeminiSettings(true);
    $enabled = (bool) ($settings['gemini_enabled'] ?? false);
    $hasKey = trim((string) ($settings['api_key'] ?? '')) !== '';

    return [
        'configured' => $enabled && $hasKey,
        'enabled'    => $enabled,
        'has_key'    => $hasKey,
    ];
}

/**
 * Determine whether Gemini AI integration is enabled and has a valid API key.
 */
function isGeminiConfigured(): bool
{
    return getGeminiConfigurationStatus()['configured'];
}

/**
 * Read Gemini configuration from settings without leaking the raw secret by default.
 * Queries the settings table directly so recent writes in the same request are visible.
 */
function getGeminiSettings(bool $includeSecret = false): array
{
    $keys = ['gemini_enabled', 'gemini_model', 'gemini_image_model', 'gemini_endpoint', 'gemini_connection_mode', 'gemini_allow_system_dns_fallback', 'gemini_api_key_enc'];
    $values = [];

    try {
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmt = db()->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($placeholders)");
        $stmt->execute($keys);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $values[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
    } catch (Throwable $e) {
        $values = [];
    }

    $enabled = ($values['gemini_enabled'] ?? '0') === '1';
    $model = trim((string) ($values['gemini_model'] ?? ''));
    if ($model === '') {
        $model = GEMINI_DEFAULT_MODEL;
    }

    $imageModel = trim((string) ($values['gemini_image_model'] ?? ''));
    if ($imageModel === '') {
        $imageModel = GEMINI_DEFAULT_IMAGE_MODEL;
    }

    $endpoint = rtrim(trim((string) ($values['gemini_endpoint'] ?? '')), '/');
    $rawMode = trim((string) ($values['gemini_connection_mode'] ?? ''));
    $connectionMode = in_array($rawMode, ['doh', 'proxy'], true) ? $rawMode : 'doh';
    $allowSystemFallback = ($values['gemini_allow_system_dns_fallback'] ?? '0') === '1';
    $encryptedKey = trim((string) ($values['gemini_api_key_enc'] ?? ''));
    $hasApiKey = $encryptedKey !== '';

    $result = [
        'gemini_enabled'                   => $enabled,
        'gemini_model'                     => $model,
        'gemini_image_model'               => $imageModel,
        'gemini_endpoint'                  => $endpoint,
        'gemini_connection_mode'           => $connectionMode,
        'gemini_allow_system_dns_fallback' => $allowSystemFallback,
        'gemini_has_api_key'               => $hasApiKey,
    ];

    if ($includeSecret) {
        $decrypted = '';
        if ($encryptedKey !== '') {
            try {
                $decrypted = trim(decryptAppSecret($encryptedKey));
            } catch (Throwable $e) {
                $decrypted = '';
            }
        }
        $result['api_key'] = $decrypted;
        $result['gemini_has_api_key'] = ($decrypted !== '');
    }

    return $result;
}

/**
 * Encrypt and persist the Gemini API key, or clear it when empty.
 */
function saveGeminiSecretKey(string $plainKey): void
{
    $clean = trim($plainKey);
    if ($clean === '') {
        setSetting('gemini_api_key_enc', '');
        return;
    }

    $encrypted = encryptAppSecret($clean);
    setSetting('gemini_api_key_enc', $encrypted);
}

/**
 * Resolve the Gemini v1beta generateContent endpoint URL, supporting custom proxies.
 */
function resolveGeminiEndpointUrl(string $model, string $customBaseUrl = ''): string
{
    $cleanModel = trim($model) !== '' ? trim($model) : GEMINI_DEFAULT_MODEL;
    $base = rtrim(trim($customBaseUrl), '/');

    if ($base !== '') {
        $parts = parse_url($base);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!filter_var($base, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('آدرس پراکسی یا Endpoint جمنای معتبر نیست (باید با http:// یا https:// شروع شود).');
        }
    } else {
        $base = GEMINI_OFFICIAL_BASE_URL;
    }

    return $base . '/v1beta/models/' . rawurlencode($cleanModel) . ':generateContent';
}

/**
 * Resolve effective Gemini base URL, DoH usage, and System DNS fallback policy.
 *
 * @return array{base_url: string, use_doh: bool, allow_system_fallback: bool}
 */
function resolveGeminiTransport(array $settings): array
{
    if (defined('GEMINI_PROXY_URL') && trim((string) GEMINI_PROXY_URL) !== '') {
        return ['base_url' => GEMINI_OFFICIAL_BASE_URL, 'use_doh' => false, 'allow_system_fallback' => false];
    }
    $mode = (string) ($settings['gemini_connection_mode'] ?? 'doh');
    $endpoint = rtrim(trim((string) ($settings['gemini_endpoint'] ?? '')), '/');
    $allowFallback = (bool) ($settings['gemini_allow_system_dns_fallback'] ?? false);

    if ($mode === 'proxy' && $endpoint !== '') {
        return ['base_url' => $endpoint, 'use_doh' => false, 'allow_system_fallback' => false];
    }

    return ['base_url' => GEMINI_OFFICIAL_BASE_URL, 'use_doh' => true, 'allow_system_fallback' => $allowFallback];
}

/**
 * Execute a Gemini cURL request with DoH resolution, sticky IP caching,
 * cache-refresh retry on failure, optional system-DNS fallback, and 3-strike circuit breaker.
 *
 * @return array{raw: string|false, http_code: int, errno: int, error: string, circuit_open: bool, circuit_retry_after: int, transport_label: string, doh_ip: ?string}
 */
function executeGeminiCurlRequest(string $url, array $curlOpts, bool $useDoh, bool $allowSystemFallback = false): array
{
    $runCurl = static function (?string $resolveEntry) use ($url, $curlOpts): array {
        $ch = curl_init($url);
        $opts = $curlOpts;
        if (defined('GEMINI_PROXY_URL') && trim((string) GEMINI_PROXY_URL) !== '') {
            $opts[CURLOPT_PROXY] = trim((string) GEMINI_PROXY_URL);
        }
        if ($resolveEntry !== null) {
            $opts[CURLOPT_RESOLVE] = [$resolveEntry];
            $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['raw' => $raw, 'http_code' => $httpCode, 'errno' => $errno, 'error' => $err];
    };

    if (!$useDoh) {
        $res = $runCurl(null);
        $res['circuit_open'] = false;
        $res['circuit_retry_after'] = 0;
        $res['transport_label'] = 'Proxy';
        $res['doh_ip'] = null;
        return $res;
    }

    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $port = (int) ($parts['port'] ?? (((string) ($parts['scheme'] ?? 'https')) === 'https' ? 443 : 80));

    $circuit = isDohCircuitOpen($host);
    if ($circuit['open']) {
        return [
            'raw'                 => false,
            'http_code'           => 0,
            'errno'               => 0,
            'error'               => '',
            'circuit_open'        => true,
            'circuit_retry_after' => (int) $circuit['retry_after'],
            'transport_label'     => 'CircuitOpen',
            'doh_ip'              => null,
        ];
    }

    $isTransportOrBlockFailure = static function (array $res): bool {
        return $res['raw'] === false || $res['errno'] !== 0 || in_array($res['http_code'], [403, 421], true);
    };

    $dohRes = resolveHostViaDohDetailed($host, false);
    $ip = $dohRes['ok'] ? $dohRes['ip'] : null;

    if ($ip === null && !$allowSystemFallback) {
        $cb = recordDohFailure($host);
        $dohErr = $dohRes['error'] !== '' ? ' (' . $dohRes['error'] . ')' : '';
        return [
            'raw'                 => false,
            'http_code'           => 0,
            'errno'               => -1,
            'error'               => 'استعلام DNS از ' . DOH_DEFAULT_URL . ' ناموفق بود' . $dohErr . ' و Fallback به System DNS غیرفعال است.',
            'circuit_open'        => $cb['tripped'],
            'circuit_retry_after' => $cb['retry_after'],
            'transport_label'     => 'DoH-failed',
            'doh_ip'              => null,
        ];
    }

    $usedLabel = $ip !== null ? ('DoH:' . $ip) : 'SystemDNS(DoH-empty)';
    $res = $runCurl($ip !== null ? "{$host}:{$port}:{$ip}" : null);

    if (!$isTransportOrBlockFailure($res)) {
        recordDohSuccess($host);
        $res['circuit_open'] = false;
        $res['circuit_retry_after'] = 0;
        $res['transport_label'] = $usedLabel;
        $res['doh_ip'] = $ip;
        return $res;
    }

    // Invalidate stale IP, refresh via DoH, and retry once with new IP (or system DNS if allowed)
    invalidateDohHostCache($host);
    $freshDoh = resolveHostViaDohDetailed($host, true);
    $freshIp = $freshDoh['ok'] ? $freshDoh['ip'] : null;

    if ($freshIp !== null && $freshIp !== $ip) {
        $ip = $freshIp;
        $usedLabel = 'DoH-refresh:' . $freshIp;
        $res = $runCurl("{$host}:{$port}:{$freshIp}");
    } elseif ($allowSystemFallback && $ip !== null) {
        $ip = null;
        $usedLabel = 'SystemDNS(fallback)';
        $res = $runCurl(null);
    }

    if (!$isTransportOrBlockFailure($res)) {
        recordDohSuccess($host);
        $res['circuit_open'] = false;
        $res['circuit_retry_after'] = 0;
        $res['transport_label'] = $usedLabel;
        $res['doh_ip'] = $ip;
        return $res;
    }

    $cb = recordDohFailure($host);
    $res['circuit_open'] = $cb['tripped'];
    $res['circuit_retry_after'] = $cb['retry_after'];
    $res['transport_label'] = $usedLabel;
    $res['doh_ip'] = $ip;
    return $res;
}

/**
 * Execute a POST request against Gemini's generateContent API using x-goog-api-key header.
 */
function callGeminiGenerateContent(array $payload, int $timeout = 35, ?string $modelOverride = null): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'افزونه cURL روی سرور فعال نیست.'];
    }

    $settings = getGeminiSettings(true);
    $apiKey = trim((string) ($settings['api_key'] ?? ''));
    if ($apiKey === '') {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'کلید API جمنای تنظیم نشده است.'];
    }

    $targetModel = ($modelOverride !== null && trim($modelOverride) !== '') ? trim($modelOverride) : $settings['gemini_model'];
    $transport = resolveGeminiTransport($settings);
    try {
        $customBase = $transport['use_doh'] ? '' : $transport['base_url'];
        $url = resolveGeminiEndpointUrl($targetModel, $customBase);
    } catch (InvalidArgumentException $e) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $e->getMessage()];
    }

    $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonBody === false) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'خطا در آماده‌سازی بدنه JSON درخواست هوش مصنوعی.'];
    }

    $safeTimeout = max(5, min(120, $timeout));
    $exec = executeGeminiCurlRequest($url, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $safeTimeout,
        CURLOPT_CONNECTTIMEOUT => min(15, $safeTimeout),
        CURLOPT_POSTFIELDS     => $jsonBody,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
    ], $transport['use_doh'], $transport['allow_system_fallback']);

    if ($exec['circuit_open'] && $exec['raw'] === false && $exec['http_code'] === 0) {
        $mins = max(1, (int) ceil($exec['circuit_retry_after'] / 60));
        return [
            'ok'     => false,
            'status' => 0,
            'data'   => null,
            'error'  => 'سرویس Gemini به دلیل ۳ خطای متوالی موقتاً به مدت ' . $mins . ' دقیقه غیرفعال شده است. پس از آن یا با تغییر روش اتصال به پروکسی Cloudflare Worker دوباره تلاش کنید.',
        ];
    }

    $rawResponse = $exec['raw'];
    $curlErrNo = $exec['errno'];
    $curlError = $exec['error'];
    $httpCode = $exec['http_code'];

    if ($rawResponse === false || $curlErrNo !== 0) {
        $hint = 'در صورت تداوم خطا، در تنظیمات روش اتصال را روی پروکسی Cloudflare Worker قرار دهید.';
        $detail = $curlError !== '' ? ' (' . $curlError . ')' : '';
        return [
            'ok'     => false,
            'status' => 0,
            'data'   => null,
            'error'  => 'خطا در برقراری ارتباط با سرویس Gemini' . $detail . '. ' . $hint,
        ];
    }

    $decoded = json_decode($rawResponse, true);

    if ($httpCode < 200 || $httpCode >= 300) {
        $upstreamMsg = is_array($decoded) ? trim((string) ($decoded['error']['message'] ?? '')) : '';
        $transportNote = !empty($exec['transport_label']) ? ' [' . $exec['transport_label'] . ']' : '';
        if ($httpCode === 403) {
            $errorMsg = 'دسترسی به Gemini API مسدود یا غیرمجاز است (کد ۴۰۳)' . ($upstreamMsg !== '' ? ': ' . $upstreamMsg : '.') . ' در صورت قرارگیری سرور در ایران از پراکسی Cloudflare Worker استفاده کنید یا دسترسی کلید API را بررسی نمایید.' . $transportNote;
        } elseif ($httpCode === 401) {
            $errorMsg = 'کلید API جمنای نامعتبر است (کد ۴۰۱).';
        } elseif ($httpCode === 429) {
            $errorMsg = 'سهمیه یا محدودیت نرخ درخواست Gemini API تکمیل شده است (کد ۴۲۹). لطفاً دقایقی دیگر تلاش کنید.';
        } elseif ($httpCode === 404) {
            $errorMsg = 'مدل انتخاب‌شده یا آدرس Endpoint جمنای یافت نشد (کد ۴۰۴)' . ($upstreamMsg !== '' ? ': ' . $upstreamMsg : '. نام مدل را بررسی کنید.');
        } elseif ($httpCode === 503) {
            $errorMsg = 'این مدل Gemini موقتاً با ترافیک بالا روبه‌روست (کد ۵۰۳). چند لحظه دیگر دوباره تلاش کنید یا در تنظیمات از مدل gemini-3.5-flash-lite استفاده نمایید.';
        } else {
            $errorMsg = 'پاسخ ناموفق از Gemini API (کد HTTP ' . $httpCode . ')' . ($upstreamMsg !== '' ? ': ' . $upstreamMsg : '.');
        }

        return ['ok' => false, 'status' => $httpCode, 'data' => is_array($decoded) ? $decoded : null, 'error' => $errorMsg];
    }

    if (!is_array($decoded)) {
        return ['ok' => false, 'status' => $httpCode, 'data' => null, 'error' => 'پاسخ دریافتی از Gemini فرمت JSON معتبر ندارد.'];
    }

    return ['ok' => true, 'status' => $httpCode, 'data' => $decoded, 'transport' => $exec['transport_label'] ?? '', 'doh_ip' => $exec['doh_ip'] ?? null, 'error' => null];
}

/**
 * Run a minimal text prompt to verify API key, model, and proxy connectivity.
 */
function testGeminiConnection(): array
{
    $settings = getGeminiSettings(true);
    $model = $settings['gemini_model'];

    if (trim((string) ($settings['api_key'] ?? '')) === '') {
        return [
            'ok'         => false,
            'model'      => $model,
            'latency_ms' => 0,
            'message'    => '',
            'error'      => 'کلید API جمنای هنوز ثبت نشده است.',
        ];
    }

    $payload = [
        'contents' => [
            [
                'role'  => 'user',
                'parts' => [
                    ['text' => 'Reply with JSON: {"status":"ok"}'],
                ],
            ],
        ],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'maxOutputTokens'  => 256,
            'temperature'      => 0.0,
        ],
    ];

    $start = microtime(true);
    $res = callGeminiGenerateContent($payload, 20);
    $latencyMs = (int) round((microtime(true) - $start) * 1000);

    if (!$res['ok']) {
        return [
            'ok'         => false,
            'model'      => $model,
            'latency_ms' => $latencyMs,
            'message'    => '',
            'error'      => $res['error'] ?? 'اتصال به سرویس Gemini ناموفق بود.',
        ];
    }

    $enabledNote = !empty($settings['gemini_enabled'])
        ? 'اتصال به Gemini API با موفقیت برقرار شد.'
        : 'اتصال برقرار شد، اما تاگل «فعال‌سازی دستیار هوشمند» خاموش است؛ برای استفاده در صفحه محصول آن را روشن و ذخیره کنید.';

    return [
        'ok'         => true,
        'model'      => $model,
        'latency_ms' => $latencyMs,
        'transport'  => (string) ($res['transport'] ?? ''),
        'doh_ip'     => $res['doh_ip'] ?? null,
        'message'    => $enabledNote,
        'error'      => null,
    ];
}

/**
 * Fetch available generateContent models from Gemini API for live selection.
 *
 * @return array{ok: bool, models: array, error: ?string}
 */
function listAvailableGeminiModels(): array
{
    $settings = getGeminiSettings(true);
    $apiKey = trim((string) ($settings['api_key'] ?? ''));
    if ($apiKey === '') {
        return ['ok' => false, 'models' => [], 'error' => 'کلید API جمنای هنوز ثبت نشده است.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'models' => [], 'error' => 'افزونه cURL روی سرور فعال نیست.'];
    }

    $transport = resolveGeminiTransport($settings);
    $url = $transport['base_url'] . '/v1beta/models?pageSize=100';

    $exec = executeGeminiCurlRequest($url, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET        => true,
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'x-goog-api-key: ' . $apiKey],
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ], $transport['use_doh'], $transport['allow_system_fallback']);

    if ($exec['circuit_open'] && $exec['raw'] === false && $exec['http_code'] === 0) {
        $mins = max(1, (int) ceil($exec['circuit_retry_after'] / 60));
        return ['ok' => false, 'models' => [], 'error' => 'درخواست‌های Gemini به دلیل ۳ خطای متوالی موقتاً به مدت ' . $mins . ' دقیقه غیرفعال است.'];
    }

    $raw = $exec['raw'];
    $httpCode = $exec['http_code'];
    $curlErr = $exec['error'];

    if ($raw === false || $curlErr !== '') {
        return ['ok' => false, 'models' => [], 'error' => 'خطا در دریافت لیست مدل‌ها: ' . $curlErr];
    }

    $decoded = json_decode($raw, true);
    if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
        $msg = is_array($decoded) ? trim((string) ($decoded['error']['message'] ?? '')) : '';
        $transportNote = !empty($exec['transport_label']) ? ' [' . $exec['transport_label'] . ']' : '';
        return ['ok' => false, 'models' => [], 'error' => 'دریافت مدل‌ها ناموفق بود (HTTP ' . $httpCode . ')' . ($msg !== '' ? ': ' . $msg : '.') . $transportNote];
    }

    $models = [];
    foreach (($decoded['models'] ?? []) as $item) {
        $methods = $item['supportedGenerationMethods'] ?? [];
        if (!is_array($methods) || !in_array('generateContent', $methods, true)) {
            continue;
        }
        $fullName = (string) ($item['name'] ?? '');
        $id = preg_replace('/^models\//', '', $fullName);
        if ($id === '' || str_contains($id, 'embedding') || str_contains($id, 'tts') || str_contains($id, 'imagen')) {
            continue;
        }
        $models[] = [
            'id'           => $id,
            'display_name' => trim((string) ($item['displayName'] ?? $id)),
        ];
    }

    return ['ok' => true, 'models' => $models, 'error' => null];
}

/**
 * Validate and normalize an inline image input for Gemini Vision API.
 *
 * @return array{ok: bool, mime_type: string, data_base64: string, error: ?string}
 */
function normalizeGeminiInlineImage(array $imageInput, string $labelFa = 'تصویر'): array
{
    $mimeType = strtolower(trim((string) ($imageInput['mime_type'] ?? '')));
    $allowedMimes = ['image/webp', 'image/jpeg', 'image/png'];
    if (!in_array($mimeType, $allowedMimes, true)) {
        return [
            'ok'          => false,
            'mime_type'   => '',
            'data_base64' => '',
            'error'       => 'فرمت ' . $labelFa . ' برای تحلیل هوش مصنوعی مجاز نیست (فقط WebP، JPEG یا PNG).',
        ];
    }

    $dataBase64 = trim((string) ($imageInput['data_base64'] ?? ''));
    $dataBase64 = preg_replace('/^data:image\/[a-z0-9.+-]+;base64,/i', '', $dataBase64) ?? '';
    $dataBase64 = preg_replace('/\s+/', '', $dataBase64) ?? '';

    $binary = base64_decode($dataBase64, true);
    if ($dataBase64 === '' || $binary === false || $binary === '') {
        return [
            'ok'          => false,
            'mime_type'   => '',
            'data_base64' => '',
            'error'       => 'داده‌های ' . $labelFa . ' ارسال‌شده معتبر نیست.',
        ];
    }

    if (strlen($binary) > GEMINI_MAX_IMAGE_BYTES) {
        return [
            'ok'          => false,
            'mime_type'   => '',
            'data_base64' => '',
            'error'       => 'حجم ' . $labelFa . ' برای ارسال به هوش مصنوعی نباید بیشتر از ۴ مگابایت باشد.',
        ];
    }

    return [
        'ok'          => true,
        'mime_type'   => $mimeType,
        'data_base64' => $dataBase64,
        'error'       => null,
    ];
}

/**
 * Analyze a product image (plus optional brand/label image) and admin context to suggest Persian SEO/GEO metadata.
 *
 * @param array      $imageInput      ['mime_type' => string, 'data_base64' => string]
 * @param array      $context         Optional existing form fields and admin hints
 * @param array|null $labelImageInput Optional second image of the sock's paper brand/label
 * @return array ['ok' => bool, 'suggestions' => array, 'error' => ?string]
 */
function suggestProductSeoFromImage(array $imageInput, array $context = [], ?array $labelImageInput = null): array
{
    if (!isGeminiConfigured()) {
        return [
            'ok'          => false,
            'suggestions' => [],
            'error'       => 'دستیار هوشمند Gemini غیرفعال است یا کلید API آن تنظیم نشده است.',
        ];
    }

    $mainImg = normalizeGeminiInlineImage($imageInput, 'تصویر محصول');
    if (!$mainImg['ok']) {
        return ['ok' => false, 'suggestions' => [], 'error' => $mainImg['error']];
    }

    $parts = [
        [
            'inline_data' => [
                'mime_type' => $mainImg['mime_type'],
                'data'      => $mainImg['data_base64'],
            ],
        ],
    ];

    $hasLabelImage = false;
    if ($labelImageInput !== null) {
        $labelImg = normalizeGeminiInlineImage($labelImageInput, 'تصویر لیبل/برند');
        if (!$labelImg['ok']) {
            return ['ok' => false, 'suggestions' => [], 'error' => $labelImg['error']];
        }
        $parts[] = [
            'inline_data' => [
                'mime_type' => $labelImg['mime_type'],
                'data'      => $labelImg['data_base64'],
            ],
        ];
        $hasLabelImage = true;
    }

    $allTags = TagService::getAllWithCounts();
    $specPresets = getProductSpecPresets();
    $prompt = buildGeminiProductPrompt($context, $allTags, $specPresets, $hasLabelImage);
    $parts[] = ['text' => $prompt];

    $payload = [
        'contents' => [
            [
                'role'  => 'user',
                'parts' => $parts,
            ],
        ],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'responseSchema'   => buildGeminiProductResponseSchema(),
            'temperature'      => 0.3,
        ],
    ];

    $res = callGeminiGenerateContent($payload, 45);
    if (!$res['ok']) {
        return [
            'ok'          => false,
            'suggestions' => [],
            'error'       => $res['error'] ?? 'خطا در دریافت پیشنهاد از Gemini.',
        ];
    }

    $data = $res['data'] ?? [];
    $candidates = $data['candidates'] ?? [];
    if (empty($candidates) || !is_array($candidates)) {
        $blockReason = trim((string) ($data['promptFeedback']['blockReason'] ?? ''));
        $msg = $blockReason !== ''
            ? 'درخواست توسط فیلتر ایمنی Gemini مسدود شد (' . $blockReason . ').'
            : 'مدل هوش مصنوعی هیچ پیشنهادی برنگرداند.';
        return ['ok' => false, 'suggestions' => [], 'error' => $msg];
    }

    $textParts = [];
    foreach (($candidates[0]['content']['parts'] ?? []) as $part) {
        if (isset($part['text']) && is_string($part['text'])) {
            $textParts[] = $part['text'];
        }
    }
    $rawJsonText = trim(implode("\n", $textParts));
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $rawJsonText, $fenceMatch)) {
        $rawJsonText = trim($fenceMatch[1]);
    }

    $parsed = json_decode($rawJsonText, true);
    if (!is_array($parsed)) {
        return [
            'ok'          => false,
            'suggestions' => [],
            'error'       => 'خروجی هوش مصنوعی ساختار JSON معتبر نداشت. لطفاً دوباره تلاش کنید.',
        ];
    }

    $normalized = normalizeGeminiProductSuggestions($parsed, $allTags);

    return [
        'ok'          => true,
        'suggestions' => $normalized,
        'error'       => null,
    ];
}

/**
 * Define the strict JSON schema enforced on Gemini's product metadata response.
 */
function buildGeminiProductResponseSchema(): array
{
    $confidenceEnum = ['high', 'medium', 'low'];

    return [
        'type'     => 'OBJECT',
        'required' => [
            'name',
            'description',
            'seo_title',
            'slug',
            'seo_description',
            'gender',
            'cuff_height',
            'pattern',
            'material_specs',
            'tags',
            'confidence',
            'specs_confidence',
            'overall_notes',
        ],
        'properties' => [
            'name' => [
                'type'        => 'STRING',
                'description' => 'Clean Persian product title without keyword stuffing',
            ],
            'description' => [
                'type'        => 'STRING',
                'description' => '2-4 sentences natural, persuasive Persian product description',
            ],
            'seo_title' => [
                'type'        => 'STRING',
                'description' => '45-60 char Persian SEO title following store formula',
            ],
            'slug' => [
                'type'        => 'STRING',
                'description' => 'English kebab-case slug matching [a-z0-9-]+, 5-50 chars',
            ],
            'seo_description' => [
                'type'        => 'STRING',
                'description' => '120-160 char persuasive Persian meta description with call-to-action',
            ],
            'gender' => [
                'type' => 'STRING',
                'enum' => ['unisex', 'men', 'women', 'kids'],
            ],
            'cuff_height' => [
                'type' => 'STRING',
                'enum' => ['crew', 'ankle', 'no-show', 'quarter', 'knee-high', 'tights'],
            ],
            'pattern' => [
                'type' => 'STRING',
                'enum' => ['solid', 'striped', 'graphic', 'novelty', 'geometric', 'floral', 'plaid'],
            ],
            'brand' => [
                'type'        => 'STRING',
                'description' => 'Only if a brand or Iranian workshop name is clearly printed on the attached label/packaging; otherwise empty string',
            ],
            'gtin' => [
                'type'        => 'STRING',
                'description' => 'Only if a valid numeric EAN-13/UPC barcode is clearly readable on the label; otherwise empty string',
            ],
            'material_specs' => [
                'type'     => 'OBJECT',
                'required' => ['درصد پنبه', 'ارتفاع ساق', 'فصل و ضخامت', 'کاربرد', 'نوع دوخت پنجه', 'دستور شستشو'],
                'properties' => [
                    'درصد پنبه'    => ['type' => 'STRING'],
                    'ارتفاع ساق'   => ['type' => 'STRING'],
                    'فصل و ضخامت'  => ['type' => 'STRING'],
                    'کاربرد'       => ['type' => 'STRING'],
                    'نوع دوخت پنجه' => ['type' => 'STRING'],
                    'دستور شستشو'  => ['type' => 'STRING'],
                ],
            ],
            'tags' => [
                'type'        => 'ARRAY',
                'items'       => ['type' => 'STRING'],
                'description' => '3 to 7 concise Persian SEO tags',
            ],
            'confidence' => [
                'type'     => 'OBJECT',
                'required' => ['identity', 'seo', 'specs', 'tags'],
                'properties' => [
                    'identity' => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'seo'      => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'specs'    => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'tags'     => ['type' => 'STRING', 'enum' => $confidenceEnum],
                ],
            ],
            'specs_confidence' => [
                'type'     => 'OBJECT',
                'required' => ['درصد پنبه', 'ارتفاع ساق', 'فصل و ضخامت', 'کاربرد', 'نوع دوخت پنجه', 'دستور شستشو'],
                'properties' => [
                    'درصد پنبه'    => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'ارتفاع ساق'   => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'فصل و ضخامت'  => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'کاربرد'       => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'نوع دوخت پنجه' => ['type' => 'STRING', 'enum' => $confidenceEnum],
                    'دستور شستشو'  => ['type' => 'STRING', 'enum' => $confidenceEnum],
                ],
            ],
            'overall_notes' => [
                'type'        => 'STRING',
                'description' => 'Brief Persian note summarizing visual findings and uncertain assumptions',
            ],
        ],
    ];
}

/**
 * Post-process and sanitize Gemini product suggestions, matching catalog tags and enums.
 */
function normalizeGeminiProductSuggestions(array $raw, array $allTags): array
{
    $allowedGender = ['unisex', 'men', 'women', 'kids'];
    $allowedCuff = ['crew', 'ankle', 'no-show', 'quarter', 'knee-high', 'tights'];
    $allowedPattern = ['solid', 'striped', 'graphic', 'novelty', 'geometric', 'floral', 'plaid'];
    $allowedConfidence = ['high', 'medium', 'low'];
    $specKeys = ['درصد پنبه', 'ارتفاع ساق', 'فصل و ضخامت', 'کاربرد', 'نوع دوخت پنجه', 'دستور شستشو'];

    $name = trim((string) ($raw['name'] ?? ''));
    $description = trim((string) ($raw['description'] ?? ''));
    $seoTitle = trim((string) ($raw['seo_title'] ?? ''));
    $seoDescription = trim((string) ($raw['seo_description'] ?? ''));

    $rawSlug = trim((string) ($raw['slug'] ?? ''));
    $slug = sanitizeEnglishSlug($rawSlug, $name);
    if (strlen($slug) > 50) {
        $slug = trim(substr($slug, 0, 50), '-');
        if ($slug === '' || ctype_digit($slug)) {
            $slug = sanitizeEnglishSlug('', $name);
        }
    }
    if (strlen($slug) < 5) {
        $slug = sanitizeEnglishSlug($slug . '-socks', $name);
    }

    $genderRaw = strtolower(trim((string) ($raw['gender'] ?? '')));
    $gender = in_array($genderRaw, $allowedGender, true) ? $genderRaw : 'unisex';

    $cuffRaw = strtolower(trim((string) ($raw['cuff_height'] ?? '')));
    $cuffHeight = in_array($cuffRaw, $allowedCuff, true) ? $cuffRaw : 'crew';

    $patternRaw = strtolower(trim((string) ($raw['pattern'] ?? '')));
    $pattern = in_array($patternRaw, $allowedPattern, true) ? $patternRaw : 'solid';

    $rawSpecs = is_array($raw['material_specs'] ?? null) ? $raw['material_specs'] : [];
    $materialSpecs = [];
    foreach ($specKeys as $key) {
        $materialSpecs[$key] = trim((string) ($rawSpecs[$key] ?? ''));
    }

    // Build normalized lookup of existing catalog tags
    $tagLookup = [];
    foreach ($allTags as $tagRow) {
        $tagId = (int) ($tagRow['id'] ?? 0);
        $tagName = trim((string) ($tagRow['name'] ?? ''));
        if ($tagId <= 0 || $tagName === '') {
            continue;
        }
        $norm = normalizeGeminiTagKey($tagName);
        if ($norm !== '' && !isset($tagLookup[$norm])) {
            $tagLookup[$norm] = ['id' => $tagId, 'name' => $tagName];
        }
    }

    $rawTags = is_array($raw['tags'] ?? null) ? $raw['tags'] : [];
    $cleanTags = [];
    $matchedTags = [];
    $newTags = [];
    $seenNormTags = [];
    $seenMatchedIds = [];

    foreach ($rawTags as $tagItem) {
        if (!is_string($tagItem)) {
            continue;
        }
        $candidate = trim(ltrim(preg_replace('/\s+/u', ' ', $tagItem) ?? '', '#'));
        if ($candidate === '') {
            continue;
        }
        $norm = normalizeGeminiTagKey($candidate);
        if ($norm === '' || isset($seenNormTags[$norm])) {
            continue;
        }
        $seenNormTags[$norm] = true;

        if (isset($tagLookup[$norm])) {
            $matched = $tagLookup[$norm];
            if (!isset($seenMatchedIds[$matched['id']])) {
                $matchedTags[] = $matched;
                $seenMatchedIds[$matched['id']] = true;
            }
            $cleanTags[] = $matched['name'];
        } else {
            $newTags[] = $candidate;
            $cleanTags[] = $candidate;
        }

        if (count($cleanTags) >= 7) {
            break;
        }
    }

    $rawConfidence = is_array($raw['confidence'] ?? null) ? $raw['confidence'] : [];
    $confidence = [];
    foreach (['identity', 'seo', 'specs', 'tags'] as $section) {
        $val = strtolower(trim((string) ($rawConfidence[$section] ?? 'medium')));
        $confidence[$section] = in_array($val, $allowedConfidence, true) ? $val : 'medium';
    }

    $rawSpecsConfidence = is_array($raw['specs_confidence'] ?? null) ? $raw['specs_confidence'] : [];
    $specsConfidence = [];
    foreach ($specKeys as $key) {
        $defaultConf = in_array($key, ['درصد پنبه', 'نوع دوخت پنجه'], true) ? 'low' : 'medium';
        $val = strtolower(trim((string) ($rawSpecsConfidence[$key] ?? $defaultConf)));
        $specsConfidence[$key] = in_array($val, $allowedConfidence, true) ? $val : $defaultConf;
    }

    $overallNotes = trim((string) ($raw['overall_notes'] ?? ''));
    $brand = trim((string) ($raw['brand'] ?? ''));
    $gtinRaw = preg_replace('/\D+/', '', (string) ($raw['gtin'] ?? '')) ?? '';
    $gtin = (strlen($gtinRaw) >= 8 && strlen($gtinRaw) <= 14) ? $gtinRaw : '';

    return [
        'name'             => $name,
        'description'      => $description,
        'seo_title'        => $seoTitle,
        'slug'             => $slug,
        'seo_description'  => $seoDescription,
        'gender'           => $gender,
        'cuff_height'      => $cuffHeight,
        'pattern'          => $pattern,
        'brand'            => $brand,
        'gtin'             => $gtin,
        'material_specs'   => $materialSpecs,
        'tags'             => $cleanTags,
        'matched_tags'     => $matchedTags,
        'new_tags'         => $newTags,
        'confidence'       => $confidence,
        'specs_confidence' => $specsConfidence,
        'overall_notes'    => $overallNotes,
    ];
}

/**
 * Build the structured Persian + English multimodal prompt for Gemini.
 */
function buildGeminiProductPrompt(array $context, array $allTags, array $specPresets, bool $hasLabelImage = false): string
{
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'AB-Socks';

    $tagNames = [];
    foreach ($allTags as $row) {
        $tName = trim((string) ($row['name'] ?? ''));
        if ($tName !== '') {
            $tagNames[] = $tName;
        }
    }

    $presetSummary = [];
    foreach ($specPresets as $specKey => $items) {
        $vals = [];
        foreach ($items as $item) {
            if (!empty($item['spec_value'])) {
                $vals[] = $item['spec_value'];
            }
        }
        if ($vals !== []) {
            $presetSummary[$specKey] = $vals;
        }
    }

    $cleanContext = [
        'name'            => trim((string) ($context['name'] ?? '')),
        'category_name'   => trim((string) ($context['category_name'] ?? '')),
        'admin_hint'      => trim((string) ($context['admin_hint'] ?? '')),
        'description'     => trim((string) ($context['description'] ?? '')),
        'price'           => trim((string) ($context['price'] ?? '')),
        'brand'           => trim((string) ($context['brand'] ?? '')),
        'mpn'             => trim((string) ($context['mpn'] ?? '')),
        'gtin'            => trim((string) ($context['gtin'] ?? '')),
        'material_specs'  => is_array($context['material_specs'] ?? null) ? $context['material_specs'] : [],
        'gender'          => trim((string) ($context['gender'] ?? '')),
        'cuff_height'     => trim((string) ($context['cuff_height'] ?? '')),
        'pattern'         => trim((string) ($context['pattern'] ?? '')),
        'seo_title'       => trim((string) ($context['seo_title'] ?? '')),
        'slug'            => trim((string) ($context['slug'] ?? '')),
        'seo_description' => trim((string) ($context['seo_description'] ?? '')),
        'existing_tags'   => is_array($context['existing_tags'] ?? null) ? array_values($context['existing_tags']) : [],
    ];

    $contextJson = json_encode($cleanContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $presetsJson = json_encode($presetSummary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tagsJson = json_encode(array_slice($tagNames, 0, 120), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $imageGuide = $hasLabelImage
        ? "Two images are attached: Image 1 is the sock product photo, and Image 2 is the sock's paper label/brand tag. Carefully read fiber percentages, care/washing instructions, workshop/brand name, and any real barcode from Image 2."
        : "One product image is attached. No separate paper label image was provided.";

    return <<<PROMPT
You are a senior Persian e-commerce merchandiser and SEO/GEO specialist for "{$siteName}" (an Iranian online socks & hosiery store).
{$imageGuide}
Carefully inspect the attached image(s) together with the provided admin context below, and generate complete structured JSON matching the response schema.

CRITICAL ANTI-HALLUCINATION & CONFIDENCE RULES:
1. NEVER fabricate confidential data, brand endorsements, certifications, or unverified claims.
2. NEVER state uncertain fiber composition (`درصد پنبه`) or toe-seam stitching (`نوع دوخت پنجه`) as high-confidence facts unless clearly readable on a visible label/packaging in the image(s) OR explicitly provided in the admin context. When readable on Image 2, set `specs_confidence['درصد پنبه']` (and washing instructions) to `"high"`. Otherwise provide a cautious industry-typical suggestion with `"low"`/`"medium"` confidence and explain briefly in `overall_notes`.
3. IRANIAN BRANDS & GOOGLE MERCHANT (`brand`, `gtin`): Most Iranian sock workshops are not registered in Google Merchant. Set `brand` ONLY if a real brand/workshop name is clearly printed on the label/packaging (otherwise return `""` so the default store brand stays untouched). Set `gtin` ONLY if a valid numeric EAN-13/UPC barcode is clearly readable on the label (otherwise return `""`, never guess).
4. Even when fields such as `name`, `description`, `seo_title`, `slug`, `seo_description`, or `material_specs` already contain values in the input context, STILL generate refined, high-converting, SEO-optimized suggestions for ALL fields so the store admin can compare and optionally overwrite them.

STRICT FIELD & SEO/GEO FORMULAS:
- `name`: Clean, accurate Persian product title (no keyword stuffing, no excessive symbols).
- `description`: Natural, persuasive Persian product description (2 to 4 sentences) covering visual design, color/pattern, comfort, wearing style, and care.
- `seo_title`: 45-60 characters in Persian following the formula: `[نام محصول و مدل] | [ویژگی/جنس کلیدی] | {$siteName}`.
- `slug`: Strictly English lowercase `kebab-case` matching `[a-z0-9-]+`, 5-50 characters (descriptive English socks keywords, never Persian or Finglish nonsense).
- `seo_description`: 120-160 characters persuasive Persian meta description summarizing benefits plus a clear call-to-action (e.g., خرید آنلاین با ارسال سریع).
- `gender`: Strictly one of `["unisex", "men", "women", "kids"]`.
- `cuff_height`: Strictly one of `["crew", "ankle", "no-show", "quarter", "knee-high", "tights"]`.
- `pattern`: Strictly one of `["solid", "striped", "graphic", "novelty", "geometric", "floral", "plaid"]`.
- `material_specs`: Object with EXACT 6 Persian keys: `درصد پنبه`, `ارتفاع ساق`, `فصل و ضخامت`, `کاربرد`, `نوع دوخت پنجه`, `دستور شستشو`. Prefer exact matching values from `SPEC_PRESETS` whenever appropriate.
- `tags`: 3 to 7 concise Persian SEO tags. Prefer exact matches from `EXISTING_CATALOG_TAGS` when relevant, and add high-value new Persian tags only where needed.
- `overall_notes`: Short Persian summary explaining what you visually observed and flagging any fields that rely on estimation rather than visible label text.

ADMIN_CONTEXT (JSON):
{$contextJson}

SPEC_PRESETS (prefer these exact strings when fitting):
{$presetsJson}

EXISTING_CATALOG_TAGS (prefer exact matches from here when relevant):
{$tagsJson}
PROMPT;
}

/**
 * Normalize Persian/Arabic characters and whitespace for reliable tag matching.
 */
function normalizeGeminiTagKey(string $text): string
{
    $clean = str_replace(['ي', 'ك', '‌'], ['ی', 'ک', ' '], trim($text));
    $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
    return mb_strtolower(trim($clean), 'UTF-8');
}

/**
 * Edit or remove background of an image using Gemini Image Generation/Editing model.
 *
 * @return array{ok: bool, image_base64: string, mime_type: string, model: string, elapsed_ms: int, error: string}
 */
function geminiEditMediaImage(string $imageBase64, string $mimeType, string $refinePrompt = '', string $mode = 'remove_bg'): array
{
    $startedAt = microtime(true);
    if (!isGeminiConfigured()) {
        return ['ok' => false, 'image_base64' => '', 'mime_type' => '', 'model' => '', 'elapsed_ms' => 0, 'error' => 'هوش مصنوعی Gemini فعال یا پیکربندی نشده است.'];
    }

    $cleanBase64 = trim($imageBase64);
    if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.*)$/s', $cleanBase64, $m)) {
        $mimeType = $m[1];
        $cleanBase64 = $m[2];
    }

    $normalizedImg = normalizeGeminiInlineImage([
        'mime_type'   => $mimeType,
        'data_base64' => $cleanBase64,
    ], 'تصویر');
    if (!$normalizedImg['ok']) {
        return [
            'ok'           => false,
            'image_base64' => '',
            'mime_type'    => '',
            'model'        => '',
            'elapsed_ms'   => 0,
            'error'        => (string) ($normalizedImg['error'] ?? 'داده تصویر ارسالی معتبر نیست.'),
        ];
    }

    $settings = getGeminiSettings(false);
    $imageModel = $settings['gemini_image_model'] ?: GEMINI_DEFAULT_IMAGE_MODEL;

    $baseInstruction = "You are a precision e-commerce product photo studio editor. "
        . "Isolate the main product (sock / apparel / item) cleanly with razor-sharp, natural edges, preserving every texture, knit pattern, logo, and color of the product accurately. "
        . "Place the isolated product on a completely uniform, pure solid #FFFFFF white background (or transparent alpha if supported) with NO shadows, NO reflections, NO extra objects, and NO cropping of the product itself.";

    $extra = trim($refinePrompt);
    if ($mode === 'custom' && $extra !== '') {
        $instruction = $extra . "\n\nKeep the product natural and clean for e-commerce display.";
    } elseif ($extra !== '') {
        $instruction = $baseInstruction . "\n\nAdditional refinement instruction from user: " . $extra;
    } else {
        $instruction = $baseInstruction;
    }

    $payload = [
        'contents' => [
            [
                'role' => 'user',
                'parts' => [
                    ['text' => $instruction],
                    [
                        'inline_data' => [
                            'mime_type' => $normalizedImg['mime_type'],
                            'data'      => $normalizedImg['data_base64'],
                        ],
                    ],
                ],
            ],
        ],
        'generationConfig' => [
            'responseModalities' => ['IMAGE', 'TEXT'],
        ],
    ];

    $res = callGeminiGenerateContent($payload, 45, $imageModel);
    $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

    if (!$res['ok']) {
        return [
            'ok'           => false,
            'image_base64' => '',
            'mime_type'    => '',
            'model'        => $imageModel,
            'elapsed_ms'   => $elapsedMs,
            'error'        => (string) ($res['error'] ?? 'خطا در ارتباط با مدل ویرایش تصویر Gemini.'),
        ];
    }

    $candidates = $res['data']['candidates'] ?? [];
    $parts = $candidates[0]['content']['parts'] ?? [];
    foreach ($parts as $part) {
        $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
        if (is_array($inline) && !empty($inline['data'])) {
            return [
                'ok'           => true,
                'image_base64' => (string) $inline['data'],
                'mime_type'    => (string) ($inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png'),
                'model'        => $imageModel,
                'elapsed_ms'   => $elapsedMs,
                'error'        => '',
            ];
        }
    }

    $textHint = '';
    foreach ($parts as $part) {
        if (!empty($part['text'])) {
            $textHint = trim((string) $part['text']);
            break;
        }
    }

    return [
        'ok'           => false,
        'image_base64' => '',
        'mime_type'    => '',
        'model'        => $imageModel,
        'elapsed_ms'   => $elapsedMs,
        'error'        => $textHint !== ''
            ? 'مدل تصویری برنگرداند (' . mb_substr($textHint, 0, 120, 'UTF-8') . '). مطمئن شوید مدل ویرایش تصویر انتخاب‌شده از خروجی تصویر پشتیبانی می‌کند.'
            : 'مدل خروجی تصویری برنگرداند. مدل تنظیم‌شده (' . $imageModel . ') را در بخش تنظیمات AI بررسی کنید.',
    ];
}

/**
 * Generate concise Persian SEO title and alt_text for a media asset using Gemini.
 *
 * @return array{ok: bool, title: string, alt_text: string, error: string}
 */
function geminiGenerateMediaAltText(string $absPath): array
{
    if (!isGeminiConfigured()) {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => 'هوش مصنوعی Gemini فعال نیست.'];
    }
    if (!is_file($absPath)) {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => 'فایل تصویر یافت نشد.'];
    }

    if ((int) @filesize($absPath) > GEMINI_MAX_IMAGE_BYTES) {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => 'حجم فایل برای تحلیل Gemini بیش از حد مجاز است.'];
    }
    $raw = @file_get_contents($absPath);
    if ($raw === false || strlen($raw) > GEMINI_MAX_IMAGE_BYTES) {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => 'حجم فایل برای تحلیل Gemini بیش از حد مجاز است.'];
    }

    $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
    $mime = $finfo ? strtolower(trim((string) @finfo_file($finfo, $absPath))) : '';
    if ($finfo) {
        @finfo_close($finfo);
    }

    $allowedMimes = ['image/webp', 'image/jpeg', 'image/png'];
    if (!in_array($mime, $allowedMimes, true)) {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => 'فرمت فایل برای تولید متن جایگزین با هوش مصنوعی مجاز نیست (فقط WebP، JPEG یا PNG؛ SVG پشتیبانی نمی‌شود).'];
    }

    $prompt = "Analyze this e-commerce image (typically socks, apparel, or store banner) and return strictly JSON with two Persian keys:\n"
        . "- \"title\": Short descriptive Persian title (3 to 7 words)\n"
        . "- \"alt_text\": SEO-friendly Persian alt text describing the visual item, color, pattern, and style (6 to 14 words, no keyword stuffing).";

    $payload = [
        'contents' => [
            [
                'role' => 'user',
                'parts' => [
                    ['text' => $prompt],
                    [
                        'inline_data' => [
                            'mime_type' => $mime,
                            'data'      => base64_encode($raw),
                        ],
                    ],
                ],
            ],
        ],
        'generationConfig' => [
            'temperature'      => 0.25,
            'responseMimeType' => 'application/json',
        ],
    ];

    $res = callGeminiGenerateContent($payload, 35);
    if (!$res['ok']) {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => (string) ($res['error'] ?? 'خطا در تحلیل تصویر')];
    }

    $data = $res['data'] ?? [];
    $candidates = $data['candidates'] ?? [];
    if (empty($candidates) || !is_array($candidates)) {
        $blockReason = trim((string) ($data['promptFeedback']['blockReason'] ?? ''));
        $msg = $blockReason !== ''
            ? 'درخواست توسط فیلتر ایمنی Gemini مسدود شد (' . $blockReason . ').'
            : 'مدل هوش مصنوعی هیچ پاسخی برنگرداند.';
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => $msg];
    }

    $textParts = [];
    foreach (($candidates[0]['content']['parts'] ?? []) as $part) {
        if (isset($part['text']) && is_string($part['text'])) {
            $textParts[] = $part['text'];
        }
    }
    $text = trim(implode("\n", $textParts));
    if ($text === '' && ($candidates[0]['finishReason'] ?? '') === 'SAFETY') {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => 'درخواست توسط فیلتر ایمنی Gemini مسدود شد (SAFETY).'];
    }
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $fenceMatch)) {
        $text = trim($fenceMatch[1]);
    }

    $parsed = json_decode($text, true);
    if (!is_array($parsed)) {
        return ['ok' => false, 'title' => '', 'alt_text' => '', 'error' => 'پاسخ JSON معتبر از Gemini دریافت نشد.'];
    }

    return [
        'ok'       => true,
        'title'    => mb_substr(trim((string) ($parsed['title'] ?? '')), 0, 180, 'UTF-8'),
        'alt_text' => mb_substr(trim((string) ($parsed['alt_text'] ?? '')), 0, 250, 'UTF-8'),
        'error'    => '',
    ];
}

<?php
/**
 * Gemini Vision AI Product SEO & GEO Assistant Service.
 * Provides encrypted API key management, reverse-proxy endpoint resolution,
 * connection diagnostics, and multimodal product metadata extraction.
 */

const GEMINI_DEFAULT_MODEL = 'gemini-3.8-flash';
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
    $keys = ['gemini_enabled', 'gemini_model', 'gemini_endpoint', 'gemini_api_key_enc'];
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

    $endpoint = rtrim(trim((string) ($values['gemini_endpoint'] ?? '')), '/');
    $encryptedKey = trim((string) ($values['gemini_api_key_enc'] ?? ''));
    $hasApiKey = $encryptedKey !== '';

    $result = [
        'gemini_enabled'     => $enabled,
        'gemini_model'       => $model,
        'gemini_endpoint'    => $endpoint,
        'gemini_has_api_key' => $hasApiKey,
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
 * Execute a POST request against Gemini's generateContent API using x-goog-api-key header.
 */
function callGeminiGenerateContent(array $payload, int $timeout = 35): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'افزونه cURL روی سرور فعال نیست.'];
    }

    $settings = getGeminiSettings(true);
    $apiKey = trim((string) ($settings['api_key'] ?? ''));
    if ($apiKey === '') {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'کلید API جمنای تنظیم نشده است.'];
    }

    try {
        $url = resolveGeminiEndpointUrl($settings['gemini_model'], $settings['gemini_endpoint']);
    } catch (InvalidArgumentException $e) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $e->getMessage()];
    }

    $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonBody === false) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'خطا در آماده‌سازی بدنه JSON درخواست هوش مصنوعی.'];
    }

    $safeTimeout = max(5, min(120, $timeout));
    $ch = curl_init($url);
    curl_setopt_array($ch, [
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
    ]);

    $rawResponse = curl_exec($ch);
    $curlErrNo = curl_errno($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawResponse === false || $curlErrNo !== 0) {
        $hint = 'در صورت میزبانی سرور در ایران یا محدودیت شبکه، آدرس پراکسی اختصاصی (Cloudflare Worker) را در تنظیمات وارد کنید.';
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
        if ($httpCode === 403) {
            $errorMsg = 'دسترسی به Gemini API مسدود یا غیرمجاز است (کد ۴۰۳). در صورت قرارگیری سرور در ایران از پراکسی Cloudflare Worker استفاده کنید یا دسترسی کلید API را بررسی نمایید.';
        } elseif ($httpCode === 401) {
            $errorMsg = 'کلید API جمنای نامعتبر است (کد ۴۰۱).';
        } elseif ($httpCode === 429) {
            $errorMsg = 'سهمیه یا محدودیت نرخ درخواست Gemini API تکمیل شده است (کد ۴۲۹). لطفاً دقایقی دیگر تلاش کنید.';
        } elseif ($httpCode === 404) {
            $errorMsg = 'مدل انتخاب‌شده یا آدرس Endpoint جمنای یافت نشد (کد ۴۰۴). نام مدل را بررسی کنید.';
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

    return ['ok' => true, 'status' => $httpCode, 'data' => $decoded, 'error' => null];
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

    $baseUrl = $settings['gemini_endpoint'] !== '' ? rtrim($settings['gemini_endpoint'], '/') : GEMINI_OFFICIAL_BASE_URL;
    $url = $baseUrl . '/v1beta/models?pageSize=100';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET        => true,
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'x-goog-api-key: ' . $apiKey],
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $curlErr !== '') {
        return ['ok' => false, 'models' => [], 'error' => 'خطا در دریافت لیست مدل‌ها: ' . $curlErr];
    }

    $decoded = json_decode($raw, true);
    if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded)) {
        $msg = is_array($decoded) ? trim((string) ($decoded['error']['message'] ?? '')) : '';
        return ['ok' => false, 'models' => [], 'error' => 'دریافت مدل‌ها ناموفق بود (HTTP ' . $httpCode . ')' . ($msg !== '' ? ': ' . $msg : '.')];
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
 * Analyze a product image and optional admin context to suggest Persian SEO/GEO metadata.
 *
 * @param array $imageInput ['mime_type' => string, 'data_base64' => string]
 * @param array $context    Optional existing form fields and admin hints
 * @return array ['ok' => bool, 'suggestions' => array, 'error' => ?string]
 */
function suggestProductSeoFromImage(array $imageInput, array $context = []): array
{
    if (!isGeminiConfigured()) {
        return [
            'ok'          => false,
            'suggestions' => [],
            'error'       => 'دستیار هوشمند Gemini غیرفعال است یا کلید API آن تنظیم نشده است.',
        ];
    }

    $mimeType = strtolower(trim((string) ($imageInput['mime_type'] ?? '')));
    $allowedMimes = ['image/webp', 'image/jpeg', 'image/png'];
    if (!in_array($mimeType, $allowedMimes, true)) {
        return [
            'ok'          => false,
            'suggestions' => [],
            'error'       => 'فرمت تصویر برای تحلیل هوش مصنوعی مجاز نیست (فقط WebP، JPEG یا PNG).',
        ];
    }

    $dataBase64 = trim((string) ($imageInput['data_base64'] ?? ''));
    $dataBase64 = preg_replace('/^data:image\/[a-z0-9.+-]+;base64,/i', '', $dataBase64) ?? '';
    $dataBase64 = preg_replace('/\s+/', '', $dataBase64) ?? '';

    $binary = base64_decode($dataBase64, true);
    if ($dataBase64 === '' || $binary === false || $binary === '') {
        return [
            'ok'          => false,
            'suggestions' => [],
            'error'       => 'داده‌های تصویر ارسال‌شده معتبر نیست.',
        ];
    }

    if (strlen($binary) > GEMINI_MAX_IMAGE_BYTES) {
        return [
            'ok'          => false,
            'suggestions' => [],
            'error'       => 'حجم تصویر برای ارسال به هوش مصنوعی نباید بیشتر از ۴ مگابایت باشد.',
        ];
    }

    $allTags = TagService::getAllWithCounts();
    $specPresets = getProductSpecPresets();
    $prompt = buildGeminiProductPrompt($context, $allTags, $specPresets);

    $payload = [
        'contents' => [
            [
                'role'  => 'user',
                'parts' => [
                    [
                        'inline_data' => [
                            'mime_type' => $mimeType,
                            'data'      => $dataBase64,
                        ],
                    ],
                    [
                        'text' => $prompt,
                    ],
                ],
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

    return [
        'name'             => $name,
        'description'      => $description,
        'seo_title'        => $seoTitle,
        'slug'             => $slug,
        'seo_description'  => $seoDescription,
        'gender'           => $gender,
        'cuff_height'      => $cuffHeight,
        'pattern'          => $pattern,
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
function buildGeminiProductPrompt(array $context, array $allTags, array $specPresets): string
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

    return <<<PROMPT
You are a senior Persian e-commerce merchandiser and SEO/GEO specialist for "{$siteName}" (an Iranian online socks & hosiery store).
Carefully inspect the attached product image together with the provided admin context below, and generate complete structured JSON matching the response schema.

CRITICAL ANTI-HALLUCINATION & CONFIDENCE RULES:
1. NEVER fabricate confidential data, brand endorsements, certifications, or unverified claims.
2. NEVER state uncertain fiber composition (`درصد پنبه`) or toe-seam stitching (`نوع دوخت پنجه`) as high-confidence facts unless clearly readable on a visible label/packaging in the image OR explicitly provided in the admin context. When uncertain, provide a cautious industry-typical suggestion and set `specs_confidence['درصد پنبه']` / `specs_confidence['نوع دوخت پنجه']` to `"low"` (or `"medium"` if partially inferred) and explain the assumption briefly in `overall_notes`.
3. Even when fields such as `name`, `description`, `seo_title`, `slug`, `seo_description`, or `material_specs` already contain values in the input context, STILL generate refined, high-converting, SEO-optimized suggestions for ALL fields so the store admin can compare and optionally overwrite them.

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

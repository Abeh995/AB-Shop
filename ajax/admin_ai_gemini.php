<?php
/**
 * Admin Gemini Vision AI AJAX Endpoint.
 * Supports connection testing ('test') and multimodal product SEO/GEO suggestion ('suggest').
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (!isAdminLoggedIn()) {
    jsonResponse(['ok' => false, 'error' => 'دسترسی غیرمجاز.'], 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'روش درخواست نامعتبر است.'], 405);
}

// Decode JSON request bodies so CSRF and action parameters work uniformly
$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
    $rawInput = file_get_contents('php://input');
    if ($rawInput !== false && trim($rawInput) !== '') {
        $decodedBody = json_decode($rawInput, true);
        if (is_array($decodedBody)) {
            foreach ($decodedBody as $key => $val) {
                if (is_string($key) && !isset($_POST[$key])) {
                    $_POST[$key] = $val;
                }
            }
        }
    }
}

verifyCsrf(true);

$action = trim((string) ($_POST['action'] ?? ''));

switch ($action) {
    case 'test':
        jsonResponse(testGeminiConnection());
        break;

    case 'list_models':
        jsonResponse(listAvailableGeminiModels());
        break;

    case 'suggest':
        $productId = (int) ($_POST['product_id'] ?? 0);
        $imageInput = null;
        $labelImageInput = null;

        $readUploadedImage = static function (array $fileEntry, string $labelFa): array {
            $uploadError = (int) ($fileEntry['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadError !== UPLOAD_ERR_OK) {
                $errText = ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE)
                    ? 'حجم ' . $labelFa . ' بیشتر از حد مجاز سرور است.'
                    : 'بارگذاری ' . $labelFa . ' با خطا مواجه شد.';
                return ['ok' => false, 'data' => null, 'error' => $errText];
            }

            $tmpName = (string) ($fileEntry['tmp_name'] ?? '');
            $fileSize = (int) ($fileEntry['size'] ?? 0);
            if ($fileSize <= 0 || $fileSize > GEMINI_MAX_IMAGE_BYTES) {
                return ['ok' => false, 'data' => null, 'error' => 'حجم ' . $labelFa . ' نباید بیشتر از ۴ مگابایت باشد.'];
            }

            $rawBytes = @file_get_contents($tmpName);
            if ($rawBytes === false || $rawBytes === '') {
                return ['ok' => false, 'data' => null, 'error' => 'امکان خواندن ' . $labelFa . ' بارگذاری‌شده وجود ندارد.'];
            }

            $mimeType = '';
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $detected = finfo_file($finfo, $tmpName);
                    finfo_close($finfo);
                    if (is_string($detected)) {
                        $mimeType = $detected;
                    }
                }
            }
            if ($mimeType === '' || $mimeType === 'application/octet-stream') {
                $mimeType = (string) ($fileEntry['type'] ?? '');
            }

            return [
                'ok'    => true,
                'error' => null,
                'data'  => [
                    'mime_type'   => $mimeType,
                    'data_base64' => base64_encode($rawBytes),
                ],
            ];
        };

        if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $parsedMain = $readUploadedImage($_FILES['image'], 'تصویر محصول');
            if (!$parsedMain['ok']) {
                jsonResponse(['ok' => false, 'error' => $parsedMain['error']]);
            }
            $imageInput = $parsedMain['data'];
        } elseif ($productId > 0) {
            $editData = getProductForEdit($productId);
            $product = is_array($editData) ? ($editData['product'] ?? null) : null;
            $rawImage = is_array($product) ? trim((string) ($product['image'] ?? '')) : '';
            $relImage = ltrim(str_replace('\\', '/', $rawImage), '/');
            $imagePath = '';
            if ($relImage !== '' && strpos($relImage, '..') === false) {
                $candidate = rtrim(UPLOAD_DIR, '/') . '/' . $relImage;
                if (is_file($candidate)) {
                    $imagePath = $candidate;
                } else {
                    $flat = rtrim(UPLOAD_DIR, '/') . '/' . basename($relImage);
                    if (is_file($flat)) {
                        $imagePath = $flat;
                    }
                }
            }

            if ($imagePath !== '' && is_file($imagePath)) {
                $rawBytes = @file_get_contents($imagePath);
                if ($rawBytes === false || $rawBytes === '') {
                    jsonResponse(['ok' => false, 'error' => 'امکان خواندن تصویر ذخیره‌شده محصول وجود ندارد.']);
                }
                if (strlen($rawBytes) > GEMINI_MAX_IMAGE_BYTES) {
                    jsonResponse(['ok' => false, 'error' => 'حجم تصویر محصول بیش از ۴ مگابایت است.']);
                }

                $mimeType = '';
                if (function_exists('finfo_open')) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $detected = finfo_file($finfo, $imagePath);
                        finfo_close($finfo);
                        if (is_string($detected)) {
                            $mimeType = $detected;
                        }
                    }
                }
                if ($mimeType === '' || $mimeType === 'application/octet-stream') {
                    $ext = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
                    $extMap = [
                        'webp' => 'image/webp',
                        'jpg'  => 'image/jpeg',
                        'jpeg' => 'image/jpeg',
                        'png'  => 'image/png',
                    ];
                    $mimeType = $extMap[$ext] ?? '';
                }

                $imageInput = [
                    'mime_type'   => $mimeType,
                    'data_base64' => base64_encode($rawBytes),
                ];
            }
        }

        if ($imageInput === null) {
            jsonResponse(['ok' => false, 'error' => 'لطفاً ابتدا تصویر شاخص محصول را انتخاب یا بارگذاری کنید.']);
        }

        if (isset($_FILES['label_image']) && ($_FILES['label_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $parsedLabel = $readUploadedImage($_FILES['label_image'], 'تصویر لیبل/برند');
            if (!$parsedLabel['ok']) {
                jsonResponse(['ok' => false, 'error' => $parsedLabel['error']]);
            }
            $labelImageInput = $parsedLabel['data'];
        }

        // Resolve category name from explicit name or category_id
        $categoryName = trim((string) ($_POST['category_name'] ?? ''));
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        if ($categoryName === '' && $categoryId > 0) {
            foreach (getCategoriesForDropdown() as $cat) {
                if ((int) ($cat['id'] ?? 0) === $categoryId) {
                    $categoryName = trim((string) ($cat['name'] ?? ''));
                    break;
                }
            }
        }

        $materialSpecs = $_POST['material_specs'] ?? [];
        if (is_string($materialSpecs)) {
            $decodedSpecs = json_decode($materialSpecs, true);
            $materialSpecs = is_array($decodedSpecs) ? $decodedSpecs : [];
        } elseif (!is_array($materialSpecs)) {
            $materialSpecs = [];
        }

        $existingTags = $_POST['existing_tags'] ?? [];
        if (is_string($existingTags)) {
            $decodedTags = json_decode($existingTags, true);
            if (is_array($decodedTags)) {
                $existingTags = $decodedTags;
            } elseif (trim($existingTags) !== '') {
                $existingTags = array_values(array_filter(array_map('trim', explode(',', $existingTags))));
            } else {
                $existingTags = [];
            }
        } elseif (!is_array($existingTags)) {
            $existingTags = [];
        }

        $context = [
            'name'            => trim((string) ($_POST['name'] ?? '')),
            'category_name'   => $categoryName,
            'admin_hint'      => trim((string) ($_POST['admin_hint'] ?? '')),
            'description'     => trim((string) ($_POST['description'] ?? '')),
            'price'           => trim((string) ($_POST['price'] ?? '')),
            'brand'           => trim((string) ($_POST['brand'] ?? '')),
            'mpn'             => trim((string) ($_POST['mpn'] ?? '')),
            'gtin'            => trim((string) ($_POST['gtin'] ?? '')),
            'gender'          => trim((string) ($_POST['gender'] ?? '')),
            'cuff_height'     => trim((string) ($_POST['cuff_height'] ?? '')),
            'pattern'         => trim((string) ($_POST['pattern'] ?? '')),
            'seo_title'       => trim((string) ($_POST['seo_title'] ?? '')),
            'slug'            => trim((string) ($_POST['slug'] ?? '')),
            'seo_description' => trim((string) ($_POST['seo_description'] ?? '')),
            'material_specs'  => $materialSpecs,
            'existing_tags'   => $existingTags,
        ];

        $res = suggestProductSeoFromImage($imageInput, $context, $labelImageInput);
        jsonResponse($res);
        break;

    default:
        jsonResponse(['ok' => false, 'error' => 'عملیات نامعتبر است.']);
}

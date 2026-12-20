<?php
/**
 * Dynamic Product Background & Studio Rule Engine Service
 *
 * Manages reusable studio backgrounds (solid colors, CSS gradients, uploaded WebP images)
 * and rule-based targeting across products, brands, categories (with parent inheritance),
 * cuff_height, pattern, gender, and tags.
 *
 * Invariants:
 * - Request-scoped static cache prevents N+1 queries on storefront product grids.
 * - Graceful fallback when migration 038 has not been applied yet.
 * - All uploaded background images are stored via MediaService-backed helpers and cleaned
 *   up via mediaDeleteWithVariants() on replacement or deletion.
 */

/**
 * Human-readable Persian labels for rule scope types.
 */
function productBackgroundScopeLabels(): array
{
    return [
        'product'     => 'محصول خاص',
        'brand'       => 'برند / کارگاه',
        'tag'         => 'برچسب (تگ)',
        'category'    => 'دسته‌بندی',
        'cuff_height' => 'قد ساق جوراب',
        'pattern'     => 'طرح و الگو',
        'gender'      => 'جنسیت',
    ];
}

/**
 * Resolve a human-readable Persian label for a rule's scope_value.
 */
function formatBackgroundRuleTargetLabel(string $scopeType, string $scopeValue, array $targetOptions): string
{
    if ($scopeType === 'category') {
        foreach ($targetOptions['categories'] ?? [] as $c) {
            if ((string) $c['id'] === $scopeValue) {
                return (string) $c['name'];
            }
        }
    } elseif ($scopeType === 'tag') {
        foreach ($targetOptions['tags'] ?? [] as $t) {
            if ((string) $t['id'] === $scopeValue) {
                return (string) $t['name'];
            }
        }
    } elseif ($scopeType === 'product') {
        foreach ($targetOptions['products'] ?? [] as $p) {
            if ((string) $p['id'] === $scopeValue) {
                return (string) $p['name'];
            }
        }
    } elseif ($scopeType === 'cuff_height') {
        return (string) ($targetOptions['cuff_heights'][$scopeValue] ?? $scopeValue);
    } elseif ($scopeType === 'pattern') {
        return (string) ($targetOptions['patterns'][$scopeValue] ?? $scopeValue);
    } elseif ($scopeType === 'gender') {
        return (string) ($targetOptions['genders'][$scopeValue] ?? $scopeValue);
    }
    return $scopeValue;
}

/**
 * Precedence weights for rule resolution (higher wins).
 */
function productBackgroundScopeWeight(string $scopeType, bool $isParentCategory = false): int
{
    return match ($scopeType) {
        'product'     => 100,
        'brand'       => 80,
        'tag'         => 70,
        'category'    => $isParentCategory ? 50 : 60,
        'cuff_height' => 40,
        'pattern'     => 30,
        'gender'      => 20,
        default       => 0,
    };
}

/**
 * Fetch all defined product backgrounds.
 */
function getProductBackgroundsList(): array
{
    try {
        $stmt = db()->query("SELECT * FROM product_backgrounds ORDER BY is_default DESC, id DESC");
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Fetch a single background preset by ID.
 */
function getProductBackgroundById(int $id): ?array
{
    try {
        $stmt = db()->prepare("SELECT * FROM product_backgrounds WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Fetch all assignment rules joined with their background preset info.
 */
function getProductBackgroundRules(): array
{
    try {
        $sql = "SELECT r.*, b.name AS background_name, b.type AS background_type,
                       b.color_hex, b.css_value, b.image_path
                FROM product_background_rules r
                JOIN product_backgrounds b ON b.id = r.background_id
                ORDER BY r.is_active DESC, r.priority DESC, r.id DESC";
        return db()->query($sql)->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Collect selectable target options for the admin rule builder.
 */
function productBackgroundTargetOptions(): array
{
    $pdo = db();
    $categories = $pdo->query("SELECT id, name, parent_id FROM categories ORDER BY sort_order ASC, name ASC")->fetchAll() ?: [];
    $brands = $pdo->query("SELECT DISTINCT brand_name FROM products WHERE brand_name IS NOT NULL AND TRIM(brand_name) != '' ORDER BY brand_name ASC")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $tags = $pdo->query("SELECT id, name FROM tags ORDER BY name ASC")->fetchAll() ?: [];
    $products = $pdo->query("SELECT id, name, sku FROM products ORDER BY id DESC LIMIT 300")->fetchAll() ?: [];

    return [
        'categories'   => $categories,
        'brands'       => $brands,
        'tags'         => $tags,
        'products'     => $products,
        'cuff_heights' => [
            'crew'      => 'ساق متوسط (Crew)',
            'ankle'     => 'مچی (Ankle)',
            'no-show'   => 'کالج / نامرئی (No-Show)',
            'quarter'   => 'ربع‌ساق (Quarter)',
            'knee-high' => 'ساق بلند / تا زانو (Knee-High)',
            'tights'    => 'جوراب‌شلواری (Tights)',
        ],
        'patterns' => [
            'solid'     => 'ساده (Solid)',
            'striped'   => 'راه‌راه (Striped)',
            'graphic'   => 'گرافیکی / فانتزی',
            'novelty'   => 'طرح خاص (Novelty)',
            'geometric' => 'هندسی',
            'floral'    => 'گلدار',
            'plaid'     => 'چهارخانه',
        ],
        'genders' => [
            'unisex' => 'یونیسکس (مشترک)',
            'men'    => 'مردانه',
            'women'  => 'زنانه',
            'kids'   => 'بچگانه',
        ],
    ];
}

/**
 * Sanitize a CSS color or gradient string so it cannot break out of a style attribute.
 */
function sanitizeBackgroundCssValue(string $raw): string
{
    $val = trim($raw);
    $val = str_replace([';', '{', '}', '<', '>', '"', "'"], '', $val);
    if (stripos($val, 'url(') !== false || stripos($val, 'expression(') !== false) {
        return '';
    }
    return mb_substr($val, 0, 500);
}

/**
 * Create or update a product background preset (solid, gradient, or WebP image).
 *
 * @return array{ok: bool, error: ?string, id: ?int}
 */
function saveProductBackground(?int $id, array $data, ?array $uploadedFile = null): array
{
    $pdo = db();
    $name = trim((string) ($data['name'] ?? ''));
    if ($name === '') {
        return ['ok' => false, 'error' => 'عنوان بک‌گراند را وارد کنید.', 'id' => null];
    }

    $type = (string) ($data['type'] ?? 'solid');
    if (!in_array($type, ['solid', 'gradient', 'image'], true)) {
        return ['ok' => false, 'error' => 'نوع بک‌گراند نامعتبر است.', 'id' => null];
    }

    $colorHex = trim((string) ($data['color_hex'] ?? '#f6f2eb'));
    if (!preg_match('/^#[0-9a-fA-F]{3,8}$/', $colorHex)) {
        $colorHex = '#f6f2eb';
    }

    $cssValue = null;
    if ($type === 'solid') {
        $cssValue = $colorHex;
    } elseif ($type === 'gradient') {
        $cssValue = sanitizeBackgroundCssValue((string) ($data['css_value'] ?? ''));
        if ($cssValue === '') {
            return ['ok' => false, 'error' => 'مقدار گرادیانت معتبر نیست.', 'id' => null];
        }
    }

    $existing = ($id && $id > 0) ? getProductBackgroundById($id) : null;
    if ($id && $id > 0 && !$existing) {
        return ['ok' => false, 'error' => 'بک‌گراند مورد نظر یافت نشد.', 'id' => null];
    }

    $newImagePath = $existing['image_path'] ?? null;
    $hasNewUpload = $uploadedFile && !empty($uploadedFile['tmp_name']) && ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

    if ($type === 'image') {
        if ($hasNewUpload) {
            $uploadRes = handleProductImageUpload($uploadedFile, 'bg', $id && $id > 0 ? $id : 0, 'studio');
            if (!$uploadRes['ok']) {
                return ['ok' => false, 'error' => $uploadRes['error'], 'id' => null];
            }
            $oldToDelete = $newImagePath;
            $newImagePath = $uploadRes['filename'];
        } elseif (empty($newImagePath)) {
            return ['ok' => false, 'error' => 'برای بک‌گراند تصویری، یک فایل تصویر انتخاب کنید.', 'id' => null];
        }
    } else {
        $oldToDelete = $newImagePath;
        $newImagePath = null;
    }

    $isDefault = !empty($data['is_default']) ? 1 : 0;
    $isActive = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1;

    $pdo->beginTransaction();
    try {
        if ($isDefault) {
            $pdo->exec("UPDATE product_backgrounds SET is_default = 0");
            $isActive = 1;
        }

        if ($existing) {
            $stmt = $pdo->prepare("
                UPDATE product_backgrounds
                SET name = ?, type = ?, color_hex = ?, css_value = ?, image_path = ?, is_default = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([$name, $type, $colorHex, $cssValue, $newImagePath, $isDefault, $isActive, $id]);
        } else {
            $totalCount = (int) $pdo->query("SELECT COUNT(*) FROM product_backgrounds")->fetchColumn();
            if ($totalCount === 0) {
                $isDefault = 1;
                $isActive = 1;
            }
            $stmt = $pdo->prepare("
                INSERT INTO product_backgrounds (name, type, color_hex, css_value, image_path, is_default, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$name, $type, $colorHex, $cssValue, $newImagePath, $isDefault, $isActive]);
            $id = (int) $pdo->lastInsertId();

            if ($type === 'image' && $hasNewUpload && $newImagePath) {
                $renamed = renameUploadedImage($newImagePath, 'bg', $id, 'studio');
                if ($renamed !== $newImagePath) {
                    $pdo->prepare("UPDATE product_backgrounds SET image_path = ? WHERE id = ?")->execute([$renamed, $id]);
                    $newImagePath = $renamed;
                }
            }
        }

        $pdo->commit();

        if (!empty($oldToDelete) && $oldToDelete !== $newImagePath) {
            mediaDeleteWithVariants(UPLOAD_DIR, $oldToDelete);
        }

        return ['ok' => true, 'error' => null, 'id' => $id];
    } catch (Throwable $e) {
        $pdo->rollBack();
        if ($hasNewUpload && !empty($newImagePath) && $newImagePath !== ($existing['image_path'] ?? null)) {
            mediaDeleteWithVariants(UPLOAD_DIR, $newImagePath);
        }
        return ['ok' => false, 'error' => 'خطا در ذخیره بک‌گراند: ' . $e->getMessage(), 'id' => null];
    }
}

/**
 * Mark a background preset as the global storefront default.
 *
 * @return array{ok: bool, error: ?string}
 */
function setDefaultProductBackground(int $id): array
{
    $pdo = db();
    $bg = getProductBackgroundById($id);
    if (!$bg) {
        return ['ok' => false, 'error' => 'بک‌گراند یافت نشد.'];
    }

    $pdo->beginTransaction();
    try {
        $pdo->exec("UPDATE product_backgrounds SET is_default = 0");
        $pdo->prepare("UPDATE product_backgrounds SET is_default = 1, is_active = 1 WHERE id = ?")->execute([$id]);
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'خطا در تغییر پیش‌فرض: ' . $e->getMessage()];
    }
}

/**
 * Delete a background preset and its uploaded image variants.
 *
 * @return array{ok: bool, error: ?string}
 */
function deleteProductBackground(int $id): array
{
    $pdo = db();
    $bg = getProductBackgroundById($id);
    if (!$bg) {
        return ['ok' => false, 'error' => 'بک‌گراند یافت نشد.'];
    }
    if (!empty($bg['is_default'])) {
        return ['ok' => false, 'error' => 'بک‌گراند پیش‌فرض سایت قابل حذف نیست؛ ابتدا یک پیش‌فرض دیگر انتخاب کنید.'];
    }

    $pdo->prepare("DELETE FROM product_backgrounds WHERE id = ?")->execute([$id]);
    if (!empty($bg['image_path'])) {
        mediaDeleteWithVariants(UPLOAD_DIR, $bg['image_path']);
    }
    return ['ok' => true, 'error' => null];
}

/**
 * Create or update a background targeting rule.
 *
 * @return array{ok: bool, error: ?string}
 */
function saveBackgroundRule(?int $id, array $data): array
{
    $pdo = db();
    $backgroundId = (int) ($data['background_id'] ?? 0);
    $scopeType = trim((string) ($data['scope_type'] ?? ''));
    $scopeValue = trim((string) ($data['scope_value'] ?? ''));
    $priority = (int) ($data['priority'] ?? 0);
    $isActive = array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1;

    if ($backgroundId <= 0 || !getProductBackgroundById($backgroundId)) {
        return ['ok' => false, 'error' => 'بک‌گراند انتخاب‌شده معتبر نیست.'];
    }

    $allowedScopes = array_keys(productBackgroundScopeLabels());
    if (!in_array($scopeType, $allowedScopes, true)) {
        return ['ok' => false, 'error' => 'نوع هدف قانون معتبر نیست.'];
    }

    if ($scopeValue === '') {
        return ['ok' => false, 'error' => 'مقدار هدف قانون را مشخص کنید.'];
    }

    if ($id && $id > 0) {
        $stmt = $pdo->prepare("
            UPDATE product_background_rules
            SET background_id = ?, scope_type = ?, scope_value = ?, priority = ?, is_active = ?
            WHERE id = ?
        ");
        $stmt->execute([$backgroundId, $scopeType, $scopeValue, $priority, $isActive, $id]);
    } else {
        // Upsert-friendly: avoid duplicate active rule for exact same scope
        $check = $pdo->prepare("SELECT id FROM product_background_rules WHERE scope_type = ? AND scope_value = ? LIMIT 1");
        $check->execute([$scopeType, $scopeValue]);
        $existingId = $check->fetchColumn();
        if ($existingId) {
            $stmt = $pdo->prepare("
                UPDATE product_background_rules
                SET background_id = ?, priority = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([$backgroundId, $priority, $isActive, (int) $existingId]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO product_background_rules (background_id, scope_type, scope_value, priority, is_active)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$backgroundId, $scopeType, $scopeValue, $priority, $isActive]);
        }
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Delete a background rule by ID.
 *
 * @return array{ok: bool, error: ?string}
 */
function deleteBackgroundRule(int $id): array
{
    db()->prepare("DELETE FROM product_background_rules WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'error' => null];
}

/**
 * Sync or create a default studio background matching the active site theme palette.
 *
 * @return array{ok: bool, error: ?string}
 */
function syncDefaultBackgroundWithActiveTheme(): array
{
    $theme = getActiveTheme();
    if (!$theme) {
        return ['ok' => false, 'error' => 'هیچ تم فعالی یافت نشد.'];
    }
    $tokens = getThemeTokens((int) $theme['id']);
    $baseLight = $tokens['primary-light'] ?? '#EAD6C7';
    $surface = $tokens['surface'] ?? '#F5E5D6';
    $cssValue = sprintf('radial-gradient(circle at 50%% 42%%, #ffffff 0%%, %s 58%%, %s 100%%)', $surface, $baseLight);

    $pdo = db();
    $defaultId = (int) $pdo->query("SELECT id FROM product_backgrounds WHERE is_default = 1 LIMIT 1")->fetchColumn();
    if ($defaultId > 0) {
        $stmt = $pdo->prepare("UPDATE product_backgrounds SET type = 'gradient', color_hex = ?, css_value = ? WHERE id = ?");
        $stmt->execute([$baseLight, $cssValue, $defaultId]);
        return ['ok' => true, 'error' => null];
    }

    return saveProductBackground(null, [
        'name'       => 'هماهنگ با تم (' . ($theme['name'] ?? 'فعال') . ')',
        'type'       => 'gradient',
        'color_hex'  => $baseLight,
        'css_value'  => $cssValue,
        'is_default' => 1,
    ]);
}

/**
 * Resolve the single winning background ID directly assigned to a product (for product_edit form).
 */
function getDirectProductBackgroundId(int $productId): int
{
    if ($productId <= 0) {
        return 0;
    }
    try {
        $stmt = db()->prepare("SELECT background_id FROM product_background_rules WHERE scope_type = 'product' AND scope_value = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([(string) $productId]);
        return (int) ($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Set or clear a direct product-level background override from the product edit form.
 */
function setDirectProductBackground(int $productId, int $backgroundId): void
{
    if ($productId <= 0) {
        return;
    }
    try {
        $pdo = db();
        if ($backgroundId <= 0) {
            $pdo->prepare("DELETE FROM product_background_rules WHERE scope_type = 'product' AND scope_value = ?")->execute([(string) $productId]);
            return;
        }
        saveBackgroundRule(null, [
            'background_id' => $backgroundId,
            'scope_type'    => 'product',
            'scope_value'   => (string) $productId,
            'priority'      => 0,
            'is_active'     => 1,
        ]);
    } catch (Throwable $e) {
        // Ignore gracefully if migration 038 is not applied yet
    }
}

/**
 * Build CSS style and helper class from a background row.
 *
 * @return array{style: string, class: string, bg_id: int, name: string}
 */
function formatProductBackgroundResult(?array $bg): array
{
    if (!$bg) {
        return [
            'style' => '',
            'class' => 'ab-bg--fallback',
            'bg_id' => 0,
            'name'  => '',
        ];
    }

    $color = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($bg['color_hex'] ?? ''))
        ? $bg['color_hex']
        : '#f6f2eb';
    $type = (string) ($bg['type'] ?? 'solid');

    if ($type === 'image' && !empty($bg['image_path'])) {
        $imgUrl = UPLOAD_URL . ltrim((string) $bg['image_path'], '/');
        $style = sprintf(
            "background-color: %s; background-image: url('%s'); background-size: cover; background-position: center; background-repeat: no-repeat;",
            $color,
            $imgUrl
        );
        return ['style' => $style, 'class' => 'ab-bg--image ab-pbg-' . (int) $bg['id'], 'bg_id' => (int) $bg['id'], 'name' => (string) $bg['name']];
    }

    if ($type === 'gradient' && !empty($bg['css_value'])) {
        $grad = sanitizeBackgroundCssValue((string) $bg['css_value']);
        $style = sprintf('background-color: %s; background-image: %s;', $color, $grad);
        return ['style' => $style, 'class' => 'ab-bg--gradient ab-pbg-' . (int) $bg['id'], 'bg_id' => (int) $bg['id'], 'name' => (string) $bg['name']];
    }

    return [
        'style' => sprintf('background-color: %s;', $color),
        'class' => 'ab-bg--solid ab-pbg-' . (int) $bg['id'],
        'bg_id' => (int) $bg['id'],
        'name'  => (string) $bg['name'],
    ];
}

/**
 * Render CSS rules for all active product backgrounds (.ab-pbg-{id}) for <head> injection.
 */
function activeProductBackgroundsCss(): string
{
    $rows = getProductBackgroundsList();
    if (empty($rows)) {
        return '';
    }
    $css = '';
    foreach ($rows as $row) {
        if (empty($row['is_active'])) {
            continue;
        }
        $res = formatProductBackgroundResult($row);
        if ($res['bg_id'] > 0 && $res['style'] !== '') {
            $css .= '.ab-pbg-' . (int) $res['bg_id'] . '{' . $res['style'] . '}';
        }
    }
    return $css;
}

/**
 * Resolve the winning background CSS style for a product row in O(rules) using a request-level cache.
 *
 * @return array{style: string, class: string, bg_id: int, name: string}
 */
function resolveProductBackgroundStyle(array $product): array
{
    static $cache = null;

    if ($cache === null) {
        $cache = [
            'bgs'        => [],
            'default'    => null,
            'rules'      => [],
            'catParents' => [],
            'tagsByProd' => [],
        ];

        try {
            $pdo = db();
            $bgRows = $pdo->query("SELECT * FROM product_backgrounds WHERE is_active = 1")->fetchAll() ?: [];
            foreach ($bgRows as $row) {
                $cache['bgs'][(int) $row['id']] = $row;
                if (!empty($row['is_default'])) {
                    $cache['default'] = $row;
                }
            }
            if ($cache['default'] === null && !empty($bgRows)) {
                $cache['default'] = $bgRows[0];
            }

            $cache['rules'] = $pdo->query("SELECT * FROM product_background_rules WHERE is_active = 1")->fetchAll() ?: [];

            $hasCategoryRule = false;
            $hasTagRule = false;
            foreach ($cache['rules'] as $r) {
                if ($r['scope_type'] === 'category') $hasCategoryRule = true;
                if ($r['scope_type'] === 'tag') $hasTagRule = true;
            }

            if ($hasCategoryRule) {
                $cats = $pdo->query("SELECT id, parent_id FROM categories")->fetchAll() ?: [];
                foreach ($cats as $c) {
                    $cache['catParents'][(int) $c['id']] = $c['parent_id'] ? (int) $c['parent_id'] : 0;
                }
            }

            if ($hasTagRule) {
                $ptRows = $pdo->query("SELECT product_id, tag_id FROM product_tags")->fetchAll() ?: [];
                foreach ($ptRows as $pt) {
                    $cache['tagsByProd'][(int) $pt['product_id']][] = (string) $pt['tag_id'];
                }
            }
        } catch (Throwable $e) {
            // Table not migrated yet — return clean fallback
        }
    }

    if (empty($cache['bgs'])) {
        return formatProductBackgroundResult(null);
    }

    $prodId = (int) ($product['id'] ?? $product['product_id'] ?? 0);
    $catId = (int) ($product['category_id'] ?? 0);
    $brand = mb_strtolower(trim((string) ($product['brand_name'] ?? '')));
    $cuff = trim((string) ($product['cuff_height'] ?? ''));
    $pattern = trim((string) ($product['pattern'] ?? ''));
    $gender = trim((string) ($product['gender'] ?? ''));
    $prodTags = $prodId > 0 ? ($cache['tagsByProd'][$prodId] ?? []) : [];

    // Build ancestor category list [direct, parent, grandparent...]
    $ancestorCatIds = [];
    if ($catId > 0 && !empty($cache['catParents'])) {
        $curr = $cache['catParents'][$catId] ?? 0;
        $guard = 0;
        while ($curr > 0 && $guard < 5) {
            $ancestorCatIds[] = (string) $curr;
            $curr = $cache['catParents'][$curr] ?? 0;
            $guard++;
        }
    }

    $bestRule = null;
    $bestScore = -1;

    foreach ($cache['rules'] as $rule) {
        $bgId = (int) $rule['background_id'];
        if (!isset($cache['bgs'][$bgId])) {
            continue;
        }

        $scope = (string) $rule['scope_type'];
        $val = trim((string) $rule['scope_value']);
        $matched = false;
        $isParentCat = false;

        switch ($scope) {
            case 'product':
                $matched = ($prodId > 0 && (string) $prodId === $val);
                break;
            case 'brand':
                $matched = ($brand !== '' && $brand === mb_strtolower($val));
                break;
            case 'tag':
                $matched = in_array($val, $prodTags, true);
                break;
            case 'category':
                if ($catId > 0 && (string) $catId === $val) {
                    $matched = true;
                } elseif (in_array($val, $ancestorCatIds, true)) {
                    $matched = true;
                    $isParentCat = true;
                }
                break;
            case 'cuff_height':
                $matched = ($cuff !== '' && $cuff === $val);
                break;
            case 'pattern':
                $matched = ($pattern !== '' && $pattern === $val);
                break;
            case 'gender':
                $matched = ($gender !== '' && $gender === $val);
                break;
        }

        if (!$matched) {
            continue;
        }

        $weight = productBackgroundScopeWeight($scope, $isParentCat);
        $score = ($weight * 1000000) + ((int) $rule['priority'] * 1000) + ((int) $rule['id']);

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestRule = $rule;
        }
    }

    $winningBg = $bestRule ? $cache['bgs'][(int) $bestRule['background_id']] : $cache['default'];
    return formatProductBackgroundResult($winningBg);
}

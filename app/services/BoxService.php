<?php
/**
 * Custom Sock Box Builder service.
 *
 * Manages box templates, slot rules, builder catalog, server-side box
 * validation/pricing (with proportional per-slot price allocation for
 * clean order_items accounting), and admin KPIs.
 */

/**
 * Fetch all box templates (optionally active-only) with their slots attached.
 */
function getBoxTemplates(bool $activeOnly = false): array
{
    try {
        $sql = "SELECT * FROM box_templates";
        if ($activeOnly) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY sort_order ASC, id DESC";

        $templates = db()->query($sql)->fetchAll();
        if (empty($templates)) {
            return [];
        }

        $ids = array_column($templates, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $slotStmt = db()->prepare("SELECT * FROM box_template_slots WHERE template_id IN ($placeholders) ORDER BY slot_index ASC");
        $slotStmt->execute($ids);

        $slotsMap = [];
        foreach ($slotStmt->fetchAll() as $slot) {
            $slotsMap[(int) $slot['template_id']][] = $slot;
        }

        foreach ($templates as &$tpl) {
            $tpl['slots'] = $slotsMap[(int) $tpl['id']] ?? [];
        }
        unset($tpl);

        return $templates;
    } catch (Throwable $e) {
        error_log('BoxService::getBoxTemplates error: ' . $e->getMessage());
        return [];
    }
}

/**
 * Fetch a single box template by numeric ID or slug, including ordered slots.
 */
function getBoxTemplateByIdOrSlug($idOrSlug): ?array
{
    try {
        if (is_int($idOrSlug) || (is_string($idOrSlug) && ctype_digit($idOrSlug))) {
            $stmt = db()->prepare("SELECT * FROM box_templates WHERE id = ? LIMIT 1");
            $stmt->execute([(int) $idOrSlug]);
        } else {
            $slug = trim((string) $idOrSlug);
            if ($slug === '') {
                return null;
            }
            $stmt = db()->prepare("SELECT * FROM box_templates WHERE slug = ? LIMIT 1");
            $stmt->execute([$slug]);
        }

        $template = $stmt->fetch();
        if (!$template) {
            return null;
        }

        $slotStmt = db()->prepare("SELECT * FROM box_template_slots WHERE template_id = ? ORDER BY slot_index ASC");
        $slotStmt->execute([(int) $template['id']]);
        $template['slots'] = $slotStmt->fetchAll();

        return $template;
    } catch (Throwable $e) {
        error_log('BoxService::getBoxTemplateByIdOrSlug error: ' . $e->getMessage());
        return null;
    }
}

/**
 * Create or update a box template and its slot definitions inside a transaction.
 *
 * @return array{ok:bool, error:string, id:int}
 */
function saveBoxTemplate(array $data, array $slots): array
{
    $id = !empty($data['id']) ? (int) $data['id'] : 0;
    $title = trim((string) ($data['title'] ?? ''));
    if ($title === '') {
        return ['ok' => false, 'error' => 'عنوان باکس الزامی است.', 'id' => 0];
    }

    $rawSlug = trim((string) ($data['slug'] ?? ''));
    $slug = $rawSlug !== '' ? slugify($rawSlug) : slugify($title);

    $slotCount = (int) ($data['slot_count'] ?? count($slots));
    if ($slotCount < 1 || $slotCount > 12) {
        return ['ok' => false, 'error' => 'تعداد جایگاه‌های باکس باید بین ۱ تا ۱۲ باشد.', 'id' => 0];
    }

    $allowedModes = ['sum', 'fixed', 'percent_discount', 'fixed_discount'];
    $pricingMode = (string) ($data['pricing_mode'] ?? 'sum');
    if (!in_array($pricingMode, $allowedModes, true)) {
        return ['ok' => false, 'error' => 'مدل قیمت‌گذاری معتبر نیست.', 'id' => 0];
    }

    $pricingValue = max(0, (int) ($data['pricing_value'] ?? 0));
    if ($pricingMode === 'percent_discount' && $pricingValue > 100) {
        return ['ok' => false, 'error' => 'درصد تخفیف نمی‌تواند بیشتر از ۱۰۰ باشد.', 'id' => 0];
    }

    $giftWrapPrice = max(0, (int) ($data['gift_wrap_price'] ?? 0));
    $allowGiftNote = !empty($data['allow_gift_note']) ? 1 : 0;
    $allowRepeats = !empty($data['allow_repeats']) ? 1 : 0;
    $isActive = !empty($data['is_active']) ? 1 : 0;
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $subtitle = trim((string) ($data['subtitle'] ?? '')) ?: null;
    $description = trim((string) ($data['description'] ?? '')) ?: null;
    $image = trim((string) ($data['image'] ?? '')) ?: null;
    $badgeText = trim((string) ($data['badge_text'] ?? '')) ?: null;

    $pdo = db();

    try {
        // Ensure unique slug
        $slugStmt = $pdo->prepare("SELECT id FROM box_templates WHERE slug = ? AND id != ? LIMIT 1");
        $slugStmt->execute([$slug, $id]);
        if ($slugStmt->fetch()) {
            return ['ok' => false, 'error' => 'این نامک (Slug) قبلاً استفاده شده است.', 'id' => 0];
        }
    } catch (Throwable $e) {
        error_log('BoxService::saveBoxTemplate slug check error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در ذخیره قالب باکس: ' . $e->getMessage(), 'id' => 0];
    }

    $allowedRuleTypes = ['any', 'category', 'tag', 'product'];
    $normalizedSlots = [];
    for ($i = 1; $i <= $slotCount; $i++) {
        $slotInput = $slots[$i] ?? $slots[$i - 1] ?? [];
        $label = trim((string) ($slotInput['label'] ?? ''));
        if ($label === '') {
            $label = 'جفت ' . toPersianDigits((string) $i);
        }
        $ruleType = (string) ($slotInput['rule_type'] ?? 'any');
        if (!in_array($ruleType, $allowedRuleTypes, true)) {
            $ruleType = 'any';
        }
        $ruleValue = trim((string) ($slotInput['rule_value'] ?? '')) ?: null;
        if ($ruleType === 'any') {
            $ruleValue = null;
        }
        $isLocked = !empty($slotInput['is_locked']) ? 1 : 0;
        $defaultProductId = !empty($slotInput['default_product_id']) ? (int) $slotInput['default_product_id'] : null;
        $defaultVariantId = !empty($slotInput['default_variant_id']) ? (int) $slotInput['default_variant_id'] : null;
        if ($isLocked && !$defaultProductId) {
            return ['ok' => false, 'error' => 'برای جایگاه قفل‌شده شماره ' . toPersianDigits((string) $i) . ' باید محصول پیش‌فرض انتخاب شود.', 'id' => 0];
        }

        $normalizedSlots[] = [
            'slot_index' => $i,
            'label' => $label,
            'rule_type' => $ruleType,
            'rule_value' => $ruleValue,
            'is_locked' => $isLocked,
            'default_product_id' => $defaultProductId,
            'default_variant_id' => $defaultVariantId,
        ];
    }

    try {
        $pdo->beginTransaction();

        if ($id > 0) {
            $upd = $pdo->prepare("
                UPDATE box_templates
                SET slug=?, title=?, subtitle=?, description=?, image=?, slot_count=?,
                    pricing_mode=?, pricing_value=?, gift_wrap_price=?, allow_gift_note=?,
                    allow_repeats=?, badge_text=?, is_active=?, sort_order=?
                WHERE id=?
            ");
            $upd->execute([
                $slug, $title, $subtitle, $description, $image, $slotCount,
                $pricingMode, $pricingValue, $giftWrapPrice, $allowGiftNote,
                $allowRepeats, $badgeText, $isActive, $sortOrder, $id,
            ]);
        } else {
            $ins = $pdo->prepare("
                INSERT INTO box_templates
                    (slug, title, subtitle, description, image, slot_count, pricing_mode, pricing_value,
                     gift_wrap_price, allow_gift_note, allow_repeats, badge_text, is_active, sort_order)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $ins->execute([
                $slug, $title, $subtitle, $description, $image, $slotCount,
                $pricingMode, $pricingValue, $giftWrapPrice, $allowGiftNote,
                $allowRepeats, $badgeText, $isActive, $sortOrder,
            ]);
            $id = (int) $pdo->lastInsertId();
        }

        $pdo->prepare("DELETE FROM box_template_slots WHERE template_id = ?")->execute([$id]);

        $slotIns = $pdo->prepare("
            INSERT INTO box_template_slots
                (template_id, slot_index, label, rule_type, rule_value, is_locked, default_product_id, default_variant_id)
            VALUES (?,?,?,?,?,?,?,?)
        ");
        foreach ($normalizedSlots as $s) {
            $slotIns->execute([
                $id, $s['slot_index'], $s['label'], $s['rule_type'], $s['rule_value'],
                $s['is_locked'], $s['default_product_id'], $s['default_variant_id'],
            ]);
        }

        $pdo->commit();
        return ['ok' => true, 'error' => '', 'id' => $id];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BoxService::saveBoxTemplate error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در ذخیره قالب باکس: ' . $e->getMessage(), 'id' => 0];
    }
}

/**
 * Delete a box template.
 *
 * @return array{ok:bool, error:string}
 */
function deleteBoxTemplate(int $id): array
{
    try {
        $stmt = db()->prepare("SELECT id FROM box_templates WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            return ['ok' => false, 'error' => 'قالب باکس یافت نشد.'];
        }

        db()->prepare("DELETE FROM box_templates WHERE id = ?")->execute([$id]);
        return ['ok' => true, 'error' => ''];
    } catch (Throwable $e) {
        error_log('BoxService::deleteBoxTemplate error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در حذف قالب باکس.'];
    }
}

/**
 * Toggle active status of a box template.
 *
 * @return array{ok:bool, error:string, is_active:?int}
 */
function toggleBoxTemplate(int $id): array
{
    try {
        $stmt = db()->prepare("SELECT is_active FROM box_templates WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['ok' => false, 'error' => 'قالب باکس یافت نشد.', 'is_active' => null];
        }

        $newStatus = ((int) $row['is_active'] === 1) ? 0 : 1;
        db()->prepare("UPDATE box_templates SET is_active = ? WHERE id = ?")->execute([$newStatus, $id]);

        return ['ok' => true, 'error' => '', 'is_active' => $newStatus];
    } catch (Throwable $e) {
        error_log('BoxService::toggleBoxTemplate error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در تغییر وضعیت قالب باکس.', 'is_active' => null];
    }
}

/**
 * Fetch active products with variants, primary image, categories, and tags
 * for the Box Builder product picker.
 */
function getBoxBuilderCatalog(array $filters = []): array
{
    try {
        $where = ['p.is_active = 1'];
        $params = [];

        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }

        if (!empty($filters['search'])) {
            $q = '%' . trim((string) $filters['search']) . '%';
            $where[] = '(p.name LIKE ? OR p.sku LIKE ?)';
            $params[] = $q;
            $params[] = $q;
        }

        if (!empty($filters['tag_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_tags pt WHERE pt.product_id = p.id AND pt.tag_id = ?)';
            $params[] = (int) $filters['tag_id'];
        } elseif (!empty($filters['tag_slug'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_tags pt JOIN tags t ON t.id = pt.tag_id WHERE pt.product_id = p.id AND t.slug = ?)';
            $params[] = trim((string) $filters['tag_slug']);
        }

        $whereSql = implode(' AND ', $where);
        $stmt = db()->prepare("
            SELECT p.id, p.category_id, c.name AS category_name, p.name, p.slug,
                   p.price, p.discount_price, p.cost_price, p.stock, p.image,
                   p.gender, p.cuff_height, p.pattern
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE $whereSql
            ORDER BY p.is_featured DESC, p.id DESC
        ");
        $stmt->execute($params);
        $products = $stmt->fetchAll();

        if (empty($products)) {
            return [];
        }

        $productIds = array_column($products, 'id');
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));

        // Batch load variants
        $vStmt = db()->prepare("
            SELECT id, product_id, size, color, stock, price_override, cost_price, is_default
            FROM product_variants
            WHERE product_id IN ($placeholders)
            ORDER BY is_default DESC, id ASC
        ");
        $vStmt->execute($productIds);
        $variantsMap = [];
        foreach ($vStmt->fetchAll() as $v) {
            $variantsMap[(int) $v['product_id']][] = $v;
        }

        // Batch load tags
        $tStmt = db()->prepare("
            SELECT pt.product_id, t.id AS tag_id, t.name, t.slug
            FROM product_tags pt
            JOIN tags t ON t.id = pt.tag_id
            WHERE pt.product_id IN ($placeholders)
        ");
        $tStmt->execute($productIds);
        $tagsMap = [];
        foreach ($tStmt->fetchAll() as $t) {
            $tagsMap[(int) $t['product_id']][] = $t;
        }

        $inStockOnly = !empty($filters['in_stock_only']);
        $catalog = [];

        foreach ($products as $p) {
            $pid = (int) $p['id'];
            $variants = $variantsMap[$pid] ?? [];
            $hasVariants = !empty($variants);

            if ($hasVariants) {
                $totalStock = 0;
                foreach ($variants as $v) {
                    $totalStock += max(0, (int) $v['stock']);
                }
            } else {
                $totalStock = max(0, (int) $p['stock']);
            }

            if ($inStockOnly && $totalStock <= 0) {
                continue;
            }

            $p['variants'] = $variants;
            $p['has_variants'] = $hasVariants;
            $p['tags'] = $tagsMap[$pid] ?? [];
            $p['effective_price'] = (int) effectivePrice($p);
            $p['total_stock'] = $totalStock;
            $thumbInfo = mediaResolveStaticThumb(UPLOAD_DIR, UPLOAD_URL, $p['image'] ?? null, 320);
            $p['image_url'] = $thumbInfo['url'];
            $p['image_batch_key'] = $thumbInfo['batch_key'];
            $catalog[] = $p;
        }

        return $catalog;
    } catch (Throwable $e) {
        error_log('BoxService::getBoxBuilderCatalog error: ' . $e->getMessage());
        return [];
    }
}

/**
 * Validate a customer's slot selections against template rules and live stock,
 * compute box pricing, and allocate unit prices proportionally across slots
 * so SUM(allocated_unit_price) === unit_box_price.
 *
 * @return array{ok:bool, error:string, ...}
 */
function validateAndPriceBoxSelection(
    int $templateId,
    array $slotSelections,
    bool $giftWrap = false,
    string $giftNote = ''
): array {
    $template = getBoxTemplateByIdOrSlug($templateId);
    if (!$template || empty($template['is_active'])) {
        return ['ok' => false, 'error' => 'قالب باکس انتخاب‌شده در دسترس نیست.'];
    }

    $slots = $template['slots'] ?? [];
    if (empty($slots)) {
        return ['ok' => false, 'error' => 'جایگاه‌های این باکس تعریف نشده‌اند.'];
    }

    // Normalize $slotSelections by slot_index
    $selectionMap = [];
    foreach ($slotSelections as $key => $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $idx = isset($entry['slot_index']) ? (int) $entry['slot_index'] : (int) $key;
        if ($idx > 0) {
            $selectionMap[$idx] = [
                'product_id' => (int) ($entry['product_id'] ?? 0),
                'variant_id' => !empty($entry['variant_id']) ? (int) $entry['variant_id'] : null,
            ];
        }
    }

    $pdo = db();
    $resolvedSlots = [];
    $seenProductIds = [];
    $unitRequirements = []; // key: "p:{pid}" or "v:{vid}" => ['product_id'=>, 'variant_id'=>, 'qty'=>, 'stock'=>, 'name'=>]
    $itemsSubtotal = 0;

    try {
        foreach ($slots as $slot) {
        $slotIndex = (int) $slot['slot_index'];
        $isLocked = !empty($slot['is_locked']);

        if ($isLocked && !empty($slot['default_product_id'])) {
            $productId = (int) $slot['default_product_id'];
            $variantId = !empty($slot['default_variant_id']) ? (int) $slot['default_variant_id'] : null;
        } else {
            $sel = $selectionMap[$slotIndex] ?? null;
            $productId = (int) ($sel['product_id'] ?? 0);
            $variantId = !empty($sel['variant_id']) ? (int) $sel['variant_id'] : null;
        }

        if ($productId <= 0) {
            return ['ok' => false, 'error' => 'لطفاً تمام جایگاه‌های باکس را پر کنید.'];
        }

        if (empty($template['allow_repeats'])) {
            if (isset($seenProductIds[$productId])) {
                return ['ok' => false, 'error' => 'در این باکس امکان انتخاب محصول تکراری وجود ندارد.'];
            }
            $seenProductIds[$productId] = true;
        }

        $pStmt = $pdo->prepare("SELECT id, category_id, name, slug, price, discount_price, cost_price, stock, image, is_active FROM products WHERE id = ? LIMIT 1");
        $pStmt->execute([$productId]);
        $product = $pStmt->fetch();
        if (!$product || empty($product['is_active'])) {
            return ['ok' => false, 'error' => 'یکی از محصولات انتخاب‌شده دیگر فعال نیست.'];
        }

        // Enforce slot rule_type
        $ruleType = (string) ($slot['rule_type'] ?? 'any');
        $ruleVal = trim((string) ($slot['rule_value'] ?? ''));
        if ($ruleType === 'category' && $ruleVal !== '') {
            $allowedCats = array_filter(array_map('intval', explode(',', $ruleVal)));
            if (!in_array((int) $product['category_id'], $allowedCats, true)) {
                return ['ok' => false, 'error' => 'محصول «' . $product['name'] . '» با دسته‌بندی مجاز جایگاه «' . $slot['label'] . '» مطابقت ندارد.'];
            }
        } elseif ($ruleType === 'product' && $ruleVal !== '') {
            $allowedProds = array_filter(array_map('intval', explode(',', $ruleVal)));
            if (!in_array($productId, $allowedProds, true)) {
                return ['ok' => false, 'error' => 'محصول «' . $product['name'] . '» برای جایگاه «' . $slot['label'] . '» مجاز نیست.'];
            }
        } elseif ($ruleType === 'tag' && $ruleVal !== '') {
            $allowedTags = array_filter(array_map('trim', explode(',', $ruleVal)));
            $tStmt = $pdo->prepare("SELECT t.id, t.slug FROM product_tags pt JOIN tags t ON t.id = pt.tag_id WHERE pt.product_id = ?");
            $tStmt->execute([$productId]);
            $prodTags = $tStmt->fetchAll();
            $tagMatched = false;
            foreach ($prodTags as $pt) {
                if (in_array((string) $pt['id'], $allowedTags, true) || in_array((string) $pt['slug'], $allowedTags, true)) {
                    $tagMatched = true;
                    break;
                }
            }
            if (!$tagMatched) {
                return ['ok' => false, 'error' => 'محصول «' . $product['name'] . '» با برچسب مجاز جایگاه «' . $slot['label'] . '» مطابقت ندارد.'];
            }
        }

        // Resolve variant & stock
        $vCheckStmt = $pdo->prepare("SELECT id, size, color, stock, price_override, cost_price FROM product_variants WHERE product_id = ?");
        $vCheckStmt->execute([$productId]);
        $productVariants = $vCheckStmt->fetchAll();

        $variant = null;
        $availableStock = (int) $product['stock'];
        $itemPrice = (int) effectivePrice($product);
        $unitCostPrice = ($product['cost_price'] !== null && (int) $product['cost_price'] > 0) ? (int) $product['cost_price'] : null;

        if (!empty($productVariants)) {
            if (!$variantId) {
                return ['ok' => false, 'error' => 'لطفاً سایز/رنگ «' . $product['name'] . '» را انتخاب کنید.'];
            }
            foreach ($productVariants as $pv) {
                if ((int) $pv['id'] === $variantId) {
                    $variant = $pv;
                    break;
                }
            }
            if (!$variant) {
                return ['ok' => false, 'error' => 'تنوع انتخاب‌شده برای «' . $product['name'] . '» نامعتبر است.'];
            }
            $availableStock = (int) $variant['stock'];
            if ($variant['price_override'] !== null) {
                $itemPrice = (int) $variant['price_override'];
            }
            if ($variant['cost_price'] !== null && (int) $variant['cost_price'] > 0) {
                $unitCostPrice = (int) $variant['cost_price'];
            }
        } else {
            $variantId = null;
        }

        // Track cumulative quantity per stock unit inside this box
        $reqKey = $variantId ? ('v:' . $variantId) : ('p:' . $productId);
        if (!isset($unitRequirements[$reqKey])) {
            $unitRequirements[$reqKey] = [
                'product_id' => $productId,
                'variant_id' => $variantId,
                'qty' => 0,
                'stock' => max(0, $availableStock),
                'name' => $product['name'],
            ];
        }
        $unitRequirements[$reqKey]['qty']++;
        if ($unitRequirements[$reqKey]['qty'] > $unitRequirements[$reqKey]['stock']) {
            return ['ok' => false, 'error' => 'موجودی «' . $product['name'] . '» برای این تعداد انتخاب کافی نیست.'];
        }

        $variantLabel = $variant ? trim(($variant['size'] ?? '') . ' ' . ($variant['color'] ?? '')) : null;
        $itemsSubtotal += $itemPrice;

        $resolvedSlots[] = [
            'slot_index' => $slotIndex,
            'slot_label' => $slot['label'],
            'is_locked' => $isLocked,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'product_name' => $product['name'],
            'product_slug' => $product['slug'],
            'product_image' => $product['image'],
            'variant_label' => $variantLabel ?: null,
            'item_price' => $itemPrice,
            'unit_cost_price' => $unitCostPrice,
            'available_stock' => max(0, $availableStock),
            'allocated_unit_price' => $itemPrice,
        ];
    }
    } catch (Throwable $e) {
        error_log('BoxService::validateAndPriceBoxSelection error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در بررسی اطلاعات باکس.'];
    }

    // Compute box pricing
    $pricingMode = (string) $template['pricing_mode'];
    $pricingValue = (int) $template['pricing_value'];
    $unitBoxPrice = $itemsSubtotal;
    $discountAmount = 0;

    if ($pricingMode === 'fixed') {
        $unitBoxPrice = max(0, $pricingValue);
        $discountAmount = max(0, $itemsSubtotal - $unitBoxPrice);
    } elseif ($pricingMode === 'percent_discount') {
        $pct = min(100, max(0, $pricingValue));
        $discountAmount = (int) round($itemsSubtotal * $pct / 100);
        $unitBoxPrice = max(0, $itemsSubtotal - $discountAmount);
    } elseif ($pricingMode === 'fixed_discount') {
        $discountAmount = min($itemsSubtotal, max(0, $pricingValue));
        $unitBoxPrice = max(0, $itemsSubtotal - $discountAmount);
    }

    // Allocate unit_box_price proportionally across slots so SUM(allocated_unit_price) === unit_box_price
    $slotTotal = count($resolvedSlots);
    if ($slotTotal > 0) {
        $allocatedSum = 0;
        for ($i = 0; $i < $slotTotal; $i++) {
            if ($i === $slotTotal - 1) {
                $resolvedSlots[$i]['allocated_unit_price'] = max(0, $unitBoxPrice - $allocatedSum);
            } else {
                if ($itemsSubtotal > 0) {
                    $alloc = (int) floor(($unitBoxPrice * $resolvedSlots[$i]['item_price']) / $itemsSubtotal);
                } else {
                    $alloc = (int) floor($unitBoxPrice / $slotTotal);
                }
                $resolvedSlots[$i]['allocated_unit_price'] = $alloc;
                $allocatedSum += $alloc;
            }
        }
    }

    $giftWrapPrice = $giftWrap ? max(0, (int) $template['gift_wrap_price']) : 0;
    $cleanGiftNote = !empty($template['allow_gift_note']) ? mb_substr(trim($giftNote), 0, 500) : '';
    $finalUnitPrice = $unitBoxPrice + $giftWrapPrice;

    return [
        'ok' => true,
        'error' => '',
        'template' => $template,
        'slots' => $resolvedSlots,
        'items_subtotal' => $itemsSubtotal,
        'discount_amount' => $discountAmount,
        'unit_box_price' => $unitBoxPrice,
        'gift_wrap' => $giftWrap,
        'gift_wrap_price' => $giftWrapPrice,
        'gift_note' => $cleanGiftNote,
        'final_unit_price' => $finalUnitPrice,
        'unit_requirements' => $unitRequirements,
    ];
}

/**
 * Fetch KPI metrics for the admin Box Builder dashboard.
 *
 * @return array{total_templates:int, active_templates:int, total_box_orders:int, total_box_revenue:int}
 */
function getAdminBoxKpis(): array
{
    $pdo = db();
    $kpis = [
        'total_templates' => 0,
        'active_templates' => 0,
        'total_box_orders' => 0,
        'total_box_revenue' => 0,
    ];

    try {
        $kpis['total_templates'] = (int) $pdo->query("SELECT COUNT(*) FROM box_templates")->fetchColumn();
        $kpis['active_templates'] = (int) $pdo->query("SELECT COUNT(*) FROM box_templates WHERE is_active = 1")->fetchColumn();
        $row = $pdo->query("
            SELECT COALESCE(SUM(ob.quantity), 0) AS qty_sum,
                   COALESCE(SUM(ob.line_total), 0) AS rev_sum
            FROM order_boxes ob
            JOIN orders o ON o.id = ob.order_id
            WHERE o.status != 'cancelled'
        ")->fetch();
        $kpis['total_box_orders'] = (int) ($row['qty_sum'] ?? 0);
        $kpis['total_box_revenue'] = (int) ($row['rev_sum'] ?? 0);
    } catch (Throwable $e) {
        error_log('getAdminBoxKpis failed: ' . $e->getMessage());
    }

    return $kpis;
}

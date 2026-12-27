<?php
/**
 * Shopping cart logic — has two modes:
 *
 * 1) Guest (not logged in): stored in $_SESSION['cart'], exactly as before.
 *    Price is always read live from the database; there is no price
 *    guarantee (a guest cart has no multi-day persistent identity).
 *
 * 2) Logged-in customer: stored in the `cart_items` database table and
 *    persists across devices/sessions. Each item has a `locked_unit_price`:
 *    the price recorded at the moment it was added to the cart. For up to
 *    `price_guarantee_days` days (default 7, configurable in the admin
 *    panel) from the oldest item currently in the cart, that locked price
 *    is used; after that window, the live price takes over. If the cart
 *    becomes completely empty and a new item is added later, this
 *    guarantee's clock restarts (since MIN(added_at) is recomputed).
 *
 * The cartAdd/cartUpdateQty/cartRemove/cartClear/cartCount/cartDetails
 * functions present the same interface in both modes; controllers and views
 * don't need to know whether the customer is a guest or logged in.
 */

function cartKey(int $productId, ?int $variantId): string
{
    return $productId . '-' . ($variantId ?? 0);
}

function cartGetItemQty(int $productId, ?int $variantId): int
{
    $variantIdNorm = $variantId ?? 0;
    if (isCustomerLoggedIn()) {
        $stmt = db()->prepare("SELECT quantity FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?");
        $stmt->execute([(int) $_SESSION['customer_id'], $productId, $variantIdNorm]);
        return max(0, (int) $stmt->fetchColumn());
    }

    $key = cartKey($productId, $variantId);
    return max(0, (int) ($_SESSION['cart'][$key]['qty'] ?? 0));
}

function cartAdd(int $productId, ?int $variantId, int $qty): void
{
    if ($qty < 1) $qty = 1;
    $variantIdNorm = $variantId ?? 0;

    if (isCustomerLoggedIn()) {
        $customerId = (int) $_SESSION['customer_id'];
        $unitPrice = getLiveUnitPrice($productId, $variantId ?: null);

        $stmt = db()->prepare("SELECT id, quantity FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?");
        $stmt->execute([$customerId, $productId, $variantIdNorm]);
        $existing = $stmt->fetch();

        if ($existing) {
            db()->prepare("UPDATE cart_items SET quantity = quantity + ? WHERE id = ?")
                ->execute([$qty, $existing['id']]);
        } else {
            db()->prepare("INSERT INTO cart_items (customer_id, product_id, variant_id, quantity, locked_unit_price) VALUES (?,?,?,?,?)")
                ->execute([$customerId, $productId, $variantIdNorm, $qty, $unitPrice]);
        }
        return;
    }

    // ---------- Guest: session ----------
    $key = cartKey($productId, $variantId);
    if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

    if (isset($_SESSION['cart'][$key])) {
        $_SESSION['cart'][$key]['qty'] += $qty;
    } else {
        $_SESSION['cart'][$key] = [
            'product_id' => $productId,
            'variant_id' => $variantId,
            'qty' => $qty,
        ];
    }
}

function cartUpdateQty(string $key, int $qty): void
{
    [$productId, $variantId] = array_pad(array_map('intval', explode('-', $key)), 2, 0);

    if (isCustomerLoggedIn()) {
        $customerId = (int) $_SESSION['customer_id'];
        if ($qty < 1) {
            db()->prepare("DELETE FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?")
                ->execute([$customerId, $productId, $variantId]);
        } else {
            db()->prepare("UPDATE cart_items SET quantity = ? WHERE customer_id = ? AND product_id = ? AND variant_id = ?")
                ->execute([$qty, $customerId, $productId, $variantId]);
        }
        return;
    }

    if (!isset($_SESSION['cart'][$key])) return;
    if ($qty < 1) {
        unset($_SESSION['cart'][$key]);
    } else {
        $_SESSION['cart'][$key]['qty'] = $qty;
    }
}

function cartRemove(string $key): void
{
    if (isCustomerLoggedIn()) {
        [$productId, $variantId] = array_map('intval', explode('-', $key));
        db()->prepare("DELETE FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?")
            ->execute([(int) $_SESSION['customer_id'], $productId, $variantId]);
        return;
    }

    unset($_SESSION['cart'][$key]);
}

function cartClear(): void
{
    if (isCustomerLoggedIn()) {
        $cid = (int) $_SESSION['customer_id'];
        db()->prepare("DELETE FROM cart_items WHERE customer_id = ?")->execute([$cid]);
        try {
            db()->prepare("DELETE FROM cart_boxes WHERE customer_id = ?")->execute([$cid]);
        } catch (Throwable $e) {
            error_log('cartClear cart_boxes error: ' . $e->getMessage());
        }
    }
    $_SESSION['cart'] = [];
    $_SESSION['cart_boxes'] = [];
    unset($_SESSION['post_order_selection']);
}

function cartCount(): int
{
    $baseCount = 0;
    if (isCustomerLoggedIn()) {
        $cid = (int) $_SESSION['customer_id'];
        $stmt = db()->prepare("SELECT COALESCE(SUM(quantity),0) FROM cart_items WHERE customer_id = ?");
        $stmt->execute([$cid]);
        $baseCount += (int) $stmt->fetchColumn();

        try {
            $bStmt = db()->prepare("SELECT COALESCE(SUM(quantity),0) FROM cart_boxes WHERE customer_id = ?");
            $bStmt->execute([$cid]);
            $baseCount += (int) $bStmt->fetchColumn();
        } catch (Throwable $e) {
            error_log('cartCount cart_boxes error: ' . $e->getMessage());
        }
    } else {
        foreach ($_SESSION['cart'] ?? [] as $item) {
            $baseCount += (int) ($item['qty'] ?? 0);
        }
        foreach ($_SESSION['cart_boxes'] ?? [] as $box) {
            $baseCount += (int) ($box['qty'] ?? 0);
        }
    }

    if ($baseCount <= 0) {
        unset($_SESSION['post_order_selection']);
        return 0;
    }

    $postOrderCount = 0;
    if (!empty($_SESSION['post_order_selection']) && is_array($_SESSION['post_order_selection'])) {
        foreach ($_SESSION['post_order_selection'] as $qty) {
            $q = (int) $qty;
            if ($q > 0) {
                $postOrderCount += $q;
            }
        }
    }

    return $baseCount + $postOrderCount;
}

/**
 * Add a configured custom box to the cart (DB for logged-in customer, session for guest).
 *
 * @return array{ok:bool, error:string, box_uuid?:string}
 */
function cartAddBox(int $templateId, array $slotSelections, bool $giftWrap, string $giftNote, int $qty = 1): array
{
    if ($qty < 1) {
        $qty = 1;
    }

    $res = validateAndPriceBoxSelection($templateId, $slotSelections, $giftWrap, $giftNote);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error']];
    }

    foreach ($res['unit_requirements'] as $req) {
        if ($req['qty'] * $qty > $req['stock']) {
            return ['ok' => false, 'error' => 'موجودی «' . $req['name'] . '» برای این تعداد باکس کافی نیست.'];
        }
    }

    $canonicalSelections = [];
    foreach ($res['slots'] as $s) {
        $canonicalSelections[] = [
            'slot_index' => (int) $s['slot_index'],
            'product_id' => (int) $s['product_id'],
            'variant_id' => $s['variant_id'] !== null ? (int) $s['variant_id'] : null,
        ];
    }
    $selectionsJson = json_encode($canonicalSelections, JSON_UNESCAPED_UNICODE);
    $cleanGiftWrap = !empty($res['gift_wrap']) ? 1 : 0;
    $cleanGiftNote = (string) ($res['gift_note'] ?? '');

    if (isCustomerLoggedIn()) {
        try {
            $customerId = (int) $_SESSION['customer_id'];
            $pdo = db();
            $findStmt = $pdo->prepare("
                SELECT id, box_uuid, quantity
                FROM cart_boxes
                WHERE customer_id = ? AND template_id = ? AND selections_json = ? AND gift_wrap = ? AND COALESCE(gift_note, '') = ?
                LIMIT 1
            ");
            $findStmt->execute([$customerId, $templateId, $selectionsJson, $cleanGiftWrap, $cleanGiftNote]);
            $existing = $findStmt->fetch();

            if ($existing) {
                $newQty = (int) $existing['quantity'] + $qty;
                foreach ($res['unit_requirements'] as $req) {
                    if ($req['qty'] * $newQty > $req['stock']) {
                        return ['ok' => false, 'error' => 'موجودی «' . $req['name'] . '» برای این تعداد باکس کافی نیست.'];
                    }
                }
                $pdo->prepare("UPDATE cart_boxes SET quantity = ? WHERE id = ?")->execute([$newQty, $existing['id']]);
                return ['ok' => true, 'error' => '', 'box_uuid' => $existing['box_uuid']];
            }

            $boxUuid = bin2hex(random_bytes(16));
            $pdo->prepare("
                INSERT INTO cart_boxes (customer_id, box_uuid, template_id, selections_json, gift_wrap, gift_note, quantity)
                VALUES (?,?,?,?,?,?,?)
            ")->execute([
                $customerId,
                $boxUuid,
                $templateId,
                $selectionsJson,
                $cleanGiftWrap,
                $cleanGiftNote !== '' ? $cleanGiftNote : null,
                $qty,
            ]);
            return ['ok' => true, 'error' => '', 'box_uuid' => $boxUuid];
        } catch (Throwable $e) {
            error_log('cartAddBox error: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'قابلیت باکس سفارشی موقتاً در دسترس نیست.'];
        }
    }

    // ---------- Guest: session ----------
    if (!isset($_SESSION['cart_boxes']) || !is_array($_SESSION['cart_boxes'])) {
        $_SESSION['cart_boxes'] = [];
    }

    foreach ($_SESSION['cart_boxes'] as $existingUuid => $entry) {
        if (
            (int) ($entry['template_id'] ?? 0) === $templateId
            && ($entry['selections_json'] ?? '') === $selectionsJson
            && (int) ($entry['gift_wrap'] ?? 0) === $cleanGiftWrap
            && (string) ($entry['gift_note'] ?? '') === $cleanGiftNote
        ) {
            $newQty = (int) ($entry['qty'] ?? 0) + $qty;
            foreach ($res['unit_requirements'] as $req) {
                if ($req['qty'] * $newQty > $req['stock']) {
                    return ['ok' => false, 'error' => 'موجودی «' . $req['name'] . '» برای این تعداد باکس کافی نیست.'];
                }
            }
            $_SESSION['cart_boxes'][$existingUuid]['qty'] = $newQty;
            return ['ok' => true, 'error' => '', 'box_uuid' => (string) $existingUuid];
        }
    }

    $boxUuid = bin2hex(random_bytes(16));
    $_SESSION['cart_boxes'][$boxUuid] = [
        'box_uuid' => $boxUuid,
        'template_id' => $templateId,
        'selections' => $canonicalSelections,
        'selections_json' => $selectionsJson,
        'gift_wrap' => $cleanGiftWrap,
        'gift_note' => $cleanGiftNote,
        'qty' => $qty,
    ];
    return ['ok' => true, 'error' => '', 'box_uuid' => $boxUuid];
}

function cartUpdateBoxQty(string $boxUuid, int $qty): void
{
    if ($qty < 1) {
        cartRemoveBox($boxUuid);
        return;
    }

    if (isCustomerLoggedIn()) {
        try {
            db()->prepare("UPDATE cart_boxes SET quantity = ? WHERE customer_id = ? AND box_uuid = ?")
                ->execute([$qty, (int) $_SESSION['customer_id'], $boxUuid]);
        } catch (Throwable $e) {
            error_log('cartUpdateBoxQty error: ' . $e->getMessage());
        }
        return;
    }

    if (isset($_SESSION['cart_boxes'][$boxUuid])) {
        $_SESSION['cart_boxes'][$boxUuid]['qty'] = $qty;
    }
}

function cartRemoveBox(string $boxUuid): void
{
    if (isCustomerLoggedIn()) {
        try {
            db()->prepare("DELETE FROM cart_boxes WHERE customer_id = ? AND box_uuid = ?")
                ->execute([(int) $_SESSION['customer_id'], $boxUuid]);
        } catch (Throwable $e) {
            error_log('cartRemoveBox error: ' . $e->getMessage());
        }
        return;
    }

    unset($_SESSION['cart_boxes'][$boxUuid]);
}

/**
 * A product/variant's current live price, read straight from the database
 * (no caching or price lock).
 */
function getLiveUnitPrice(int $productId, ?int $variantId): float
{
    $stmt = db()->prepare("SELECT price, discount_price FROM products WHERE id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product) return 0;

    $price = effectivePrice($product);

    if ($variantId) {
        $vstmt = db()->prepare("SELECT price_override FROM product_variants WHERE id = ? AND product_id = ?");
        $vstmt->execute([$variantId, $productId]);
        $variant = $vstmt->fetch();
        if ($variant && $variant['price_override'] !== null) {
            $price = (float) $variant['price_override'];
        }
    }

    return $price;
}

/**
 * Read the cart together with complete, up-to-date details.
 * Stock is always read live from the DB. For a logged-in customer, price
 * may be "locked" (within the price-guarantee window); for a guest it is
 * always live.
 *
 * Extra output key 'price_guarantee': price-guarantee status info to show
 * the customer (only meaningful for a logged-in customer; always null for
 * a guest).
 */
function cartDetails(): array
{
    if (isCustomerLoggedIn()) {
        return cartDetailsForCustomer((int) $_SESSION['customer_id']);
    }
    return cartDetailsForGuest();
}

function cartGetLiveStock(int $productId, ?int $variantId): ?int
{
    $stmt = db()->prepare("SELECT stock, is_active FROM products WHERE id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product || !$product['is_active']) {
        return null;
    }

    if ($variantId !== null && $variantId > 0) {
        $vstmt = db()->prepare("SELECT stock FROM product_variants WHERE id = ? AND product_id = ?");
        $vstmt->execute([$variantId, $productId]);
        $variantStock = $vstmt->fetchColumn();
        if ($variantStock === false) {
            return null;
        }
        return max(0, (int) $variantStock);
    }

    return max(0, (int) $product['stock']);
}

/**
 * Resolve raw box entries (from session or DB) into priced, stock-checked cart boxes.
 *
 * @return array{boxes:array, boxes_subtotal:int, box_units_count:int}
 */
function resolveCartBoxes(array $rawBoxes): array
{
    $boxes = [];
    $boxesSubtotal = 0;
    $boxUnitsCount = 0;

    foreach ($rawBoxes as $entry) {
        $boxUuid = (string) ($entry['box_uuid'] ?? '');
        $templateId = (int) ($entry['template_id'] ?? 0);
        $qty = max(0, (int) ($entry['qty'] ?? ($entry['quantity'] ?? 0)));
        if ($boxUuid === '' || $templateId <= 0 || $qty < 1) {
            continue;
        }

        $selections = $entry['selections'] ?? null;
        if (!is_array($selections) && !empty($entry['selections_json'])) {
            $decoded = json_decode((string) $entry['selections_json'], true);
            $selections = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($selections)) {
            $selections = [];
        }

        $giftWrap = !empty($entry['gift_wrap']);
        $giftNote = (string) ($entry['gift_note'] ?? '');

        $priced = validateAndPriceBoxSelection($templateId, $selections, $giftWrap, $giftNote);
        $stockIssue = null;
        if (!$priced['ok']) {
            // Skip if template itself is missing/inactive; otherwise surface stock_issue
            $tpl = getBoxTemplateByIdOrSlug($templateId);
            if (!$tpl || empty($tpl['is_active'])) {
                continue;
            }
            $stockIssue = 'insufficient_stock';
            // Keep minimal info so customer can remove the box from cart
            $boxes[] = [
                'box_uuid' => $boxUuid,
                'template_id' => $templateId,
                'template_title' => $tpl['title'],
                'template_slug' => $tpl['slug'],
                'template_image' => $tpl['image'] ?? null,
                'slot_count' => (int) $tpl['slot_count'],
                'pricing_mode' => $tpl['pricing_mode'],
                'slots' => [],
                'items_subtotal' => 0,
                'discount_amount' => 0,
                'unit_box_price' => 0,
                'gift_wrap' => $giftWrap,
                'gift_wrap_price' => 0,
                'gift_note' => $giftNote,
                'final_unit_price' => 0,
                'qty' => $qty,
                'line_total' => 0,
                'stock_issue' => $stockIssue,
                'stock_error' => $priced['error'],
                'unit_requirements' => [],
            ];
            continue;
        }

        foreach ($priced['unit_requirements'] as $req) {
            if ($req['qty'] * $qty > $req['stock']) {
                $stockIssue = 'insufficient_stock';
                break;
            }
        }

        $finalUnitPrice = (int) $priced['final_unit_price'];
        $lineTotal = $finalUnitPrice * $qty;
        $boxesSubtotal += $lineTotal;
        $slotCount = count($priced['slots']);
        $boxUnitsCount += ($slotCount * $qty);

        $tpl = $priced['template'];
        $boxes[] = [
            'box_uuid' => $boxUuid,
            'template_id' => $templateId,
            'template_title' => $tpl['title'],
            'template_slug' => $tpl['slug'],
            'template_image' => $tpl['image'] ?? null,
            'slot_count' => (int) $tpl['slot_count'],
            'pricing_mode' => $tpl['pricing_mode'],
            'slots' => $priced['slots'],
            'items_subtotal' => (int) $priced['items_subtotal'],
            'discount_amount' => (int) $priced['discount_amount'],
            'unit_box_price' => (int) $priced['unit_box_price'],
            'gift_wrap' => $priced['gift_wrap'],
            'gift_wrap_price' => (int) $priced['gift_wrap_price'],
            'gift_note' => $priced['gift_note'],
            'final_unit_price' => $finalUnitPrice,
            'qty' => $qty,
            'line_total' => $lineTotal,
            'stock_issue' => $stockIssue,
            'stock_error' => $stockIssue ? 'موجودی یکی از جوراب‌های این باکس برای تعداد انتخاب‌شده کافی نیست.' : null,
            'unit_requirements' => $priced['unit_requirements'],
        ];
    }

    return [
        'boxes' => $boxes,
        'boxes_subtotal' => $boxesSubtotal,
        'box_units_count' => $boxUnitsCount,
    ];
}

function cartDetailsForGuest(): array
{
    $items = [];
    $itemsSubtotal = 0;
    $regularUnitsCount = 0;

    foreach ($_SESSION['cart'] ?? [] as $key => $entry) {
        $stmt = db()->prepare("SELECT id, category_id, name, slug, price, discount_price, cost_price, stock, image, is_active FROM products WHERE id = ?");
        $stmt->execute([$entry['product_id']]);
        $product = $stmt->fetch();
        if (!$product || !$product['is_active']) continue;

        $variant = null;
        $availableStock = (int) $product['stock'];
        $unitPrice = effectivePrice($product);
        $stockIssue = null;

        if (!empty($entry['variant_id'])) {
            $vstmt = db()->prepare("SELECT id, size, color, stock, price_override, cost_price FROM product_variants WHERE id = ? AND product_id = ?");
            $vstmt->execute([$entry['variant_id'], $product['id']]);
            $variant = $vstmt->fetch() ?: null;
            if (!$variant) {
                $availableStock = 0;
                $stockIssue = 'unavailable_variant';
            } else {
                $availableStock = (int) $variant['stock'];
                if ($variant['price_override'] !== null) {
                    $unitPrice = (float) $variant['price_override'];
                }
            }
        }

        $requestedQty = max(0, (int) ($entry['qty'] ?? 0));
        if ($requestedQty < 1) continue;

        if ($stockIssue === null) {
            if ($availableStock <= 0) {
                $stockIssue = 'out_of_stock';
            } elseif ($requestedQty > $availableStock) {
                $stockIssue = 'insufficient_stock';
            }
        }

        $qty = $requestedQty;
        $lineTotal = $unitPrice * $qty;
        $itemsSubtotal += $lineTotal;
        $regularUnitsCount += $qty;

        $items[] = [
            'key' => $key, 'product' => $product, 'variant' => $variant,
            'qty' => $qty, 'requested_qty' => $requestedQty,
            'unit_price' => $unitPrice, 'line_total' => $lineTotal,
            'stock' => max(0, $availableStock), 'available_stock' => max(0, $availableStock),
            'stock_issue' => $stockIssue, 'price_locked' => false,
        ];
    }

    $boxData = resolveCartBoxes($_SESSION['cart_boxes'] ?? []);
    $boxes = $boxData['boxes'];
    $boxesSubtotal = $boxData['boxes_subtotal'];
    $totalUnitsCount = $regularUnitsCount + $boxData['box_units_count'];

    return [
        'items' => $items,
        'boxes' => $boxes,
        'has_box' => !empty($boxes),
        'boxes_subtotal' => $boxesSubtotal,
        'subtotal' => $itemsSubtotal + $boxesSubtotal,
        'total_units_count' => $totalUnitsCount,
        'price_guarantee' => null,
    ];
}

function cartDetailsForCustomer(int $customerId): array
{
    $rowsStmt = db()->prepare("SELECT * FROM cart_items WHERE customer_id = ? ORDER BY added_at ASC");
    $rowsStmt->execute([$customerId]);
    $rows = $rowsStmt->fetchAll();

    $boxRows = [];
    try {
        $boxRowsStmt = db()->prepare("SELECT * FROM cart_boxes WHERE customer_id = ? ORDER BY added_at ASC");
        $boxRowsStmt->execute([$customerId]);
        $boxRows = $boxRowsStmt->fetchAll();
    } catch (Throwable $e) {
        error_log('cartDetailsForCustomer cart_boxes error: ' . $e->getMessage());
    }

    $items = [];
    $itemsSubtotal = 0;
    $regularUnitsCount = 0;
    $priceGuarantee = null;

    if (!empty($rows)) {
        // ---------- Compute the price-guarantee status based on the oldest item currently in the cart ----------
        $guaranteeEnabled = getSetting('price_guarantee_enabled', '1') === '1';
        $guaranteeDays = max(0, (int) getSetting('price_guarantee_days', '7'));
        $cartStartedAt = $rows[0]['added_at']; // Since ORDER BY added_at ASC, the first row is the oldest
        $ageInSeconds = time() - strtotime($cartStartedAt);
        $ageInDays = $ageInSeconds / 86400;
        $withinGuarantee = $guaranteeEnabled && $guaranteeDays > 0 && $ageInDays < $guaranteeDays;
        $expiresAt = date('Y-m-d H:i:s', strtotime($cartStartedAt) + $guaranteeDays * 86400);

        foreach ($rows as $row) {
            $stmt = db()->prepare("SELECT id, category_id, name, slug, price, discount_price, cost_price, stock, image, is_active FROM products WHERE id = ?");
            $stmt->execute([$row['product_id']]);
            $product = $stmt->fetch();
            if (!$product || !$product['is_active']) continue;

            $variant = null;
            $availableStock = (int) $product['stock'];
            $liveUnitPrice = effectivePrice($product);
            $stockIssue = null;

            if ((int) $row['variant_id'] > 0) {
                $vstmt = db()->prepare("SELECT id, size, color, stock, price_override, cost_price FROM product_variants WHERE id = ? AND product_id = ?");
                $vstmt->execute([$row['variant_id'], $product['id']]);
                $variant = $vstmt->fetch() ?: null;
                if (!$variant) {
                    $availableStock = 0;
                    $stockIssue = 'unavailable_variant';
                } else {
                    $availableStock = (int) $variant['stock'];
                    if ($variant['price_override'] !== null) {
                        $liveUnitPrice = (float) $variant['price_override'];
                    }
                }
            }

            $requestedQty = max(0, (int) $row['quantity']);
            if ($requestedQty < 1) continue;

            if ($stockIssue === null) {
                if ($availableStock <= 0) {
                    $stockIssue = 'out_of_stock';
                } elseif ($requestedQty > $availableStock) {
                    $stockIssue = 'insufficient_stock';
                }
            }

            $qty = $requestedQty;
            $unitPrice = $withinGuarantee ? (float) $row['locked_unit_price'] : $liveUnitPrice;
            $lineTotal = $unitPrice * $qty;
            $itemsSubtotal += $lineTotal;
            $regularUnitsCount += $qty;

            $items[] = [
                'key' => cartKey($row['product_id'], $row['variant_id'] ?: null),
                'product' => $product, 'variant' => $variant,
                'qty' => $qty, 'requested_qty' => $requestedQty,
                'unit_price' => $unitPrice, 'line_total' => $lineTotal,
                'stock' => max(0, $availableStock), 'available_stock' => max(0, $availableStock),
                'stock_issue' => $stockIssue,
                'price_locked' => $withinGuarantee,
                'live_unit_price' => $liveUnitPrice,
            ];
        }

        $priceGuarantee = [
            'active' => $withinGuarantee,
            'enabled' => $guaranteeEnabled,
            'started_at' => $cartStartedAt,
            'expires_at' => $expiresAt,
            'days' => $guaranteeDays,
        ];
    }

    $boxData = resolveCartBoxes($boxRows);
    $boxes = $boxData['boxes'];
    $boxesSubtotal = $boxData['boxes_subtotal'];
    $totalUnitsCount = $regularUnitsCount + $boxData['box_units_count'];

    return [
        'items' => $items,
        'boxes' => $boxes,
        'has_box' => !empty($boxes),
        'boxes_subtotal' => $boxesSubtotal,
        'subtotal' => $itemsSubtotal + $boxesSubtotal,
        'total_units_count' => $totalUnitsCount,
        'price_guarantee' => $priceGuarantee,
    ];
}

/**
 * After a successful login/signup, moves any item or custom box the customer
 * added to their session cart before logging in (as a guest) into their
 * permanent account cart, so nothing is lost.
 */
function mergeGuestCartIntoCustomerCart(int $customerId): void
{
    if (!empty($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $entry) {
            $productId = (int) ($entry['product_id'] ?? 0);
            $variantId = !empty($entry['variant_id']) ? (int) $entry['variant_id'] : null;
            $variantIdNorm = $variantId ?? 0;
            $guestQty = max(1, (int) ($entry['qty'] ?? 1));

            $liveStock = cartGetLiveStock($productId, $variantId);
            if ($liveStock === null || $liveStock < 1) {
                continue;
            }

            $unitPrice = getLiveUnitPrice($productId, $variantId);

            $stmt = db()->prepare("SELECT id, quantity FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?");
            $stmt->execute([$customerId, $productId, $variantIdNorm]);
            $existing = $stmt->fetch();

            if ($existing) {
                $mergedQty = min($liveStock, (int) $existing['quantity'] + $guestQty);
                db()->prepare("UPDATE cart_items SET quantity = ? WHERE id = ?")
                    ->execute([$mergedQty, $existing['id']]);
            } else {
                $clampedQty = min($liveStock, $guestQty);
                db()->prepare("INSERT INTO cart_items (customer_id, product_id, variant_id, quantity, locked_unit_price) VALUES (?,?,?,?,?)")
                    ->execute([$customerId, $productId, $variantIdNorm, $clampedQty, $unitPrice]);
            }
        }
        $_SESSION['cart'] = [];
    }

    if (!empty($_SESSION['cart_boxes']) && is_array($_SESSION['cart_boxes'])) {
        try {
            $pdo = db();
            foreach ($_SESSION['cart_boxes'] as $entry) {
                $templateId = (int) ($entry['template_id'] ?? 0);
                $selections = $entry['selections'] ?? [];
                $giftWrap = !empty($entry['gift_wrap']);
                $giftNote = (string) ($entry['gift_note'] ?? '');
                $guestQty = max(1, (int) ($entry['qty'] ?? 1));

                $res = validateAndPriceBoxSelection($templateId, $selections, $giftWrap, $giftNote);
                if (!$res['ok']) {
                    continue;
                }

                $canonicalSelections = [];
                foreach ($res['slots'] as $s) {
                    $canonicalSelections[] = [
                        'slot_index' => (int) $s['slot_index'],
                        'product_id' => (int) $s['product_id'],
                        'variant_id' => $s['variant_id'] !== null ? (int) $s['variant_id'] : null,
                    ];
                }
                $selectionsJson = json_encode($canonicalSelections, JSON_UNESCAPED_UNICODE);
                $cleanGiftWrap = !empty($res['gift_wrap']) ? 1 : 0;
                $cleanGiftNote = (string) ($res['gift_note'] ?? '');

                $findStmt = $pdo->prepare("
                    SELECT id, quantity
                    FROM cart_boxes
                    WHERE customer_id = ? AND template_id = ? AND selections_json = ? AND gift_wrap = ? AND COALESCE(gift_note, '') = ?
                    LIMIT 1
                ");
                $findStmt->execute([$customerId, $templateId, $selectionsJson, $cleanGiftWrap, $cleanGiftNote]);
                $existing = $findStmt->fetch();

                if ($existing) {
                    $pdo->prepare("UPDATE cart_boxes SET quantity = quantity + ? WHERE id = ?")
                        ->execute([$guestQty, $existing['id']]);
                } else {
                    $boxUuid = (string) ($entry['box_uuid'] ?? bin2hex(random_bytes(16)));
                    $pdo->prepare("
                        INSERT INTO cart_boxes (customer_id, box_uuid, template_id, selections_json, gift_wrap, gift_note, quantity)
                        VALUES (?,?,?,?,?,?,?)
                    ")->execute([
                        $customerId,
                        $boxUuid,
                        $templateId,
                        $selectionsJson,
                        $cleanGiftWrap,
                        $cleanGiftNote !== '' ? $cleanGiftNote : null,
                        $guestQty,
                    ]);
                }
            }
        } catch (Throwable $e) {
            error_log('cartMergeSessionToCustomer cart_boxes error: ' . $e->getMessage());
        }
        $_SESSION['cart_boxes'] = [];
    }
}

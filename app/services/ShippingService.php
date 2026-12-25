<?php
/**
 * Shipping cost calculation.
 *
 * A `shipping_methods` row matches an order in one of two ways, checked in
 * `sort_order`: `province_contains` matches when the customer's (free-text)
 * province field contains `match_value`, and `default` is the fallback
 * used when nothing more specific matched. `free_above_amount`, when set,
 * waives that method's cost once the order subtotal reaches it.
 *
 * This intentionally does not do per-city or weight-based calculation —
 * province/city are free-text checkout fields today and products carry no
 * weight — but `match_type` is an enum specifically so a `city_contains`
 * or a future weight-tier rule can be added later without restructuring
 * `shipping_methods` or this service's callers.
 */

/**
 * Determine which shipping method applies to an order and what it costs.
 * Never trusts a client-supplied cost — only the province string, the
 * subtotal (computed server-side), and optional cart context go in.
 *
 * @return array{method_id:?int, method_name:?string, estimated_delivery?:?string, cost:int, actual_cost:?int, is_free:bool, free_reason:?string}
 */
function calculateShippingCost(string $province, int $subtotal, array $cartContext = []): array
{
    $methods = db()->query("SELECT * FROM shipping_methods WHERE is_active = 1 ORDER BY (match_type = 'province_contains') DESC, sort_order ASC, id ASC")->fetchAll();

    $matched = null;
    foreach ($methods as $method) {
        if ($method['match_type'] === 'province_contains') {
            $matchVal = trim((string) ($method['match_value'] ?? ''));
            if ($matchVal !== '' && mb_strpos($province, $matchVal) !== false) {
                $matched = $method;
                break;
            }
            continue;
        }
        // 'default' — only used as a fallback if nothing more specific matches
        $matched = $matched ?? $method;
    }

    if (!$matched) {
        return ['method_id' => null, 'method_name' => null, 'cost' => 0, 'actual_cost' => null, 'is_free' => false, 'free_reason' => null];
    }

    $cost = (int) $matched['cost'];
    $actualCost = $matched['actual_cost'] !== null ? (int) $matched['actual_cost'] : null;
    $isFree = false;
    $freeReason = null;

    $minItems = max(0, (int) getSetting('box_free_shipping_min_items', '4'));
    $hasBox = !empty($cartContext['has_box']);
    $totalUnits = (int) ($cartContext['total_units_count'] ?? 0);

    if ($hasBox) {
        $cost = 0;
        $isFree = true;
        $freeReason = 'box';
    } elseif ($minItems > 0 && $totalUnits >= $minItems) {
        $cost = 0;
        $isFree = true;
        $freeReason = 'min_items';
    } elseif ($matched['free_above_amount'] !== null && $subtotal >= (int) $matched['free_above_amount']) {
        // Waiving the charge to the customer doesn't waive what the store
        // actually pays the courier — only the revenue side becomes free.
        $cost = 0;
        $isFree = true;
        $freeReason = 'amount';
    }

    return [
        'method_id' => (int) $matched['id'],
        'method_name' => $matched['name'],
        'estimated_delivery' => $matched['estimated_delivery'] ?? null,
        'cost' => $cost,
        'actual_cost' => $actualCost,
        'is_free' => $isFree,
        'free_reason' => $freeReason,
    ];
}

/**
 * Compute free-shipping progress bar state for the storefront/cart UI.
 *
 * @return array{is_free:bool, reason:?string, current_units:int, target_units:int, remaining_units:int, percent:int, has_box:bool, bar_enabled:bool}
 */
function getFreeShippingProgress(array $cart): array
{
    $barEnabled = getSetting('box_free_shipping_bar_enabled', '1') === '1';
    $targetUnits = max(1, (int) getSetting('box_free_shipping_min_items', '4'));
    $hasBox = !empty($cart['has_box']);
    $currentUnits = max(0, (int) ($cart['total_units_count'] ?? 0));

    $isFree = $hasBox || ($currentUnits >= $targetUnits);
    $reason = $hasBox ? 'box' : ($currentUnits >= $targetUnits ? 'min_items' : null);
    $remainingUnits = $isFree ? 0 : max(0, $targetUnits - $currentUnits);
    $percent = $isFree ? 100 : (int) min(100, round(($currentUnits / $targetUnits) * 100));

    return [
        'is_free' => $isFree,
        'reason' => $reason,
        'current_units' => $currentUnits,
        'target_units' => $targetUnits,
        'remaining_units' => $remainingUnits,
        'percent' => $percent,
        'has_box' => $hasBox,
        'bar_enabled' => $barEnabled,
    ];
}

/**
 * Fetch all shipping methods ordered by sort_order.
 */
function getAdminShippingMethods(): array
{
    return db()->query("SELECT * FROM shipping_methods ORDER BY sort_order ASC")->fetchAll();
}

/**
 * Fetch a single shipping method by ID.
 */
function getShippingMethodById(int $id): ?array
{
    $stmt = db()->prepare("SELECT * FROM shipping_methods WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Save (create or update) a shipping method.
 *
 * @return array{ok: bool, error: ?string, id: ?int}
 */
function saveShippingMethodRecord(?int $id, array $data): array
{
    $pdo = db();
    $name = trim($data['name'] ?? '');
    $description = trim($data['description'] ?? '');
    $estimatedDelivery = trim($data['estimated_delivery'] ?? '');
    $matchType = ($data['match_type'] ?? '') === 'province_contains' ? 'province_contains' : 'default';
    $matchValue = trim($data['match_value'] ?? '');
    $costDigits = preg_replace('/\D/', '', normalizeCustomerDigits((string) ($data['cost'] ?? '0')));
    $cost = $costDigits === '' ? 0 : (int) $costDigits;
    $actualCostRaw = trim(normalizeCustomerDigits((string) ($data['actual_cost'] ?? '')));
    $actualCostDigits = preg_replace('/\D/', '', $actualCostRaw);
    $actualCost = ($actualCostRaw === '' || $actualCostDigits === '') ? null : (int) $actualCostDigits;
    $freeAboveRaw = trim(normalizeCustomerDigits((string) ($data['free_above_amount'] ?? '')));
    $freeAboveDigits = preg_replace('/\D/', '', $freeAboveRaw);
    $freeAbove = ($freeAboveRaw === '' || $freeAboveDigits === '') ? null : (int) $freeAboveDigits;
    $isActive = !empty($data['is_active']) ? 1 : 0;

    if ($name === '') {
        return ['ok' => false, 'error' => 'نام روش ارسال الزامی است.', 'id' => null];
    }
    if ($matchType === 'province_contains' && $matchValue === '') {
        return ['ok' => false, 'error' => 'برای «تطبیق با استان»، متن استان را وارد کنید (مثلا تهران).', 'id' => null];
    }
    if ($cost < 0) {
        return ['ok' => false, 'error' => 'هزینه نمی‌تواند منفی باشد.', 'id' => null];
    }

    try {
        if ($id && $id > 0) {
            if ($isActive === 0 && $matchType === 'default') {
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM shipping_methods WHERE match_type = 'default' AND is_active = 1 AND id != ?");
                $countStmt->execute([$id]);
                if ((int) $countStmt->fetchColumn() === 0) {
                    return [
                        'ok' => false,
                        'error' => 'امکان غیرفعال‌سازی آخرین روش ارسال پیش‌فرض وجود ندارد. ابتدا یک روش پیش‌فرض دیگر فعال کنید.',
                        'id' => null,
                    ];
                }
            }
            $stmt = $pdo->prepare("
                UPDATE shipping_methods 
                SET name=?, description=?, estimated_delivery=?, match_type=?, match_value=?, cost=?, actual_cost=?, free_above_amount=?, is_active=? 
                WHERE id=?
            ");
            $stmt->execute([
                $name,
                $description ?: null,
                $estimatedDelivery ?: null,
                $matchType,
                $matchType === 'province_contains' ? $matchValue : null,
                $cost,
                $actualCost,
                $freeAbove,
                $isActive,
                $id,
            ]);
        } else {
            $maxSortStmt = $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM shipping_methods");
            $nextSort = ((int) $maxSortStmt->fetchColumn()) + 1;
            $stmt = $pdo->prepare("
                INSERT INTO shipping_methods 
                    (name, description, estimated_delivery, match_type, match_value, cost, actual_cost, free_above_amount, is_active, sort_order) 
                VALUES (?,?,?,?,?,?,?,?,?,?)
            ");
            $stmt->execute([
                $name,
                $description ?: null,
                $estimatedDelivery ?: null,
                $matchType,
                $matchType === 'province_contains' ? $matchValue : null,
                $cost,
                $actualCost,
                $freeAbove,
                $isActive,
                $nextSort,
            ]);
            $id = (int) $pdo->lastInsertId();
        }
        return ['ok' => true, 'error' => null, 'id' => $id];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'خطا در ذخیره روش ارسال: ' . $e->getMessage(), 'id' => null];
    }
}

/**
 * Delete a shipping method safely.
 *
 * @return array{ok: bool, error: ?string}
 */
function deleteShippingMethodRecord(int $id): array
{
    $pdo = db();
    $rowStmt = $pdo->prepare("SELECT match_type, is_active FROM shipping_methods WHERE id = ?");
    $rowStmt->execute([$id]);
    $row = $rowStmt->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'روش ارسال یافت نشد.'];
    }
    if (($row['match_type'] ?? '') === 'default' && !empty($row['is_active'])) {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM shipping_methods WHERE match_type = 'default' AND is_active = 1 AND id != ?");
        $countStmt->execute([$id]);
        if ((int) $countStmt->fetchColumn() === 0) {
            return ['ok' => false, 'error' => 'امکان حذف آخرین روش ارسال پیش‌فرض فعال وجود ندارد.'];
        }
    }
    $stmt = $pdo->prepare("DELETE FROM shipping_methods WHERE id = ?");
    $stmt->execute([$id]);
    return ['ok' => true, 'error' => null];
}

/**
 * Toggle active status of a shipping method.
 *
 * @return array{ok: bool, error: ?string, is_active: ?int}
 */
function toggleShippingMethodActive(int $id): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT is_active, match_type FROM shipping_methods WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['ok' => false, 'error' => 'روش ارسال یافت نشد.', 'is_active' => null];
    }

    $current = (int) $row['is_active'];
    $newStatus = ($current === 1) ? 0 : 1;

    // Guard against disabling the last active default fallback shipping method
    if ($newStatus === 0 && ($row['match_type'] ?? '') === 'default') {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM shipping_methods WHERE match_type = 'default' AND is_active = 1 AND id != ?");
        $countStmt->execute([$id]);
        if ((int) $countStmt->fetchColumn() === 0) {
            return [
                'ok' => false,
                'error' => 'امکان غیرفعال‌سازی آخرین روش ارسال پیش‌فرض وجود ندارد. ابتدا یک روش پیش‌فرض دیگر فعال کنید.',
                'is_active' => $current,
            ];
        }
    }

    $upd = $pdo->prepare("UPDATE shipping_methods SET is_active = ? WHERE id = ?");
    $upd->execute([$newStatus, $id]);

    return ['ok' => true, 'error' => null, 'is_active' => $newStatus];
}

/**
 * Batch reorder shipping methods by an array of IDs in order.
 *
 * @param int[] $orderedIds
 * @return array{ok: bool, error: ?string}
 */
function reorderShippingMethods(array $orderedIds): array
{
    if (empty($orderedIds)) {
        return ['ok' => true, 'error' => null];
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE shipping_methods SET sort_order = ? WHERE id = ?");
        foreach ($orderedIds as $index => $id) {
            $stmt->execute([$index + 1, (int)$id]);
        }
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'خطا در مرتب‌سازی روش‌های ارسال: ' . $e->getMessage()];
    }
}

/**
 * Swap sort order of adjacent shipping methods.
 *
 * @return array{ok: bool, error: ?string}
 */
function moveShippingMethodOrder(int $id, string $direction): array
{
    $pdo = db();
    $current = $pdo->prepare("SELECT id, sort_order FROM shipping_methods WHERE id = ?");
    $current->execute([$id]);
    $currentRow = $current->fetch();

    if (!$currentRow) {
        return ['ok' => false, 'error' => 'روش ارسال یافت نشد.'];
    }

    $cmp = $direction === 'up' ? '<' : '>';
    $order = $direction === 'up' ? 'DESC' : 'ASC';
    $neighborStmt = $pdo->prepare("
        SELECT id, sort_order FROM shipping_methods 
        WHERE sort_order $cmp ? 
        ORDER BY sort_order $order 
        LIMIT 1
    ");
    $neighborStmt->execute([$currentRow['sort_order']]);
    $neighbor = $neighborStmt->fetch();

    if ($neighbor) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE shipping_methods SET sort_order = ? WHERE id = ?")->execute([$neighbor['sort_order'], $currentRow['id']]);
            $pdo->prepare("UPDATE shipping_methods SET sort_order = ? WHERE id = ?")->execute([$currentRow['sort_order'], $neighbor['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'خطا در تغییر اولویت: ' . $e->getMessage()];
        }
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Calculate KPI summary metrics for active and total shipping methods.
 *
 * @return array{
 *     total_methods: int,
 *     active_methods: int,
 *     avg_cost: int,
 *     avg_actual_cost: int,
 *     net_unit_subsidy: int,
 *     free_shipping_count: int,
 *     min_free_threshold: ?int
 * }
 */
function getShippingSummaryMetrics(): array
{
    $methods = getAdminShippingMethods();
    $total = count($methods);
    $active = 0;
    $sumCost = 0;
    $sumActualCost = 0;
    $actualCount = 0;
    $freeShippingCount = 0;
    $minFreeThreshold = null;

    foreach ($methods as $m) {
        if (!empty($m['is_active'])) {
            $active++;
            $sumCost += (int)$m['cost'];
            if ($m['actual_cost'] !== null) {
                $sumActualCost += (int)$m['actual_cost'];
                $actualCount++;
            }
            if ($m['free_above_amount'] !== null && (int)$m['free_above_amount'] > 0) {
                $freeShippingCount++;
                $th = (int)$m['free_above_amount'];
                if ($minFreeThreshold === null || $th < $minFreeThreshold) {
                    $minFreeThreshold = $th;
                }
            }
        }
    }

    $avgCost = $active > 0 ? (int)round($sumCost / $active) : 0;
    $avgActualCost = $actualCount > 0 ? (int)round($sumActualCost / $actualCount) : $avgCost;
    $netUnitSubsidy = $avgActualCost - $avgCost; // Positive means store subsidizes shipping

    return [
        'total_methods' => $total,
        'active_methods' => $active,
        'avg_cost' => $avgCost,
        'avg_actual_cost' => $avgActualCost,
        'net_unit_subsidy' => $netUnitSubsidy,
        'free_shipping_count' => $freeShippingCount,
        'min_free_threshold' => $minFreeThreshold,
    ];
}

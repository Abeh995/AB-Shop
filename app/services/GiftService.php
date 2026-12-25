<?php
/**
 * Gift box / post-order service.
 *
 * A gift_items row is a single catalog entity used in up to two roles:
 *   - "gift": an admin attaches it to an order for free (order_detail.php)
 *   - "post_order": a customer adds it as a paid checkout add-on (cart/checkout)
 * Which roles are available is just is_giftable/is_post_orderable on the
 * row — not two tables — so an item's role can change without recreating it.
 *
 * Every attachment to an order is a snapshot in order_gift_items: the name,
 * image, and both prices at that moment, independent of the catalog row's
 * current values. Stock changes always go through a locked read
 * (SELECT ... FOR UPDATE) inside a transaction, matching the pattern
 * PricingService uses for price changes.
 */

/**
 * Active, post-orderable items with stock — what the customer is offered
 * on the cart page.
 */
function getAvailablePostOrderItems(?int $cartSubtotal = null): array
{
    if ($cartSubtotal !== null) {
        $stmt = db()->prepare("
            SELECT * FROM gift_items
            WHERE is_active = 1 AND is_post_orderable = 1 AND stock > 0 AND min_cart_total <= ?
            ORDER BY sort_order ASC, id DESC
        ");
        $stmt->execute([$cartSubtotal]);
        return $stmt->fetchAll();
    }

    return db()->query("
        SELECT * FROM gift_items
        WHERE is_active = 1 AND is_post_orderable = 1 AND stock > 0
        ORDER BY sort_order ASC, id DESC
    ")->fetchAll();
}

/**
 * Active, giftable items — the choices offered to an admin on the order
 * detail page. Stock is shown but not filtered here, so the admin can see
 * (and decide not to use) an out-of-stock item rather than have it silently
 * disappear from the list.
 */
function getGiftableItems(): array
{
    return db()->query("
        SELECT * FROM gift_items
        WHERE is_active = 1 AND is_giftable = 1
        ORDER BY sort_order ASC, name ASC
    ")->fetchAll();
}

/**
 * Re-validate a customer's post-order selection (session-stored
 * [gift_item_id => quantity]) against the live catalog — price and stock
 * are never trusted from the client or from an earlier page load.
 *
 * @param array<int,int> $selection
 * @return array{ok:bool, lines:array, total:int, errors:string[]}
 */
function validatePostOrderSelection(array $selection, ?int $cartSubtotal = null, bool $pruneSession = true): array
{
    $lines = [];
    $errors = [];
    $total = 0;

    foreach ($selection as $giftItemId => $qty) {
        $qty = (int) $qty;
        if ($qty < 1) continue;

        $stmt = db()->prepare("SELECT * FROM gift_items WHERE id = ? AND is_active = 1 AND is_post_orderable = 1");
        $stmt->execute([(int) $giftItemId]);
        $item = $stmt->fetch();

        if (!$item) {
            $errors[] = 'یکی از محصولات جانبی انتخابی دیگر در دسترس نیست.';
            continue;
        }
        $minTotal = (float) ($item['min_cart_total'] ?? 0);
        if ($cartSubtotal !== null && $minTotal > 0 && $cartSubtotal < $minTotal) {
            if ($pruneSession) {
                unset($_SESSION['post_order_selection'][$giftItemId]);
            }
            continue;
        }
        if ($qty > (int) $item['stock']) {
            $errors[] = 'موجودی «' . $item['name'] . '» کافی نیست.';
            continue;
        }

        $unitPrice = (int) $item['post_order_price'];
        $lines[] = [
            'gift_item_id' => (int) $item['id'],
            'name' => $item['name'],
            'image' => $item['image'],
            'quantity' => $qty,
            'unit_cost_price' => (int) $item['cost_price'],
            'unit_selling_price' => $unitPrice,
            'line_total' => $unitPrice * $qty,
        ];
        $total += $unitPrice * $qty;
    }

    return ['ok' => empty($errors), 'lines' => $lines, 'total' => $total, 'errors' => $errors];
}

/**
 * Write already-validated post-order lines into an order, inside the
 * caller's existing transaction (checkout.php runs one for the whole
 * order). Decrements stock with a locked, conditional UPDATE, the same
 * guard checkout.php already uses for regular product stock.
 *
 * @param array $lines Output of validatePostOrderSelection()['lines']
 * @throws Exception if a line's stock changed since validation
 */
function attachPostOrderLines(PDO $pdo, int $orderId, array $lines): void
{
    $insert = $pdo->prepare("
        INSERT INTO order_gift_items
            (order_id, gift_item_id, name, image, quantity, unit_cost_price, unit_selling_price, role)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'post_order')
    ");

    foreach ($lines as $line) {
        $dec = $pdo->prepare("UPDATE gift_items SET stock = stock - ? WHERE id = ? AND stock >= ?");
        $dec->execute([$line['quantity'], $line['gift_item_id'], $line['quantity']]);
        if ($dec->rowCount() === 0) {
            throw new Exception('موجودی کافی نیست: ' . $line['name']);
        }

        $insert->execute([
            $orderId, $line['gift_item_id'], $line['name'], $line['image'],
            $line['quantity'], $line['unit_cost_price'], $line['unit_selling_price'],
        ]);
    }
}

/**
 * Admin action: attach a gift_items row to an existing order for free.
 * Its own transaction (unlike attachPostOrderLines, which joins the
 * checkout transaction) since this is called on its own from the order
 * detail page, not as part of placing the order.
 *
 * @return array{ok:bool, error?:string}
 */
function assignGiftToOrder(int $orderId, int $giftItemId, int $qty, ?int $adminId, ?string $note = null): array
{
    if ($qty < 1) {
        return ['ok' => false, 'error' => 'تعداد نامعتبر است.'];
    }

    $normalizedAdminId = ($adminId !== null && $adminId > 0) ? $adminId : null;

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $orderCheck = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? FOR UPDATE");
        $orderCheck->execute([$orderId]);
        $orderRow = $orderCheck->fetch();
        if (!$orderRow) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'سفارش مورد نظر پیدا نشد.'];
        }
        if (in_array((string) ($orderRow['status'] ?? ''), ['cancelled', 'delivered'], true)) {
            $pdo->rollBack();
            $msg = ($orderRow['status'] ?? '') === 'cancelled'
                ? 'امکان افزودن هدیه به سفارش لغوشده وجود ندارد.'
                : 'امکان افزودن هدیه به سفارش تحویل‌شده وجود ندارد.';
            return ['ok' => false, 'error' => $msg];
        }

        $stmt = $pdo->prepare("SELECT * FROM gift_items WHERE id = ? AND is_active = 1 AND is_giftable = 1 FOR UPDATE");
        $stmt->execute([$giftItemId]);
        $item = $stmt->fetch();
        if (!$item) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'این آیتم برای اهدا در دسترس نیست.'];
        }

        $dec = $pdo->prepare("UPDATE gift_items SET stock = stock - ? WHERE id = ? AND stock >= ?");
        $dec->execute([$qty, $giftItemId, $qty]);
        if ($dec->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'موجودی «' . $item['name'] . '» کافی نیست.'];
        }

        $insert = $pdo->prepare("
            INSERT INTO order_gift_items
                (order_id, gift_item_id, name, image, quantity, unit_cost_price, unit_selling_price, role, note, assigned_by_admin_id)
            VALUES (?, ?, ?, ?, ?, ?, 0, 'gift', ?, ?)
        ");
        $insert->execute([$orderId, $giftItemId, $item['name'], $item['image'], $qty, $item['cost_price'], $note, $normalizedAdminId]);

        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'خطای پایگاه‌داده: ' . $e->getMessage()];
    }
}

/**
 * Admin action: remove an assigned free gift row from an order and restore its stock.
 * Transactionally locks the order_gift_items row before deleting and restoring inventory.
 *
 * @return array{ok:bool, error?:string}
 */
function removeGiftFromOrder(int $orderGiftItemId, int $orderId): array
{
    if ($orderGiftItemId < 1 || $orderId < 1) {
        return ['ok' => false, 'error' => 'شناسه هدیه یا سفارش نامعتبر است.'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $hasRestoredCol = class_exists('OrderService') && OrderService::hasStockRestoredAtColumn();
        $orderCols = $hasRestoredCol ? 'id, status, stock_restored_at' : 'id, status';
        $orderLock = $pdo->prepare("SELECT {$orderCols} FROM orders WHERE id = ? FOR UPDATE");
        $orderLock->execute([$orderId]);
        $orderRow = $orderLock->fetch();
        if (!$orderRow) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
        }
        if (($orderRow['status'] ?? '') === 'cancelled' || ($hasRestoredCol && !empty($orderRow['stock_restored_at']))) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'موجودی این سفارش قبلاً به انبار بازگردانده شده است؛ امکان حذف هدیه و بازگرداندن مجدد موجودی وجود ندارد.'];
        }

        $stmt = $pdo->prepare("
            SELECT id, gift_item_id, quantity, role
            FROM order_gift_items
            WHERE id = ? AND order_id = ?
            FOR UPDATE
        ");
        $stmt->execute([$orderGiftItemId, $orderId]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'هدیه مورد نظر روی این سفارش یافت نشد.'];
        }
        if (($row['role'] ?? '') !== 'gift') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'فقط هدایای رایگان مدیر قابل حذف و بازگشت به انبار هستند.'];
        }

        if (!empty($row['gift_item_id']) && (int) $row['quantity'] > 0) {
            $restore = $pdo->prepare("UPDATE gift_items SET stock = stock + ? WHERE id = ?");
            $restore->execute([(int) $row['quantity'], (int) $row['gift_item_id']]);
        }

        $del = $pdo->prepare("DELETE FROM order_gift_items WHERE id = ? AND order_id = ?");
        $del->execute([$orderGiftItemId, $orderId]);

        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'خطای پایگاه‌داده: ' . $e->getMessage()];
    }
}

/**
 * All gift/post-order lines attached to an order, for the order detail view.
 */
function getOrderGiftItems(int $orderId): array
{
    $stmt = db()->prepare("
        SELECT ogi.*, a.username AS admin_username
        FROM order_gift_items ogi
        LEFT JOIN admins a ON a.id = ogi.assigned_by_admin_id
        WHERE ogi.order_id = ?
        ORDER BY ogi.id ASC
    ");
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}

/**
 * Aggregate summary KPIs for gift & post-order catalog health and usage.
 *
 * @return array{
 *   total_items: int,
 *   active_items: int,
 *   inactive_items: int,
 *   giftable_count: int,
 *   post_orderable_count: int,
 *   hybrid_count: int,
 *   total_stock: int,
 *   total_inventory_valuation: int,
 *   low_stock_count: int,
 *   lifetime_gifted_units: int,
 *   lifetime_sold_units: int,
 *   lifetime_post_order_revenue: int
 * }
 */
function getAdminGiftItemsMetrics(): array
{
    $pdo = db();

    $lowStockThreshold = max(1, (int) getSetting('low_stock_threshold', '5'));
    // 1. Catalog inventory aggregations
    $catalogStats = $pdo->query("
        SELECT
            COUNT(*) AS total_items,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_items,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive_items,
            SUM(CASE WHEN is_giftable = 1 THEN 1 ELSE 0 END) AS giftable_count,
            SUM(CASE WHEN is_post_orderable = 1 THEN 1 ELSE 0 END) AS post_orderable_count,
            SUM(CASE WHEN is_giftable = 1 AND is_post_orderable = 1 THEN 1 ELSE 0 END) AS hybrid_count,
            COALESCE(SUM(stock), 0) AS total_stock,
            COALESCE(SUM(stock * cost_price), 0) AS total_inventory_valuation,
            SUM(CASE WHEN stock <= {$lowStockThreshold} THEN 1 ELSE 0 END) AS low_stock_count
        FROM gift_items
    ")->fetch() ?: [];

    // 2. Order usage aggregations from order_gift_items (paid, non-cancelled orders only)
    $orderStats = $pdo->query("
        SELECT
            COALESCE(SUM(CASE WHEN ogi.role = 'gift' THEN ogi.quantity ELSE 0 END), 0) AS lifetime_gifted_units,
            COALESCE(SUM(CASE WHEN ogi.role = 'post_order' THEN ogi.quantity ELSE 0 END), 0) AS lifetime_sold_units,
            COALESCE(SUM(CASE WHEN ogi.role = 'post_order' THEN ogi.quantity * ogi.unit_selling_price ELSE 0 END), 0) AS lifetime_post_order_revenue,
            COALESCE(SUM(CASE WHEN ogi.role = 'post_order' THEN ogi.quantity * (ogi.unit_selling_price - ogi.unit_cost_price) ELSE 0 END), 0) AS lifetime_post_order_net_profit
        FROM order_gift_items ogi
        JOIN orders o ON o.id = ogi.order_id
        WHERE o.payment_status = 'paid' AND o.status != 'cancelled'
    ")->fetch() ?: [];

    // 3. Attach rate: % of paid, non-cancelled orders that attached at least one post-order add-on
    $attachQuery = $pdo->query("
        SELECT
            COUNT(DISTINCT ogi.order_id) AS post_order_orders,
            (SELECT COUNT(*) FROM orders WHERE payment_status = 'paid' AND status != 'cancelled') AS total_qualifying_orders
        FROM order_gift_items ogi
        JOIN orders o ON o.id = ogi.order_id
        WHERE ogi.role = 'post_order'
          AND o.payment_status = 'paid'
          AND o.status != 'cancelled'
    ")->fetch() ?: [];

    $postOrdersCount = (int) ($attachQuery['post_order_orders'] ?? 0);
    $totalOrdersCount = (int) ($attachQuery['total_qualifying_orders'] ?? 0);
    $attachRate = ($totalOrdersCount > 0) ? round(($postOrdersCount / $totalOrdersCount) * 100, 1) : 0.0;

    // 4. Top performer item among cart add-ons (paid, non-cancelled orders only)
    $topPerformer = $pdo->query("
        SELECT g.id, g.name, g.image,
               SUM(ogi.quantity) AS sold_qty,
               SUM(ogi.quantity * ogi.unit_selling_price) AS gross_rev,
               SUM(ogi.quantity * (ogi.unit_selling_price - ogi.unit_cost_price)) AS net_profit
        FROM order_gift_items ogi
        JOIN gift_items g ON g.id = ogi.gift_item_id
        JOIN orders o ON o.id = ogi.order_id
        WHERE ogi.role = 'post_order'
          AND o.payment_status = 'paid'
          AND o.status != 'cancelled'
        GROUP BY g.id, g.name, g.image
        ORDER BY sold_qty DESC, gross_rev DESC
        LIMIT 1
    ")->fetch() ?: null;

    return [
        'total_items'                    => (int) ($catalogStats['total_items'] ?? 0),
        'active_items'                   => (int) ($catalogStats['active_items'] ?? 0),
        'inactive_items'                 => (int) ($catalogStats['inactive_items'] ?? 0),
        'giftable_count'                 => (int) ($catalogStats['giftable_count'] ?? 0),
        'post_orderable_count'           => (int) ($catalogStats['post_orderable_count'] ?? 0),
        'hybrid_count'                   => (int) ($catalogStats['hybrid_count'] ?? 0),
        'total_stock'                    => (int) ($catalogStats['total_stock'] ?? 0),
        'total_inventory_valuation'      => (int) ($catalogStats['total_inventory_valuation'] ?? 0),
        'low_stock_count'                => (int) ($catalogStats['low_stock_count'] ?? 0),
        'lifetime_gifted_units'          => (int) ($orderStats['lifetime_gifted_units'] ?? 0),
        'lifetime_sold_units'            => (int) ($orderStats['lifetime_sold_units'] ?? 0),
        'lifetime_post_order_revenue'    => (int) ($orderStats['lifetime_post_order_revenue'] ?? 0),
        'lifetime_post_order_net_profit' => (int) ($orderStats['lifetime_post_order_net_profit'] ?? 0),
        'attach_rate_percent'            => $attachRate,
        'post_order_orders_count'        => $postOrdersCount,
        'top_performer'                  => $topPerformer ? [
            'id'         => (int) $topPerformer['id'],
            'name'       => $topPerformer['name'],
            'image'      => $topPerformer['image'],
            'sold_qty'   => (int) $topPerformer['sold_qty'],
            'gross_rev'  => (int) $topPerformer['gross_rev'],
            'net_profit' => (int) $topPerformer['net_profit'],
        ] : null,
    ];
}

/**
 * Administrative list of gift/post-order catalog items with attached lifetime performance.
 *
 * @param string $search
 * @param string $roleFilter 'all'|'giftable'|'post_orderable'|'hybrid'|'low_stock'|'inactive'
 * @return array
 */
function getAdminGiftItemsList(string $search = '', string $roleFilter = 'all'): array
{
    $where = ['1=1'];
    $params = [];

    if ($search !== '') {
        $where[] = '(g.name LIKE ? OR g.tagline LIKE ? OR g.badge_text LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }

    switch ($roleFilter) {
        case 'giftable':
            $where[] = 'g.is_giftable = 1';
            break;
        case 'post_orderable':
            $where[] = 'g.is_post_orderable = 1';
            break;
        case 'hybrid':
            $where[] = 'g.is_giftable = 1 AND g.is_post_orderable = 1';
            break;
        case 'low_stock':
            $where[] = 'g.stock <= 5';
            break;
        case 'inactive':
            $where[] = 'g.is_active = 0';
            break;
    }

    $whereSql = implode(' AND ', $where);

    $sql = "
        SELECT
            g.*,
            COALESCE(SUM(CASE WHEN o.id IS NOT NULL AND ogi.role = 'gift' THEN ogi.quantity ELSE 0 END), 0) AS gifted_units,
            COALESCE(SUM(CASE WHEN o.id IS NOT NULL AND ogi.role = 'post_order' THEN ogi.quantity ELSE 0 END), 0) AS sold_units,
            COALESCE(SUM(CASE WHEN o.id IS NOT NULL AND ogi.role = 'post_order' THEN ogi.quantity * ogi.unit_selling_price ELSE 0 END), 0) AS gross_revenue,
            COALESCE(SUM(CASE WHEN o.id IS NOT NULL AND ogi.role = 'post_order' THEN ogi.quantity * (ogi.unit_selling_price - ogi.unit_cost_price) ELSE 0 END), 0) AS snapshot_gross_profit
        FROM gift_items g
        LEFT JOIN order_gift_items ogi ON ogi.gift_item_id = g.id
        LEFT JOIN orders o ON o.id = ogi.order_id AND o.payment_status = 'paid' AND o.status != 'cancelled'
        WHERE {$whereSql}
        GROUP BY g.id
        ORDER BY g.sort_order ASC, g.id DESC
    ";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$item) {
        $cost = (int) $item['cost_price'];
        $sale = $item['post_order_price'] !== null ? (int) $item['post_order_price'] : null;
        $profitPerUnit = ($sale !== null) ? ($sale - $cost) : null;
        $item['profit_per_unit'] = $profitPerUnit;
        $item['margin_percent'] = ($sale !== null && $sale > 0) ? (int) round((($sale - $cost) / $sale) * 100) : null;
        $item['gifted_units'] = (int) $item['gifted_units'];
        $item['sold_units'] = (int) $item['sold_units'];
        $item['gross_revenue'] = (int) $item['gross_revenue'];
        $item['gross_profit'] = (int) ($item['snapshot_gross_profit'] ?? 0);
        $item['sort_order'] = (int) ($item['sort_order'] ?? 0);
        $item['min_cart_total'] = (int) ($item['min_cart_total'] ?? 0);
    }
    unset($item);

    return $rows;
}

/**
 * Toggle active status of a gift item.
 *
 * @param int $id
 * @return array{ok: bool, is_active?: int, error?: string}
 */
function toggleGiftItemActive(int $id): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT is_active FROM gift_items WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetchColumn();
    if ($current === false) {
        return ['ok' => false, 'error' => 'آیتم مورد نظر یافت نشد.'];
    }

    $newVal = ((int) $current === 1) ? 0 : 1;
    $up = $pdo->prepare("UPDATE gift_items SET is_active = ? WHERE id = ?");
    $up->execute([$newVal, $id]);

    return ['ok' => true, 'is_active' => $newVal];
}

/**
 * Fast administrative adjustment of a gift item's stock.
 *
 * @param int $id
 * @param int $stock
 * @return array{ok: bool, stock?: int, error?: string}
 */
function updateGiftItemStock(int $id, int $stock): array
{
    if ($stock < 0) {
        return ['ok' => false, 'error' => 'موجودی نمی‌تواند منفی باشد.'];
    }

    $pdo = db();
    $stmt = $pdo->prepare("UPDATE gift_items SET stock = ? WHERE id = ?");
    $stmt->execute([$stock, $id]);

    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare("SELECT id FROM gift_items WHERE id = ?");
        $check->execute([$id]);
        if (!$check->fetch()) {
            return ['ok' => false, 'error' => 'آیتم مورد نظر یافت نشد.'];
        }
    }

    return ['ok' => true, 'stock' => $stock];
}

/**
 * Fetch a single gift item by ID.
 */
function getAdminGiftItemById(int $id): ?array
{
    $stmt = db()->prepare("SELECT * FROM gift_items WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    return $item ?: null;
}

/**
 * Save (create or update) a gift/post-order catalog item.
 *
 * @param array $data Form fields
 * @param array|null $file $_FILES['image'] or null
 * @param int $adminId
 * @return array{ok: bool, id?: int, errors?: array}
 */
function saveGiftItem(array $data, ?array $file, int $adminId): array
{
    $id = (int) ($data['id'] ?? 0);
    $name = trim($data['name'] ?? '');
    $tagline = trim($data['tagline'] ?? '') ?: null;
    $badgeText = trim($data['badge_text'] ?? '') ?: null;
    $isActive = isset($data['is_active']) ? 1 : 0;
    $isGiftable = isset($data['is_giftable']) ? 1 : 0;
    $isPostOrderable = isset($data['is_post_orderable']) ? 1 : 0;
    $costPrice = (int) preg_replace('/\D/', '', $data['cost_price'] ?? '0');
    $postOrderPriceRaw = trim($data['post_order_price'] ?? '');
    $postOrderPrice = $postOrderPriceRaw === '' ? null : (int) preg_replace('/\D/', '', $postOrderPriceRaw);
    $minCartTotal = (int) preg_replace('/\D/', '', $data['min_cart_total'] ?? '0');
    $stock = (int) ($data['stock'] ?? 0);
    $sortOrder = (int) ($data['sort_order'] ?? 0);

    $errors = [];
    if ($name === '') $errors[] = 'نام آیتم الزامی است.';
    if ($costPrice < 1) $errors[] = 'قیمت تمام‌شده معتبر وارد کنید.';
    if (!$isGiftable && !$isPostOrderable) $errors[] = 'حداقل یکی از دو حالت «قابل اهدا» یا «قابل فروش به‌عنوان پیشنهاد بعد از سبد» را انتخاب کنید.';
    if ($isPostOrderable && $postOrderPrice === null) $errors[] = 'برای آیتم قابل‌فروش، قیمت پیشنهاد بعد از سبد را وارد کنید.';
    if ($stock < 0) $errors[] = 'موجودی نمی‌تواند منفی باشد.';

    $existingItem = $id > 0 ? getAdminGiftItemById($id) : null;
    $newImageName = $existingItem['image'] ?? null;

    if ($file && !empty($file['name']) && ($file['error'] ?? 1) === UPLOAD_ERR_OK) {
        $uploadResult = $existingItem
            ? handleProductImageUpload($file, 'giftitem', $id, 'main')
            : handleProductImageUpload($file);
        if ($uploadResult['ok']) {
            if ($newImageName) {
                mediaDeleteWithVariants(UPLOAD_DIR, $newImageName);
            }
            $newImageName = $uploadResult['filename'];
        } else {
            $errors[] = $uploadResult['error'];
        }
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    $pdo = db();
    if ($existingItem) {
        $stmt = $pdo->prepare("UPDATE gift_items SET name=?, tagline=?, badge_text=?, image=?, is_active=?, is_giftable=?, is_post_orderable=?, cost_price=?, post_order_price=?, min_cart_total=?, stock=?, sort_order=? WHERE id=?");
        $stmt->execute([$name, $tagline, $badgeText, $newImageName, $isActive, $isGiftable, $isPostOrderable, $costPrice, $postOrderPrice, $minCartTotal, $stock, $sortOrder, $id]);
        $itemId = $id;
    } else {
        $stmt = $pdo->prepare("INSERT INTO gift_items (name, tagline, badge_text, image, is_active, is_giftable, is_post_orderable, cost_price, post_order_price, min_cart_total, stock, sort_order, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$name, $tagline, $badgeText, $newImageName, $isActive, $isGiftable, $isPostOrderable, $costPrice, $postOrderPrice, $minCartTotal, $stock, $sortOrder, $adminId]);
        $itemId = (int) $pdo->lastInsertId();

        if ($newImageName) {
            $renamed = renameUploadedImage($newImageName, 'giftitem', $itemId, 'main');
            if ($renamed) {
                $pdo->prepare("UPDATE gift_items SET image = ? WHERE id = ?")->execute([$renamed, $itemId]);
            }
        }
    }

    return ['ok' => true, 'id' => $itemId];
}

/**
 * Persist manual drag-and-drop sort order for gift catalog items.
 *
 * @param int[] $orderedIds
 * @return array{ok: bool, error?: string}
 */
function reorderGiftItems(array $orderedIds): array
{
    if (empty($orderedIds)) {
        return ['ok' => true];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("UPDATE gift_items SET sort_order = ? WHERE id = ?");
        foreach ($orderedIds as $index => $id) {
            $stmt->execute([(int) $index + 1, (int) $id]);
        }
        $pdo->commit();
        return ['ok' => true];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'خطا در ثبت ترتیب اقلام: ' . $e->getMessage()];
    }
}

/**
 * Delete a gift item and its image.
 */
function deleteGiftItem(int $id): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT image FROM gift_items WHERE id = ?");
    $stmt->execute([$id]);
    $img = $stmt->fetchColumn();
    if ($img) {
        mediaDeleteWithVariants(UPLOAD_DIR, $img);
    }

    $pdo->prepare("DELETE FROM gift_items WHERE id = ?")->execute([$id]);
    return ['ok' => true];
}

/**
 * Duplicate an existing gift item as an inactive draft with zero stock.
 *
 * @return array{ok: bool, id?: int, error?: string}
 */
function duplicateGiftItem(int $id): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM gift_items WHERE id = ?");
    $stmt->execute([$id]);
    $src = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$src) {
        return ['ok' => false, 'error' => 'قلم مورد نظر یافت نشد.'];
    }

    $maxOrder = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM gift_items")->fetchColumn();
    $copyName = mb_substr('کپی از ' . (string) $src['name'], 0, 180);

    $ins = $pdo->prepare(
        "INSERT INTO gift_items (name, tagline, badge_text, image, is_active, is_giftable, is_post_orderable, cost_price, post_order_price, min_cart_total, stock, sort_order, created_by)
         VALUES (?, ?, ?, NULL, 0, ?, ?, ?, ?, ?, 0, ?, ?)"
    );
    $ins->execute([
        $copyName,
        $src['tagline'],
        $src['badge_text'],
        (int) $src['is_giftable'],
        (int) $src['is_post_orderable'],
        (int) $src['cost_price'],
        $src['post_order_price'] !== null ? (int) $src['post_order_price'] : null,
        (int) ($src['min_cart_total'] ?? 0),
        $maxOrder + 1,
        (int) ($_SESSION['admin_id'] ?? 0),
    ]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Perform a bulk status or delete operation on selected gift items.
 *
 * @param int[]  $ids
 * @param string $operation 'activate' | 'deactivate' | 'delete'
 * @return array{ok: bool, affected?: int, error?: string}
 */
function bulkUpdateGiftItems(array $ids, string $operation): array
{
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0)));
    if (empty($cleanIds)) {
        return ['ok' => false, 'error' => 'هیچ قلمی انتخاب نشده است.'];
    }

    if (!in_array($operation, ['activate', 'deactivate', 'delete'], true)) {
        return ['ok' => false, 'error' => 'عملیات گروهی نامعتبر است.'];
    }

    $pdo = db();
    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
    $imagesToDelete = [];

    $pdo->beginTransaction();
    try {
        if ($operation === 'delete') {
            $imgStmt = $pdo->prepare("SELECT DISTINCT image FROM gift_items WHERE id IN ($placeholders) AND image IS NOT NULL AND image != ''");
            $imgStmt->execute($cleanIds);
            $candidateImages = $imgStmt->fetchAll(PDO::FETCH_COLUMN);

            $delStmt = $pdo->prepare("DELETE FROM gift_items WHERE id IN ($placeholders)");
            $delStmt->execute($cleanIds);
            $affected = $delStmt->rowCount();

            foreach ($candidateImages as $img) {
                $chk = $pdo->prepare("SELECT COUNT(*) FROM gift_items WHERE image = ?");
                $chk->execute([$img]);
                if ((int) $chk->fetchColumn() === 0) {
                    $imagesToDelete[] = (string) $img;
                }
            }
        } else {
            $activeVal = ($operation === 'activate') ? 1 : 0;
            $updStmt = $pdo->prepare("UPDATE gift_items SET is_active = ? WHERE id IN ($placeholders)");
            $updStmt->execute(array_merge([$activeVal], $cleanIds));
            $affected = $updStmt->rowCount();
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'خطا در اجرای عملیات گروهی: ' . $e->getMessage()];
    }

    foreach ($imagesToDelete as $img) {
        mediaDeleteWithVariants(UPLOAD_DIR, $img);
    }

    return ['ok' => true, 'affected' => $affected];
}

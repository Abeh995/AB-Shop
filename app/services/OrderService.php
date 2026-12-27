<?php
/**
 * Order creation service — owns the final checkout validation, transaction,
 * inventory decrement, and financial snapshots for customer orders.
 */

class OrderService
{
    /**
     * Grant the current session temporary permission to view an order's result page.
     */
    public static function grantOrderSessionAccess(string $orderCode, int $ttlSeconds = 7200): void
    {
        if ($orderCode === '') {
            return;
        }
        if (!isset($_SESSION['recent_order_codes']) || !is_array($_SESSION['recent_order_codes'])) {
            $_SESSION['recent_order_codes'] = [];
        }
        $now = time();
        foreach ($_SESSION['recent_order_codes'] as $code => $expiresAt) {
            if ((int) $expiresAt < $now) {
                unset($_SESSION['recent_order_codes'][$code]);
            }
        }
        $_SESSION['recent_order_codes'][$orderCode] = $now + $ttlSeconds;
    }

    /**
     * Check whether the current session owns or is authorized to view the given order.
     */
    public static function canCurrentSessionViewOrder(array $order): bool
    {
        if (function_exists('isAdminLoggedIn') && isAdminLoggedIn()) {
            return true;
        }

        $orderCustomerId = (int) ($order['customer_id'] ?? 0);
        if (function_exists('isCustomerLoggedIn') && isCustomerLoggedIn() && $orderCustomerId > 0) {
            if ($orderCustomerId === (int) ($_SESSION['customer_id'] ?? 0)) {
                return true;
            }
        }

        $orderCode = (string) ($order['order_code'] ?? '');
        $recent = $_SESSION['recent_order_codes'] ?? [];
        if ($orderCode !== '' && is_array($recent) && isset($recent[$orderCode])) {
            return (int) $recent[$orderCode] >= time();
        }

        return false;
    }

    /**
     * Fetch an order by order_code only if the current session is authorized to view it.
     */
    public static function findByCodeForCurrentViewer(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $stmt = db()->prepare("SELECT * FROM orders WHERE order_code = ? LIMIT 1");
        $stmt->execute([$code]);
        $order = $stmt->fetch();
        if (!$order || !self::canCurrentSessionViewOrder($order)) {
            return null;
        }
        return $order;
    }

    /**
     * Validate customer-facing checkout fields before an order is created.
     * @return string[]
     */
    public static function validateCheckoutData(array $data): array
    {
        $errors = [];
        if (mb_strlen($data['customer_name'] ?? '') < 3) $errors[] = 'نام و نام‌خانوادگی را کامل وارد کنید.';
        if (!isValidIranPhone($data['phone'] ?? '')) $errors[] = 'شماره موبایل معتبر نیست (مثال: 09123456789).';
        if (($data['email'] ?? '') !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'ایمیل وارد شده معتبر نیست.';
        if (mb_strlen($data['province'] ?? '') < 2) $errors[] = 'استان را وارد کنید.';
        if (mb_strlen($data['city'] ?? '') < 2) $errors[] = 'شهر را وارد کنید.';
        if (mb_strlen($data['address'] ?? '') < 10) $errors[] = 'آدرس دقیق را کامل‌تر وارد کنید.';
        return $errors;
    }

    /**
     * Create an order from already-collected checkout fields.
     * All cart, coupon, add-on, shipping, stock, and total values are re-read
     * server-side before the transaction is committed.
     *
     * @return array{ok:bool,error:string|null,order_id:int|null,order_code:string|null,total:int|null}
     */
    public static function createFromCheckout(array $data, string $paymentMethod, ?string $receiptFilename = null): array
    {
        if (!isCustomerLoggedIn()) {
            return ['ok' => false, 'error' => 'برای ثبت سفارش باید وارد حساب کاربری شوید.', 'order_id' => null, 'order_code' => null, 'total' => null];
        }
        $verifiedStmt = db()->prepare("SELECT phone_verified_at FROM customers WHERE id = ? LIMIT 1");
        $verifiedStmt->execute([(int) $_SESSION['customer_id']]);
        if (!$verifiedStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'برای ثبت سفارش ابتدا شماره موبایل خود را احراز کنید.', 'order_id' => null, 'order_code' => null, 'total' => null];
        }

        $allowedMethods = ['zarinpal', 'card_to_card'];
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            return ['ok' => false, 'error' => 'روش پرداخت انتخاب‌شده معتبر نیست.', 'order_id' => null, 'order_code' => null, 'total' => null];
        }

        $cart = cartDetails();
        if (empty($cart['items']) && empty($cart['boxes'])) {
            return ['ok' => false, 'error' => 'سبد خرید شما خالی است.', 'order_id' => null, 'order_code' => null, 'total' => null];
        }

        // Validate individual items, boxes, and combined stock across regular items + box slots
        $combinedNeeds = [];
        foreach ($cart['items'] as $item) {
            if (($item['stock_issue'] ?? null) === 'unavailable_variant') {
                return ['ok' => false, 'error' => 'تنوع انتخاب‌شده برای «' . $item['product']['name'] . '» دیگر موجود نیست. لطفاً سبد خرید را به‌روزرسانی کنید.', 'order_id' => null, 'order_code' => null, 'total' => null];
            }
            if ($item['qty'] > $item['stock']) {
                return ['ok' => false, 'error' => 'موجودی «' . $item['product']['name'] . '» کافی نیست.', 'order_id' => null, 'order_code' => null, 'total' => null];
            }
            $vid = !empty($item['variant']['id']) ? (int) $item['variant']['id'] : null;
            $key = $vid ? ('v:' . $vid) : ('p:' . (int) $item['product']['id']);
            if (!isset($combinedNeeds[$key])) {
                $combinedNeeds[$key] = ['qty' => 0, 'stock' => (int) $item['stock'], 'name' => $item['product']['name']];
            }
            $combinedNeeds[$key]['qty'] += (int) $item['qty'];
        }

        foreach ($cart['boxes'] ?? [] as $box) {
            if (!empty($box['stock_issue'])) {
                $errMsg = $box['stock_error'] ?? ('موجودی یکی از اقلام باکس «' . ($box['template_title'] ?? '') . '» کافی نیست.');
                return ['ok' => false, 'error' => $errMsg, 'order_id' => null, 'order_code' => null, 'total' => null];
            }
            $boxQty = max(1, (int) ($box['qty'] ?? 1));
            foreach ($box['unit_requirements'] ?? [] as $reqKey => $req) {
                if (!isset($combinedNeeds[$reqKey])) {
                    $combinedNeeds[$reqKey] = ['qty' => 0, 'stock' => (int) $req['stock'], 'name' => $req['name']];
                }
                $combinedNeeds[$reqKey]['qty'] += ((int) $req['qty'] * $boxQty);
            }
        }

        foreach ($combinedNeeds as $need) {
            if ($need['qty'] > $need['stock']) {
                return ['ok' => false, 'error' => 'موجودی «' . $need['name'] . '» برای مجموع اقلام و باکس‌های سبد خرید کافی نیست.', 'order_id' => null, 'order_code' => null, 'total' => null];
            }
        }

        $shipping = calculateShippingCost($data['province'], (int) $cart['subtotal'], [
            'has_box' => !empty($cart['has_box']),
            'total_units_count' => (int) ($cart['total_units_count'] ?? 0),
        ]);
        $shippingCost = $shipping['cost'];

        $couponRow = null;
        $discount = 0;
        $appliedCoupon = $_SESSION['coupon'] ?? null;
        if ($appliedCoupon) {
            $customerPhone = $data['phone'] ?? null;
            $checkCustomerId = isCustomerLoggedIn() ? (int) $_SESSION['customer_id'] : null;
            $check = CouponService::validate($appliedCoupon['code'], $cart['subtotal'], $customerPhone, (int) $shippingCost, $cart['items'] ?? [], $checkCustomerId);
            if ($check['ok']) {
                $discount = (int) $check['discount'];
                $couponRow = $check['coupon'];
            } else {
                unset($_SESSION['coupon']);
                return ['ok' => false, 'error' => 'کد تخفیف اعمال‌شده دیگر معتبر نیست: ' . ($check['message'] ?? '') . ' لطفاً سبد خرید را بررسی و دوباره تلاش کنید.', 'order_id' => null, 'order_code' => null, 'total' => null];
            }
        }

        $postOrderResult = validatePostOrderSelection($_SESSION['post_order_selection'] ?? [], (int) ($cart['subtotal'] ?? 0));
        if (!$postOrderResult['ok']) {
            $errMsg = !empty($postOrderResult['errors'])
                ? implode(' ', $postOrderResult['errors'])
                : 'یکی از محصولات جانبی انتخاب‌شده دیگر در دسترس نیست.';
            return ['ok' => false, 'error' => $errMsg, 'order_id' => null, 'order_code' => null, 'total' => null];
        }
        $giftItemsTotal = $postOrderResult['total'];
        if ($couponRow && ($couponRow['type'] ?? '') === 'free_shipping') {
            $discount = (int) $shippingCost;
        }
        $total = (int) max(0, $cart['subtotal'] - $discount + $shippingCost + $giftItemsTotal);

        if ($paymentMethod === 'card_to_card' && $total > 0) {
            if (!$receiptFilename && !CardToCardReceiptService::hasPending()) {
                return ['ok' => false, 'error' => 'تصویر رسید کارت‌به‌کارت را بارگذاری کنید.', 'order_id' => null, 'order_code' => null, 'total' => null];
            }
        }

        $finalReceipt = null;
        $pdo = db();
        try {
            $pdo->beginTransaction();

            $orderCode = generateOrderCode();
            $customerId = isCustomerLoggedIn() ? (int) $_SESSION['customer_id'] : null;

            $c2cSubmittedAt = ($paymentMethod === 'card_to_card') ? date('Y-m-d H:i:s') : null;
            $stmt = $pdo->prepare("INSERT INTO orders
                (customer_id, order_code, customer_name, phone, email, province, city, address, postal_code, notes,
                 subtotal, discount_total, shipping_cost, shipping_method_name, shipping_actual_cost, gift_items_total, total,
                 coupon_code, coupon_id, payment_method, card_to_card_receipt, card_to_card_submitted_at, status, payment_status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'pending','unpaid')");
            $stmt->execute([
                $customerId, $orderCode, $data['customer_name'], $data['phone'], $data['email'] ?: null,
                $data['province'], $data['city'], $data['address'], $data['postal_code'] ?: null, $data['notes'] ?: null,
                $cart['subtotal'], $discount, $shippingCost, $shipping['method_name'], $shipping['actual_cost'], $giftItemsTotal, $total,
                $couponRow ? $couponRow['code'] : null, $couponRow ? $couponRow['id'] : null,
                $paymentMethod, $receiptFilename, $c2cSubmittedAt,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            if ($paymentMethod === 'card_to_card' && $total > 0 && empty($receiptFilename)) {
                $finalReceipt = CardToCardReceiptService::finalizePending($orderId, $orderCode);
                if (!$finalReceipt) {
                    throw new Exception('ذخیره نهایی تصویر رسید انجام نشد.');
                }
                $receiptFilename = $finalReceipt;
                $pdo->prepare("UPDATE orders SET card_to_card_receipt = ? WHERE id = ?")->execute([$receiptFilename, $orderId]);
            }

            $itemStmt = $pdo->prepare("INSERT INTO order_items
                (order_id, order_box_id, box_slot_index, product_id, variant_id, product_name, variant_label, unit_price, unit_cost_price, quantity, line_total)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)");

            foreach ($cart['items'] as $item) {
                $variantLabel = $item['variant'] ? trim(($item['variant']['size'] ?? '') . ' ' . ($item['variant']['color'] ?? '')) : null;
                $variantCost = isset($item['variant']['cost_price']) && (int) $item['variant']['cost_price'] > 0
                    ? $item['variant']['cost_price']
                    : null;
                $unitCostPrice = $variantCost ?? $item['product']['cost_price'] ?? null;
                $itemStmt->execute([
                    $orderId, null, null, $item['product']['id'], $item['variant']['id'] ?? null,
                    $item['product']['name'], $variantLabel ?: null,
                    $item['unit_price'], $unitCostPrice, $item['qty'], $item['line_total'],
                ]);

                if (!empty($item['variant'])) {
                    $dec = $pdo->prepare("UPDATE product_variants SET stock = stock - ? WHERE id = ? AND stock >= ?");
                    $dec->execute([$item['qty'], $item['variant']['id'], $item['qty']]);
                } else {
                    $dec = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                    $dec->execute([$item['qty'], $item['product']['id'], $item['qty']]);
                }
                if ($dec->rowCount() === 0) {
                    throw new Exception('موجودی کافی نیست: ' . $item['product']['name']);
                }
            }

            if (!empty($cart['boxes'])) {
                $boxStmt = $pdo->prepare("INSERT INTO order_boxes
                    (order_id, template_id, box_title, box_slug, slot_count, pricing_mode,
                     items_subtotal, discount_amount, gift_wrap, gift_wrap_price, gift_note,
                     unit_box_price, quantity, line_total)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");

                foreach ($cart['boxes'] as $box) {
                    $boxQty = max(1, (int) ($box['qty'] ?? 1));
                    $boxStmt->execute([
                        $orderId,
                        $box['template_id'],
                        $box['template_title'],
                        $box['template_slug'] ?? null,
                        (int) $box['slot_count'],
                        $box['pricing_mode'],
                        (int) $box['items_subtotal'],
                        (int) $box['discount_amount'],
                        !empty($box['gift_wrap']) ? 1 : 0,
                        (int) ($box['gift_wrap_price'] ?? 0),
                        ($box['gift_note'] ?? '') !== '' ? $box['gift_note'] : null,
                        (int) $box['unit_box_price'],
                        $boxQty,
                        (int) $box['line_total'],
                    ]);
                    $orderBoxId = (int) $pdo->lastInsertId();

                    foreach ($box['slots'] as $slot) {
                        $slotUnitPrice = (int) $slot['allocated_unit_price'];
                        $slotLineTotal = $slotUnitPrice * $boxQty;
                        $itemStmt->execute([
                            $orderId,
                            $orderBoxId,
                            (int) $slot['slot_index'],
                            $slot['product_id'],
                            $slot['variant_id'],
                            $slot['product_name'],
                            $slot['variant_label'] ?: null,
                            $slotUnitPrice,
                            $slot['unit_cost_price'],
                            $boxQty,
                            $slotLineTotal,
                        ]);

                        if (!empty($slot['variant_id'])) {
                            $dec = $pdo->prepare("UPDATE product_variants SET stock = stock - ? WHERE id = ? AND stock >= ?");
                            $dec->execute([$boxQty, $slot['variant_id'], $boxQty]);
                        } else {
                            $dec = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                            $dec->execute([$boxQty, $slot['product_id'], $boxQty]);
                        }
                        if ($dec->rowCount() === 0) {
                            throw new Exception('موجودی کافی نیست: ' . $slot['product_name']);
                        }
                    }
                }
            }

            if ($couponRow) {
                if (!CouponService::markUsed((int) $couponRow['id'])) {
                    throw new Exception('ظرفیت استفاده از این کد تخفیف تکمیل شده است.');
                }
            }

            if ($postOrderResult['lines']) {
                attachPostOrderLines($pdo, $orderId, $postOrderResult['lines']);
            }

            $pdo->commit();

            cartClear();
            unset($_SESSION['coupon'], $_SESSION['post_order_selection']);

            // Dispatch event-based SMS notifications (non-blocking)
            $orderContext = [
                'order_code'     => $orderCode,
                'customer_name'  => $data['customer_name'],
                'customer_phone' => $data['phone'],
                'total_price'    => number_format((int) $total),
                'payment_method' => ($paymentMethod === 'card_to_card' ? 'کارت‌به‌کارت' : 'زرین‌پال'),
                'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
            ];

            // 1. Notify customer of order creation
            dispatchSmsEvent('order_created', $orderContext, $data['phone']);

            // 2. If card-to-card, send C2C payment instructions to customer
            if ($paymentMethod === 'card_to_card') {
                $c2cContext = array_merge($orderContext, [
                    'card_number' => getSetting('card_to_card_number', ''),
                    'card_holder' => getSetting('card_to_card_holder', ''),
                ]);
                dispatchSmsEvent('c2c_instructions', $c2cContext, $data['phone']);
            }

            // 3. Alert store admin of new incoming order
            dispatchSmsEvent('admin_new_order', $orderContext);

            self::grantOrderSessionAccess($orderCode);

            return ['ok' => true, 'error' => null, 'order_id' => $orderId, 'order_code' => $orderCode, 'total' => $total];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($paymentMethod === 'card_to_card' && !empty($finalReceipt)) {
                CardToCardReceiptService::restorePending($finalReceipt);
            }
            error_log('Order creation failed: ' . $e->getMessage());
            return [
                'ok' => false,
                'error' => 'خطا در ثبت سفارش. لطفاً دوباره تلاش کنید.' . (APP_DEBUG ? ' (' . $e->getMessage() . ')' : ''),
                'order_id' => null,
                'order_code' => null,
                'total' => null,
            ];
        }
    }

    /**
     * Check if the tracking_code column exists in orders table (defensive for pending migrations)
     */
    public static function hasTrackingCodeColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                db()->query("SELECT tracking_code FROM orders LIMIT 0");
                $has = true;
            } catch (Throwable $e) {
                $has = false;
            }
        }
        return $has;
    }

    /**
     * Get paginated admin orders with items and filters
     */
    public static function getAdminOrders(array $filters = [], int $page = 1, int $perPage = 15): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];

        // Status Filter
        if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
            $where[] = 'orders.status = ?';
            $params[] = $filters['status'];
        }

        // Payment Method Filter
        if (!empty($filters['payment_method']) && in_array($filters['payment_method'], ['zarinpal', 'card_to_card'], true)) {
            $where[] = 'orders.payment_method = ?';
            $params[] = $filters['payment_method'];
        }

        // Payment Status Filter
        if (!empty($filters['payment_status']) && in_array($filters['payment_status'], ['paid', 'unpaid', 'failed'], true)) {
            $where[] = 'orders.payment_status = ?';
            $params[] = $filters['payment_status'];
        }

        // Date Range Filter
        if (!empty($filters['date_range'])) {
            switch ($filters['date_range']) {
                case 'today':
                    $where[] = 'DATE(orders.created_at) = CURDATE()';
                    break;
                case '3days':
                    $where[] = 'orders.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)';
                    break;
                case 'this_week':
                    $where[] = 'orders.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
                    break;
                case 'this_month':
                    $where[] = 'orders.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
                    break;
            }
        }

        // Search Query
        if (!empty($filters['search'])) {
            $q = '%' . trim($filters['search']) . '%';
            if (self::hasTrackingCodeColumn()) {
                $where[] = '(orders.order_code LIKE ? OR orders.customer_name LIKE ? OR orders.phone LIKE ? OR orders.city LIKE ? OR orders.province LIKE ? OR orders.tracking_code LIKE ?)';
                $params[] = $q; $params[] = $q; $params[] = $q; $params[] = $q; $params[] = $q; $params[] = $q;
            } else {
                $where[] = '(orders.order_code LIKE ? OR orders.customer_name LIKE ? OR orders.phone LIKE ? OR orders.city LIKE ? OR orders.province LIKE ?)';
                $params[] = $q; $params[] = $q; $params[] = $q; $params[] = $q; $params[] = $q;
            }
        }

        $whereSql = implode(' AND ', $where);

        // Count Total
        $countStmt = db()->prepare("SELECT COUNT(*) FROM orders WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Fetch Orders
        $selectCols = "orders.*";
        $stmt = db()->prepare("SELECT $selectCols FROM orders WHERE $whereSql ORDER BY orders.created_at DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute($params);
        $orders = $stmt->fetchAll();

        // Batch load order items and gift items
        if (!empty($orders)) {
            $orderIds = array_column($orders, 'id');
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

            // Load items
            $itemStmt = db()->prepare("SELECT order_id, product_name, variant_label, quantity, unit_price, unit_cost_price, line_total
                                       FROM order_items WHERE order_id IN ($placeholders)
                                       ORDER BY id ASC");
            $itemStmt->execute($orderIds);
            $itemsMap = [];
            foreach ($itemStmt->fetchAll() as $it) {
                $itemsMap[$it['order_id']][] = $it;
            }

            // Load gift items
            $giftMap = [];
            try {
                $giftStmt = db()->prepare("SELECT order_id, name, quantity, role FROM order_gift_items WHERE order_id IN ($placeholders)");
                $giftStmt->execute($orderIds);
                foreach ($giftStmt->fetchAll() as $g) {
                    $giftMap[$g['order_id']][] = $g;
                }
            } catch (Throwable $e) {}

            foreach ($orders as &$ord) {
                $ord['items'] = $itemsMap[$ord['id']] ?? [];
                $ord['gifts'] = $giftMap[$ord['id']] ?? [];
                $ord['has_gift'] = !empty($ord['gifts']);
                if (!isset($ord['tracking_code'])) {
                    $ord['tracking_code'] = null;
                }
            }
            unset($ord);
        }

        $pages = (int) ceil($total / $perPage);

        return [
            'orders'   => $orders,
            'total'    => $total,
            'pages'    => max(1, $pages),
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Get KPI summary metrics for admin orders dashboard
     */
    public static function getAdminOrderStats(): array
    {
        $pdo = db();
        $stats = [
            'pending_count'    => 0,
            'unpaid_count'     => 0,
            'total_sales'      => 0,
            'total_orders'     => 0,
            'processing_count' => 0,
        ];

        try {
            $stats['pending_count'] = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();
            $stats['unpaid_count'] = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status != 'paid' AND status != 'cancelled'")->fetchColumn();
            $stats['total_orders'] = (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
            $stats['processing_count'] = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'processing'")->fetchColumn();
            $stats['total_sales'] = (int) $pdo->query("SELECT COALESCE(SUM(total), 0) FROM orders WHERE payment_status = 'paid' AND status != 'cancelled'")->fetchColumn();
        } catch (Throwable $e) {
            error_log('Failed to fetch admin order stats: ' . $e->getMessage());
        }

        return $stats;
    }

    /**
     * Get order count per status tab
     */
    public static function getAdminStatusCounts(): array
    {
        $counts = [
            'all'        => 0,
            'pending'    => 0,
            'confirmed'  => 0,
            'processing' => 0,
            'shipped'    => 0,
            'delivered'  => 0,
            'cancelled'  => 0,
        ];

        try {
            $stmt = db()->query("SELECT status, COUNT(*) as cnt FROM orders GROUP BY status");
            $rows = $stmt->fetchAll();
            $all = 0;
            foreach ($rows as $r) {
                $st = $r['status'];
                $cnt = (int) $r['cnt'];
                $counts[$st] = $cnt;
                $all += $cnt;
            }
            $counts['all'] = $all;
        } catch (Throwable $e) {
            error_log('Failed to fetch status counts: ' . $e->getMessage());
        }

        return $counts;
    }

    /**
     * Check if the stock_restored_at column exists in orders table (defensive for pending Migration 035)
     */
    public static function hasStockRestoredAtColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                db()->query("SELECT stock_restored_at FROM orders LIMIT 0");
                $has = true;
            } catch (Throwable $e) {
                $has = false;
            }
        }
        return $has;
    }

    /**
     * Restore product/variant stock, gift_items stock, and coupon usage for an order exactly once.
     * Must be called inside an active PDO transaction.
     */
    public static function restoreOrderStockAndCoupon(PDO $pdo, int $orderId): bool
    {
        $hasRestoredCol = self::hasStockRestoredAtColumn();
        $selectCols = $hasRestoredCol
            ? "id, status, coupon_id, coupon_code, stock_restored_at"
            : "id, status, coupon_id, coupon_code";
        $stmt = $pdo->prepare("SELECT {$selectCols} FROM orders WHERE id = ? FOR UPDATE");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            return false;
        }
        if ($hasRestoredCol && !empty($order['stock_restored_at'])) {
            return false;
        }

        $itemsStmt = $pdo->prepare("SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = ?");
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll();

        $incVariant = $pdo->prepare("UPDATE product_variants SET stock = stock + ? WHERE id = ?");
        $incProduct = $pdo->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
        $checkVariantStock = $pdo->prepare("SELECT stock FROM product_variants WHERE id = ?");
        $checkProductStock = $pdo->prepare("SELECT stock FROM products WHERE id = ?");
        $trackRestock = class_exists('StockNotificationService') && getSetting('stock_notify_on_order_restore', '0') === '1';

        foreach ($items as $item) {
            $qty = max(0, (int) ($item['quantity'] ?? 0));
            if ($qty < 1) {
                continue;
            }
            if (!empty($item['variant_id'])) {
                $vid = (int) $item['variant_id'];
                if ($trackRestock && !empty($item['product_id'])) {
                    $checkVariantStock->execute([$vid]);
                    if ((int) $checkVariantStock->fetchColumn() <= 0) {
                        StockNotificationService::queueOrderRestock((int) $item['product_id'], $vid);
                    }
                }
                $incVariant->execute([$qty, $vid]);
            } elseif (!empty($item['product_id'])) {
                $pid = (int) $item['product_id'];
                if ($trackRestock) {
                    $checkProductStock->execute([$pid]);
                    if ((int) $checkProductStock->fetchColumn() <= 0) {
                        StockNotificationService::queueOrderRestock($pid, null);
                    }
                }
                $incProduct->execute([$qty, $pid]);
            }
        }

        // Restore gift_items stock for both paid post_order add-ons and free gifts
        $giftItemsStmt = $pdo->prepare("SELECT gift_item_id, quantity FROM order_gift_items WHERE order_id = ? AND gift_item_id IS NOT NULL");
        $giftItemsStmt->execute([$orderId]);
        $incGift = $pdo->prepare("UPDATE gift_items SET stock = stock + ? WHERE id = ?");
        foreach ($giftItemsStmt->fetchAll() as $gi) {
            $gQty = max(0, (int) ($gi['quantity'] ?? 0));
            if ($gQty > 0) {
                $incGift->execute([$gQty, (int) $gi['gift_item_id']]);
            }
        }

        if (!empty($order['coupon_id'])) {
            $pdo->prepare("UPDATE coupons SET used_count = GREATEST(0, used_count - 1) WHERE id = ?")
                ->execute([(int) $order['coupon_id']]);
        } elseif (!empty($order['coupon_code'])) {
            $pdo->prepare("UPDATE coupons SET used_count = GREATEST(0, used_count - 1) WHERE code = ?")
                ->execute([$order['coupon_code']]);
        }

        if ($hasRestoredCol) {
            $pdo->prepare("UPDATE orders SET stock_restored_at = NOW() WHERE id = ?")
                ->execute([$orderId]);
        }

        return true;
    }

    /**
     * Finalize a zero-total order directly as paid and confirmed without hitting a payment gateway.
     */
    public static function completeFreeOrder(int $orderId): array
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
            }
            if ((int) $order['total'] > 0) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'مبلغ سفارش صفر نیست.'];
            }
            if ($order['payment_status'] !== 'paid') {
                $newStatus = $order['status'] === 'pending' ? 'confirmed' : $order['status'];
                $pdo->prepare("UPDATE orders SET payment_status = 'paid', status = ? WHERE id = ?")
                    ->execute([$newStatus, $orderId]);
            }
            $pdo->commit();

            if (!empty($order['phone'])) {
                SmsService::notifyOrderConfirmed($order['phone'], $order['order_code']);
                dispatchSmsEvent('order_paid', [
                    'order_code'     => $order['order_code'],
                    'customer_name'  => $order['customer_name'] ?? '',
                    'customer_phone' => $order['phone'] ?? '',
                    'total_price'    => '0',
                    'ref_id'         => 'رایگان',
                    'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
                ], $order['phone']);
            }
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to complete free order: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در نهایی‌سازی سفارش رایگان.'];
        }
    }

    /**
     * Update an order's status and optionally tracking code
     */
    public static function updateOrderStatus(int $orderId, string $newStatus, ?string $trackingCode = null): array
    {
        $allowed = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
        if (!in_array($newStatus, $allowed, true)) {
            return ['ok' => false, 'error' => 'وضعیت انتخاب‌شده معتبر نیست.'];
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
            }

            $currentStatus = (string) ($order['status'] ?? '');
            if ($currentStatus !== $newStatus && in_array($currentStatus, ['cancelled', 'delivered'], true)) {
                $pdo->rollBack();
                $msg = $currentStatus === 'cancelled'
                    ? 'امکان بازگرداندن سفارش لغوشده به وضعیت فعال وجود ندارد (موجودی قبلاً به انبار بازگشته است).'
                    : 'امکان تغییر وضعیت سفارش تحویل‌شده وجود ندارد.';
                return ['ok' => false, 'error' => $msg];
            }

            if ($trackingCode !== null && self::hasTrackingCodeColumn()) {
                $upd = $pdo->prepare("UPDATE orders SET status = ?, tracking_code = ? WHERE id = ?");
                $upd->execute([$newStatus, trim($trackingCode) ?: null, $orderId]);
            } else {
                $upd = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
                $upd->execute([$newStatus, $orderId]);
            }

            if ($newStatus === 'cancelled') {
                self::restoreOrderStockAndCoupon($pdo, $orderId);
            }

            $pdo->commit();

            if ($newStatus !== $order['status']) {
                $statusLabels = self::statusLabels();
                SmsService::notifyOrderStatusChanged($order['phone'], $order['order_code'], $statusLabels[$newStatus] ?? $newStatus);

                $orderContext = [
                    'order_code'     => $order['order_code'],
                    'customer_name'  => $order['customer_name'] ?? '',
                    'customer_phone' => $order['phone'] ?? '',
                    'total_price'    => number_format((int) ($order['total'] ?? 0)),
                    'tracking_code'  => $trackingCode ?: ($order['tracking_code'] ?? ''),
                    'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
                ];

                if ($newStatus === 'shipped') {
                    dispatchSmsEvent('order_shipped', $orderContext, $order['phone']);
                } elseif ($newStatus === 'delivered') {
                    dispatchSmsEvent('order_delivered', $orderContext, $order['phone']);
                } elseif ($newStatus === 'cancelled') {
                    dispatchSmsEvent('order_cancelled', $orderContext, $order['phone']);
                }
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to update order status: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در ثبت وضعیت سفارش.'];
        }
    }

    /**
     * Update postal tracking code
     */
    public static function updateTrackingCode(int $orderId, string $trackingCode): array
    {
        if (!self::hasTrackingCodeColumn()) {
            return ['ok' => false, 'error' => 'ستون کد رهگیری پستی در پایگاه‌داده هنوز اعمال نشده است.'];
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare("SELECT id, status FROM orders WHERE id = ? FOR UPDATE");
            $check->execute([$orderId]);
            $order = $check->fetch();
            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
            }
            if (($order['status'] ?? '') === 'cancelled') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'امکان ثبت کد رهگیری برای سفارش لغوشده وجود ندارد.'];
            }
            $stmt = $pdo->prepare("UPDATE orders SET tracking_code = ? WHERE id = ?");
            $stmt->execute([trim($trackingCode) ?: null, $orderId]);
            $pdo->commit();
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to update tracking code: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در ثبت کد رهگیری پستی.'];
        }
    }

    /**
     * Verify or reject card-to-card receipt for an order
     */
    public static function verifyCardToCardReceipt(int $orderId, bool $approved): array
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
            }
            if (($order['payment_method'] ?? '') !== 'card_to_card') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'این عملیات فقط برای سفارش‌های کارت‌به‌کارت مجاز است.'];
            }
            if (($order['payment_status'] ?? '') === 'paid') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'پرداخت این سفارش قبلاً تأیید شده است.'];
            }
            if ($approved && ($order['status'] ?? '') === 'cancelled') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'این سفارش لغو شده است و امکان تأیید فیش برای آن وجود ندارد.'];
            }

            $newPaymentStatus = $approved ? 'paid' : 'failed';
            $newOrderStatus = ($approved && $order['status'] === 'pending') ? 'confirmed' : $order['status'];

            $upd = $pdo->prepare("UPDATE orders SET payment_status = ?, status = ? WHERE id = ?");
            $upd->execute([$newPaymentStatus, $newOrderStatus, $orderId]);
            $pdo->commit();

            if (!empty($order['phone'])) {
                if ($approved) {
                    $c2cContext = [
                        'order_code'     => $order['order_code'],
                        'customer_name'  => $order['customer_name'] ?? '',
                        'customer_phone' => $order['phone'] ?? '',
                        'total_price'    => number_format((int) ($order['total'] ?? 0)),
                        'ref_id'         => 'کارت‌به‌کارت',
                        'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
                    ];
                    dispatchSmsEvent('card_to_card_approved', $c2cContext, $order['phone']);
                    dispatchSmsEvent('order_paid', $c2cContext, $order['phone']);
                } else {
                    SmsService::notifyPaymentStatusChanged($order['phone'], $order['order_code'], $newPaymentStatus);
                }
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to verify c2c receipt: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در ثبت وضعیت فیش کارت‌به‌کارت.'];
        }
    }

    /**
     * Reject a card-to-card receipt with a specific reason and notify customer via SMS.
     * $mode: 'await_resubmit' keeps order non-cancelled and stock reserved for re-upload;
     *        'cancel' cancels the order and restores stock/coupon atomically.
     */
    public static function rejectCardToCardReceiptWithReason(int $orderId, string $reason, string $mode = 'await_resubmit'): array
    {
        if (!in_array($mode, ['await_resubmit', 'cancel'], true)) {
            $mode = 'await_resubmit';
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
            }
            if (($order['payment_method'] ?? '') !== 'card_to_card') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'این عملیات فقط برای سفارش‌های کارت‌به‌کارت مجاز است.'];
            }
            if (($order['payment_status'] ?? '') === 'paid') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'پرداخت این سفارش قبلاً تأیید شده و قابل رد نیست.'];
            }

            $wasCancelled = ($order['status'] ?? '') === 'cancelled';
            if ($mode === 'cancel') {
                $upd = $pdo->prepare("UPDATE orders SET payment_status = 'failed', status = 'cancelled' WHERE id = ?");
                $upd->execute([$orderId]);
                self::restoreOrderStockAndCoupon($pdo, $orderId);
            } else {
                $upd = $pdo->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ?");
                $upd->execute([$orderId]);
            }

            $pdo->commit();

            if (!empty($order['phone'])) {
                SmsService::notifyPaymentRejectedWithReason($order['phone'], $order['order_code'], $reason);
                dispatchSmsEvent('card_to_card_rejected', [
                    'order_code'       => $order['order_code'],
                    'customer_name'    => $order['customer_name'] ?? '',
                    'customer_phone'   => $order['phone'] ?? '',
                    'total_price'      => number_format((int) ($order['total'] ?? 0)),
                    'rejection_reason' => trim($reason),
                    'site_title'       => defined('SITE_NAME') ? SITE_NAME : '',
                ], $order['phone']);
                if ($mode === 'cancel' && !$wasCancelled) {
                    dispatchSmsEvent('order_cancelled', [
                        'order_code'     => $order['order_code'],
                        'customer_name'  => $order['customer_name'] ?? '',
                        'customer_phone' => $order['phone'] ?? '',
                        'total_price'    => number_format((int) ($order['total'] ?? 0)),
                        'tracking_code'  => $order['tracking_code'] ?? '',
                        'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
                    ], $order['phone']);
                }
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to reject c2c receipt: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در ثبت رد فیش کارت‌به‌کارت.'];
        }
    }

    /**
     * Batch approve card-to-card receipts for multiple orders.
     */
    public static function batchVerifyCardToCardReceipts(array $orderIds): array
    {
        $ids = array_filter(array_map('intval', $orderIds), fn($id) => $id > 0);
        if (empty($ids)) {
            return ['ok' => false, 'error' => 'هیچ سفارشی انتخاب نشده است.'];
        }

        $successCount = 0;
        foreach ($ids as $id) {
            $res = self::verifyCardToCardReceipt($id, true);
            if ($res['ok']) {
                $successCount++;
            }
        }

        return [
            'ok' => true,
            'count' => $successCount,
            'error' => null,
        ];
    }

    /**
     * Attach an admin-uploaded receipt image to an existing order.
     */
    public static function attachAdminUploadedReceipt(int $orderId, array $file): array
    {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT id, order_code, payment_method, payment_status, card_to_card_receipt FROM orders WHERE id = ?");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
        }
        if (($order['payment_method'] ?? '') !== 'card_to_card') {
            return ['ok' => false, 'error' => 'بارگذاری فیش فقط برای سفارش‌های کارت‌به‌کارت مجاز است.'];
        }
        if (($order['payment_status'] ?? '') === 'paid') {
            return ['ok' => false, 'error' => 'پرداخت این سفارش قبلاً تأیید شده است.'];
        }

        $oldReceipt = (string) ($order['card_to_card_receipt'] ?? '');
        $res = CardToCardReceiptService::saveDirectForOrder((int)$order['id'], $order['order_code'], $file);
        if (!$res['ok']) {
            return $res;
        }

        try {
            $upd = $pdo->prepare("UPDATE orders SET card_to_card_receipt = ?, card_to_card_submitted_at = NOW() WHERE id = ?");
            $upd->execute([$res['filename'], $orderId]);
            if ($oldReceipt !== '' && $oldReceipt !== $res['filename']) {
                $oldPath = CardToCardReceiptService::pathForStoredFile($oldReceipt);
                if ($oldPath && is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
            return ['ok' => true, 'filename' => $res['filename'], 'error' => null];
        } catch (Throwable $e) {
            if (!empty($res['filename'])) {
                $uploadedPath = CARD_TO_CARD_UPLOAD_DIR . basename((string) $res['filename']);
                if (is_file($uploadedPath)) {
                    @unlink($uploadedPath);
                }
            }
            error_log('Failed to attach admin receipt: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در پیوست فیش به سفارش.'];
        }
    }

    /**
     * Get paginated card-to-card payment orders with filtering and batch-loaded order items.
     */
    public static function getCardToCardOrders(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ["orders.payment_method = 'card_to_card'"];
        $params = [];

        $tab = $filters['tab'] ?? 'pending';
        if ($tab === 'pending') {
            $where[] = "orders.payment_status = 'unpaid' AND orders.card_to_card_receipt IS NOT NULL AND orders.card_to_card_receipt != ''";
        } elseif ($tab === 'paid') {
            $where[] = "orders.payment_status = 'paid'";
        } elseif ($tab === 'failed') {
            $where[] = "orders.payment_status = 'failed'";
        } elseif ($tab === 'no_receipt') {
            $where[] = "orders.payment_status = 'unpaid' AND (orders.card_to_card_receipt IS NULL OR orders.card_to_card_receipt = '')";
        }

        if (!empty($filters['search'])) {
            $s = '%' . trim((string)$filters['search']) . '%';
            $where[] = "(orders.order_code LIKE ? OR orders.customer_name LIKE ? OR orders.phone LIKE ?)";
            $params[] = $s;
            $params[] = $s;
            $params[] = $s;
        }

        $whereSql = implode(' AND ', $where);

        $pdo = db();
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = (int) ceil($total / $perPage);
        if ($totalPages > 0 && $page > $totalPages) {
            $page = $totalPages;
            $offset = ($page - 1) * $perPage;
        }

        $orderSql = "SELECT * FROM orders WHERE $whereSql ORDER BY orders.created_at DESC LIMIT $perPage OFFSET $offset";
        $stmt = $pdo->prepare($orderSql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll();

        if (!empty($orders)) {
            $orderIds = array_column($orders, 'id');
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

            $itemStmt = $pdo->prepare("SELECT order_id, product_name, variant_label, quantity, unit_price, line_total FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC");
            $itemStmt->execute($orderIds);
            $itemsMap = [];
            foreach ($itemStmt->fetchAll() as $it) {
                $itemsMap[$it['order_id']][] = $it;
            }

            foreach ($orders as &$ord) {
                $ord['items'] = $itemsMap[$ord['id']] ?? [];
            }
            unset($ord);
        }

        return [
            'orders'     => $orders,
            'total'      => $total,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalPages' => $totalPages,
            'tab'        => $tab,
            'search'     => $filters['search'] ?? '',
        ];
    }

    /**
     * Get aggregate statistics for card-to-card queue.
     */
    public static function getCardToCardStats(): array
    {
        $pdo = db();
        $sql = "SELECT
            COUNT(CASE WHEN payment_status = 'unpaid' AND card_to_card_receipt IS NOT NULL AND card_to_card_receipt != '' THEN 1 END) AS pending_count,
            COALESCE(SUM(CASE WHEN payment_status = 'unpaid' AND card_to_card_receipt IS NOT NULL AND card_to_card_receipt != '' THEN total ELSE 0 END), 0) AS pending_sum,
            COUNT(CASE WHEN payment_status = 'paid' AND DATE(created_at) = CURDATE() THEN 1 END) AS paid_today_count,
            COALESCE(SUM(CASE WHEN payment_status = 'paid' AND DATE(created_at) = CURDATE() THEN total ELSE 0 END), 0) AS paid_today_sum,
            COUNT(CASE WHEN payment_status = 'unpaid' AND (card_to_card_receipt IS NULL OR card_to_card_receipt = '') THEN 1 END) AS no_receipt_count,
            COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) AS failed_count,
            COUNT(*) AS total_count
        FROM orders
        WHERE payment_method = 'card_to_card'";

        $stmt = $pdo->query($sql);
        $stats = $stmt->fetch();

        return [
            'pending_count'    => (int) ($stats['pending_count'] ?? 0),
            'pending_sum'      => (int) ($stats['pending_sum'] ?? 0),
            'paid_today_count' => (int) ($stats['paid_today_count'] ?? 0),
            'paid_today_sum'   => (int) ($stats['paid_today_sum'] ?? 0),
            'no_receipt_count' => (int) ($stats['no_receipt_count'] ?? 0),
            'failed_count'     => (int) ($stats['failed_count'] ?? 0),
            'total_count'      => (int) ($stats['total_count'] ?? 0),
        ];
    }

    /**
     * Update order payment status with transaction & row-lock state guards.
     */
    public static function updatePaymentStatus(int $orderId, string $newPaymentStatus): array
    {
        $allowed = ['unpaid', 'paid', 'failed'];
        if (!in_array($newPaymentStatus, $allowed, true)) {
            return ['ok' => false, 'error' => 'وضعیت پرداخت نامعتبر است.'];
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'سفارش یافت نشد.'];
            }

            $currentPayment = (string) ($order['payment_status'] ?? '');
            $currentStatus = (string) ($order['status'] ?? '');

            if ($currentPayment === 'paid' && $newPaymentStatus !== 'paid') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'امکان تغییر وضعیت سفارش پرداخت‌شده به پرداخت‌نشده یا ناموفق وجود ندارد.'];
            }
            if ($newPaymentStatus === 'paid' && $currentStatus === 'cancelled') {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'امکان ثبت پرداخت برای سفارش لغوشده وجود ندارد (موجودی به انبار بازگشته است).'];
            }
            if ($newPaymentStatus === 'paid' && $order['payment_method'] === 'card_to_card' && empty($order['card_to_card_receipt'])) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'برای تایید پرداخت کارت‌به‌کارت ابتدا باید رسید موجود باشد.'];
            }

            $pdo->prepare("UPDATE orders SET payment_status = ? WHERE id = ?")->execute([$newPaymentStatus, $orderId]);
            $pdo->commit();

            if ($newPaymentStatus !== $currentPayment && in_array($newPaymentStatus, ['paid', 'failed'], true)) {
                if (!empty($order['phone'])) {
                    if ($newPaymentStatus === 'paid') {
                        dispatchSmsEvent('order_paid', [
                            'order_code'     => $order['order_code'],
                            'customer_name'  => $order['customer_name'] ?? '',
                            'customer_phone' => $order['phone'] ?? '',
                            'total_price'    => number_format((int) ($order['total'] ?? 0)),
                            'ref_id'         => $order['payment_ref_id'] ?? '',
                            'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
                        ], $order['phone']);
                    } else {
                        SmsService::notifyPaymentStatusChanged($order['phone'], $order['order_code'], $newPaymentStatus);
                    }
                }
            }
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to update payment status: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در ثبت وضعیت پرداخت.'];
        }
    }

    /**
     * Transactional bulk status update with state-machine guard, stock restoration, and notifications
     */
    public static function bulkUpdateStatus(array $orderIds, string $newStatus): array
    {
        $allowed = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
        if (!in_array($newStatus, $allowed, true)) {
            return ['ok' => false, 'error' => 'وضعیت نامعتبر است.'];
        }

        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds), fn($id) => $id > 0)));
        if (empty($orderIds)) {
            return ['ok' => false, 'error' => 'سفارشی انتخاب نشده است.'];
        }

        $pdo = db();
        $transitionedOrders = [];
        try {
            $pdo->beginTransaction();
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id IN ($placeholders) FOR UPDATE");
            $stmt->execute($orderIds);
            $rows = $stmt->fetchAll();

            $upd = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
            foreach ($rows as $row) {
                $currentStatus = (string) ($row['status'] ?? '');
                if ($currentStatus === $newStatus) {
                    continue;
                }
                // Do not revert terminal delivered/cancelled states via bulk action.
                if (in_array($currentStatus, ['delivered', 'cancelled'], true)) {
                    continue;
                }
                $upd->execute([$newStatus, (int) $row['id']]);
                if ($newStatus === 'cancelled') {
                    self::restoreOrderStockAndCoupon($pdo, (int) $row['id']);
                }
                $transitionedOrders[] = $row;
            }
            $pdo->commit();

            $statusLabels = self::statusLabels();
            foreach ($transitionedOrders as $order) {
                if (empty($order['phone'])) {
                    continue;
                }
                SmsService::notifyOrderStatusChanged($order['phone'], $order['order_code'], $statusLabels[$newStatus] ?? $newStatus);
                $orderContext = [
                    'order_code'     => $order['order_code'],
                    'customer_name'  => $order['customer_name'] ?? '',
                    'customer_phone' => $order['phone'] ?? '',
                    'total_price'    => number_format((int) ($order['total'] ?? 0)),
                    'tracking_code'  => $order['tracking_code'] ?? '',
                    'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
                ];
                if ($newStatus === 'shipped') {
                    dispatchSmsEvent('order_shipped', $orderContext, $order['phone']);
                } elseif ($newStatus === 'delivered') {
                    dispatchSmsEvent('order_delivered', $orderContext, $order['phone']);
                } elseif ($newStatus === 'cancelled') {
                    dispatchSmsEvent('order_cancelled', $orderContext, $order['phone']);
                }
            }

            return ['ok' => true, 'error' => null, 'count' => count($transitionedOrders)];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Bulk status update failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در تغییر وضعیت گروهی سفارشات.'];
        }
    }

    /**
     * Delete order (SuperAdmin only) — restores stock and coupon idempotently before deleting.
     */
    public static function deleteOrder(int $orderId): array
    {
        if (!isSuperAdmin()) {
            return ['ok' => false, 'error' => 'تنها مدیر کل مجاز به حذف سفارش است.'];
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $oStmt = $pdo->prepare("SELECT status, card_to_card_receipt FROM orders WHERE id = ? FOR UPDATE");
            $oStmt->execute([$orderId]);
            $orderRow = $oStmt->fetch();
            $oldReceipt = (string) ($orderRow['card_to_card_receipt'] ?? '');
            if ($orderRow && ($orderRow['status'] ?? '') !== 'delivered') {
                self::restoreOrderStockAndCoupon($pdo, $orderId);
            }
            $stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $pdo->commit();
            if ($oldReceipt !== '') {
                $oldPath = CardToCardReceiptService::pathForStoredFile($oldReceipt);
                if ($oldPath && is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to delete order: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در حذف سفارش.'];
        }
    }

    /**
     * Get count of pending orders for badge display.
     */
    public static function getPendingCount(): int
    {
        try {
            return (int) db()->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Get count of pending card-to-card receipts awaiting review.
     */
    public static function getPendingCardToCardCount(): int
    {
        try {
            return (int) db()->query("SELECT COUNT(*) FROM orders WHERE payment_method = 'card_to_card' AND payment_status = 'unpaid' AND card_to_card_receipt IS NOT NULL AND card_to_card_receipt != ''")->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Find single order by ID.
     */
    public static function getOrder(int $orderId): ?array
    {
        $stmt = db()->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        return $order ?: null;
    }

    /**
     * Get order items enriched with product gallery images for responsive view & lightbox.
     *
     * @param int $orderId
     * @return array
     */
    public static function getOrderItemsWithGallery(int $orderId): array
    {
        $pdo = db();
        $itemsStmt = $pdo->prepare("
            SELECT oi.*, p.image AS product_main_image
            FROM order_items oi
            LEFT JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id = ?
        ");
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll();

        $productIds = array_filter(array_unique(array_column($items, 'product_id')));
        $productImagesMap = [];
        if (!empty($productIds)) {
            $placeholders = implode(',', array_fill(0, count($productIds), '?'));
            $galStmt = $pdo->prepare("SELECT product_id, image_path FROM product_images WHERE product_id IN ($placeholders) ORDER BY sort_order ASC, id ASC");
            $galStmt->execute(array_values($productIds));
            while ($row = $galStmt->fetch()) {
                $productImagesMap[$row['product_id']][] = $row['image_path'];
            }
        }

        foreach ($items as &$it) {
            $imgs = !empty($it['product_main_image']) ? [$it['product_main_image']] : [];
            $extra = (!empty($it['product_id']) && isset($productImagesMap[$it['product_id']])) ? $productImagesMap[$it['product_id']] : [];
            $rawImgs = array_values(array_unique(array_merge($imgs, $extra)));
            $fullUrls = [];
            foreach ($rawImgs as $r) {
                $fullUrls[] = UPLOAD_URL . $r;
            }
            $it['images'] = !empty($fullUrls) ? $fullUrls : ['/assets/img/placeholder-sock.svg'];
            $it['thumb_url'] = !empty($rawImgs)
                ? mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $rawImgs[0], 320)
                : '/assets/img/placeholder-sock.svg';
        }
        unset($it);

        return $items;
    }

    /**
     * Fetch box snapshots attached to an order.
     */
    public static function getOrderBoxes(int $orderId): array
    {
        try {
            $stmt = db()->prepare("SELECT * FROM order_boxes WHERE order_id = ? ORDER BY id ASC");
            $stmt->execute([$orderId]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Check if the order_payment_attempts table exists (defensive for pending Migration 037).
     */
    public static function hasPaymentAttemptsTable(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                db()->query("SELECT 1 FROM order_payment_attempts LIMIT 0");
                $has = true;
            } catch (Throwable $e) {
                $has = false;
            }
        }
        return $has;
    }

    /**
     * Store online payment authority token on order and record it in order_payment_attempts.
     */
    public static function setPaymentAuthority(int $orderId, string $authority, int $amount = 0, string $gateway = 'zarinpal'): bool
    {
        $pdo = db();
        $ok = $pdo->prepare("UPDATE orders SET payment_authority = ? WHERE id = ?")
            ->execute([$authority, $orderId]);
        if ($authority !== '' && self::hasPaymentAttemptsTable()) {
            try {
                $pdo->prepare("
                    INSERT INTO order_payment_attempts (order_id, gateway, authority, amount, status)
                    VALUES (?, ?, ?, ?, 'pending')
                    ON DUPLICATE KEY UPDATE amount = VALUES(amount), order_id = VALUES(order_id)
                ")->execute([$orderId, $gateway, $authority, max(0, $amount)]);
            } catch (Throwable $e) {
                error_log('Failed to record payment attempt: ' . $e->getMessage());
            }
        }
        return $ok;
    }

    /**
     * Find an order by any gateway authority token ever issued for it.
     */
    public static function findOrderByPaymentAuthority(string $authority, string $gateway = 'zarinpal'): ?array
    {
        $authority = trim($authority);
        if ($authority === '') {
            return null;
        }
        $pdo = db();
        if (self::hasPaymentAttemptsTable()) {
            try {
                $stmt = $pdo->prepare("
                    SELECT o.*
                    FROM order_payment_attempts opa
                    INNER JOIN orders o ON o.id = opa.order_id
                    WHERE opa.gateway = ? AND opa.authority = ?
                    LIMIT 1
                ");
                $stmt->execute([$gateway, $authority]);
                $order = $stmt->fetch();
                if ($order) {
                    return $order;
                }
            } catch (Throwable $e) {
                error_log('Payment attempt lookup failed: ' . $e->getMessage());
            }
        }
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE payment_authority = ? LIMIT 1");
        $stmt->execute([$authority]);
        $order = $stmt->fetch();
        return $order ?: null;
    }

    /**
     * Update a payment attempt status in order_payment_attempts (best-effort).
     */
    public static function updatePaymentAttemptStatus(string $authority, string $status, ?string $refId = null, string $gateway = 'zarinpal'): void
    {
        if ($authority === '' || !in_array($status, ['pending', 'paid', 'failed'], true) || !self::hasPaymentAttemptsTable()) {
            return;
        }
        try {
            db()->prepare("
                UPDATE order_payment_attempts
                SET status = ?, ref_id = COALESCE(NULLIF(?, ''), ref_id)
                WHERE gateway = ? AND authority = ?
            ")->execute([$status, (string) ($refId ?? ''), $gateway, $authority]);
        } catch (Throwable $e) {
            error_log('Failed to update payment attempt status: ' . $e->getMessage());
        }
    }

    /**
     * Automatically cancel stale unpaid pending orders and restore their stock/coupon once.
     * - Zarinpal orders unpaid/failed with no payment_ref_id older than $zarinpalMinutes (default 60)
     * - Card-to-card orders with NO receipt older than c2c_timeout_hours (default 24h)
     */
    public static function expireStaleUnpaidOrders(int $zarinpalMinutes = 60, int $batchLimit = 25): int
    {
        $zarinpalMinutes = max(15, $zarinpalMinutes);
        $batchLimit = max(1, min(100, $batchLimit));
        $c2cHours = max(1, (int) getSetting('c2c_timeout_hours', '24'));
        $pdo = db();
        $expired = 0;

        try {
            $stmt = $pdo->prepare("
                SELECT id
                FROM orders
                WHERE status = 'pending'
                  AND payment_status IN ('unpaid', 'failed')
                  AND (payment_ref_id IS NULL OR payment_ref_id = '')
                  AND (
                      (payment_method = 'zarinpal' AND created_at < DATE_SUB(NOW(), INTERVAL ? MINUTE))
                      OR (
                          payment_method = 'card_to_card'
                          AND (card_to_card_receipt IS NULL OR card_to_card_receipt = '')
                          AND created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)
                      )
                  )
                ORDER BY id ASC
                LIMIT {$batchLimit}
            ");
            $stmt->execute([$zarinpalMinutes, $c2cHours]);
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

            foreach ($ids as $orderId) {
                try {
                    $pdo->beginTransaction();
                    $lock = $pdo->prepare("
                        SELECT id, status, payment_status, payment_ref_id, payment_method, card_to_card_receipt
                        FROM orders
                        WHERE id = ?
                        FOR UPDATE
                    ");
                    $lock->execute([$orderId]);
                    $row = $lock->fetch();
                    if (!$row || $row['status'] !== 'pending' || $row['payment_status'] === 'paid' || !empty($row['payment_ref_id'])) {
                        $pdo->rollBack();
                        continue;
                    }
                    if ($row['payment_method'] === 'card_to_card' && !empty($row['card_to_card_receipt'])) {
                        $pdo->rollBack();
                        continue;
                    }
                    $pdo->prepare("UPDATE orders SET status = 'cancelled', payment_status = 'failed' WHERE id = ?")->execute([$orderId]);
                    self::restoreOrderStockAndCoupon($pdo, $orderId);
                    $pdo->commit();
                    $expired++;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Failed to expire stale order #' . $orderId . ': ' . $e->getMessage());
                }
            }
        } catch (Throwable $e) {
            error_log('expireStaleUnpaidOrders query failed: ' . $e->getMessage());
        }

        return $expired;
    }

    /**
     * Check whether an order is eligible for Zarinpal payment retry.
     */
    public static function canRetryZarinpalPayment(array $order): bool
    {
        if (($order['payment_method'] ?? '') !== 'zarinpal') {
            return false;
        }
        if (($order['payment_status'] ?? '') === 'paid') {
            return false;
        }
        $status = (string) ($order['status'] ?? '');
        return !in_array($status, ['cancelled', 'processing', 'shipped', 'delivered'], true);
    }

    /**
     * Check whether a customer can upload/re-upload a card-to-card receipt.
     */
    public static function canResubmitCardToCardReceipt(array $order): bool
    {
        if (($order['payment_method'] ?? '') !== 'card_to_card') {
            return false;
        }
        if (($order['payment_status'] ?? '') === 'paid') {
            return false;
        }
        $status = (string) ($order['status'] ?? '');
        return !in_array($status, ['cancelled', 'shipped', 'delivered'], true);
    }

    /**
     * Check whether a customer can cancel an unpaid, pre-fulfillment order.
     */
    public static function canCustomerCancelOrder(array $order): bool
    {
        if (($order['payment_status'] ?? '') === 'paid') {
            return false;
        }
        $status = (string) ($order['status'] ?? '');
        return !in_array($status, ['cancelled', 'processing', 'shipped', 'delivered'], true);
    }

    /**
     * Handle customer re-upload of a card-to-card payment receipt.
     *
     * @return array{ok:bool, error:string}
     */
    public static function resubmitCustomerCardToCardReceipt(int $orderId, int $customerId, array $file): array
    {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND customer_id = ? LIMIT 1");
        $stmt->execute([$orderId, $customerId]);
        $order = $stmt->fetch();

        if (!$order) {
            return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
        }
        if (!self::canResubmitCardToCardReceipt($order)) {
            return ['ok' => false, 'error' => 'در وضعیت فعلی امکان ارسال مجدد رسید برای این سفارش وجود ندارد.'];
        }

        $upload = CardToCardReceiptService::saveDirectForOrder($orderId, (string) $order['order_code'], $file);
        if (empty($upload['ok'])) {
            return ['ok' => false, 'error' => (string) ($upload['error'] ?? 'بارگذاری رسید انجام نشد.')];
        }

        $oldReceipt = (string) ($order['card_to_card_receipt'] ?? '');
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare("SELECT id, payment_method, payment_status, status, card_to_card_receipt FROM orders WHERE id = ? AND customer_id = ? FOR UPDATE");
            $lock->execute([$orderId, $customerId]);
            $lockedOrder = $lock->fetch();

            if (!$lockedOrder || !self::canResubmitCardToCardReceipt($lockedOrder)) {
                $pdo->rollBack();
                $newPath = CARD_TO_CARD_UPLOAD_DIR . basename((string) $upload['filename']);
                if (is_file($newPath)) {
                    @unlink($newPath);
                }
                return ['ok' => false, 'error' => 'در وضعیت فعلی امکان ارسال مجدد رسید برای این سفارش وجود ندارد.'];
            }

            $oldReceipt = (string) ($lockedOrder['card_to_card_receipt'] ?? '');
            $upd = $pdo->prepare("
                UPDATE orders
                SET card_to_card_receipt = ?,
                    card_to_card_submitted_at = ?,
                    payment_status = 'unpaid'
                WHERE id = ? AND customer_id = ?
            ");
            $upd->execute([$upload['filename'], $upload['submitted_at'], $orderId, $customerId]);
            $pdo->commit();

            if ($oldReceipt !== '' && $oldReceipt !== $upload['filename']) {
                $oldPath = CardToCardReceiptService::pathForStoredFile($oldReceipt);
                if ($oldPath && is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            return ['ok' => true, 'error' => ''];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $newPath = CARD_TO_CARD_UPLOAD_DIR . basename((string) $upload['filename']);
            if (is_file($newPath)) {
                @unlink($newPath);
            }
            return ['ok' => false, 'error' => 'خطا در ذخیره رسید جدید. لطفاً دوباره تلاش کنید.'];
        }
    }

    /**
     * Allow the owning customer to cancel an eligible unpaid, pre-fulfillment order.
     * Performs ownership and eligibility checks under SELECT ... FOR UPDATE to prevent
     * TOCTOU races with concurrent payment callbacks or admin fulfillment updates,
     * and restores stock and coupon usage within the same transaction.
     *
     * @return array{ok:bool, error:string}
     */
    public static function cancelOrderByCustomer(int $orderId, int $customerId): array
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND customer_id = ? FOR UPDATE");
            $stmt->execute([$orderId, $customerId]);
            $order = $stmt->fetch();

            if (!$order) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'سفارش مورد نظر یافت نشد.'];
            }
            if (!self::canCustomerCancelOrder($order)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'این سفارش در وضعیت فعلی قابل لغو نیست.'];
            }

            $upd = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ? AND customer_id = ?");
            $upd->execute([$orderId, $customerId]);

            self::restoreOrderStockAndCoupon($pdo, $orderId);
            $pdo->commit();

            if (($order['status'] ?? '') !== 'cancelled') {
                $statusLabels = self::statusLabels();
                SmsService::notifyOrderStatusChanged($order['phone'], $order['order_code'], $statusLabels['cancelled'] ?? 'cancelled');

                $orderContext = [
                    'order_code'     => $order['order_code'],
                    'customer_name'  => $order['customer_name'] ?? '',
                    'customer_phone' => $order['phone'] ?? '',
                    'total_price'    => number_format((int) ($order['total'] ?? 0)),
                    'tracking_code'  => $order['tracking_code'] ?? '',
                    'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
                ];
                dispatchSmsEvent('order_cancelled', $orderContext, $order['phone']);
            }

            return ['ok' => true, 'error' => ''];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Failed to cancel order by customer: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در لغو سفارش. لطفاً دوباره تلاش کنید.'];
        }
    }

    /**
     * Standard order status labels in Persian.
     */
    public static function statusLabels(): array
    {
        return [
            'pending' => 'در انتظار بررسی',
            'confirmed' => 'تأیید شده',
            'processing' => 'در حال پردازش',
            'shipped' => 'ارسال شده',
            'delivered' => 'تحویل داده شده',
            'cancelled' => 'لغو شده',
        ];
    }
}


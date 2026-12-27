<?php
declare(strict_types=1);

/**
 * StockNotificationService
 *
 * Manages customer Back-in-Stock waitlist subscriptions ("موجود شد خبرم کن"),
 * transactional batch dispatching via SMS (SmsPatternService) and Email (EmailService),
 * demand intelligence reporting, and admin settings/templates.
 */
class StockNotificationService
{
    private static array $orderRestockQueue = [];
    private static bool $shutdownRegistered = false;

    public const DEFAULT_EMAIL_SUBJECT = 'موجود شد: {product_name} — {site_title}';

    public const DEFAULT_EMAIL_BODY = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;background:#faf8f5;border:1px solid #e7e1d7;border-radius:12px;text-align:right;color:#1f2937;line-height:1.8;"><h2 style="margin:0 0 12px;font-size:18px;color:#111827;">سلام {customer_name} عزیز،</h2><p style="margin:0 0 12px;">محصولی که منتظرش بودید دوباره موجود شد:</p><div style="background:#ffffff;border:1px solid #e5e7eb;border-radius:10px;padding:14px 16px;margin:14px 0;"><div style="font-weight:bold;font-size:16px;color:#111827;">{product_name}</div><div style="font-size:13px;color:#6b7280;margin-top:4px;">گزینه: {variant_label}</div><div style="font-size:14px;font-weight:bold;color:#0f766e;margin-top:6px;">قیمت: {price}</div></div><p style="margin:10px 0;">{coupon_block}</p><p style="margin:18px 0 8px;"><a href="{product_url}" style="display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:10px 22px;border-radius:8px;font-weight:bold;font-size:14px;">مشاهده و خرید محصول</a></p><p style="margin:16px 0 0;font-size:12px;color:#6b7280;">{site_title}</p></div>';

    public static function isEnabled(): bool
    {
        return getSetting('stock_notify_enabled', '1') === '1';
    }

    public static function getSettings(): array
    {
        return [
            'enabled'          => getSetting('stock_notify_enabled', '1') === '1',
            'sms_enabled'      => getSetting('stock_notify_sms_enabled', '1') === '1',
            'email_enabled'    => getSetting('stock_notify_email_enabled', '1') === '1',
            'on_order_restore' => getSetting('stock_notify_on_order_restore', '0') === '1',
            'batch_limit'      => max(1, min(100, (int) getSetting('stock_notify_batch_limit', '20'))),
            'coupon_code'      => trim((string) getSetting('stock_notify_coupon_code', '')),
            'social_proof_min' => max(1, (int) getSetting('stock_notify_social_proof_min', '3')),
            'email_subject'    => (string) getSetting('stock_notify_email_subject', self::DEFAULT_EMAIL_SUBJECT),
            'email_body'       => (string) getSetting('stock_notify_email_body', self::DEFAULT_EMAIL_BODY),
        ];
    }

    public static function saveSettings(array $input): array
    {
        $enabled = !empty($input['stock_notify_enabled']) ? '1' : '0';
        $smsEnabled = !empty($input['stock_notify_sms_enabled']) ? '1' : '0';
        $emailEnabled = !empty($input['stock_notify_email_enabled']) ? '1' : '0';
        $onOrderRestore = !empty($input['stock_notify_on_order_restore']) ? '1' : '0';
        $batchLimit = max(1, min(100, (int) ($input['stock_notify_batch_limit'] ?? 20)));
        $socialProofMin = max(1, min(1000, (int) ($input['stock_notify_social_proof_min'] ?? 3)));
        $couponCode = strtoupper(trim((string) ($input['stock_notify_coupon_code'] ?? '')));
        $emailSubject = trim((string) ($input['stock_notify_email_subject'] ?? ''));
        $emailBody = trim((string) ($input['stock_notify_email_body'] ?? ''));

        if ($emailSubject === '') {
            $emailSubject = self::DEFAULT_EMAIL_SUBJECT;
        }
        if ($emailBody === '') {
            $emailBody = self::DEFAULT_EMAIL_BODY;
        }

        setSetting('stock_notify_enabled', $enabled);
        setSetting('stock_notify_sms_enabled', $smsEnabled);
        setSetting('stock_notify_email_enabled', $emailEnabled);
        setSetting('stock_notify_on_order_restore', $onOrderRestore);
        setSetting('stock_notify_batch_limit', (string) $batchLimit);
        setSetting('stock_notify_coupon_code', $couponCode);
        setSetting('stock_notify_social_proof_min', (string) $socialProofMin);
        setSetting('stock_notify_email_subject', $emailSubject);
        setSetting('stock_notify_email_body', $emailBody);

        return ['ok' => true, 'error' => null];
    }

    /**
     * Subscribe a logged-in customer to an out-of-stock product or specific variant.
     *
     * @return array{ok: bool, error: ?string, subscribed: bool, already_subscribed: bool, count: int}
     */
    public static function subscribe(int $customerId, int $productId, ?int $variantId = null): array
    {
        if (!self::isEnabled()) {
            return ['ok' => false, 'error' => 'قابلیت اطلاع‌رسانی موجودی در حال حاضر غیرفعال است.', 'subscribed' => false, 'already_subscribed' => false, 'count' => 0];
        }
        if ($customerId <= 0 || $productId <= 0) {
            return ['ok' => false, 'error' => 'اطلاعات درخواست نامعتبر است.', 'subscribed' => false, 'already_subscribed' => false, 'count' => 0];
        }

        $pdo = db();
        $pStmt = $pdo->prepare("SELECT id, stock, is_active FROM products WHERE id = ? LIMIT 1");
        $pStmt->execute([$productId]);
        $product = $pStmt->fetch();
        if (!$product || (int) $product['is_active'] !== 1) {
            return ['ok' => false, 'error' => 'محصول یافت نشد.', 'subscribed' => false, 'already_subscribed' => false, 'count' => 0];
        }

        $vStmt = $pdo->prepare("SELECT id, stock FROM product_variants WHERE product_id = ?");
        $vStmt->execute([$productId]);
        $variants = $vStmt->fetchAll();
        $hasVariants = !empty($variants);

        if ($variantId !== null) {
            $foundVariant = null;
            foreach ($variants as $v) {
                if ((int) $v['id'] === $variantId) {
                    $foundVariant = $v;
                    break;
                }
            }
            if (!$foundVariant) {
                return ['ok' => false, 'error' => 'گزینه انتخاب‌شده یافت نشد.', 'subscribed' => false, 'already_subscribed' => false, 'count' => 0];
            }
            if ((int) $foundVariant['stock'] > 0) {
                return ['ok' => false, 'error' => 'این گزینه هم‌اکنون موجود است و می‌توانید آن را به سبد خرید اضافه کنید.', 'subscribed' => false, 'already_subscribed' => false, 'count' => 0];
            }
        } else {
            $totalStock = $hasVariants
                ? array_sum(array_map(static fn($v) => max(0, (int) $v['stock']), $variants))
                : max(0, (int) $product['stock']);
            if ($totalStock > 0) {
                return ['ok' => false, 'error' => 'این محصول هم‌اکنون موجود است.', 'subscribed' => false, 'already_subscribed' => false, 'count' => 0];
            }
        }

        $pdo->beginTransaction();
        try {
            $check = $pdo->prepare("SELECT id FROM stock_notifications WHERE customer_id = ? AND product_id = ? AND variant_id <=> ? AND status = 'pending' FOR UPDATE");
            $check->execute([$customerId, $productId, $variantId]);
            $existingId = $check->fetchColumn();

            if ($existingId) {
                $pdo->commit();
                return [
                    'ok' => true,
                    'error' => null,
                    'subscribed' => true,
                    'already_subscribed' => true,
                    'count' => self::countPendingForTarget($productId, $variantId),
                ];
            }

            $ins = $pdo->prepare("INSERT INTO stock_notifications (customer_id, product_id, variant_id, status) VALUES (?, ?, ?, 'pending')");
            $ins->execute([$customerId, $productId, $variantId]);
            $pdo->commit();

            return [
                'ok' => true,
                'error' => null,
                'subscribed' => true,
                'already_subscribed' => false,
                'count' => self::countPendingForTarget($productId, $variantId),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('StockNotificationService::subscribe error: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در ثبت درخواست اطلاع‌رسانی.', 'subscribed' => false, 'already_subscribed' => false, 'count' => 0];
        }
    }

    /**
     * Cancel a customer's pending subscription for a product or specific variant.
     *
     * @return array{ok: bool, error: ?string, subscribed: bool, count: int}
     */
    public static function unsubscribe(int $customerId, int $productId, ?int $variantId = null): array
    {
        if ($customerId <= 0 || $productId <= 0) {
            return ['ok' => false, 'error' => 'اطلاعات نامعتبر است.', 'subscribed' => false, 'count' => 0];
        }

        try {
            $stmt = db()->prepare("UPDATE stock_notifications SET status = 'cancelled' WHERE customer_id = ? AND product_id = ? AND variant_id <=> ? AND status = 'pending'");
            $stmt->execute([$customerId, $productId, $variantId]);

            return [
                'ok' => true,
                'error' => null,
                'subscribed' => false,
                'count' => self::countPendingForTarget($productId, $variantId),
            ];
        } catch (Throwable $e) {
            error_log('StockNotificationService::unsubscribe error: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در لغو اطلاع‌رسانی.', 'subscribed' => false, 'count' => 0];
        }
    }

    public static function countPendingForTarget(int $productId, ?int $variantId = null): int
    {
        try {
            if ($variantId !== null) {
                $stmt = db()->prepare("SELECT COUNT(*) FROM stock_notifications WHERE product_id = ? AND variant_id = ? AND status = 'pending'");
                $stmt->execute([$productId, $variantId]);
                return (int) $stmt->fetchColumn();
            }
            $stmt = db()->prepare("SELECT COUNT(*) FROM stock_notifications WHERE product_id = ? AND status = 'pending'");
            $stmt->execute([$productId]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable $e) {
            error_log('StockNotificationService::countPendingForTarget error: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Returns customer's active subscriptions for a product: ['any' => bool, 'variants' => [variantId => true]]
     */
    public static function getCustomerSubscriptionMap(int $customerId, int $productId): array
    {
        $map = ['any' => false, 'variants' => []];
        if ($customerId <= 0 || $productId <= 0) {
            return $map;
        }

        try {
            $stmt = db()->prepare("SELECT variant_id FROM stock_notifications WHERE customer_id = ? AND product_id = ? AND status = 'pending'");
            $stmt->execute([$customerId, $productId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $vid) {
                if ($vid === null) {
                    $map['any'] = true;
                } else {
                    $map['variants'][(int) $vid] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('StockNotificationService::getCustomerSubscriptionMap error: ' . $e->getMessage());
        }
        return $map;
    }

    /**
     * Returns pending waitlist counts for a product and each of its variants.
     */
    public static function getProductWaitlistCounts(int $productId): array
    {
        $result = ['total' => 0, 'any' => 0, 'variants' => []];
        if ($productId <= 0) {
            return $result;
        }

        try {
            $stmt = db()->prepare("SELECT variant_id, COUNT(*) AS cnt FROM stock_notifications WHERE product_id = ? AND status = 'pending' GROUP BY variant_id");
            $stmt->execute([$productId]);
            foreach ($stmt->fetchAll() as $row) {
                $cnt = (int) $row['cnt'];
                $result['total'] += $cnt;
                if ($row['variant_id'] === null) {
                    $result['any'] = $cnt;
                } else {
                    $result['variants'][(int) $row['variant_id']] = $cnt;
                }
            }
        } catch (Throwable $e) {
            error_log('StockNotificationService::getProductWaitlistCounts error: ' . $e->getMessage());
        }
        return $result;
    }

    /**
     * Returns active waitlist items for a customer's account page.
     */
    public static function getCustomerActiveWaitlist(int $customerId): array
    {
        if ($customerId <= 0) {
            return [];
        }

        try {
            $stmt = db()->prepare("
                SELECT sn.id, sn.product_id, sn.variant_id, sn.created_at,
                       p.name AS product_name, p.slug AS product_slug, p.image AS product_image,
                       p.price, p.discount_price,
                       pv.size AS variant_size, pv.color AS variant_color, pv.price_override
                FROM stock_notifications sn
                JOIN products p ON p.id = sn.product_id
                LEFT JOIN product_variants pv ON pv.id = sn.variant_id
                WHERE sn.customer_id = ? AND sn.status = 'pending'
                ORDER BY sn.created_at DESC
            ");
            $stmt->execute([$customerId]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('StockNotificationService::getCustomerActiveWaitlist error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Queues an order-restore stock transition to be dispatched on PHP shutdown (post-commit).
     */
    public static function queueOrderRestock(int $productId, ?int $variantId = null): void
    {
        if ($productId <= 0 || getSetting('stock_notify_on_order_restore', '0') !== '1') {
            return;
        }
        if (!isset(self::$orderRestockQueue[$productId])) {
            self::$orderRestockQueue[$productId] = [];
        }
        if ($variantId !== null && $variantId > 0) {
            self::$orderRestockQueue[$productId][$variantId] = true;
        }
        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function([self::class, 'flushOrderRestockQueue']);
        }
    }

    /**
     * Flushes queued order-restore notifications after verifying current stock > 0.
     */
    public static function flushOrderRestockQueue(): void
    {
        if (empty(self::$orderRestockQueue)) {
            return;
        }
        $queue = self::$orderRestockQueue;
        self::$orderRestockQueue = [];
        $pdo = db();

        foreach ($queue as $productId => $variantMap) {
            $productId = (int) $productId;
            $variantIds = array_keys($variantMap);
            if (!empty($variantIds)) {
                $placeholders = implode(',', array_fill(0, count($variantIds), '?'));
                $stmt = $pdo->prepare("SELECT id FROM product_variants WHERE product_id = ? AND id IN ($placeholders) AND stock > 0");
                $stmt->execute([$productId, ...$variantIds]);
                $validVariants = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                if (!empty($validVariants)) {
                    self::handleStockRestored($productId, $validVariants, true);
                }
            } else {
                $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = ? LIMIT 1");
                $stmt->execute([$productId]);
                if ((int) $stmt->fetchColumn() > 0) {
                    self::handleStockRestored($productId, [], true);
                }
            }
        }
    }

    /**
     * Dispatches SMS & Email notifications when stock transitions from 0 to >0.
     * Uses transactional claim so concurrent saves never send duplicate alerts.
     *
     * @param int   $productId
     * @param int[] $restoredVariantIds Empty for simple product; non-empty for specific variants
     * @param bool  $isOrderRestore True when triggered by order cancellation/expiry
     */
    public static function handleStockRestored(int $productId, array $restoredVariantIds = [], bool $isOrderRestore = false): array
    {
        try {
            $settings = self::getSettings();
            if (!$settings['enabled']) {
                return ['ok' => true, 'dispatched' => 0, 'skipped' => true];
            }
            if ($isOrderRestore && !$settings['on_order_restore']) {
                return ['ok' => true, 'dispatched' => 0, 'skipped' => true];
            }
            if (!$settings['sms_enabled'] && !$settings['email_enabled']) {
                return ['ok' => true, 'dispatched' => 0, 'skipped' => true];
            }

            $restoredVariantIds = array_values(array_unique(array_filter(array_map('intval', $restoredVariantIds), static fn($v) => $v > 0)));
            return self::claimAndDispatch($productId, $restoredVariantIds, true, $settings['batch_limit'], $settings);
        } catch (Throwable $e) {
            error_log('StockNotificationService::handleStockRestored error: ' . $e->getMessage());
            return ['ok' => false, 'dispatched' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * Manual batch dispatch from admin panel for remaining pending rows whose target is now in stock.
     */
    public static function dispatchPendingManual(int $productId, ?int $variantId = null, int $limit = 20): array
    {
        if ($productId <= 0) {
            return ['ok' => false, 'dispatched' => 0, 'error' => 'شناسه محصول نامعتبر است.'];
        }

        $settings = self::getSettings();
        $limit = max(1, min(100, $limit));
        $pdo = db();

        if ($variantId !== null) {
            $vStmt = $pdo->prepare("SELECT stock FROM product_variants WHERE id = ? AND product_id = ?");
            $vStmt->execute([$variantId, $productId]);
            $stock = (int) $vStmt->fetchColumn();
            if ($stock <= 0) {
                return ['ok' => false, 'dispatched' => 0, 'error' => 'موجودی این واریانت هنوز صفر است.'];
            }
            return self::claimAndDispatch($productId, [$variantId], false, $limit, $settings);
        }

        $vStmt = $pdo->prepare("SELECT id FROM product_variants WHERE product_id = ? AND stock > 0");
        $vStmt->execute([$productId]);
        $inStockVariants = array_map('intval', $vStmt->fetchAll(PDO::FETCH_COLUMN));

        if (!empty($inStockVariants)) {
            return self::claimAndDispatch($productId, $inStockVariants, true, $limit, $settings);
        }

        $pStmt = $pdo->prepare("SELECT stock FROM products WHERE id = ?");
        $pStmt->execute([$productId]);
        $pStock = (int) $pStmt->fetchColumn();
        if ($pStock <= 0) {
            return ['ok' => false, 'dispatched' => 0, 'error' => 'موجودی محصول هنوز صفر است.'];
        }

        return self::claimAndDispatch($productId, [], true, $limit, $settings);
    }

    /**
     * Atomically claims up to $limit pending rows and dispatches SMS/Email outside the transaction.
     */
    private static function claimAndDispatch(int $productId, array $variantIds, bool $includeAnyVariant, int $limit, array $settings): array
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $conditions = ["sn.product_id = ?", "sn.status = 'pending'"];
            $params = [$productId];

            if (!empty($variantIds)) {
                $placeholders = implode(',', array_fill(0, count($variantIds), '?'));
                if ($includeAnyVariant) {
                    $conditions[] = "(sn.variant_id IN ($placeholders) OR sn.variant_id IS NULL)";
                } else {
                    $conditions[] = "sn.variant_id IN ($placeholders)";
                }
                array_push($params, ...$variantIds);
            } else {
                $conditions[] = "sn.variant_id IS NULL";
            }

            $whereSql = implode(' AND ', $conditions);
            $selectSql = "
                SELECT sn.id, sn.customer_id, sn.product_id, sn.variant_id,
                       c.full_name, c.phone, c.email,
                       p.name AS product_name, p.slug AS product_slug, p.price AS product_price, p.discount_price AS product_discount_price,
                       pv.size AS variant_size, pv.color AS variant_color, pv.price_override AS variant_price_override
                FROM stock_notifications sn
                JOIN customers c ON c.id = sn.customer_id
                JOIN products p ON p.id = sn.product_id
                LEFT JOIN product_variants pv ON pv.id = sn.variant_id
                WHERE {$whereSql}
                ORDER BY sn.created_at ASC
                LIMIT " . (int) $limit . "
                FOR UPDATE
            ";
            $stmt = $pdo->prepare($selectSql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            if (empty($rows)) {
                $pdo->commit();
                return ['ok' => true, 'dispatched' => 0, 'error' => null];
            }

            $ids = array_map(static fn($r) => (int) $r['id'], $rows);
            $idPlaceholders = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("UPDATE stock_notifications SET status = 'notified', notified_at = NOW() WHERE id IN ($idPlaceholders)")
                ->execute($ids);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('StockNotificationService::claimAndDispatch transaction error: ' . $e->getMessage());
            return ['ok' => false, 'dispatched' => 0, 'error' => $e->getMessage()];
        }

        $dispatched = 0;
        $updateStatusStmt = $pdo->prepare("UPDATE stock_notifications SET sms_status = ?, email_status = ? WHERE id = ?");
        $siteTitle = defined('SITE_NAME') ? SITE_NAME : 'فروشگاه ای‌بی ساکس';
        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        $couponCode = $settings['coupon_code'];

        foreach ($rows as $row) {
            $variantLabel = trim(($row['variant_size'] ?? '') . ' ' . ($row['variant_color'] ?? ''));
            if ($variantLabel === '') {
                $variantLabel = $row['variant_id'] === null ? 'موجود شده' : 'استاندارد';
            }

            $baseEffective = ($row['product_discount_price'] !== null && (float) $row['product_discount_price'] > 0)
                ? (float) $row['product_discount_price']
                : (float) $row['product_price'];
            $finalPrice = ($row['variant_price_override'] !== null)
                ? (float) $row['variant_price_override']
                : $baseEffective;

            $context = [
                'customer_name' => trim((string) ($row['full_name'] ?? '')) ?: 'مشتری گرامی',
                'product_name'  => (string) $row['product_name'],
                'variant_label' => $variantLabel,
                'price'         => formatPrice($finalPrice),
                'coupon_code'   => $couponCode,
                'product_url'   => $siteUrl . '/product/' . $row['product_slug'],
                'site_title'    => $siteTitle,
            ];

            $smsStatus = 'skipped';
            if ($settings['sms_enabled'] && !empty($row['phone']) && function_exists('dispatchSmsEvent')) {
                $smsRes = dispatchSmsEvent('back_in_stock', $context, (string) $row['phone']);
                if (!empty($smsRes['skipped'])) {
                    $smsStatus = 'skipped';
                } elseif (!empty($smsRes['ok'])) {
                    $smsStatus = 'sent';
                } else {
                    $smsStatus = 'failed';
                }
            }

            $emailStatus = 'skipped';
            $email = trim((string) ($row['email'] ?? ''));
            if ($settings['email_enabled'] && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && class_exists('EmailService')) {
                $subject = self::renderEmailTemplate($settings['email_subject'], $context, false);
                $body = self::renderEmailTemplate($settings['email_body'], $context, true);
                $mailRes = EmailService::send($email, $subject, $body);
                $emailStatus = !empty($mailRes['ok']) ? 'sent' : 'failed';
            }

            $updateStatusStmt->execute([$smsStatus, $emailStatus, (int) $row['id']]);
            $dispatched++;
        }

        return ['ok' => true, 'dispatched' => $dispatched, 'error' => null];
    }

    /**
     * Renders subject (plain) or HTML body with escaped tokens and optional coupon block.
     */
    private static function renderEmailTemplate(string $template, array $context, bool $isHtml): string
    {
        $couponCode = trim((string) ($context['coupon_code'] ?? ''));
        $couponBlock = '';
        if ($couponCode !== '') {
            $couponBlock = $isHtml
                ? '<span style="display:inline-block;background:#fef3c7;color:#92400e;border:1px dashed #f59e0b;padding:6px 12px;border-radius:8px;font-size:13px;">کد تخفیف ویژه شما: <strong style="letter-spacing:1px;">' . e($couponCode) . '</strong></span>'
                : 'کد تخفیف ویژه: ' . $couponCode;
        }

        $replacements = [
            '{customer_name}' => $isHtml ? e($context['customer_name']) : $context['customer_name'],
            '{product_name}'  => $isHtml ? e($context['product_name']) : $context['product_name'],
            '{variant_label}' => $isHtml ? e($context['variant_label']) : $context['variant_label'],
            '{price}'         => $isHtml ? e($context['price']) : $context['price'],
            '{coupon_code}'   => $isHtml ? e($couponCode) : $couponCode,
            '{coupon_block}'  => $couponBlock,
            '{product_url}'   => $isHtml ? e($context['product_url']) : $context['product_url'],
            '{site_title}'    => $isHtml ? e($context['site_title']) : $context['site_title'],
        ];

        return strtr($template, $replacements);
    }

    /**
     * Admin Demand Intelligence: out-of-stock or pending-waitlist products/variants ranked by demand.
     */
    public static function getDemandLeaderboard(string $search = '', int $limit = 50): array
    {
        try {
            $where = ["sn.status = 'pending'"];
            $params = [];
            if ($search !== '') {
                $where[] = "(p.name LIKE ? OR p.sku LIKE ? OR pv.size LIKE ? OR pv.color LIKE ?)";
                $like = '%' . $search . '%';
                array_push($params, $like, $like, $like, $like);
            }

            $sql = "
                SELECT sn.product_id, sn.variant_id,
                       p.name AS product_name, p.slug AS product_slug, p.image AS product_image, p.stock AS product_stock,
                       pv.size AS variant_size, pv.color AS variant_color, pv.stock AS variant_stock,
                       (SELECT COUNT(*) FROM product_variants pv2 WHERE pv2.product_id = p.id) AS variant_count,
                       (SELECT COALESCE(SUM(pv3.stock), 0) FROM product_variants pv3 WHERE pv3.product_id = p.id) AS total_variant_stock,
                       COUNT(sn.id) AS waitlist_count,
                       MAX(sn.created_at) AS last_requested_at
                FROM stock_notifications sn
                JOIN products p ON p.id = sn.product_id
                LEFT JOIN product_variants pv ON pv.id = sn.variant_id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY sn.product_id, sn.variant_id, p.name, p.slug, p.image, p.stock, pv.size, pv.color, pv.stock
                ORDER BY waitlist_count DESC, last_requested_at DESC
                LIMIT " . max(1, min(200, $limit));

            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('StockNotificationService::getDemandLeaderboard error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Admin Queue & History paginated list with status summary counts.
     */
    public static function getQueueList(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $fallback = [
            'items' => [],
            'total' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => 1,
            'stats' => [
                'pending'   => 0,
                'notified'  => 0,
                'cancelled' => 0,
            ],
        ];

        try {
            $pdo = db();
            $countsRow = $pdo->query("
                SELECT
                    SUM(status = 'pending') AS pending_count,
                    SUM(status = 'notified') AS notified_count,
                    SUM(status = 'cancelled') AS cancelled_count
                FROM stock_notifications
            ")->fetch() ?: [];

            $where = ['1=1'];
            $params = [];

            $status = $filters['status'] ?? '';
            if (in_array($status, ['pending', 'notified', 'cancelled'], true)) {
                $where[] = "sn.status = ?";
                $params[] = $status;
            }

            $q = trim((string) ($filters['q'] ?? ''));
            if ($q !== '') {
                $where[] = "(p.name LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)";
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like, $like);
            }

            $whereSql = implode(' AND ', $where);
            $countStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM stock_notifications sn
                JOIN customers c ON c.id = sn.customer_id
                JOIN products p ON p.id = sn.product_id
                WHERE {$whereSql}
            ");
            $countStmt->execute($params);
            $total = (int) $countStmt->fetchColumn();

            $offset = ($page - 1) * $perPage;

            $listStmt = $pdo->prepare("
                SELECT sn.*,
                       c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                       p.name AS product_name, p.slug AS product_slug, p.stock AS product_stock,
                       pv.size AS variant_size, pv.color AS variant_color, pv.stock AS variant_stock
                FROM stock_notifications sn
                JOIN customers c ON c.id = sn.customer_id
                JOIN products p ON p.id = sn.product_id
                LEFT JOIN product_variants pv ON pv.id = sn.variant_id
                WHERE {$whereSql}
                ORDER BY sn.created_at DESC
                LIMIT {$perPage} OFFSET {$offset}
            ");
            $listStmt->execute($params);

            return [
                'items' => $listStmt->fetchAll(),
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
                'stats' => [
                    'pending'   => (int) ($countsRow['pending_count'] ?? 0),
                    'notified'  => (int) ($countsRow['notified_count'] ?? 0),
                    'cancelled' => (int) ($countsRow['cancelled_count'] ?? 0),
                ],
            ];
        } catch (Throwable $e) {
            error_log('StockNotificationService::getQueueList error: ' . $e->getMessage());
            return $fallback;
        }
    }
}

<?php require APP_ROOT . '/views/layout/header.php'; ?>

<div class="container c-section section">
    <a href="/account" class="c-text-muted c-text-sm">← بازگشت به حساب کاربری</a>
    <h1 class="c-mt-3 c-mb-2">سفارش <span dir="ltr"><?= e($order['order_code']) ?></span></h1>
    <p class="c-mb-4 c-cluster c-cluster--sm">
        <span class="status-pill status-<?= e($order['status']) ?>"><?= e($statusLabels[$order['status']] ?? $order['status']) ?></span>
        <span class="c-text-muted c-text-sm"><?= e(appDateTime($order['created_at'], 'full_shamsi')) ?></span>
    </p>

    <div class="order-payment-summary">
        <div><span>روش پرداخت</span><strong><?= e($paymentMethodLabels[$order['payment_method']] ?? $order['payment_method']) ?></strong></div>
        <div><span>وضعیت پرداخت</span><strong><?= e($paymentLabels[$order['payment_status']] ?? $order['payment_status']) ?></strong></div>
        <?php if (!empty($order['payment_ref_id'])): ?>
            <div><span>کد پیگیری پرداخت</span><strong dir="ltr"><?= e($order['payment_ref_id']) ?></strong></div>
        <?php endif; ?>
        <?php if (!empty($order['tracking_code'])): ?>
            <div><span>کد رهگیری پستی</span><strong dir="ltr"><?= e($order['tracking_code']) ?></strong></div>
        <?php endif; ?>
    </div>

    <?php if (!empty($canRetryPayment) || !empty($canUploadReceipt) || !empty($canCancelOrder)): ?>
        <div class="customer-card c-max-w-md c-mb-4 c-stack c-stack--sm">
            <?php if (!empty($canRetryPayment)): ?>
                <form method="post" action="/payment/retry.php" data-no-pjax="1">
                    <?= csrfField() ?>
                    <input type="hidden" name="code" value="<?= e($order['order_code']) ?>">
                    <button type="submit" class="c-btn c-btn--primary c-btn--block">پرداخت مجدد</button>
                </form>
            <?php endif; ?>

            <?php if (!empty($canUploadReceipt)): ?>
                <form method="post" action="/account/order/<?= e($order['order_code']) ?>" enctype="multipart/form-data" data-no-pjax="1" class="c-stack c-stack--sm">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="upload_receipt">
                    <label for="orderReceiptFile" class="c-text-sm"><strong>ارسال مجدد رسید کارت‌به‌کارت</strong> (JPG، PNG یا WEBP — حداکثر ۳۰ مگابایت)</label>
                    <input id="orderReceiptFile" type="file" name="receipt_file" class="c-form-control" accept="image/jpeg,image/png,image/webp" required>
                    <button type="submit" class="c-btn c-btn--primary c-btn--block">بارگذاری و ارسال رسید</button>
                </form>
            <?php endif; ?>

            <?php if (!empty($canCancelOrder)): ?>
                <form method="post" action="/account/order/<?= e($order['order_code']) ?>" data-no-pjax="1" onsubmit="return confirm('آیا از لغو این سفارش مطمئن هستید؟ این عملیات قابل بازگشت نیست.');">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="cancel_order">
                    <button type="submit" class="c-btn c-btn--outline c-btn--block">لغو سفارش</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php
    $orderShippingLabel = 'هزینه ارسال' . (!empty($order['shipping_method_name']) ? ' (' . $order['shipping_method_name'] . ')' : '');
    site_component('order_summary', [
        'title' => 'جزئیات اقلام و فاکتور',
        'class' => 'c-max-w-md',
        'items' => $standaloneItems ?? $items,
        'boxes' => $orderBoxes ?? [],
        'giftLines' => $orderGiftItems,
        'subtotal' => $order['subtotal'],
        'discount' => $order['discount_total'],
        'postOrderTotal' => $order['gift_items_total'] ?? 0,
        'shippingLabel' => $orderShippingLabel,
        'shippingCost' => (float) $order['shipping_cost'],
        'grandTotal' => $order['total'],
        'totalLabel' => 'مبلغ نهایی',
    ]);
    ?>

    <div class="customer-card c-max-w-md c-mt-4">
        <h3 class="c-mb-2">اطلاعات ارسال</h3>
        <p class="c-mb-1"><?= e($order['customer_name']) ?> — <span dir="ltr"><?= e($order['phone']) ?></span></p>
        <p class="c-mb-0"><?= e($order['province']) ?>، <?= e($order['city']) ?>، <?= e($order['address']) ?></p>
    </div>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

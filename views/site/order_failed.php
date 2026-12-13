<?php
$pageStylesheets = ['/assets/css/client-checkout.css'];
$hideBottomDock = true;
require APP_ROOT . '/views/layout/header.php';
?>

<div class="container c-section section">
    <div class="c-receipt-shell">
        <?php site_component('checkout_stepper', ['activeStep' => 3]); ?>

        <div class="c-receipt-card">
            <div class="c-receipt-icon c-receipt-icon--danger" aria-hidden="true">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 8v5"/>
                    <path d="M12 16.5h.01"/>
                </svg>
            </div>

            <h1 class="c-receipt-title">پرداخت انجام نشد</h1>
            <p class="c-receipt-desc"><?= e($errorMessage ?? 'در اتصال به درگاه پرداخت مشکلی پیش آمد.') ?></p>

            <div class="c-receipt-code-wrap">
                <span class="c-receipt-code" dir="ltr"><?= e($order['order_code']) ?></span>
                <button type="button"
                        class="c-receipt-copy-btn"
                        data-ab-copy="<?= e($order['order_code']) ?>"
                        data-ab-copy-feedback="کپی شد ✓"
                        data-ab-copy-toast="کد سفارش کپی شد.">
                    کپی کد سفارش
                </button>
            </div>

            <?php if (!empty($canRetryPayment)): ?>
            <p class="c-text-muted c-text-xs c-mb-0">
                سفارش شما با موفقیت ثبت و رزرو شده است؛ فقط پرداخت انجام نشد. می‌توانید بلافاصله دوباره تلاش کنید.
            </p>
            <?php endif; ?>

            <div class="c-receipt-actions">
                <?php if (!empty($canRetryPayment)): ?>
                    <form method="post" action="/payment/retry.php" data-no-pjax="1">
                        <?= csrfField() ?>
                        <input type="hidden" name="code" value="<?= e($order['order_code']) ?>">
                        <button type="submit" class="c-btn c-btn--primary c-btn--block">تلاش مجدد برای پرداخت</button>
                    </form>
                <?php endif; ?>
                <a href="/contact" class="c-btn c-btn--outline c-btn--block">تماس با پشتیبانی</a>
            </div>
        </div>
    </div>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

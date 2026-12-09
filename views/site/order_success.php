<?php
$pageStylesheets = ['/assets/css/client-checkout.css'];
$hideBottomDock = true;
require APP_ROOT . '/views/layout/header.php';
?>

<div class="container c-section section">
    <div class="c-receipt-shell">
        <?php site_component('checkout_stepper', ['activeStep' => 3]); ?>

        <div class="c-receipt-card">
            <div class="c-receipt-icon" aria-hidden="true">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 6 9 17l-5-5"/>
                </svg>
            </div>

            <h1 class="c-receipt-title">سفارش شما با موفقیت ثبت شد</h1>
            <p class="c-receipt-desc">
                <?php if ($cardToCardPendingReview): ?>
                    رسید کارت‌به‌کارت شما دریافت شد. سفارش شما در انتظار بررسی ادمین سایت است؛ پس از تایید، نتیجه از طریق پیامک به شما اطلاع داده خواهد شد.
                <?php elseif ($order['payment_status'] === 'paid'): ?>
                    پرداخت شما با موفقیت انجام شد. همکاران ما به‌زودی جهت بسته‌بندی و ارسال با شما هماهنگ می‌کنند.
                <?php else: ?>
                    سفارش شما ثبت شده و همکاران ما به‌زودی جهت هماهنگی با شما تماس خواهند گرفت.
                <?php endif; ?>
            </p>

            <div class="success-order-meta">
                <span>وضعیت سفارش</span>
                <strong><?= $cardToCardPendingReview ? 'در انتظار بررسی رسید' : ($order['payment_status'] === 'paid' ? 'پرداخت شده' : 'در حال بررسی') ?></strong>
            </div>

            <div class="c-receipt-code-wrap">
                <span class="c-receipt-code" dir="ltr"><?= e($order['order_code']) ?></span>
                <button type="button"
                        class="c-receipt-copy-btn"
                        data-ab-copy="<?= e($order['order_code']) ?>"
                        data-ab-copy-feedback="کپی شد ✓"
                        data-ab-copy-toast="کد پیگیری سفارش کپی شد.">
                    کپی کد سفارش
                </button>
            </div>

            <p class="c-text-muted c-text-xs c-mb-0">شماره سفارش خود را برای پیگیری وضعیت ارسال ذخیره کنید.</p>

            <ol class="c-receipt-timeline" aria-label="وضعیت بعدی سفارش">
                <li class="c-receipt-timeline__step is-done">۱. ثبت سفارش ✓</li>
                <li class="c-receipt-timeline__step is-current">۲. <?= $cardToCardPendingReview ? 'بررسی رسید' : 'آماده‌سازی بسته' ?></li>
                <li class="c-receipt-timeline__step">۳. ارسال و پیامک رهگیری</li>
            </ol>

            <div class="c-receipt-actions">
                <?php if (isCustomerLoggedIn()): ?>
                    <a href="/account" class="c-btn c-btn--primary c-btn--block">پیگیری در حساب کاربری</a>
                    <a href="/" class="c-btn c-btn--outline c-btn--block">بازگشت به فروشگاه</a>
                <?php else: ?>
                    <a href="/" class="c-btn c-btn--primary c-btn--block">بازگشت به فروشگاه</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

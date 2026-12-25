<?php
$pageStylesheets = ['/assets/css/client-checkout.css'];
$pageScripts = ['/assets/js/client/checkout.js'];
$hideBottomDock = true;
require APP_ROOT . '/views/layout/header.php';

$shippingSummaryLabel = 'هزینه ارسال' . ($shippingPreview['method_name']
    ? ' (' . $shippingPreview['method_name'] . (!empty($shippingPreview['estimated_delivery']) ? ' • ' . $shippingPreview['estimated_delivery'] : '') . ')'
    : '');
$grandTotal = max(0, (float) $cart['subtotal'] - (float) $discount + (float) ($postOrderResult['total'] ?? 0) + (float) ($shippingPreview['cost'] ?? 0));
$cartCountTotal = cartCount();
$checkoutFooterHtml = '<p class="c-text-xs c-text-muted c-mt-3 c-mb-0">'
    . 'با انتخاب کارت‌به‌کارت، بعد از ثبت اطلاعات به صفحه پرداخت کارت‌به‌کارت منتقل می‌شوید؛ با انتخاب زرین‌پال، به درگاه پرداخت منتقل خواهید شد.'
    . '</p>';
?>

<div class="container c-section section c-checkout-page">
    <?php site_component('checkout_stepper', ['activeStep' => 2]); ?>

    <div class="c-checkout-head">
        <h1 class="c-checkout-head__title">تکمیل خرید</h1>
        <a href="/cart" class="c-checkout-head__back">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            <span>بازگشت به سبد خرید</span>
        </a>
    </div>

    <?php site_component('alert', ['state' => 'error', 'messages' => $errors ?? []]); ?>

    <details class="c-checkout-mobile-summary">
        <summary class="c-checkout-mobile-summary__trigger">
            <span class="c-checkout-mobile-summary__lead">
                <svg class="c-checkout-mobile-summary__chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                <span>مشاهده خلاصه سفارش (<?= toPersianDigits((string) $cartCountTotal) ?> کالا)</span>
            </span>
            <span class="c-checkout-mobile-summary__total" data-ab-grand-total-mirror><?= formatPrice($grandTotal) ?></span>
        </summary>
        <div class="c-checkout-mobile-summary__body">
            <?php
            site_component('order_summary', [
                'title' => 'خلاصه سفارش',
                'items' => $cart['items'],
                'boxes' => $cart['boxes'] ?? [],
                'giftLines' => $postOrderResult['lines'] ?? [],
                'subtotal' => $cart['subtotal'],
                'discount' => $appliedCoupon ? $discount : 0,
                'couponCode' => $appliedCoupon['code'] ?? '',
                'postOrderTotal' => $postOrderResult['total'] ?? 0,
                'shippingLabel' => $shippingSummaryLabel,
                'shippingCost' => (float) ($shippingPreview['cost'] ?? 0),
                'shippingText' => !empty($shippingPreview['is_free']) ? 'رایگان' : '',
                'grandTotal' => $grandTotal,
            ]);
            ?>
        </div>
    </details>

    <div class="c-checkout-layout">
        <form method="post" action="/checkout" id="checkoutForm" class="c-checkout-form">
            <?= csrfField() ?>

            <section class="c-checkout-section" aria-labelledby="coSecRecipient">
                <div class="c-checkout-section__head">
                    <span class="c-checkout-section__num" aria-hidden="true">۱</span>
                    <h2 class="c-checkout-section__title" id="coSecRecipient">مشخصات گیرنده</h2>
                </div>

                <div class="c-form-group">
                    <label for="coName">نام و نام‌خانوادگی</label>
                    <input class="c-form-control" id="coName" type="text" name="customer_name" autocomplete="name" value="<?= e($formData['customer_name'] ?? '') ?>" required>
                </div>

                <div class="c-form-row">
                    <div class="c-form-group">
                        <label for="coPhone">شماره موبایل</label>
                        <input class="c-form-control" id="coPhone" type="tel" name="phone" autocomplete="tel" dir="ltr" placeholder="09123456789" value="<?= e($formData['phone'] ?? '') ?>" required>
                    </div>
                    <div class="c-form-group">
                        <label for="coEmail">ایمیل (اختیاری)</label>
                        <input class="c-form-control" id="coEmail" type="email" name="email" autocomplete="email" dir="ltr" value="<?= e($formData['email'] ?? '') ?>">
                    </div>
                </div>
            </section>

            <section class="c-checkout-section" aria-labelledby="coSecAddress">
                <div class="c-checkout-section__head">
                    <span class="c-checkout-section__num" aria-hidden="true">۲</span>
                    <h2 class="c-checkout-section__title" id="coSecAddress">آدرس و هزینه ارسال</h2>
                </div>

                <div class="c-form-row">
                    <div class="c-form-group">
                        <label for="provinceInput">استان</label>
                        <?php
                        $iranProvinces = [
                            'آذربایجان شرقی', 'آذربایجان غربی', 'اردبیل', 'اصفهان', 'البرز', 'ایلام',
                            'بوشهر', 'تهران', 'چهارمحال و بختیاری', 'خراسان جنوبی', 'خراسان رضوی',
                            'خراسان شمالی', 'خوزستان', 'زنجان', 'سمنان', 'سیستان و بلوچستان', 'فارس',
                            'قزوین', 'قم', 'کردستان', 'کرمان', 'کرمانشاه', 'کهگیلویه و بویراحمد',
                            'گلستان', 'گیلان', 'لرستان', 'مازندران', 'مرکزی', 'هرمزگان', 'همدان', 'یزد',
                        ];
                        $selectedProvince = trim((string) ($formData['province'] ?? ''));
                        ?>
                        <select class="c-form-control" name="province" id="provinceInput" data-ab-shipping-estimate autocomplete="address-level1" required>
                            <option value="">-- انتخاب استان --</option>
                            <?php foreach ($iranProvinces as $prov): ?>
                                <option value="<?= e($prov) ?>" <?= $selectedProvince === $prov ? 'selected' : '' ?>><?= e($prov) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="c-form-group">
                        <label for="coCity">شهر</label>
                        <input class="c-form-control" id="coCity" type="text" name="city" autocomplete="address-level2" value="<?= e($formData['city'] ?? '') ?>" required>
                    </div>
                </div>

                <p id="shippingEstimateNote" class="c-shipping-pill<?= !empty($shippingPreview['is_free']) ? ' is-free' : '' ?>" aria-live="polite">
                    <?php if ($shippingPreview['method_name']): ?>
                        هزینه ارسال (<?= e($shippingPreview['method_name']) ?><?= !empty($shippingPreview['estimated_delivery']) ? ' • ' . e($shippingPreview['estimated_delivery']) : '' ?>): <?= $shippingPreview['is_free'] ? 'رایگان' : formatPrice($shippingPreview['cost']) ?>
                    <?php else: ?>
                        هزینه ارسال بر اساس استانی که وارد می‌کنید محاسبه می‌شود.
                    <?php endif; ?>
                </p>

                <div class="c-form-group">
                    <label for="coAddress">آدرس کامل</label>
                    <textarea class="c-form-control" id="coAddress" name="address" autocomplete="street-address" required><?= e($formData['address'] ?? '') ?></textarea>
                </div>

                <div class="c-form-row">
                    <div class="c-form-group">
                        <label for="coPostal">کد پستی (اختیاری)</label>
                        <input class="c-form-control" id="coPostal" type="text" dir="ltr" name="postal_code" autocomplete="postal-code" value="<?= e($formData['postal_code'] ?? '') ?>">
                    </div>
                    <div class="c-form-group">
                        <label for="coNotes">توضیحات سفارش (اختیاری)</label>
                        <input class="c-form-control" id="coNotes" type="text" name="notes" value="<?= e($formData['notes'] ?? '') ?>">
                    </div>
                </div>
            </section>

            <section class="c-checkout-section" aria-labelledby="coSecPayment">
                <div class="c-checkout-section__head">
                    <span class="c-checkout-section__num" aria-hidden="true">۳</span>
                    <h2 class="c-checkout-section__title" id="coSecPayment">روش پرداخت</h2>
                </div>

                <?php if ($paymentMethodsAvailable): ?>
                    <div class="payment-method-options">
                        <?php if ($zarinpalEnabled): ?>
                        <label class="payment-method-option">
                            <input type="radio" name="payment_method" value="zarinpal" checked>
                            <span class="payment-method-copy"><strong>زرین‌پال</strong><small>پرداخت آنلاین امن با کلیه کارت‌های عضو شتاب</small></span>
                        </label>
                        <?php endif; ?>
                        <?php if ($cardToCardConfigured): ?>
                        <label class="payment-method-option">
                            <input type="radio" name="payment_method" value="card_to_card" <?= !$zarinpalEnabled ? 'checked' : '' ?>>
                            <span class="payment-method-copy"><strong>کارت به کارت</strong><small>واریز به شماره کارت فروشگاه و ارسال تصویر فیش</small></span>
                        </label>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php site_component('alert', [
                        'state' => 'error',
                        'message' => 'هیچ روش پرداخت فعالی برای فروشگاه تنظیم نشده است.',
                        'class' => 'c-mb-0',
                    ]); ?>
                <?php endif; ?>
            </section>

            <label class="c-checkout-terms">
                <input type="checkbox" name="accept_terms" value="1" <?= !empty($acceptTerms) ? 'checked' : '' ?> required>
                <span><a href="/terms" target="_blank" rel="noopener">قوانین و مقررات</a> و <a href="/privacy" target="_blank" rel="noopener">حریم خصوصی</a> فروشگاه را مطالعه کرده و می‌پذیرم.</span>
            </label>

            <button type="submit" class="c-btn c-btn--primary c-btn--block c-checkout-submit-desktop" <?= !$paymentMethodsAvailable ? 'disabled' : '' ?>>ادامه و پرداخت سفارش</button>
        </form>

        <div class="c-checkout-sidebar">
            <?php
            site_component('order_summary', [
                'title' => 'خلاصه سفارش',
                'items' => $cart['items'],
                'boxes' => $cart['boxes'] ?? [],
                'giftLines' => $postOrderResult['lines'] ?? [],
                'subtotal' => $cart['subtotal'],
                'discount' => $appliedCoupon ? $discount : 0,
                'couponCode' => $appliedCoupon['code'] ?? '',
                'postOrderTotal' => $postOrderResult['total'] ?? 0,
                'shippingLabel' => $shippingSummaryLabel,
                'shippingCost' => (float) ($shippingPreview['cost'] ?? 0),
                'shippingText' => !empty($shippingPreview['is_free']) ? 'رایگان' : '',
                'grandTotal' => $grandTotal,
                'shippingRowId' => 'shippingRow',
                'shippingCostId' => 'shippingCostValue',
                'grandTotalId' => 'grandTotalValue',
                'footerHtml' => $checkoutFooterHtml,
            ]);

            site_component('enamad_badge', [
                'placement' => 'checkout',
                'variant'   => 'card',
            ]);
            ?>
        </div>
    </div>

    <div class="c-checkout-mobile-bar" aria-label="جمع کل و ادامه پرداخت">
        <div class="c-checkout-mobile-bar__meta">
            <span class="c-checkout-mobile-bar__label">مبلغ قابل پرداخت</span>
            <strong class="c-checkout-mobile-bar__total" data-ab-grand-total-mirror><?= formatPrice($grandTotal) ?></strong>
        </div>
        <button type="submit" form="checkoutForm" class="c-btn c-btn--primary c-checkout-mobile-bar__cta" <?= !$paymentMethodsAvailable ? 'disabled' : '' ?>>ادامه و پرداخت</button>
    </div>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

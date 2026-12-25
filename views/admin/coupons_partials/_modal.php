<?php
/**
 * Create / Edit Coupon Promotion Modal (views/admin/coupons_partials/_modal.php)
 * Categorized 3-section form with Live Coupon Ticket Preview.
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */
?>
<dialog class="ab-modal ab-modal--lg" id="couponModal" data-ab-modal <?= $editCoupon ? 'open' : '' ?>>
    <header class="ab-modal__header">
        <h3 class="ab-modal__title" id="couponModalTitle">
            <?= $editCoupon ? 'ویرایش کد تخفیف' : 'تعریف کد تخفیف جدید' ?>
        </h3>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-modal__close" data-ab-modal-close aria-label="بستن">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </header>

    <form method="post" action="/admin/coupons.php" id="couponForm">
        <div class="ab-modal__body">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="couponIdInput" value="<?= (int)($editCoupon['id'] ?? 0) ?>">

            <div class="ab-stack ab-stack--md">
                <!-- Live Coupon Ticket Preview -->
                <div class="ab-coupon-preview" id="couponLivePreview" aria-live="polite">
                    <div class="ab-coupon-preview__top">
                        <div class="ab-cluster ab-cluster--xs">
                            <code class="ab-coupon-ticket-code ab-num" dir="ltr" id="previewCode">
                                <?= e($editCoupon['code'] ?? 'NEW-COUPON') ?>
                            </code>
                            <span class="ab-text-sm ab-font-bold" id="previewTitle">
                                <?= e($editCoupon['title'] ?? 'پیش‌نمایش کارت تخفیف') ?>
                            </span>
                        </div>
                        <span class="ab-badge" data-tone="purple" id="previewValueBadge">تخفیف</span>
                    </div>
                    <div class="ab-coupon-preview__meta">
                        <span id="previewMinOrder">بدون حداقل سبد</span>
                        <span>•</span>
                        <span id="previewExpiry">اعتبار همیشگی</span>
                    </div>
                </div>

                <!-- Section 1: Identity -->
                <section class="ab-coupon-section">
                    <div class="ab-coupon-section__head">
                        <span class="ab-coupon-section__num">۱</span>
                        <span>هویت و کد کمپین</span>
                    </div>
                    <div class="ab-form-grid">
                        <div>
                            <label class="ab-field__label" for="couponCodeInput">کد تخفیف (انگلیسی و بزرگ) *</label>
                            <div class="ab-cluster ab-cluster--xs ab-cluster--nowrap">
                                <input class="ab-input ab-font-bold ab-num" type="text" name="code" id="couponCodeInput"
                                       dir="ltr" required value="<?= e($editCoupon['code'] ?? '') ?>"
                                       placeholder="YALDA1405">
                                <button type="button" class="ab-btn ab-btn--outline ab-btn--sm ab-nowrap" data-action="generate-random-code" title="تولید کد تصادفی">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.64 3.64-1.28-1.28a1.21 1.21 0 0 0-1.72 0L2.36 18.64a1.21 1.21 0 0 0 0 1.72l1.28 1.28a1.21 1.21 0 0 0 1.72 0L21.64 5.36a1.21 1.21 0 0 0 0-1.72Z"/><path d="m14 7 3 3"/></svg>
                                    کد رندوم
                                </button>
                            </div>
                        </div>

                        <?php
                        component('form_field', [
                            'name'  => 'title',
                            'id'    => 'couponTitleInput',
                            'label' => 'عنوان یا مناسبت کمپین (یادداشت داخلی)',
                            'value' => $editCoupon['title'] ?? '',
                            'attrs' => ['placeholder' => 'مثلاً: استوری اینستاگرام / تخفیف افتتاحیه'],
                        ]);
                        ?>
                    </div>
                </section>

                <!-- Section 2: Value & Cart Conditions -->
                <section class="ab-coupon-section">
                    <div class="ab-coupon-section__head">
                        <span class="ab-coupon-section__num">۲</span>
                        <span>ارزش تخفیف و شرایط سبد</span>
                    </div>
                    <div class="ab-form-grid">
                        <?php
                        component('form_field', [
                            'name'    => 'type',
                            'id'      => 'couponTypeSelect',
                            'label'   => 'نوع تخفیف *',
                            'type'    => 'select',
                            'value'   => $editCoupon['type'] ?? 'percent',
                            'options' => [
                                'percent'       => 'درصدی (٪)',
                                'fixed'         => 'مبلغ ثابت (تومان)',
                                'free_shipping' => 'ارسال رایگان سبد',
                            ],
                        ]);
                        ?>

                        <div id="couponValueGroup" class="ab-field">
                            <label class="ab-field__label" id="couponValueLabel" for="couponValueInput">درصد تخفیف (۱ تا ۱۰۰) *</label>
                            <input class="ab-input ab-num" type="text" inputmode="decimal" dir="ltr" name="value" id="couponValueInput"
                                   value="<?= (float)($editCoupon['value'] ?? 0) ?>" placeholder="20">
                        </div>
                    </div>

                    <div class="ab-form-grid" id="couponCapMinRow">
                        <div id="couponMaxCapGroup" class="ab-field">
                            <label class="ab-field__label" for="couponMaxDiscountInput">حداکثر سقف تخفیف (تومان)</label>
                            <input class="ab-input ab-num" type="text" inputmode="numeric" dir="ltr" name="max_discount_amount" id="couponMaxDiscountInput"
                                   value="<?= !empty($editCoupon['max_discount_amount']) ? (int)$editCoupon['max_discount_amount'] : '' ?>" placeholder="خالی برای بدون سقف" data-ab-price-input>
                        </div>

                        <?php
                        component('form_field', [
                            'name'  => 'min_order_amount',
                            'id'    => 'couponMinOrderInput',
                            'label' => 'حداقل مبلغ سبد خرید (تومان)',
                            'type'  => 'text',
                            'dir'   => 'ltr',
                            'value' => !empty($editCoupon['min_order_amount']) ? (int)$editCoupon['min_order_amount'] : '',
                            'attrs' => ['inputmode' => 'numeric', 'placeholder' => '۰ برای بدون حداقل', 'data-ab-price-input' => ''],
                        ]);
                        ?>
                    </div>
                </section>

                <!-- Section 3: Limits & Scheduling -->
                <section class="ab-coupon-section">
                    <div class="ab-coupon-section__head">
                        <span class="ab-coupon-section__num">۳</span>
                        <span>سقف مصرف و زمان‌بندی</span>
                    </div>
                    <div class="ab-form-grid">
                        <?php
                        component('form_field', [
                            'name'  => 'max_uses',
                            'id'    => 'couponMaxUsesInput',
                            'label' => 'کل دفعات استفاده مجاز',
                            'type'  => 'number',
                            'value' => $editCoupon['max_uses'] ?? '',
                            'attrs' => ['placeholder' => 'خالی برای نامحدود'],
                        ]);

                        component('form_field', [
                            'name'  => 'max_uses_per_customer',
                            'id'    => 'couponMaxPerCustomerInput',
                            'label' => 'سقف استفاده به ازای هر مشتری (موبایل)',
                            'type'  => 'number',
                            'value' => (int)($editCoupon['max_uses_per_customer'] ?? 1),
                            'attrs' => ['min' => 1, 'placeholder' => 'پیش‌فرض: ۱ بار'],
                        ]);
                        ?>
                    </div>

                    <div class="ab-form-grid">
                        <?php
                        $catOptions = ['' => 'همه دسته‌بندی‌ها (سراسری)'];
                        foreach ($categories as $cat) {
                            $catOptions[(string)$cat['id']] = $cat['name'];
                        }
                        component('form_field', [
                            'name'    => 'category_id',
                            'id'      => 'couponCategorySelect',
                            'label'   => 'محدود به دسته‌بندی خاص',
                            'type'    => 'select',
                            'value'   => (string)($editCoupon['category_id'] ?? ''),
                            'options' => $catOptions,
                        ]);

                        component('form_field', [
                            'name'  => 'expires_at',
                            'id'    => 'couponExpiresAtInput',
                            'label' => 'تاریخ انقضا (YYYY-MM-DD)',
                            'type'  => 'text',
                            'dir'   => 'ltr',
                            'value' => $editCoupon['expires_at'] ?? '',
                            'attrs' => ['placeholder' => '2027-03-20'],
                        ]);
                        ?>
                    </div>

                    <label class="ab-check">
                        <input type="checkbox" name="is_active" id="couponIsActiveInput" value="1" <?= ($editCoupon['is_active'] ?? 1) ? 'checked' : '' ?>>
                        <span class="ab-font-bold ab-text-sm">کد تخفیف فعال و آماده اعمال توسط خریداران در تسویه حساب باشد</span>
                    </label>
                </section>
            </div>
        </div>

        <footer class="ab-modal__footer">
            <button type="button" class="ab-btn ab-btn--outline" data-ab-modal-close>انصراف</button>
            <button type="submit" class="ab-btn ab-btn--primary" id="couponSubmitBtn">
                <?= $editCoupon ? 'بروزرسانی تغییرات کد' : 'ذخیره و انتشار کد تخفیف' ?>
            </button>
        </footer>
    </form>
</dialog>

<?php
/**
 * Slide-Over Smart Studio Drawer & Live Customer Cart Simulator (ABKit v2)
 * Native <dialog class="ab-drawer"> with 2-col desktop layout and tabbed mobile layout.
 */
?>
<dialog class="ab-drawer gift-studio-drawer" id="giftStudioDrawer" data-side="end" data-ab-modal>
    <header class="ab-modal__header">
        <div class="gift-drawer-head-title">
            <h3 class="ab-modal__title" id="studioTitleText">
                <?= $activeEditItem ? 'ویرایش: ' . e($activeEditItem['name']) : 'افزودن قلم هدیه یا جانبی' ?>
            </h3>
            <span class="ab-badge" id="studioModeBadge" data-tone="<?= $activeEditItem ? 'amber' : 'brand' ?>">
                <?= $activeEditItem ? 'حالت ویرایش' : 'قلم جدید' ?>
            </span>
        </div>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-modal__close" data-ab-modal-close aria-label="بستن استودیو">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </header>

    <!-- Mobile-only Drawer Section Switcher -->
    <div class="gift-drawer-tabs" role="tablist">
        <button type="button" class="gift-drawer-tab is-active" data-drawer-tab="form">مشخصات و قیمت‌گذاری</button>
        <button type="button" class="gift-drawer-tab" data-drawer-tab="preview">پیش‌نمایش سبد مشتری</button>
    </div>

    <form method="post" action="gift_items.php" enctype="multipart/form-data" id="giftStudioForm" class="ab-modal__body gift-studio-form">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="studioItemId" value="<?= (int)($activeEditItem['id'] ?? 0) ?>">
        <input type="hidden" name="sort_order" id="studioSortOrder" value="<?= (int)($activeEditItem['sort_order'] ?? 0) ?>">

        <div class="gift-studio-grid">
            <!-- Right Column: Inputs -->
            <div class="gift-studio-pane is-active" data-drawer-pane="form">
                <div class="gift-field">
                    <label class="gift-label" for="studioImageInput">
                        <span>تصویر قلم کالا</span>
                        <span class="gift-label__hint">بهینه‌سازی خودکار WebP</span>
                    </label>
                    <div class="gift-current-img-box" id="studioCurrentImgWrap" <?= empty($activeEditItem['image']) ? 'hidden' : '' ?>>
                        <img src="<?= !empty($activeEditItem['image']) ? e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $activeEditItem['image'], 320)) : '/assets/img/placeholder-sock.svg' ?>" id="studioPreviewImg" alt="پیش‌نمایش">
                        <span>تصویر فعال (برای تغییر فایل جدید انتخاب کنید)</span>
                    </div>
                    <input type="file" name="image" id="studioImageInput" accept="image/*,.heic,.heif" data-optimize-image="giftitem" data-layout="compact" data-max-dimension="1600" data-default-quality="0.99">
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" style="margin-top:6px;" data-ab-media-picker data-ab-picker-file="#studioImageInput" data-ab-picker-folder="products">انتخاب از گالری</button>
                </div>

                <div class="gift-field">
                    <label class="gift-label" for="studioNameInput">
                        <span>نام قلم / عنوان نمایشی <span class="gift-req">*</span></span>
                    </label>
                    <input type="text" name="name" id="studioNameInput" class="ab-input" placeholder="مثلاً: جعبه کادویی هاردباکس طرح رز" value="<?= e($activeEditItem['name'] ?? '') ?>" required>
                </div>

                <div class="gift-field">
                    <label class="gift-label" for="studioTaglineInput">
                        <span>معرفی کوتاه در سبد (Tagline)</span>
                        <span class="gift-label__hint">ترغیب مشتری</span>
                    </label>
                    <input type="text" name="tagline" id="studioTaglineInput" class="ab-input" placeholder="مثلاً: شامل جعبه سخت، پوشال کاغذی و روبان" value="<?= e($activeEditItem['tagline'] ?? '') ?>">
                </div>

                <div class="gift-field">
                    <label class="gift-label" for="studioBadgeInput">
                        <span>نشان بازاریابی کارت (Badge)</span>
                        <span class="gift-label__hint">اختیاری</span>
                    </label>
                    <input type="text" name="badge_text" id="studioBadgeInput" class="ab-input" placeholder="مثلاً: محبوب‌ترین، پیشنهاد ویژه" value="<?= e($activeEditItem['badge_text'] ?? '') ?>">
                    <div class="gift-quick-chips">
                        <button type="button" class="gift-qchip" data-badge-chip="محبوب‌ترین">محبوب‌ترین</button>
                        <button type="button" class="gift-qchip" data-badge-chip="پیشنهاد ویژه">پیشنهاد ویژه</button>
                        <button type="button" class="gift-qchip" data-badge-chip="بسته‌بندی کادو">بسته‌بندی کادو</button>
                        <button type="button" class="gift-qchip" data-badge-chip="ارزش خرید بالا">ارزش خرید بالا</button>
                        <button type="button" class="gift-qchip is-clear" data-badge-chip="">حذف نشان</button>
                    </div>
                </div>

                <div class="gift-field">
                    <span class="gift-label">نقش‌ها و دسترسی‌های قلم <span class="gift-req">*</span></span>
                    <div class="gift-role-cards">
                        <label class="gift-role-card">
                            <input type="checkbox" name="is_giftable" id="studioIsGiftable" <?= (!$activeEditItem || !empty($activeEditItem['is_giftable'])) ? 'checked' : '' ?>>
                            <div>
                                <strong>قابل اهدای رایگان توسط مدیر</strong>
                                <span>در صفحه جزئیات سفارش به سفارش اضافه می‌شود.</span>
                            </div>
                        </label>
                        <label class="gift-role-card">
                            <input type="checkbox" name="is_post_orderable" id="studioIsPostOrderable" <?= (!empty($activeEditItem['is_post_orderable'])) ? 'checked' : '' ?>>
                            <div>
                                <strong>پیشنهاد فروش مکمل در سبد خرید</strong>
                                <span>در سبد خرید به عنوان محصول افزایشی به خریدار نمایش داده می‌شود.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="gift-form-row-2">
                    <div class="gift-field">
                        <label class="gift-label" for="studioCostPrice">بهای تمام‌شده (تومان) <span class="gift-req">*</span></label>
                        <input type="text" inputmode="numeric" dir="ltr" name="cost_price" id="studioCostPrice" class="ab-input" placeholder="12,000" value="<?= e((string)($activeEditItem['cost_price'] ?? '')) ?>" data-ab-price-input required>
                    </div>
                    <div class="gift-field" id="studioPostOrderPriceGroup">
                        <label class="gift-label" for="studioPostOrderPrice">قیمت فروش در سبد (تومان)</label>
                        <input type="text" inputmode="numeric" dir="ltr" name="post_order_price" id="studioPostOrderPrice" class="ab-input" placeholder="25,000" value="<?= e((string)($activeEditItem['post_order_price'] ?? '')) ?>" data-ab-price-input>
                    </div>
                </div>

                <div class="gift-form-row-2">
                    <div class="gift-field" id="studioMinCartGroup">
                        <label class="gift-label" for="studioMinCartTotal">حداقل سبد خرید (تومان)</label>
                        <input type="text" inputmode="numeric" dir="ltr" name="min_cart_total" id="studioMinCartTotal" class="ab-input" placeholder="0 = همه سبدها" value="<?= !empty($activeEditItem['min_cart_total']) ? e((string)$activeEditItem['min_cart_total']) : '' ?>" data-ab-price-input>
                    </div>
                    <div class="gift-field">
                        <label class="gift-label" for="studioStock">موجودی انبار <span class="gift-req">*</span></label>
                        <input type="number" name="stock" id="studioStock" class="ab-input" min="0" value="<?= e((string)($activeEditItem['stock'] ?? 0)) ?>" required>
                    </div>
                </div>

                <label class="gift-active-toggle">
                    <input type="checkbox" name="is_active" id="studioIsActive" <?= (!$activeEditItem || !empty($activeEditItem['is_active'])) ? 'checked' : '' ?>>
                    <span>قلم فعال باشد و در چرخه نمایش قرار گیرد</span>
                </label>
            </div>

            <!-- Left Column: Live Margin Gauge + Customer Cart Simulator -->
            <div class="gift-studio-pane gift-studio-side" data-drawer-pane="preview">
                <div class="gift-margin-box" id="studioMarginBox">
                    <div class="gift-margin-box__row">
                        <div>
                            <span class="gift-margin-box__label">سود ناخالص هر واحد</span>
                            <strong class="gift-margin-box__val" id="studioUnitProfit">—</strong>
                        </div>
                        <div class="text-left">
                            <span class="gift-margin-box__label">حاشیه سود</span>
                            <span class="gift-margin-pill" id="studioMarginPercent">—</span>
                        </div>
                    </div>
                    <div class="gift-margin-track">
                        <div class="gift-margin-track__fill" id="studioMarginBar" style="width:0%"></div>
                    </div>
                </div>

                <div class="gift-sim-box" id="customerSimulationSection">
                    <div class="gift-sim-box__head">
                        <span>پیش‌نمایش زنده در سبد مشتری</span>
                        <div class="gift-sim-states" role="group" aria-label="تست وضعیت کارت">
                            <button type="button" class="gift-sim-state is-active" data-sim-state="normal">عادی</button>
                            <button type="button" class="gift-sim-state" data-sim-state="threshold">شرط سبد</button>
                            <button type="button" class="gift-sim-state" data-sim-state="out">ناموجود</button>
                        </div>
                    </div>

                    <div class="gift-sim-canvas">
                        <div class="sim-cart-card" id="simCartCard">
                            <span class="sim-card-badge" id="simBadge" hidden>پیشنهاد ویژه</span>
                            <div class="sim-card-thumb">
                                <img src="/assets/img/placeholder-sock.svg" id="simThumb" alt="پیش‌نمایش">
                            </div>
                            <div class="sim-card-body">
                                <div class="sim-card-title" id="simTitle">عنوان قلم کالا</div>
                                <div class="sim-card-tagline" id="simTagline">معرفی کوتاه قلم در سبد خرید</div>
                                <div class="sim-card-condition" id="simCondition" hidden></div>
                                <div class="sim-card-price" id="simPrice">۲۵,۰۰۰ تومان</div>
                                <div class="sim-card-btn" id="simActionBtn">+ افزودن به سبد</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <footer class="ab-modal__footer gift-studio-footer">
        <button type="button" class="ab-btn ab-btn--ghost" data-ab-modal-close>انصراف</button>
        <button type="submit" form="giftStudioForm" class="ab-btn ab-btn--primary" id="studioSubmitBtn">
            <span id="studioSubmitText"><?= $activeEditItem ? 'ذخیره تغییرات قلم' : 'ثبت قلم جدید' ?></span>
        </button>
    </footer>
</dialog>

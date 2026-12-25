<?php
/**
 * Create / Edit Box Template Modal with Dynamic Slot Builder (views/admin/boxes_partials/_modal.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */
$ed = $editTemplate ?? [];
$edMode = (string)($ed['pricing_mode'] ?? 'sum');
?>
<dialog class="ab-modal ab-modal--lg" id="boxModal" data-ab-modal <?= $editTemplate ? 'open' : '' ?>>
    <header class="ab-modal__header">
        <h3 class="ab-modal__title" id="boxModalTitle">
            <?= $editTemplate ? 'ویرایش قالب باکس' : 'تعریف قالب باکس جدید' ?>
        </h3>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-modal__close" data-ab-modal-close aria-label="بستن">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </header>

    <form method="post" action="/admin/boxes.php" id="boxTemplateForm">
        <div class="ab-modal__body">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_template">
            <input type="hidden" name="id" id="boxIdInput" value="<?= (int)($ed['id'] ?? 0) ?>">

            <div class="ab-stack ab-stack--md">
                <!-- Section 1: Identity & Capacity -->
                <section class="ab-boxes-section">
                    <div class="ab-boxes-section__head">
                        <span class="ab-boxes-section__num">۱</span>
                        <span>مشخصات پایه و ظرفیت باکس</span>
                    </div>

                    <div class="ab-form-grid">
                        <div class="ab-field">
                            <label class="ab-field__label" for="boxTitleInput">عنوان باکس *</label>
                            <input class="ab-input" type="text" name="title" id="boxTitleInput" required
                                   value="<?= e((string)($ed['title'] ?? '')) ?>" placeholder="مثلاً: باکس هدیه ۴تایی کلاسیک">
                        </div>

                        <div class="ab-field">
                            <label class="ab-field__label" for="boxSlugInput">نامک (Slug انگلیسی)</label>
                            <input class="ab-input ab-num" type="text" name="slug" id="boxSlugInput" dir="ltr"
                                   value="<?= e((string)($ed['slug'] ?? '')) ?>" placeholder="classic-4-pack">
                        </div>

                        <div class="ab-field">
                            <label class="ab-field__label" for="boxSubtitleInput">زیرعنوان کوتاه</label>
                            <input class="ab-input" type="text" name="subtitle" id="boxSubtitleInput"
                                   value="<?= e((string)($ed['subtitle'] ?? '')) ?>" placeholder="۴ جفت جوراب به انتخاب خودتان">
                        </div>

                        <div class="ab-field">
                            <label class="ab-field__label" for="boxBadgeInput">نشانک (Badge)</label>
                            <input class="ab-input" type="text" name="badge_text" id="boxBadgeInput"
                                   value="<?= e((string)($ed['badge_text'] ?? '')) ?>" placeholder="ارسال رایگان / پرفروش">
                        </div>

                        <div class="ab-field">
                            <label class="ab-field__label" for="boxSlotCountInput">تعداد اسلات (۲ تا ۱۲) *</label>
                            <input class="ab-input ab-num" type="number" name="slot_count" id="boxSlotCountInput"
                                   min="1" max="12" required value="<?= (int)($ed['slot_count'] ?? 4) ?>">
                        </div>

                        <div class="ab-field">
                            <label class="ab-field__label" for="boxSortOrderInput">ترتیب نمایش</label>
                            <input class="ab-input ab-num" type="number" name="sort_order" id="boxSortOrderInput"
                                   value="<?= (int)($ed['sort_order'] ?? 0) ?>">
                        </div>
                    </div>

                    <div class="ab-boxes-toggles">
                        <label class="ab-check">
                            <input type="checkbox" name="allow_repeats" id="boxAllowRepeatsInput" value="1"
                                   <?= (!isset($ed['allow_repeats']) || !empty($ed['allow_repeats'])) ? 'checked' : '' ?>>
                            <span>امکان انتخاب چندباره یک جوراب در اسلات‌ها</span>
                        </label>
                        <label class="ab-check">
                            <input type="checkbox" name="allow_gift_note" id="boxAllowGiftNoteInput" value="1"
                                   <?= (!isset($ed['allow_gift_note']) || !empty($ed['allow_gift_note'])) ? 'checked' : '' ?>>
                            <span>فعال‌بودن یادداشت هدیه</span>
                        </label>
                        <label class="ab-check">
                            <input type="checkbox" name="is_active" id="boxIsActiveInput" value="1"
                                   <?= (!isset($ed['is_active']) || !empty($ed['is_active'])) ? 'checked' : '' ?>>
                            <span>قالب فعال باشد</span>
                        </label>
                    </div>
                </section>

                <!-- Section 2: Pricing & Gift Wrap -->
                <section class="ab-boxes-section">
                    <div class="ab-boxes-section__head">
                        <span class="ab-boxes-section__num">۲</span>
                        <span>مدل قیمت‌گذاری و بسته‌بندی هدیه</span>
                    </div>

                    <div class="ab-form-grid">
                        <div class="ab-field">
                            <label class="ab-field__label" for="boxPricingModeSelect">مدل قیمت‌گذاری *</label>
                            <select class="ab-select" name="pricing_mode" id="boxPricingModeSelect">
                                <option value="sum" <?= $edMode === 'sum' ? 'selected' : '' ?>>جمع قیمت جوراب‌های انتخابی</option>
                                <option value="percent_discount" <?= $edMode === 'percent_discount' ? 'selected' : '' ?>>تخفیف درصدی روی جمع</option>
                                <option value="fixed_discount" <?= $edMode === 'fixed_discount' ? 'selected' : '' ?>>تخفیف مبلغ ثابت (تومان)</option>
                                <option value="fixed" <?= $edMode === 'fixed' ? 'selected' : '' ?>>قیمت ثابت کل باکس (تومان)</option>
                            </select>
                        </div>

                        <div class="ab-field <?= $edMode === 'sum' ? 'ab-is-hidden' : '' ?>" id="boxPricingValueGroup">
                            <label class="ab-field__label" for="boxPricingValueInput" id="boxPricingValueLabel">مقدار قیمت / تخفیف</label>
                            <input class="ab-input ab-num" type="number" min="0" name="pricing_value" id="boxPricingValueInput"
                                   value="<?= (int)($ed['pricing_value'] ?? 0) ?>">
                        </div>

                        <div class="ab-field">
                            <label class="ab-field__label" for="boxGiftWrapPriceInput">هزینه کادوپیچی اختصاصی (تومان)</label>
                            <input class="ab-input ab-num" type="number" min="0" name="gift_wrap_price" id="boxGiftWrapPriceInput"
                                   value="<?= (int)($ed['gift_wrap_price'] ?? 0) ?>">
                            <span class="ab-field__hint">عدد ۰ به معنای رایگان یا بدون هزینه اضافه است.</span>
                        </div>
                    </div>
                </section>

                <!-- Section 3: Dynamic Slot Builder -->
                <section class="ab-boxes-section">
                    <div class="ab-boxes-section__head">
                        <span class="ab-boxes-section__num">۳</span>
                        <span>پیکربندی اسلات‌های باکس</span>
                    </div>
                    <div class="ab-boxes-slots-list" id="boxSlotsContainer"></div>
                </section>
            </div>
        </div>

        <footer class="ab-modal__footer">
            <button type="button" class="ab-btn ab-btn--ghost" data-ab-modal-close>انصراف</button>
            <button type="submit" class="ab-btn ab-btn--primary">ذخیره قالب باکس</button>
        </footer>
    </form>
</dialog>

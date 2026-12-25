<?php
/**
 * Global Free-Shipping Threshold Settings Card (views/admin/boxes_partials/_shipping_rules.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */
ob_start();
?>
<form method="post" action="/admin/boxes.php" class="ab-boxes-shipping-form">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_settings">

    <div class="ab-boxes-shipping-grid">
        <div class="ab-field">
            <label class="ab-field__label" for="freeShippingMinItems">حداقل تعداد جفت جوراب برای ارسال رایگان</label>
            <input class="ab-input ab-num" type="number" min="1" max="20" name="box_free_shipping_min_items"
                   id="freeShippingMinItems" value="<?= (int)$freeShippingMinItems ?>" required>
            <span class="ab-field__hint">تعداد کل جفت جوراب‌های سبد (تکی + اسلات‌های باکس) برای فعال‌شدن ارسال رایگان خودکار.</span>
        </div>

        <label class="ab-boxes-switch-card">
            <input type="checkbox" name="box_free_shipping_bar_enabled" value="1" <?= $freeShippingBarEnabled ? 'checked' : '' ?>>
            <span class="ab-boxes-switch-card__text">
                <strong>نمایش نوار پیشرفت ارسال رایگان در فروشگاه</strong>
                <small>نشان‌دادن تعداد جفت باقی‌مانده تا ارسال رایگان در سبد خرید و باکس‌ساز</small>
            </span>
        </label>

        <div class="ab-boxes-shipping-actions">
            <button type="submit" class="ab-btn ab-btn--primary">ذخیره تنظیمات ارسال رایگان</button>
        </div>
    </div>
</form>
<?php
$shippingContent = ob_get_clean();

component('card', [
    'title'    => 'تنظیمات ارسال رایگان بر اساس تعداد جفت',
    'subtitle' => 'مشوق سبد خرید و نوار پیشرفت ارسال رایگان مشتریان',
    'icon'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17h4V5H2v12h3m11 0h2l3-3v-4h-5v7Z"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
    'content'  => $shippingContent,
]);

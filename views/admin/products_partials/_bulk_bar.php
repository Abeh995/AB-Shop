<?php
/**
 * Floating Bulk Action Bar for Products Catalog (views/admin/products_partials/_bulk_bar.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */
?>
<div class="prod-bulk-bar" id="prodBulkBar" role="region" aria-label="عملیات گروهی کالاها">
    <div class="prod-bulk-head">
        <span class="prod-bulk-count" id="prodBulkCount">۰ کالا انتخاب شد</span>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm prod-bulk-close" id="bulkCancel" title="لغو انتخاب" aria-label="لغو انتخاب">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>
    <div class="prod-bulk-btns">
        <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost" id="bulkActivate">فعال‌سازی</button>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost" id="bulkDeactivate">غیرفعال‌سازی</button>
        <div class="prod-bulk-cat">
            <select id="bulkCategorySelect" class="ab-select ab-select--sm prod-bulk-select" aria-label="انتخاب دسته‌بندی مقصد">
                <option value="">انتقال به دسته...</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--secondary" id="bulkCategory">انتقال</button>
        </div>
        <div class="prod-bulk-brand">
            <input type="text" id="bulkBrandInput" list="bulkBrandDatalist" class="ab-input ab-input--sm prod-bulk-brand-input" placeholder="ثبت یا اصلاح برند..." aria-label="نام برند گروهی" autocomplete="off">
            <datalist id="bulkBrandDatalist">
                <?php foreach ($brands ?? [] as $b): ?>
                    <option value="<?= e($b) ?>"></option>
                <?php endforeach; ?>
            </datalist>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--secondary" id="bulkBrand">ثبت برند</button>
        </div>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" id="bulkDelete">حذف گروهی</button>
    </div>
</div>

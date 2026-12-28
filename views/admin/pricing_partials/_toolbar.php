<?php
/**
 * Instant Client-Side Filter & Quick-Select Toolbar Partial
 */
?>
<div class="ab-card pricing-toolbar-card">
    <div class="pricing-filters-row">
        <div class="pricing-search-wrap">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="search" id="pricingSearchInput" class="ab-input pricing-search-input"
                   placeholder="جست‌وجوی آنی نام یا SKU..." aria-label="جست‌وجوی نام یا SKU کالا" autocomplete="off">
        </div>

        <select id="pricingCategoryFilter" class="ab-select pricing-filter-select" aria-label="فیلتر دسته‌بندی">
            <option value="">همه دسته‌ها</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>">
                    <?= str_repeat('— ', (int) ($cat['depth'] ?? 0)) . e($cat['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select id="pricingBrandFilter" class="ab-select pricing-filter-select" aria-label="فیلتر برند">
            <option value="">همه برندها</option>
            <?php foreach ($brands as $b): ?>
                <option value="<?= e($b) ?>"><?= e($b) ?></option>
            <?php endforeach; ?>
        </select>

        <select id="pricingCostFilter" class="ab-select pricing-filter-select" aria-label="فیلتر وضعیت بهای خرید">
            <option value="">وضعیت بهای خرید</option>
            <option value="has_cost">دارای بهای خرید</option>
            <option value="missing">فاقد بهای خرید</option>
        </select>

        <select id="pricingStockFilter" class="ab-select pricing-filter-select" aria-label="فیلتر وضعیت موجودی">
            <option value="">همه موجودی‌ها</option>
            <option value="in_stock">فقط موجود</option>
            <option value="out_of_stock">ناموجود</option>
        </select>

        <select id="pricingDiscountFilter" class="ab-select pricing-filter-select" aria-label="فیلتر وضعیت تخفیف">
            <option value="">همه تخفیف‌ها</option>
            <option value="has_discount">دارای تخفیف</option>
            <option value="no_discount">بدون تخفیف</option>
        </select>

        <select id="pricingSortSelect" class="ab-select pricing-filter-select" aria-label="مرتب‌سازی محصولات">
            <option value="name_asc">مرتب‌سازی: نام (الفبا)</option>
            <option value="price_desc">بیشترین قیمت</option>
            <option value="price_asc">کمترین قیمت</option>
            <option value="margin_asc">کمترین حاشیه سود</option>
            <option value="margin_desc">بیشترین حاشیه سود</option>
        </select>
    </div>

    <div class="pricing-presets-row">
        <div class="pricing-preset-chips">
            <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost pricing-preset-chip" id="presetSelectAll">
                انتخاب همه (<span id="visibleCatalogCount"><?= toPersianDigits((string) count($products)) ?></span>)
            </button>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost pricing-preset-chip" id="presetSelectNoCost">
                بدون بهای خرید
            </button>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost pricing-preset-chip" id="presetClearSelection">
                پاکسازی انتخاب‌ها
            </button>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost pricing-preset-chip" id="presetResetFilters" hidden>
                حذف فیلترها
            </button>
        </div>

        <div class="pricing-selection-pill" id="selectionCounterBadge">
            ۰ کالا انتخاب‌شده
        </div>
    </div>
</div>

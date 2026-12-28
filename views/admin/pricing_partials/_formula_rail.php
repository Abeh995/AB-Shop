<?php
/**
 * Formula Workbench Partial
 * Desktop: Sticky Compact Rail (fits inside 900px viewport).
 * Mobile: Slide-up Bottom-Sheet + Floating Dock above bottom-nav.
 */
?>
<!-- Mobile Bottom-Sheet Backdrop -->
<div class="pricing-sheet-backdrop" id="pricingSheetBackdrop" hidden></div>

<!-- Formula Rail (Desktop) / Bottom-Sheet (Mobile) -->
<aside class="ab-card pricing-formula-rail" id="pricingFormulaSheet" aria-label="موتور فرمول‌ساز قیمت">
    <div class="pricing-rail-head">
        <div class="pricing-rail-head__title">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            <h3>موتور فرمول‌ساز قیمت</h3>
        </div>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm pricing-sheet-close" id="pricingSheetCloseBtn" aria-label="بستن پنل فرمول">&times;</button>
    </div>

    <div class="pricing-rail-body">
        <!-- 1. Target Field -->
        <div class="pricing-field-group">
            <span class="pricing-field-label">قیمت هدف جهت تغییر</span>
            <div class="pricing-segmented">
                <button type="button" class="pricing-target-btn is-active" data-target="sale_price">قیمت فروش</button>
                <button type="button" class="pricing-target-btn" data-target="cost_price">بهای تمام‌شده</button>
                <button type="button" class="pricing-target-btn" data-target="discount_price">فروش ویژه</button>
            </div>
        </div>

        <!-- 2. Method -->
        <div class="pricing-field-group">
            <span class="pricing-field-label">روش محاسبه</span>
            <div class="pricing-method-grid">
                <button type="button" class="pricing-method-btn is-active" data-method="percentage">درصدی (٪)</button>
                <button type="button" class="pricing-method-btn" data-method="fixed_amount">مبلغ ثابت</button>
                <button type="button" class="pricing-method-btn" data-method="direct_value">نرخ مستقیم</button>
                <button type="button" class="pricing-method-btn" data-method="clear_discount" id="pricingClearDiscountBtn" hidden>پاک کردن تخفیف</button>
            </div>
        </div>

        <!-- 3. Value Input & Balanced 2x3 Quick Chips -->
        <div class="pricing-field-group" id="pricingValueGroup">
            <label for="pricingValueInput" class="pricing-field-label">
                <span>مقدار عددی تغییر</span>
                <span class="pricing-field-hint">اعداد منفی مجاز است</span>
            </label>
            <div class="pricing-input-group">
                <input type="text" id="pricingValueInput" class="ab-input pricing-val-input" inputmode="decimal" placeholder="10" value="10">
                <span class="pricing-input-suffix" id="pricingUnitLabel">٪</span>
            </div>

            <div class="pricing-quick-chips">
                <button type="button" class="pricing-chip" data-val="+5%">+۵٪</button>
                <button type="button" class="pricing-chip is-active" data-val="+10%">+۱۰٪</button>
                <button type="button" class="pricing-chip" data-val="+15%">+۱۵٪</button>
                <button type="button" class="pricing-chip" data-val="+20%">+۲۰٪</button>
                <button type="button" class="pricing-chip" data-val="+25%">+۲۵٪</button>
                <button type="button" class="pricing-chip is-neg" data-val="-10%">-۱۰٪</button>
            </div>
        </div>

        <!-- 4. Smart Rounding & Variants -->
        <div class="pricing-field-group" id="pricingRoundingGroup">
            <label for="pricingRoundingSelect" class="pricing-field-label">گرد کردن هوشمند</label>
            <select id="pricingRoundingSelect" class="ab-select">
                <option value="0">بدون گرد کردن (محاسبه دقیق)</option>
                <option value="1000">رند به ۱,۰۰۰ تومان</option>
                <option value="2000">رند به ۲,۰۰۰ تومان</option>
                <option value="5000">رند به ۵,۰۰۰ تومان</option>
                <option value="10000">رند به ۱۰,۰۰۰ تومان</option>
                <option value="custom">گام سفارشی...</option>
            </select>
            <div id="pricingCustomRoundingWrap" hidden>
                <input type="text" id="pricingCustomRoundingInput" class="ab-input" inputmode="numeric" placeholder="مبلغ گام (تومان)" aria-label="مبلغ گام گرد کردن سفارشی">
            </div>
        </div>

        <label class="pricing-checkbox-row" id="pricingApplyVariantsRow">
            <input type="checkbox" id="pricingApplyVariants" checked>
            <span>اعمال همزمان روی قیمت تنوع‌ها</span>
        </label>

        <div class="pricing-field-group">
            <label for="pricingReasonInput" class="pricing-field-label">دلیل ثبت در تاریخچه</label>
            <input type="text" id="pricingReasonInput" class="ab-input" placeholder="مثلاً: تغییر نرخ تولیدکننده">
        </div>

        <!-- 5. Live Financial Impact & Margin Health Bar -->
        <div class="pricing-impact-box">
            <div class="pricing-impact-row">
                <span>کالاهای انتخابی:</span>
                <strong id="impactSelectedCount" class="ab-num">۰ کالا</strong>
            </div>
            <div class="pricing-impact-row">
                <span>میانگین تغییر قیمت:</span>
                <strong id="impactAvgDelta" class="ab-num">۰ تومان</strong>
            </div>
            <div class="pricing-health-bar" aria-label="نوار سلامت حاشیه سود">
                <div class="pricing-health-bar__fill" id="pricingHealthFill"></div>
            </div>
            <div class="pricing-impact-alert" id="impactAlertBox" hidden>
                <span>هشدار: <strong id="impactAlertCount">۰</strong> کالا با حاشیه سود منفی مواجه می‌شوند!</span>
            </div>
        </div>

        <button type="button" id="openPricingModalBtn" class="ab-btn ab-btn--primary pricing-apply-btn" disabled>
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
            بازبینی و تایید نهایی
        </button>
    </div>
</aside>

<!-- Mobile Floating Dock (above bottom-nav, < 1024px) -->
<div class="pricing-mobile-dock" id="pricingMobileDock">
    <button type="button" class="pricing-dock-formula-btn" id="pricingOpenSheetBtn">
        <span class="pricing-dock-count ab-num" id="dockSelectedCount">۰ کالا</span>
        <span class="pricing-dock-formula ab-num" id="dockFormulaSummary">+۱۰٪</span>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="18 15 12 9 6 15"/></svg>
    </button>
    <button type="button" class="ab-btn ab-btn--primary pricing-dock-submit" id="dockSubmitBtn" disabled>
        تایید نهایی
    </button>
</div>

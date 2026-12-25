<?php
/**
 * Bulk Pricing Workstation View (ABKit v2)
 * Pure presentation: 0 SQL, 0 $_POST, 0 inline JS.
 * Dual-Viewport: Desktop Sticky Formula Rail + Diff Matrix / Mobile Cards + Bottom-Sheet.
 */
require APP_ROOT . '/views/admin/layout/header.php';
?>

<main class="ab-page pricing-workspace">

    <?php
    component('page_header', [
        'title'       => $pageTitle ?? 'تغییر قیمت گروهی',
        'subtitle'    => 'فرمول‌ساز هوشمند قیمت، پیش‌نمایش لحظه‌ای حاشیه سود و بازگردانی امن عملیات',
        'icon'        => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
        'breadcrumbs' => [
            ['label' => 'داشبورد', 'url' => 'index.php'],
            ['label' => 'محصولات', 'url' => 'products.php'],
            ['label' => 'تغییر قیمت گروهی'],
        ],
    ]);

    component('nav_tabs', [
        'activeTab' => $activeTab,
        'class'     => 'pricing-tabs-nav',
        'ariaLabel' => 'بخش‌های تغییر قیمت گروهی',
        'tabs'      => [
            [
                'tab'   => 'workstation',
                'label' => 'عملیات قیمت‌گذاری',
                'url'   => 'pricing.php',
                'badge' => toPersianDigits((string) count($products)),
            ],
            [
                'tab'   => 'history',
                'label' => 'تاریخچه عملیات‌ها',
                'url'   => 'pricing.php?tab=history',
                'badge' => toPersianDigits((string) count($recentOps)),
            ],
        ],
    ]);
    ?>

    <?php require __DIR__ . '/pricing_partials/_kpis.php'; ?>

    <?php if ($activeTab === 'history'): ?>
        <?php require __DIR__ . '/pricing_partials/_history_tab.php'; ?>
    <?php else: ?>
        <div class="pricing-workstation">
            <section class="pricing-catalog-col" aria-label="کاتالوگ و ماتریس قیمت">
                <?php require __DIR__ . '/pricing_partials/_toolbar.php'; ?>
                <?php require __DIR__ . '/pricing_partials/_matrix.php'; ?>
            </section>

            <?php require __DIR__ . '/pricing_partials/_formula_rail.php'; ?>
        </div>
    <?php endif; ?>

</main>

<!-- Hidden Form for Safe Bulk Apply POST -->
<form id="bulkPricingForm" method="post" action="pricing.php" hidden>
    <?= csrfField() ?>
    <input type="hidden" name="action" value="apply">
    <input type="hidden" name="field" id="formField" value="sale_price">
    <input type="hidden" name="method" id="formMethod" value="percentage">
    <input type="hidden" name="value" id="formValue" value="0">
    <input type="hidden" name="rounding_step" id="formRoundingStep" value="0">
    <input type="hidden" name="apply_to_variants" id="formApplyVariants" value="1">
    <input type="hidden" name="allow_negative_margin" id="formAllowNegative" value="0">
    <input type="hidden" name="reason" id="formReason" value="">
    <input type="hidden" name="overrides_json" id="formOverridesJson" value="{}">
    <div id="hiddenProductIdsContainer"></div>
</form>

<?php require __DIR__ . '/pricing_partials/_modals.php'; ?>

<script src="<?= e(asset('/assets/js/admin-pricing.js')) ?>" defer></script>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>

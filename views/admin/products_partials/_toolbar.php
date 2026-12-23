<?php
/**
 * Control Toolbar & Filter Panel for Products Catalog (views/admin/products_partials/_toolbar.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */

$tabParams = $_GET;
unset($tabParams['status'], $tabParams['page']);
$qStr = !empty($tabParams) ? '&' . http_build_query($tabParams) : '';
$isFiltered = $search !== '' || $categoryId > 0 || $tagId > 0 || $sort !== 'newest' || $status !== 'all' || $perPage !== 20;
$activeFilterCount = ($categoryId > 0 ? 1 : 0) + ($tagId > 0 ? 1 : 0) + ($sort !== 'newest' ? 1 : 0) + ($perPage !== 20 ? 1 : 0);
?>
<div class="ab-stack ab-stack--sm prod-toolbar-wrap">

    <!-- 1. Status Filter Chips Row + View Switcher -->
    <div class="ab-toolbar prod-chips-toolbar">
        <div class="ab-toolbar__lead prod-chips-scroll">
            <div class="ab-cluster ab-cluster--xs ab-cluster--nowrap prod-chips-list">
                <a href="products.php?status=all<?= e($qStr) ?>" 
                   class="ab-chip <?= $status === 'all' ? 'is-active' : '' ?>"
                   aria-pressed="<?= $status === 'all' ? 'true' : 'false' ?>">
                    <span>همه محصولات</span>
                    <span class="ab-badge ab-badge--sm ab-num"><?= toPersianDigits((string)($stats['total_products'] ?? 0)) ?></span>
                </a>
                <a href="products.php?status=active<?= e($qStr) ?>" 
                   class="ab-chip <?= $status === 'active' ? 'is-active' : '' ?>"
                   aria-pressed="<?= $status === 'active' ? 'true' : 'false' ?>"
                   data-tone="emerald">
                    <span class="ab-badge-dot"></span>
                    <span>فعال</span>
                    <span class="ab-badge ab-badge--sm ab-num"><?= toPersianDigits((string)($stats['active_products'] ?? 0)) ?></span>
                </a>
                <a href="products.php?status=featured<?= e($qStr) ?>" 
                   class="ab-chip <?= $status === 'featured' ? 'is-active' : '' ?>"
                   aria-pressed="<?= $status === 'featured' ? 'true' : 'false' ?>"
                   data-tone="amber">
                    <span>پیشنهاد ویژه</span>
                    <span class="ab-badge ab-badge--sm ab-num"><?= toPersianDigits((string)($stats['featured_products'] ?? 0)) ?></span>
                </a>
                <a href="products.php?status=low_stock<?= e($qStr) ?>" 
                   class="ab-chip <?= $status === 'low_stock' ? 'is-active' : '' ?>"
                   aria-pressed="<?= $status === 'low_stock' ? 'true' : 'false' ?>"
                   data-tone="amber">
                    <span>رو به اتمام</span>
                    <span class="ab-badge ab-badge--sm ab-num"><?= toPersianDigits((string)($stats['low_stock_count'] ?? 0)) ?></span>
                </a>
                <a href="products.php?status=out_of_stock<?= e($qStr) ?>" 
                   class="ab-chip <?= $status === 'out_of_stock' ? 'is-active' : '' ?>"
                   aria-pressed="<?= $status === 'out_of_stock' ? 'true' : 'false' ?>"
                   data-tone="rose">
                    <span>ناموجود</span>
                    <span class="ab-badge ab-badge--sm ab-num"><?= toPersianDigits((string)($stats['out_of_stock_count'] ?? 0)) ?></span>
                </a>
                <a href="products.php?status=discounted<?= e($qStr) ?>" 
                   class="ab-chip <?= $status === 'discounted' ? 'is-active' : '' ?>"
                   aria-pressed="<?= $status === 'discounted' ? 'true' : 'false' ?>"
                   data-tone="purple">
                    <span>دارای تخفیف</span>
                    <span class="ab-badge ab-badge--sm ab-num"><?= toPersianDigits((string)($stats['discounted_products'] ?? 0)) ?></span>
                </a>
            </div>
        </div>

        <div class="ab-toolbar__actions prod-view-switcher-wrap">
            <div class="prod-view-toggle" id="prodViewToggle" role="group" aria-label="نحوه نمایش کاتالوگ">
                <button type="button" class="prod-view-btn is-active" data-view-mode="table" aria-pressed="true" title="نمای جدولی">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                    <span>جدول</span>
                </button>
                <button type="button" class="prod-view-btn" data-view-mode="grid" aria-pressed="false" title="نمای گرید بصری">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                    <span>گرید</span>
                </button>
            </div>
        </div>
    </div>

    <!-- 2. Form Filters Row -->
    <form method="get" action="products.php" id="prodFilterForm" class="ab-toolbar prod-filter-form">
        <input type="hidden" name="status" value="<?= e($status) ?>">

        <div class="ab-toolbar__lead prod-filter-lead">
            <div class="prod-search-row">
                <!-- Search Input -->
                <div class="ab-toolbar__search prod-search-box">
                    <input class="ab-input" type="search" name="q" id="prodSearchInput"
                           placeholder="جستجوی نام، SKU یا دسته..."
                           value="<?= e($search) ?>" autocomplete="off"
                           data-ab-filter-target="#productsTable">
                    <kbd class="prod-kbd-hint" aria-hidden="true" title="کلید میانبر جستجو">/</kbd>
                </div>

                <!-- Mobile Filter Drawer Toggle -->
                <button type="button" class="ab-btn ab-btn--secondary prod-mobile-filters-trigger" id="prodFilterToggle" aria-expanded="false" aria-controls="prodFiltersPanel">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                    <span>فیلترها</span>
                    <?php if ($activeFilterCount > 0): ?>
                        <span class="ab-badge ab-badge--sm ab-num" data-tone="purple"><?= toPersianDigits((string)$activeFilterCount) ?></span>
                    <?php endif; ?>
                </button>
            </div>

            <!-- Filters Group (Always visible on desktop, collapsible panel on mobile) -->
            <div class="ab-toolbar__filters prod-filters-panel" id="prodFiltersPanel">
                <div class="prod-filters-panel__head">
                    <span class="ab-text-xs ab-font-bold">فیلترها و مرتب‌سازی</span>
                    <button type="button" class="ab-btn ab-btn--xs ab-btn--ghost" id="prodFilterClose">بستن ✕</button>
                </div>
                <!-- Category Select -->
                <select class="ab-select ab-select--sm" name="category_id" aria-label="فیلتر دسته‌بندی" data-auto-submit="true">
                    <option value="">همه دسته‌بندی‌ها</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= ($categoryId === (int)$c['id']) ? 'selected' : '' ?>>
                            <?= $c['depth'] > 0 ? str_repeat('— ', $c['depth']) : '' ?><?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- Tag Select -->
                <select class="ab-select ab-select--sm" name="tag_id" aria-label="فیلتر برچسب" data-auto-submit="true">
                    <option value="">همه برچسب‌ها</option>
                    <?php foreach ($allTags as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= ($tagId === (int)$t['id']) ? 'selected' : '' ?>>
                            <?= e($t['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <?php if (!empty($brands)): ?>
                <!-- Brand Select -->
                <select class="ab-select ab-select--sm" name="brand" aria-label="فیلتر برند" data-auto-submit="true">
                    <option value="">همه برندها</option>
                    <?php foreach ($brands as $b): ?>
                        <option value="<?= e($b) ?>" <?= (($brand ?? '') === $b) ? 'selected' : '' ?>>
                            <?= e($b) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>

                <!-- Sort Select -->
                <select class="ab-select ab-select--sm" name="sort" aria-label="ترتیب نمایش" data-auto-submit="true">
                    <option value="newest" <?= ($sort === 'newest') ? 'selected' : '' ?>>جدیدترین</option>
                    <option value="oldest" <?= ($sort === 'oldest') ? 'selected' : '' ?>>قدیمی‌ترین</option>
                    <option value="price_asc" <?= ($sort === 'price_asc') ? 'selected' : '' ?>>ارزان‌ترین</option>
                    <option value="price_desc" <?= ($sort === 'price_desc') ? 'selected' : '' ?>>گران‌ترین</option>
                    <option value="stock_desc" <?= ($sort === 'stock_desc') ? 'selected' : '' ?>>بیشترین موجودی</option>
                    <option value="stock_asc" <?= ($sort === 'stock_asc') ? 'selected' : '' ?>>کمترین موجودی</option>
                    <option value="name_asc" <?= ($sort === 'name_asc') ? 'selected' : '' ?>>نام کالا (الفبا)</option>
                </select>

                <!-- Per Page Select -->
                <select class="ab-select ab-select--sm" name="per_page" aria-label="تعداد در هر صفحه" data-auto-submit="true">
                    <option value="20" <?= ($perPage === 20) ? 'selected' : '' ?>>۲۰ در صفحه</option>
                    <option value="50" <?= ($perPage === 50) ? 'selected' : '' ?>>۵۰ در صفحه</option>
                    <option value="100" <?= ($perPage === 100) ? 'selected' : '' ?>>۱۰۰ در صفحه</option>
                </select>

                <?php if ($isFiltered): ?>
                    <a href="products.php" class="ab-btn ab-btn--sm ab-btn--ghost prod-clear-filters" title="حذف تمام فیلترها">✕ پاک‌سازی فیلترها</a>
                <?php endif; ?>
            </div>
        </div>

        <noscript>
            <div class="ab-toolbar__actions">
                <button class="ab-btn ab-btn--sm ab-btn--secondary" type="submit">اعمال فیلتر</button>
            </div>
        </noscript>
    </form>

    <!-- 3. Active Tag Filter Banner -->
    <?php if ($tagId > 0 && !empty($activeTag)): ?>
        <?php
        $removeTagParams = $_GET;
        unset($removeTagParams['tag_id'], $removeTagParams['page']);
        $removeTagUrl = 'products.php' . (!empty($removeTagParams) ? '?' . http_build_query($removeTagParams) : '');
        ?>
        <div class="ab-alert" data-state="info">
            <div class="ab-cluster ab-cluster--between">
                <span class="ab-cluster ab-cluster--xs">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"/><circle cx="7" cy="7" r="1.5" fill="currentColor"/></svg>
                    <span>فیلتر برچسب فعال: <strong><?= e($activeTag['name']) ?></strong></span>
                </span>
                <a href="<?= e($removeTagUrl) ?>" class="ab-btn ab-btn--sm ab-btn--ghost" title="حذف فیلتر برچسب">✕ حذف فیلتر</a>
            </div>
        </div>
    <?php endif; ?>

</div>

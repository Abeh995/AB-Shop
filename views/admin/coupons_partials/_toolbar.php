<?php
/**
 * Filter toolbar for Coupons Workstation (views/admin/coupons_partials/_toolbar.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */
$currentStatus = $filters['status'] ?? 'all';
$currentType   = $filters['type'] ?? 'all';
$currentSort   = $filters['sort'] ?? 'newest';
$searchQuery   = $filters['q'] ?? '';

$buildFilterUrl = static function (string $status) use ($searchQuery, $currentType, $currentSort): string {
    $query = ['status' => $status];
    if ($searchQuery !== '') $query['q'] = $searchQuery;
    if ($currentType !== 'all') $query['type'] = $currentType;
    if ($currentSort !== 'newest') $query['sort'] = $currentSort;
    return '/admin/coupons.php?' . http_build_query($query);
};
?>
<div class="ab-coupons-toolbar">
    <!-- Status Filter Chips (Horizontal scrollable on mobile) -->
    <div class="ab-coupons-chips" role="navigation" aria-label="فیلتر وضعیت کدهای تخفیف">
        <a href="<?= e($buildFilterUrl('all')) ?>"
           class="ab-chip <?= $currentStatus === 'all' ? 'is-active' : '' ?>"
           aria-pressed="<?= $currentStatus === 'all' ? 'true' : 'false' ?>">
            همه
        </a>
        <a href="<?= e($buildFilterUrl('active')) ?>"
           class="ab-chip <?= $currentStatus === 'active' ? 'is-active' : '' ?>"
           aria-pressed="<?= $currentStatus === 'active' ? 'true' : 'false' ?>"
           data-tone="emerald">
            <span class="ab-badge-dot"></span>
            فعال
        </a>
        <a href="<?= e($buildFilterUrl('expired')) ?>"
           class="ab-chip <?= $currentStatus === 'expired' ? 'is-active' : '' ?>"
           aria-pressed="<?= $currentStatus === 'expired' ? 'true' : 'false' ?>"
           data-tone="amber">
            منقضی‌شده
        </a>
        <a href="<?= e($buildFilterUrl('exhausted')) ?>"
           class="ab-chip <?= $currentStatus === 'exhausted' ? 'is-active' : '' ?>"
           aria-pressed="<?= $currentStatus === 'exhausted' ? 'true' : 'false' ?>">
            تکمیل ظرفیت
        </a>
        <a href="<?= e($buildFilterUrl('inactive')) ?>"
           class="ab-chip <?= $currentStatus === 'inactive' ? 'is-active' : '' ?>"
           aria-pressed="<?= $currentStatus === 'inactive' ? 'true' : 'false' ?>"
           data-tone="rose">
            غیرفعال
        </a>
    </div>

    <!-- Search, Type Filter & Sort Controls -->
    <form method="get" action="/admin/coupons.php" class="ab-coupons-controls" id="couponsFilterForm">
        <input type="hidden" name="status" value="<?= e($currentStatus) ?>">

        <div class="ab-coupons-controls__search">
            <input type="search" name="q" value="<?= e($searchQuery) ?>"
                   placeholder="جستجوی کد یا عنوان..."
                   class="ab-input" autocomplete="off"
                   data-coupon-live-search>
        </div>

        <select name="type" class="ab-select" aria-label="فیلتر نوع تخفیف" data-auto-submit>
            <option value="all" <?= $currentType === 'all' ? 'selected' : '' ?>>همه انواع</option>
            <option value="percent" <?= $currentType === 'percent' ? 'selected' : '' ?>>درصدی (٪)</option>
            <option value="fixed" <?= $currentType === 'fixed' ? 'selected' : '' ?>>مبلغ ثابت</option>
            <option value="free_shipping" <?= $currentType === 'free_shipping' ? 'selected' : '' ?>>ارسال رایگان</option>
        </select>

        <select name="sort" class="ab-select" aria-label="مرتب‌سازی" data-auto-submit>
            <option value="newest" <?= $currentSort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
            <option value="most_used" <?= $currentSort === 'most_used' ? 'selected' : '' ?>>پرمصرف‌ترین</option>
            <option value="highest_value" <?= $currentSort === 'highest_value' ? 'selected' : '' ?>>بیشترین ارزش</option>
            <option value="expiring_soon" <?= $currentSort === 'expiring_soon' ? 'selected' : '' ?>>نزدیک‌ترین انقضا</option>
        </select>
    </form>
</div>

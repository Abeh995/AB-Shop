<?php
/**
 * Dual-Viewport Coupons Presentation (views/admin/coupons_partials/_table.php)
 * Desktop: High-density data table | Mobile: Full-detail Coupon Ticket Cards
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */

$copyIconSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>';

$renderTypeBadge = static function (array $c): string {
    $type = $c['type'] ?? 'percent';
    if ($type === 'free_shipping') {
        return '<span class="ab-badge" data-tone="sky">'
            . '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 17h4V5H2v12h3m11 0h2l3-3v-4h-5v7Z"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>'
            . ' ارسال رایگان</span>';
    }
    if ($type === 'percent') {
        return '<span class="ab-badge" data-tone="purple">' . toPersianDigits((string)(float)$c['value']) . '٪ تخفیف</span>';
    }
    return '<span class="ab-badge" data-tone="emerald">' . formatPrice($c['value']) . '</span>';
};

$renderStatusBadge = static function (array $c): string {
    $isExpired = !empty($c['expires_at']) && strtotime($c['expires_at']) < strtotime('today');
    $isLimitReached = $c['max_uses'] !== null && (int)$c['used_count'] >= (int)$c['max_uses'];

    if (!$c['is_active']) {
        return render_component('badge', ['text' => 'غیرفعال', 'state' => 'danger']);
    }
    if ($isExpired) {
        return render_component('badge', ['text' => 'منقضی', 'state' => 'warning']);
    }
    if ($isLimitReached) {
        return render_component('badge', ['text' => 'تکمیل ظرفیت', 'state' => 'muted']);
    }
    return render_component('badge', ['text' => 'فعال', 'state' => 'success', 'dot' => true]);
};

$renderExpiryCountdown = static function (array $c): string {
    if (empty($c['expires_at'])) {
        return '<span class="ab-text-muted ab-text-sm">همیشگی</span>';
    }
    $todayTs = strtotime('today');
    $expTs = strtotime((string)$c['expires_at']);
    $daysDiff = (int)floor(($expTs - $todayTs) / 86400);
    $shamsi = appDateTime($c['expires_at'], 'shamsi');

    if ($daysDiff < 0) {
        return '<div class="ab-stack ab-stack--xs">'
            . '<div class="ab-text-danger ab-font-bold ab-text-sm ab-num">' . $shamsi . '</div>'
            . '<span class="ab-badge" data-state="danger">' . toPersianDigits((string)abs($daysDiff)) . ' روز پیش منقضی شد</span>'
            . '</div>';
    }
    if ($daysDiff === 0) {
        return '<div class="ab-stack ab-stack--xs">'
            . '<div class="ab-text-sm ab-font-bold ab-num">' . $shamsi . '</div>'
            . '<span class="ab-badge" data-state="warning">آخرین مهلت امروز</span>'
            . '</div>';
    }
    $countdownBadge = $daysDiff <= 7
        ? '<span class="ab-badge" data-state="warning">' . toPersianDigits((string)$daysDiff) . ' روز مانده</span>'
        : '<div class="ab-text-xs ab-text-muted ab-num">' . toPersianDigits((string)$daysDiff) . ' روز مانده</div>';

    return '<div class="ab-stack ab-stack--xs">'
        . '<div class="ab-text-sm ab-font-bold ab-num">' . $shamsi . '</div>'
        . $countdownBadge
        . '</div>';
};

$encodeCouponPayload = static function (array $c): string {
    return e(json_encode([
        'id'                    => (int)$c['id'],
        'code'                  => (string)$c['code'],
        'title'                 => (string)($c['title'] ?? ''),
        'type'                  => (string)($c['type'] ?? 'percent'),
        'value'                 => (float)($c['value'] ?? 0),
        'min_order_amount'      => !empty($c['min_order_amount']) ? (int)$c['min_order_amount'] : '',
        'max_discount_amount'   => !empty($c['max_discount_amount']) ? (int)$c['max_discount_amount'] : '',
        'max_uses'              => $c['max_uses'] !== null ? (int)$c['max_uses'] : '',
        'max_uses_per_customer' => (int)($c['max_uses_per_customer'] ?? 1),
        'category_id'           => !empty($c['category_id']) ? (string)$c['category_id'] : '',
        'expires_at'            => (string)($c['expires_at'] ?? ''),
        'is_active'             => (int)($c['is_active'] ?? 1),
    ], JSON_UNESCAPED_UNICODE));
};
?>

<!-- Desktop High-Density Table View -->
<div class="ab-coupon-desktop-view">
<?php
component('data_table', [
    'id'        => 'couponsTable',
    'mode'      => 'scroll',
    'columns'   => [
        ['key' => 'code_title', 'label' => 'کد و عنوان تخفیف',        'priority' => 1],
        ['key' => 'type_value', 'label' => 'نوع و ارزش',             'priority' => 1],
        ['key' => 'conditions', 'label' => 'شرایط سبد',              'priority' => 1],
        ['key' => 'usage',      'label' => 'میزان مصرف و سقف کاربر', 'priority' => 1],
        ['key' => 'expiry',     'label' => 'مهلت اعتبار (شمسی)',     'priority' => 1],
        ['key' => 'status',     'label' => 'وضعیت',                  'priority' => 1, 'align' => 'center'],
        ['key' => 'actions',    'label' => 'عملیات',                 'priority' => 1, 'type' => 'actions', 'align' => 'end'],
    ],
    'rows'      => $coupons,
    'row_attrs' => fn($c) => [
        'data-id'     => $c['id'],
        'data-search' => mb_strtolower($c['code'] . ' ' . ($c['title'] ?? '') . ' ' . ($c['category_name'] ?? '')),
    ],
    'cell'      => [
        'code_title' => function ($c) use ($copyIconSvg) {
            $codeHtml = '<div class="ab-cluster ab-cluster--xs">'
                . '<code class="ab-coupon-ticket-code ab-num" dir="ltr">' . e($c['code']) . '</code>'
                . '<button type="button" class="ab-icon-btn ab-icon-btn--sm ab-copy-btn" title="کپی کردن کد" data-copy-code="' . e($c['code']) . '" aria-label="کپی کد">'
                . $copyIconSvg
                . '</button>'
                . '</div>';

            $titleHtml = !empty($c['title'])
                ? '<div class="ab-text-xs ab-font-bold">' . e($c['title']) . '</div>'
                : '';

            $catHtml = !empty($c['category_name'])
                ? '<div class="ab-cluster ab-cluster--xs"><span class="ab-badge" data-tone="purple">دسته: ' . e($c['category_name']) . '</span></div>'
                : '';

            return '<div class="ab-stack ab-stack--xs">' . $codeHtml . $titleHtml . $catHtml . '</div>';
        },

        'type_value' => $renderTypeBadge,

        'conditions' => function ($c) {
            $type = $c['type'] ?? 'percent';
            $minOrder = (!empty($c['min_order_amount']) && (float)$c['min_order_amount'] > 0)
                ? 'حداقل: ' . formatPrice($c['min_order_amount'])
                : '<span class="ab-text-muted">بدون حداقل</span>';

            $maxCap = ($type === 'percent' && !empty($c['max_discount_amount']) && (float)$c['max_discount_amount'] > 0)
                ? '<div class="ab-text-xs ab-text-muted">سقف: ' . formatPrice($c['max_discount_amount']) . '</div>'
                : '';

            return '<div class="ab-stack ab-stack--xs"><div class="ab-text-sm ab-font-bold">' . $minOrder . '</div>' . $maxCap . '</div>';
        },

        'usage' => function ($c) {
            $maxUses = $c['max_uses'] !== null ? (int)$c['max_uses'] : null;
            $usedCount = (int)$c['used_count'];
            $usagePercent = !empty($maxUses) ? min(100, round(($usedCount / $maxUses) * 100)) : null;

            $countText = toPersianDigits((string)$usedCount) . ($maxUses ? ' از ' . toPersianDigits((string)$maxUses) . ' بار' : ' بار (نامحدود)');

            $progressHtml = '';
            if ($usagePercent !== null) {
                $tone = $usagePercent >= 100 ? 'rose' : ($usagePercent >= 80 ? 'amber' : 'purple');
                $progressHtml = render_component('progress', [
                    'value' => (float)$usagePercent,
                    'tone'  => $tone,
                    'class' => 'ab-progress-wrap--compact',
                ]);
            }

            $perCustomerText = '<div class="ab-text-xs ab-text-muted">سقف هر کاربر: '
                . toPersianDigits((string)($c['max_uses_per_customer'] ?? 1))
                . ' بار</div>';

            return '<div class="ab-stack ab-stack--xs"><div class="ab-text-sm ab-font-bold ab-num">' . $countText . '</div>' . $progressHtml . $perCustomerText . '</div>';
        },

        'expiry' => $renderExpiryCountdown,

        'status' => function ($c) use ($renderStatusBadge) {
            return '<div data-coupon-status-wrap="' . (int)$c['id'] . '">' . $renderStatusBadge($c) . '</div>';
        },

        'actions' => function ($c) use ($encodeCouponPayload) {
            $id = (int)$c['id'];
            $isActive = (int)($c['is_active'] ?? 0) === 1;
            $statsBtn = '<button type="button" class="ab-icon-btn ab-icon-btn--sm" title="عملکرد مالی و آمار سفارشات" data-coupon-stats data-id="' . $id . '" data-code="' . e($c['code']) . '" aria-label="آمار عملکرد">'
                . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>'
                . '</button>';

            $editBtn = '<button type="button" class="ab-icon-btn ab-icon-btn--sm" title="ویرایش کد تخفیف" data-edit-coupon data-coupon="' . $encodeCouponPayload($c) . '" aria-label="ویرایش">'
                . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>'
                . '</button>';

            $toggleBtn = '<button type="button" class="ab-icon-btn ab-icon-btn--sm" data-toggle-coupon data-id="' . $id . '" data-active="' . ($isActive ? '1' : '0') . '" title="' . ($isActive ? 'تعلیق و غیرفعال‌سازی' : 'فعال‌سازی مجدد') . '" aria-label="تغییر وضعیت">'
                . ($isActive
                    ? '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>'
                    : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>')
                . '</button>';

            $deleteBtn = '<form method="post" action="/admin/coupons.php" onsubmit="return confirm(\'آیا از حذف این کد تخفیف اطمینان دارید؟\');" class="ab-inline-form">'
                . csrfField()
                . '<input type="hidden" name="action" value="delete">'
                . '<input type="hidden" name="id" value="' . $id . '">'
                . '<button type="submit" class="ab-icon-btn ab-icon-btn--sm ab-btn--danger" title="حذف کد تخفیف" aria-label="حذف">'
                . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>'
                . '</button>'
                . '</form>';

            return '<div class="ab-cluster ab-cluster--xs ab-cluster--end">' . $statsBtn . $editBtn . $toggleBtn . $deleteBtn . '</div>';
        },
    ],
    'empty'       => [
        'title'   => 'هیچ کد تخفیفی با این مشخصات یافت نشد',
        'message' => 'می‌توانید فیلترها را ریست کنید یا کد تخفیف جدیدی ایجاد نمایید.',
    ],
    'sticky_head' => true,
]);
?>
</div>

<!-- Mobile Dedicated Coupon Ticket Cards View -->
<div class="ab-coupon-mobile-view" id="couponsMobileList">
    <?php if (empty($coupons)): ?>
        <?php component('empty_state', [
            'title'   => 'هیچ کد تخفیفی با این مشخصات یافت نشد',
            'message' => 'می‌توانید فیلترها را ریست کنید یا کد تخفیف جدیدی ایجاد نمایید.',
        ]); ?>
    <?php else: ?>
        <?php foreach ($coupons as $c): ?>
            <?php
            $id = (int)$c['id'];
            $isActive = (int)($c['is_active'] ?? 0) === 1;
            $type = $c['type'] ?? 'percent';
            $maxUses = $c['max_uses'] !== null ? (int)$c['max_uses'] : null;
            $usedCount = (int)$c['used_count'];
            $usagePercent = !empty($maxUses) ? min(100, round(($usedCount / $maxUses) * 100)) : null;
            $minOrder = (!empty($c['min_order_amount']) && (float)$c['min_order_amount'] > 0)
                ? formatPrice($c['min_order_amount'])
                : 'بدون حداقل';
            $maxCapText = ($type === 'percent' && !empty($c['max_discount_amount']) && (float)$c['max_discount_amount'] > 0)
                ? ' (سقف ' . formatPrice($c['max_discount_amount']) . ')'
                : '';
            $searchAttr = mb_strtolower($c['code'] . ' ' . ($c['title'] ?? '') . ' ' . ($c['category_name'] ?? ''));
            ?>
            <article class="ab-coupon-card <?= $isActive ? '' : 'is-inactive' ?>" data-id="<?= $id ?>" data-search="<?= e($searchAttr) ?>">
                <header class="ab-coupon-card__head">
                    <div class="ab-cluster ab-cluster--xs">
                        <code class="ab-coupon-ticket-code ab-num" dir="ltr"><?= e($c['code']) ?></code>
                        <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-copy-btn" data-copy-code="<?= e($c['code']) ?>" aria-label="کپی کد">
                            <?= $copyIconSvg ?>
                        </button>
                    </div>
                    <div data-coupon-status-wrap="<?= $id ?>">
                        <?= $renderStatusBadge($c) ?>
                    </div>
                </header>

                <div class="ab-coupon-card__body">
                    <div class="ab-coupon-card__title-row">
                        <div class="ab-stack ab-stack--xs">
                            <div class="ab-text-sm ab-font-bold">
                                <?= !empty($c['title']) ? e($c['title']) : 'بدون عنوان کمپین' ?>
                            </div>
                            <?php if (!empty($c['category_name'])): ?>
                                <span class="ab-badge" data-tone="purple">دسته: <?= e($c['category_name']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?= $renderTypeBadge($c) ?>
                    </div>

                    <div class="ab-coupon-card__grid">
                        <div class="ab-coupon-card__meta">
                            <span class="ab-coupon-card__meta-label">شرایط سبد خرید</span>
                            <span class="ab-coupon-card__meta-val"><?= $minOrder . $maxCapText ?></span>
                        </div>
                        <div class="ab-coupon-card__meta">
                            <span class="ab-coupon-card__meta-label">مهلت اعتبار</span>
                            <div class="ab-coupon-card__meta-val"><?= $renderExpiryCountdown($c) ?></div>
                        </div>
                        <div class="ab-coupon-card__usage">
                            <div class="ab-cluster ab-cluster--between">
                                <span class="ab-coupon-card__meta-label">مصرف کل</span>
                                <span class="ab-text-xs ab-font-bold">
                                    <?= toPersianDigits((string)$usedCount) . ($maxUses ? ' از ' . toPersianDigits((string)$maxUses) : ' (نامحدود)') ?>
                                    — هر کاربر <?= toPersianDigits((string)($c['max_uses_per_customer'] ?? 1)) ?> بار
                                </span>
                            </div>
                            <?php if ($usagePercent !== null): ?>
                                <?php $tone = $usagePercent >= 100 ? 'rose' : ($usagePercent >= 80 ? 'amber' : 'purple'); ?>
                                <?= render_component('progress', ['value' => (float)$usagePercent, 'tone' => $tone, 'class' => 'ab-progress-wrap--compact']) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <footer class="ab-coupon-card__actions">
                    <button type="button" class="ab-coupon-card__action-btn" data-coupon-stats data-id="<?= $id ?>" data-code="<?= e($c['code']) ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
                        <span>آمار</span>
                    </button>
                    <button type="button" class="ab-coupon-card__action-btn" data-edit-coupon data-coupon="<?= $encodeCouponPayload($c) ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                        <span>ویرایش</span>
                    </button>
                    <button type="button" class="ab-coupon-card__action-btn" data-toggle-coupon data-id="<?= $id ?>" data-active="<?= $isActive ? '1' : '0' ?>">
                        <?php if ($isActive): ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
                            <span>تعلیق</span>
                        <?php else: ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>
                            <span>فعال‌سازی</span>
                        <?php endif; ?>
                    </button>
                    <form method="post" action="/admin/coupons.php" onsubmit="return confirm('آیا از حذف این کد تخفیف اطمینان دارید؟');" class="ab-coupon-card__delete-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button type="submit" class="ab-coupon-card__action-btn ab-coupon-card__action-btn--danger">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                            <span>حذف</span>
                        </button>
                    </form>
                </footer>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

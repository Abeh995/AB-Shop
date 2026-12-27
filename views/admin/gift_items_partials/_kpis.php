<?php
/**
 * Bento KPI Stats Grid for Admin Gift Items & Cart Add-ons Workstation (ABKit v2)
 * Responsive: 4-col on desktop, 2x2 on mobile.
 *
 * @var array $metrics
 */

$stockSub = ($metrics['low_stock_count'] > 0)
    ? '<span class="gift-kpi-alert">' . toPersianDigits((string)$metrics['low_stock_count']) . ' قلم رو به اتمام</span>'
    : '<span class="gift-kpi-ok">موجودی ' . toPersianDigits((string)$metrics['total_items']) . ' قلم تکمیل</span>';
?>
<section class="ab-kpi-grid gift-kpi-grid">
    <?php
    // 1. Post-Order Revenue & Gross Profit
    component('kpi_card', [
        'title' => 'درآمد فروش در سبد',
        'value' => formatPrice($metrics['lifetime_post_order_revenue']),
        'sub'   => '<span class="gift-kpi-pill">سود: ' . formatPrice($metrics['lifetime_post_order_net_profit']) . '</span> <span>' . toPersianDigits((string)$metrics['lifetime_sold_units']) . ' فروش</span>',
        'tone'  => 'purple',
        'href'  => 'gift_items.php?role=post_orderable',
        'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>',
    ]);

    // 2. Cart Attach Rate (Take Rate)
    component('kpi_card', [
        'title' => 'نرخ نفوذ در سبد',
        'value' => toPersianDigits((string)$metrics['attach_rate_percent']) . '٪',
        'unit'  => 'از سفارشات',
        'sub'   => '<div class="gift-mini-bar"><div class="gift-mini-bar__fill" style="width:' . min(100, max(4, (float)$metrics['attach_rate_percent'])) . '%"></div></div> <span>' . toPersianDigits((string)$metrics['post_order_orders_count']) . ' سفارش</span>',
        'tone'  => 'blue',
        'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/></svg>',
    ]);

    // 3. Inventory Valuation & Low Stock Alert
    component('kpi_card', [
        'title' => 'ارزش موجودی ملزومات',
        'value' => formatPrice($metrics['total_inventory_valuation']),
        'sub'   => $stockSub,
        'tone'  => 'amber',
        'href'  => 'gift_items.php?role=low_stock',
        'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    ]);

    // 4. Top Performer Hero Card
    if (!empty($metrics['top_performer'])) {
        $top = $metrics['top_performer'];
        $topImg = !empty($top['image']) ? mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $top['image'], 320) : '/assets/img/placeholder-sock.svg';
        $topSub = '<div class="gift-kpi-hero">'
            . '<img src="' . e($topImg) . '" alt="' . e($top['name']) . '" class="gift-kpi-hero__img">'
            . '<div class="gift-kpi-hero__meta">'
            . '<div class="gift-kpi-hero__name" title="' . e($top['name']) . '">' . e($top['name']) . '</div>'
            . '<div class="gift-kpi-hero__stats">' . toPersianDigits((string)$top['sold_qty']) . ' فروش • ' . formatPrice($top['net_profit']) . ' سود</div>'
            . '</div></div>';

        component('kpi_card', [
            'title' => 'پرفروش‌ترین جانبی',
            'value' => '',
            'sub'   => $topSub,
            'tone'  => 'emerald',
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
        ]);
    } else {
        component('kpi_card', [
            'title' => 'پرفروش‌ترین جانبی',
            'value' => 'بدون فروش',
            'sub'   => 'پس از اولین سفارش مکمل فعال می‌شود',
            'tone'  => 'emerald',
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
        ]);
    }
    ?>
</section>

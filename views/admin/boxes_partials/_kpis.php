<?php
/**
 * Bento KPI summary cards for Box Builder Workstation (views/admin/boxes_partials/_kpis.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */
?>
<section class="ab-kpi-grid ab-boxes-kpis">
    <?php
    component('kpi_card', [
        'title' => 'قالب‌های فعال باکس',
        'value' => toPersianDigits((string)$kpis['active_templates']) . ' / ' . toPersianDigits((string)$kpis['total_templates']),
        'sub'   => 'قالب‌های آماده نمایش در فروشگاه',
        'tone'  => 'purple',
        'icon'  => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
    ]);

    component('kpi_card', [
        'title' => 'تعداد باکس‌های فروخته‌شده',
        'value' => toPersianDigits((string)$kpis['total_box_orders']),
        'sub'   => 'سفارش‌های غیرلغوشده',
        'tone'  => 'emerald',
        'icon'  => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>',
    ]);

    component('kpi_card', [
        'title' => 'درآمد کل باکس‌ها',
        'value' => formatPrice($kpis['total_box_revenue']),
        'sub'   => 'مجموع فروش باکس‌های سفارشی',
        'tone'  => 'sky',
        'icon'  => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
    ]);

    component('kpi_card', [
        'title' => 'آستانه ارسال رایگان',
        'value' => toPersianDigits((string)$freeShippingMinItems) . ' جفت',
        'sub'   => $freeShippingBarEnabled ? 'نوار پیشرفت در فروشگاه فعال است' : 'نوار پیشرفت غیرفعال است',
        'tone'  => $freeShippingBarEnabled ? 'brand' : 'amber',
        'icon'  => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17h4V5H2v12h3m11 0h2l3-3v-4h-5v7Z"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
    ]);
    ?>
</section>

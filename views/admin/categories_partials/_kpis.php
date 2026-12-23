<?php
/**
 * Categories Bento KPI Grid Partial (views/admin/categories_partials/_kpis.php)
 * Pure presentation: 0 SQL, 0 $_POST.
 */

$kpiCards = [
    [
        'title' => 'مجموع دسته‌بندی‌ها',
        'value' => toPersianDigits((string) $stats['total']),
        'unit'  => 'دسته کالا',
        'sub'   => toPersianDigits((string) $stats['root_count']) . ' اصلی • ' . toPersianDigits((string) $stats['sub_count']) . ' زیردسته',
        'tone'  => 'sky',
        'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
    ],
    [
        'id'    => 'kpiActiveCategories',
        'title' => 'دسته‌های فعال',
        'value' => toPersianDigits((string) $stats['active_count']),
        'unit'  => 'منتشرشده',
        'sub'   => 'نمایش در منو و ویترین',
        'tone'  => 'emerald',
        'class' => 'is-clickable',
        'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>',
    ],
    [
        'id'    => 'kpiEmptyCategories',
        'title' => 'دسته‌های خالی',
        'value' => toPersianDigits((string) $stats['empty_count']),
        'unit'  => 'بدون کالا',
        'sub'   => $stats['empty_count'] > 0 ? 'کلیک جهت فیلتر خالی‌ها' : 'همه دسته‌ها دارای کالا',
        'tone'  => 'amber',
        'class' => 'is-clickable',
        'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
    ],
    [
        'title'       => 'پرمخاطب‌ترین دسته',
        'value'       => $stats['top_category']['name'],
        'value_class' => 'cat-kpi-top-name',
        'sub'         => toPersianDigits((string) $stats['top_category']['count']) . ' قلم کالای متصل',
        'tone'        => 'purple',
        'icon'        => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>',
    ],
];

component('kpi_grid', [
    'id'    => 'catKpiGrid',
    'class' => 'cat-kpi-grid',
    'cards' => $kpiCards,
]);

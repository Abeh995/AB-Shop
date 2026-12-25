<?php
/**
 * Bulk Pricing KPI Strip Partial (ABKit v2)
 */
$marginTone = ($metrics['avg_margin_percentage'] ?? 0) > 0 ? 'emerald' : 'rose';

component('kpi_grid', [
    'cols'  => 4,
    'class' => 'pricing-kpi-grid',
    'cards' => [
        [
            'title' => 'تعداد کالاهای فعال',
            'value' => toPersianDigits((string) ($metrics['total_products'] ?? 0)),
            'unit'  => 'کالا',
            'sub'   => 'کاتالوگ فروشگاه',
            'tone'  => 'brand',
            'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>',
        ],
        [
            'title' => 'میانگین قیمت فروش',
            'value' => toPersianDigits(number_format((int) ($metrics['avg_sale_price'] ?? 0))),
            'unit'  => 'تومان',
            'sub'   => 'نرخ جاری فروش',
            'tone'  => 'purple',
            'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><line x1="12" y1="6" x2="12" y2="8"/><line x1="12" y1="16" x2="12" y2="18"/></svg>',
        ],
        [
            'title' => 'میانگین بهای خرید',
            'value' => toPersianDigits(number_format((int) ($metrics['avg_cost_price'] ?? 0))),
            'unit'  => 'تومان',
            'sub'   => 'دارای قیمت خرید',
            'tone'  => 'amber',
            'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>',
        ],
        [
            'title' => 'حاشیه سود میانگین',
            'value' => toPersianDigits((string) ($metrics['avg_margin_percentage'] ?? 0)) . '٪',
            'sub'   => toPersianDigits((string) ($metrics['missing_cost_count'] ?? 0)) . ' کالا بدون قیمت خرید',
            'tone'  => $marginTone,
            'icon'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>',
        ],
    ],
]);

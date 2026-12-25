<?php
/**
 * Box Templates Data Table (views/admin/boxes_partials/_table.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */

$renderPricingBadge = static function (array $tpl): string {
    $mode = (string)($tpl['pricing_mode'] ?? 'sum');
    $val = (int)($tpl['pricing_value'] ?? 0);

    if ($mode === 'fixed') {
        return '<span class="ab-badge" data-tone="emerald">قیمت ثابت: ' . formatPrice($val) . '</span>';
    }
    if ($mode === 'percent_discount') {
        return '<span class="ab-badge" data-tone="purple">' . toPersianDigits((string)$val) . '٪ تخفیف روی جمع</span>';
    }
    if ($mode === 'fixed_discount') {
        return '<span class="ab-badge" data-tone="sky">' . formatPrice($val) . ' تخفیف</span>';
    }
    return '<span class="ab-badge" data-tone="brand">جمع قیمت اقلام</span>';
};

$encodeBoxPayload = static function (array $tpl): string {
    return e(json_encode([
        'id'              => (int)$tpl['id'],
        'title'           => (string)($tpl['title'] ?? ''),
        'slug'            => (string)($tpl['slug'] ?? ''),
        'subtitle'        => (string)($tpl['subtitle'] ?? ''),
        'description'     => (string)($tpl['description'] ?? ''),
        'badge_text'      => (string)($tpl['badge_text'] ?? ''),
        'slot_count'      => (int)($tpl['slot_count'] ?? 4),
        'pricing_mode'    => (string)($tpl['pricing_mode'] ?? 'sum'),
        'pricing_value'   => (int)($tpl['pricing_value'] ?? 0),
        'gift_wrap_price' => (int)($tpl['gift_wrap_price'] ?? 0),
        'allow_gift_note' => (int)($tpl['allow_gift_note'] ?? 1),
        'allow_repeats'   => (int)($tpl['allow_repeats'] ?? 1),
        'is_active'       => (int)($tpl['is_active'] ?? 1),
        'sort_order'      => (int)($tpl['sort_order'] ?? 0),
        'slots'           => array_map(static fn($s) => [
            'slot_index'         => (int)$s['slot_index'],
            'label'              => (string)($s['label'] ?? ''),
            'rule_type'          => (string)($s['rule_type'] ?? 'any'),
            'rule_value'         => (string)($s['rule_value'] ?? ''),
            'is_locked'          => (int)($s['is_locked'] ?? 0),
            'default_product_id' => !empty($s['default_product_id']) ? (int)$s['default_product_id'] : '',
            'default_variant_id' => !empty($s['default_variant_id']) ? (int)$s['default_variant_id'] : '',
        ], $tpl['slots'] ?? []),
    ], JSON_UNESCAPED_UNICODE));
};

if (empty($templates)) {
    component('empty_state', [
        'title'   => 'هنوز قالب باکسی تعریف نشده است',
        'message' => 'اولین قالب باکس جوراب را بسازید تا مشتریان بتوانند پک اختصاصی خود را بچینند.',
        'action'  => [
            'label'   => 'افزودن قالب باکس جدید',
            'variant' => 'primary',
            'attrs'   => ['data-ab-modal-open' => 'boxModal', 'data-new-box' => '', 'type' => 'button'],
        ],
    ]);
    return;
}

$rows = [];
foreach ($templates as $tpl) {
    $titleHtml = '<div class="ab-stack ab-stack--xs">'
        . '<div class="ab-cluster ab-cluster--xs">'
        . '<strong>' . e($tpl['title']) . '</strong>'
        . (!empty($tpl['badge_text']) ? '<span class="ab-badge" data-tone="amber">' . e($tpl['badge_text']) . '</span>' : '')
        . '</div>'
        . (!empty($tpl['subtitle']) ? '<span class="ab-text-xs ab-text-muted">' . e($tpl['subtitle']) . '</span>' : '')
        . '</div>';

    $slugHtml = '<code class="ab-boxes-slug ab-num" dir="ltr">' . e($tpl['slug']) . '</code>';

    $slotsHtml = '<span class="ab-font-bold ab-num">' . toPersianDigits((string)$tpl['slot_count']) . '</span> جفت'
        . (!empty($tpl['allow_repeats']) ? '<div class="ab-text-xs ab-text-muted">تکرار مجاز</div>' : '<div class="ab-text-xs ab-text-muted">بدون تکرار</div>');

    $giftHtml = (int)$tpl['gift_wrap_price'] > 0
        ? '<span class="ab-num">' . formatPrice((int)$tpl['gift_wrap_price']) . '</span>'
        : '<span class="ab-text-xs ab-text-muted">رایگان / بدون کادو</span>';

    $statusHtml = !empty($tpl['is_active'])
        ? render_component('badge', ['text' => 'فعال', 'state' => 'success', 'dot' => true])
        : render_component('badge', ['text' => 'غیرفعال', 'state' => 'danger']);

    $actionsHtml = '<div class="ab-cluster ab-cluster--xs ab-cluster--end">'
        . '<button type="button" class="ab-btn ab-btn--outline ab-btn--sm" data-edit-box="' . $encodeBoxPayload($tpl) . '">ویرایش</button>'
        . '<form method="post" action="/admin/boxes.php" class="ab-inline-form">'
        . csrfField()
        . '<input type="hidden" name="action" value="toggle_template">'
        . '<input type="hidden" name="id" value="' . (int)$tpl['id'] . '">'
        . '<button type="submit" class="ab-btn ab-btn--ghost ab-btn--sm">' . (!empty($tpl['is_active']) ? 'غیرفعال' : 'فعال') . '</button>'
        . '</form>'
        . '<form method="post" action="/admin/boxes.php" class="ab-inline-form" data-confirm="قالب باکس «' . e($tpl['title']) . '» حذف شود؟">'
        . csrfField()
        . '<input type="hidden" name="action" value="delete_template">'
        . '<input type="hidden" name="id" value="' . (int)$tpl['id'] . '">'
        . '<button type="submit" class="ab-btn ab-btn--ghost ab-btn--sm ab-text-danger">حذف</button>'
        . '</form>'
        . '</div>';

    $rows[] = [
        'title'     => $titleHtml,
        'slug'      => $slugHtml,
        'slots'     => $slotsHtml,
        'pricing'   => $renderPricingBadge($tpl),
        'gift_wrap' => $giftHtml,
        'status'    => $statusHtml,
        'actions'   => $actionsHtml,
    ];
}

component('data_table', [
    'id'      => 'boxesTable',
    'mode'    => 'scroll',
    'columns' => [
        ['key' => 'title',     'label' => 'عنوان قالب باکس', 'priority' => 1],
        ['key' => 'slug',      'label' => 'نامک (Slug)',     'priority' => 2],
        ['key' => 'slots',     'label' => 'تعداد اسلات',     'priority' => 1],
        ['key' => 'pricing',   'label' => 'مدل قیمت‌گذاری',  'priority' => 1],
        ['key' => 'gift_wrap', 'label' => 'هزینه کادوپیچی',  'priority' => 2],
        ['key' => 'status',    'label' => 'وضعیت',           'priority' => 1, 'align' => 'center'],
        ['key' => 'actions',   'label' => 'عملیات',          'priority' => 1, 'align' => 'end'],
    ],
    'rows' => $rows,
]);

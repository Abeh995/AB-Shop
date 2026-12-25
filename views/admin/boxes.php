<?php
/**
 * Admin Box Builder & Free-Shipping Workstation (views/admin/boxes.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */

require APP_ROOT . '/views/admin/layout/header.php';

$catalogPayload = [
    'categories' => array_map(static fn($c) => [
        'id' => (int)$c['id'],
        'name' => (string)$c['name'],
    ], $categories),
    'tags' => array_map(static fn($t) => [
        'id' => (int)$t['id'],
        'name' => (string)$t['name'],
        'slug' => (string)$t['slug'],
    ], $tags),
    'products' => array_map(static fn($p) => [
        'id' => (int)$p['id'],
        'name' => (string)$p['name'],
        'variants' => array_map(static fn($v) => [
            'id' => (int)$v['id'],
            'label' => trim(((string)($v['size'] ?? '')) . ' ' . ((string)($v['color'] ?? ''))),
            'stock' => (int)$v['stock'],
        ], $p['variants'] ?? []),
    ], $catalog),
    'editSlots' => $editTemplate['slots'] ?? [],
];
?>

<div class="ab-pattern-list ab-boxes-page">

    <?php
    component('page_header', [
        'title'       => $pageTitle ?? 'باکس‌ساز و ارسال رایگان',
        'subtitle'    => 'مدیریت قالب‌های باکس جوراب، قوانین اسلات‌ها و آستانه ارسال رایگان سبد خرید',
        'icon'        => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
        'breadcrumbs' => [
            ['label' => 'داشبورد', 'url' => 'index.php'],
            ['label' => 'محصولات', 'url' => 'products.php'],
            ['label' => 'باکس‌ساز و ارسال رایگان'],
        ],
        'actions'     => [
            [
                'label'   => 'افزودن قالب باکس جدید',
                'variant' => 'primary',
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
                'attrs'   => ['data-ab-modal-open' => 'boxModal', 'data-new-box' => '', 'type' => 'button'],
            ],
        ],
    ]);
    ?>

    <?php if (isset($_GET['saved'])): ?>
        <?php component('alert', ['state' => 'success', 'message' => 'قالب باکس با موفقیت ذخیره و به‌روزرسانی شد.', 'dismissible' => true]); ?>
    <?php endif; ?>
    <?php if (isset($_GET['settings_saved'])): ?>
        <?php component('alert', ['state' => 'success', 'message' => 'تنظیمات ارسال رایگان با موفقیت ذخیره شد.', 'dismissible' => true]); ?>
    <?php endif; ?>
    <?php if (isset($_GET['toggled'])): ?>
        <?php component('alert', ['state' => 'success', 'message' => 'وضعیت قالب باکس با موفقیت تغییر کرد.', 'dismissible' => true]); ?>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <?php component('alert', ['state' => 'success', 'message' => 'قالب باکس با موفقیت حذف شد.', 'dismissible' => true]); ?>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <?php component('alert', ['state' => 'danger', 'message' => e((string)$error), 'dismissible' => true]); ?>
    <?php endif; ?>

    <?php require __DIR__ . '/boxes_partials/_kpis.php'; ?>

    <?php require __DIR__ . '/boxes_partials/_shipping_rules.php'; ?>

    <?php ob_start(); ?>
    <?php require __DIR__ . '/boxes_partials/_table.php'; ?>
    <?php $boxesTableCard = ob_get_clean(); ?>

    <?php component('card', [
        'title'    => 'قالب‌های باکس جوراب',
        'subtitle' => 'تعریف باکس‌های چنداسلاته، مدل قیمت‌گذاری و قوانین انتخاب جوراب (' . toPersianDigits((string)count($templates)) . ' قالب)',
        'icon'     => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>',
        'content'  => $boxesTableCard,
        'flush'    => true,
    ]); ?>

    <?php require __DIR__ . '/boxes_partials/_modal.php'; ?>

</div>

<script type="application/json" id="ab-boxes-catalog-data"><?= json_encode($catalogPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('/assets/js/admin-boxes.js')) ?>" defer></script>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>

<?php
/**
 * Admin Product Tags & Spec Presets Workstation (views/admin/tags.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 * Dual-Viewport ABKit v2: Split-View Inspector (Tags) + Spec Presets Studio.
 */

require APP_ROOT . '/views/admin/layout/header.php';
?>

<meta name="csrf-token" content="<?= e(csrfToken()) ?>">

<main class="ab-page tags-workspace">

    <!-- 1. Page Header & Segmented Tab Switcher -->
    <?php
    $headerAction = $activeTab === 'specs'
        ? [
            'label'   => 'افزودن مشخصه جدید',
            'variant' => 'primary',
            'icon'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
            'attrs'   => ['type' => 'button', 'id' => 'specAddGroupBtn', 'data-ab-modal-open' => 'specModal'],
        ]
        : [
            'label'   => 'تمرکز روی افزودن سریع',
            'variant' => 'primary',
            'icon'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
            'attrs'   => ['type' => 'button', 'id' => 'tagsFocusQuickAddBtn'],
        ];

    component('page_header', [
        'title'       => $pageTitle ?? 'برچسب‌ها و مشخصات محصولات',
        'subtitle'    => 'مدیریت یکپارچه برچسب‌های سئو و مقادیر فنی پیش‌فرض کالاها',
        'icon'        => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"/><circle cx="7" cy="7" r="1.5" fill="currentColor"/></svg>',
        'breadcrumbs' => [
            ['label' => 'داشبورد', 'url' => 'index.php'],
            ['label' => 'محصولات', 'url' => 'products.php'],
            ['label' => 'برچسب‌ها و مشخصات'],
        ],
        'actions'     => [$headerAction],
    ]);
    ?>

    <nav class="tags-segmented" aria-label="بخش‌های مدیریت برچسب و مشخصات">
        <a href="/admin/tags.php?tab=tags" class="tags-segmented__tab <?= $activeTab === 'tags' ? 'is-active' : '' ?>">
            <span>برچسب‌های کاتالوگ</span>
            <span class="tags-segmented__count ab-num" id="tabTagsCount"><?= toPersianDigits((string)$stats['total_tags']) ?></span>
        </a>
        <a href="/admin/tags.php?tab=specs" class="tags-segmented__tab <?= $activeTab === 'specs' ? 'is-active' : '' ?>">
            <span>مشخصات فنی (Spec Presets)</span>
            <span class="tags-segmented__count ab-num" id="tabSpecsCount"><?= toPersianDigits((string)$specStats['total_presets']) ?></span>
        </a>
    </nav>

    <!-- 2. Flash Alerts -->
    <?php if (isset($_GET['saved'])): ?>
        <?php component('alert', ['state' => 'success', 'message' => 'تغییرات با موفقیت ذخیره شد.', 'dismissible' => true]); ?>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <?php component('alert', ['state' => 'success', 'message' => 'آیتم مورد نظر با موفقیت حذف گردید.', 'dismissible' => true]); ?>
    <?php endif; ?>
    <?php if (isset($_GET['cleaned'])): ?>
        <?php component('alert', ['state' => 'success', 'message' => toPersianDigits((string)(int)$_GET['cleaned']) . ' برچسب بلااستفاده با موفقیت پاکسازی شدند.', 'dismissible' => true]); ?>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <?php component('alert', ['state' => 'danger', 'message' => e($error), 'dismissible' => true]); ?>
    <?php endif; ?>

    <!-- 3. Compact KPI Strip -->
    <?php require __DIR__ . '/tags_partials/_kpi_strip.php'; ?>

    <!-- 4. Active Tab Workspace -->
    <?php if ($activeTab === 'specs'): ?>
        <?php require __DIR__ . '/tags_partials/_tab_specs.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/tags_partials/_tab_tags.php'; ?>
    <?php endif; ?>

</main>

<script src="<?= e(asset('/assets/js/admin-tags.js')) ?>" defer></script>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>

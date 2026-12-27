<?php
/**
 * Admin Categories Workspace (ABKit v2)
 * Tree-First Full-Width Workspace + Slide-Over Drawer Editor.
 * Pure presentation: 0 SQL, 0 $_POST.
 */
require APP_ROOT . '/views/admin/layout/header.php';

$categoriesJsonMap = [];
foreach ($categories as $c) {
    $categoriesJsonMap[(int) $c['id']] = [
        'id'              => (int) $c['id'],
        'name'            => $c['name'],
        'slug'            => $c['slug'] ?? '',
        'parent_id'       => $c['parent_id'] !== null ? (int) $c['parent_id'] : null,
        'description'     => $c['description'] ?? '',
        'image'           => $c['image'] ?? '',
        'image_url'       => !empty($c['image']) ? mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $c['image'], 320) : '',
        'sort_order'      => (int) $c['sort_order'],
        'is_active'       => (int) $c['is_active'],
        'product_count'   => (int) $c['product_count'],
        'depth'           => (int) $c['depth'],
        'seo_title'       => $c['seo_title'] ?? '',
        'seo_description' => $c['seo_description'] ?? '',
        'seo_intro'       => $c['seo_intro'] ?? '',
        'seo_guide'       => $c['seo_guide'] ?? '',
    ];
}
?>

<meta name="csrf-token" content="<?= e(csrfToken()) ?>">

<main class="ab-page cat-workspace">
    <?php component('page_header', [
        'title'       => 'مدیریت دسته‌بندی‌ها',
        'subtitle'    => 'ساختار درختی کاتالوگ، ترتیب نمایش و بهینه‌سازی سئو صفحات دسته',
        'breadcrumbs' => [
            ['label' => 'محصولات', 'url' => 'products.php'],
            ['label' => 'دسته‌بندی‌ها'],
        ],
        'icon'        => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
        'actions'     => [
            [
                'label'   => 'دسته‌بندی جدید',
                'variant' => 'primary',
                'icon'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
                'attrs'   => [
                    'id'              => 'catBtnNew',
                    'data-cat-create' => '1',
                ],
            ],
        ],
    ]); ?>

    <?php require __DIR__ . '/categories_partials/_kpis.php'; ?>
    <?php require __DIR__ . '/categories_partials/_tree_workspace.php'; ?>
    <?php require __DIR__ . '/categories_partials/_editor_drawer.php'; ?>
</main>

<script>
    window.categoriesDataMap = <?= json_encode($categoriesJsonMap, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="/assets/js/admin-categories.js?v=<?= APP_VERSION . '.' . (@filemtime(APP_ROOT . '/assets/js/admin-categories.js') ?: 1) ?>"></script>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>

<?php
/**
 * Admin Product Groups View
 *
 * @var string $pageTitle
 * @var array $groups
 * @var int $selectedGroupId
 * @var array|null $activeGroup
 * @var string $memberSearch
 * @var array $candidateProducts
 */
require APP_ROOT . '/views/admin/layout/header.php';
?>

<div class="ab-pg-page-header">
    <div>
        <h1 class="ab-pg-page-title"><?= e($pageTitle) ?></h1>
        <p class="ab-pg-page-sub">
            مدیریت گروه‌های هم‌مدل/هم‌طرح و تعیین سرگروه (نماینده) برای جلوگیری از نمایش رنگ‌های تکراری در ویترین.
        </p>
    </div>
    <a href="products.php" class="ab-btn ab-btn--outline">بازگشت به محصولات</a>
</div>

<div class="ab-pg-layout">
    <?php require APP_ROOT . '/views/admin/product_groups_partials/_sidebar.php'; ?>
    <?php require APP_ROOT . '/views/admin/product_groups_partials/_detail.php'; ?>
</div>

<script src="<?= e(asset('/assets/js/admin-product-groups.js')) ?>"></script>
<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>

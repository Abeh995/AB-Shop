<?php
/**
 * Categories Hub View — displays full category tree with active product counts.
 */
require APP_ROOT . '/views/layout/header.php';
?>

<div class="container section">
    <div class="hub-header">
        <h1 class="hub-title">دسته‌بندی محصولات</h1>
        <p class="hub-subtitle">برای مشاهده محصولات، دسته‌بندی مورد نظر خود را انتخاب کنید.</p>
    </div>

    <?php if (empty($categories)): ?>
        <?php site_component('empty_state', ['message' => 'هیچ دسته‌بندی فعالی یافت نشد.']); ?>
    <?php else: ?>
        <div class="categories-hub-grid">
            <?php foreach ($categories as $cat):
                $children = $childrenByParent[(int) $cat['id']] ?? [];
                $catHubMedia = !empty($cat['image'])
                    ? mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $cat['image'], [
                        'sizes' => '56px', 'preferredWidth' => 320, 'maxSrcsetWidth' => 640, 'targetWidth' => 56,
                    ])
                    : null;
            ?>
            <div class="category-hub-card">
                <a href="/category/<?= e($cat['slug']) ?>" class="category-hub-card-header">
                    <div class="category-hub-icon-wrap">
                        <?php if ($catHubMedia): ?>
                            <img src="<?= e($catHubMedia['src']) ?>" <?= $catHubMedia['srcset'] !== '' ? 'srcset="' . e($catHubMedia['srcset']) . '" sizes="56px"' : '' ?> alt="<?= e($cat['name']) ?>" width="<?= (int) ($catHubMedia['width'] ?: 56) ?>" height="<?= (int) ($catHubMedia['height'] ?: 56) ?>" loading="lazy" decoding="async" class="category-hub-img">
                        <?php else: ?>
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                                <rect x="14" y="3" width="7" height="7" rx="1.5"/>
                                <rect x="3" y="14" width="7" height="7" rx="1.5"/>
                                <rect x="14" y="14" width="7" height="7" rx="1.5"/>
                            </svg>
                        <?php endif; ?>
                    </div>
                    <div class="category-hub-title-wrap">
                        <h3><?= e($cat['name']) ?></h3>
                        <span class="category-hub-count"><?= toPersianDigits((string)$cat['product_count']) ?> محصول</span>
                    </div>
                    <span class="category-hub-arrow" aria-hidden="true">&larr;</span>
                </a>

                <?php if ($children): ?>
                <div class="category-hub-sublist">
                    <?php foreach ($children as $sub): ?>
                        <a href="/category/<?= e($sub['slug']) ?>" class="category-hub-subchip">
                            <span><?= e($sub['name']) ?></span>
                            <small>(<?= toPersianDigits((string)$sub['product_count']) ?>)</small>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

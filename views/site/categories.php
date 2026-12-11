<?php
/**
 * Categories Hub View — displays full category tree with active product counts.
 */
require APP_ROOT . '/views/layout/header.php';
?>

<div class="container section categories-hub-page">
    <div class="hub-header">
        <div>
            <h1 class="hub-title">دسته‌بندی محصولات</h1>
            <p class="hub-subtitle">برای مشاهده محصولات، دسته‌بندی مورد نظر خود را انتخاب کنید.</p>
        </div>
        <?php if (!empty($categories)): ?>
            <div class="hub-stats-pill">
                <span><span class="c-num"><?= toPersianDigits((string) count($categories)) ?></span> دسته‌بندی</span>
                <span aria-hidden="true">·</span>
                <span><span class="c-num"><?= toPersianDigits((string) ($totalProducts ?? 0)) ?></span> محصول فعال</span>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($categories)): ?>
        <?php site_component('empty_state', [
            'message' => 'هیچ دسته‌بندی فعالی یافت نشد.',
            'actionUrl' => '/',
            'actionLabel' => 'بازگشت به صفحه اصلی',
        ]); ?>
    <?php else: ?>
        <div class="categories-hub-grid">
            <?php foreach ($categories as $cat):
                $children = $childrenByParent[(int) $cat['id']] ?? [];
                $productCount = (int) ($cat['product_count'] ?? 0);
                $catHubMedia = !empty($cat['image'])
                    ? mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $cat['image'], [
                        'sizes' => '72px', 'preferredWidth' => 320, 'maxSrcsetWidth' => 640, 'targetWidth' => 72,
                    ])
                    : null;
            ?>
            <article class="category-hub-card">
                <a href="/category/<?= e($cat['slug']) ?>" class="category-hub-card-header">
                    <div class="category-hub-icon-wrap">
                        <?php if ($catHubMedia): ?>
                            <img src="<?= e($catHubMedia['src']) ?>" <?= $catHubMedia['srcset'] !== '' ? 'srcset="' . e($catHubMedia['srcset']) . '" sizes="72px"' : '' ?> alt="<?= e($cat['name']) ?>" width="<?= (int) ($catHubMedia['width'] ?: 72) ?>" height="<?= (int) ($catHubMedia['height'] ?: 72) ?>" loading="lazy" decoding="async" class="category-hub-img">
                        <?php else: ?>
                            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M8 3h6v8.5l4.2 3.2a2.5 2.5 0 0 1-3.1 3.9L10.5 15A3 3 0 0 1 8 12.1V3z"/>
                                <path d="M8 6.5h6"/>
                            </svg>
                        <?php endif; ?>
                    </div>
                    <div class="category-hub-title-wrap">
                        <div class="category-hub-title-row">
                            <h2><?= e($cat['name']) ?></h2>
                            <?php if ($productCount > 0): ?>
                                <span class="category-hub-badge"><span class="c-num"><?= toPersianDigits((string) $productCount) ?></span> محصول</span>
                            <?php else: ?>
                                <span class="category-hub-badge category-hub-badge--empty">در حال تکمیل</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($cat['description'])): ?>
                            <p class="category-hub-desc"><?= e(seoCleanText((string) $cat['description'], 110)) ?></p>
                        <?php endif; ?>
                    </div>
                    <span class="category-hub-arrow" aria-hidden="true">&larr;</span>
                </a>

                <?php if ($children): ?>
                <div class="category-hub-sublist">
                    <?php foreach ($children as $sub): ?>
                        <a href="/category/<?= e($sub['slug']) ?>" class="category-hub-subchip">
                            <span><?= e($sub['name']) ?></span>
                            <small class="c-num">(<?= toPersianDigits((string) $sub['product_count']) ?>)</small>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

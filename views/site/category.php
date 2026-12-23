<?php require APP_ROOT . '/views/layout/header.php'; ?>

<div class="container category-page">
    <?php site_component('breadcrumb', ['items' => $breadcrumbs ?? []]); ?>

    <section class="c-section section">
        <header class="category-hero">
            <div class="category-hero-main">
                <?php
                $catHeaderMedia = !empty($category['image'])
                    ? mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $category['image'], [
                        'sizes' => '76px', 'preferredWidth' => 320, 'maxSrcsetWidth' => 640, 'targetWidth' => 76,
                    ])
                    : null;
                ?>
                <div class="category-hero-icon">
                    <?php if ($catHeaderMedia): ?>
                        <img src="<?= e($catHeaderMedia['src']) ?>" <?= $catHeaderMedia['srcset'] !== '' ? 'srcset="' . e($catHeaderMedia['srcset']) . '" sizes="76px"' : '' ?> alt="<?= e($category['name']) ?>" width="<?= (int) ($catHeaderMedia['width'] ?: 76) ?>" height="<?= (int) ($catHeaderMedia['height'] ?: 76) ?>" loading="eager" decoding="async" class="category-hero-img">
                    <?php else: ?>
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M8 3h6v8.5l4.2 3.2a2.5 2.5 0 0 1-3.1 3.9L10.5 15A3 3 0 0 1 8 12.1V3z"/>
                            <path d="M8 6.5h6"/>
                        </svg>
                    <?php endif; ?>
                </div>
                <div class="category-hero-text">
                    <div class="category-hero-title-row">
                        <h1><?= e($category['name']) ?></h1>
                        <span class="category-count-pill c-num"><?= toPersianDigits((string) ($total ?? count($products))) ?> محصول</span>
                    </div>
                    <?php if (!empty($category['seo_intro'])): ?>
                        <div class="category-hero-intro"><?= nl2br(e($category['seo_intro'])) ?></div>
                    <?php elseif (!empty($category['description'])): ?>
                        <p class="category-hero-intro"><?= e($category['description']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <?php if ($subCategories): ?>
        <nav class="category-sub-pills" aria-label="زیردسته‌های <?= e($category['name']) ?>">
            <?php foreach ($subCategories as $sc): ?>
                <a href="/category/<?= e($sc['slug']) ?>" class="category-sub-pill">
                    <?php if (!empty($sc['image'])):
                        $subCatMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $sc['image'], [
                            'sizes' => '28px', 'preferredWidth' => 160, 'maxSrcsetWidth' => 320, 'targetWidth' => 28,
                        ]);
                    ?>
                        <span class="cat-icon">
                            <img src="<?= e($subCatMedia['src']) ?>" <?= $subCatMedia['srcset'] !== '' ? 'srcset="' . e($subCatMedia['srcset']) . '" sizes="28px"' : '' ?> alt="<?= e($sc['name']) ?>" width="<?= (int) ($subCatMedia['width'] ?: 28) ?>" height="<?= (int) ($subCatMedia['height'] ?: 28) ?>" loading="lazy" decoding="async" class="cat-icon-img">
                        </span>
                    <?php endif; ?>
                    <span><?= e($sc['name']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php if (($total ?? count($products)) > 0 || $onlyAvailable || !empty($selectedBrand)): ?>
        <form class="category-toolbar" method="get" action="/category/<?= e($slug) ?>">
            <div class="category-toolbar-start">
                <label class="category-toggle-pill">
                    <input type="checkbox" name="available" value="1" data-ab-auto-submit <?= $onlyAvailable ? 'checked' : '' ?>>
                    <span class="category-toggle-track" aria-hidden="true"></span>
                    <span>فقط کالاهای موجود</span>
                </label>
                <?php if (!empty($categoryBrands)): ?>
                <select name="brand" class="category-sort-select" data-ab-auto-submit aria-label="فیلتر برند">
                    <option value="">همه برندها</option>
                    <?php foreach ($categoryBrands as $cb): ?>
                        <option value="<?= e($cb) ?>" <?= (($selectedBrand ?? '') === $cb) ? 'selected' : '' ?>>برند: <?= e($cb) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
            <div class="category-toolbar-end">
                <span class="category-result-count c-num">نمایش <?= toPersianDigits((string) count($products)) ?> از <?= toPersianDigits((string) ($total ?? count($products))) ?> کالا</span>
                <div class="category-sort-wrap">
                    <label for="cat-sort" class="category-sort-label">مرتب‌سازی:</label>
                    <select id="cat-sort" name="sort" class="category-sort-select" data-ab-auto-submit aria-label="مرتب‌سازی محصولات">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>ارزان‌ترین</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>گران‌ترین</option>
                    </select>
                </div>
            </div>
        </form>
        <?php endif; ?>

        <?php if ($products): ?>
            <div class="c-product-grid product-grid">
                <?php foreach ($products as $p): site_component('product_card', ['product' => $p]); endforeach; ?>
            </div>

            <?php
            $paginationParams = ['sort' => $sort];
            if ($onlyAvailable) $paginationParams['available'] = '1';
            if (!empty($selectedBrand)) $paginationParams['brand'] = $selectedBrand;
            site_component('pagination', [
                'page' => $page,
                'totalPages' => $totalPages,
                'params' => $paginationParams,
            ]);
            ?>
        <?php else: ?>
            <?php site_component('empty_state', [
                'icon' => '🧦',
                'message' => $onlyAvailable
                    ? 'در حال حاضر کالای موجودی با این فیلتر در دسته‌بندی «' . $category['name'] . '» یافت نشد.'
                    : 'محصولات دسته‌بندی «' . $category['name'] . '» به‌زودی اضافه می‌شوند.',
                'actionUrl' => $onlyAvailable ? '/category/' . $slug : '/categories',
                'actionLabel' => $onlyAvailable ? 'نمایش همه کالاهای این دسته' : 'مشاهده سایر دسته‌بندی‌ها',
            ]); ?>
        <?php endif; ?>

        <?php if (!empty($category['seo_guide'])): ?>
            <div class="category-seo-guide">
                <h2>راهنمای جامع خرید و انتخاب <?= e($category['name']) ?></h2>
                <div class="c-text-sm"><?= nl2br(e($category['seo_guide'])) ?></div>
            </div>
        <?php endif; ?>

        <?php if (!empty($faqItems)): ?>
            <?php site_component('faq_accordion', [
                'title' => 'پرسش‌های متداول درباره ' . $category['name'],
                'items' => $faqItems,
            ]); ?>
        <?php endif; ?>
    </section>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

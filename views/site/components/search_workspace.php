<?php
/**
 * Storefront Interactive Search & Discovery Hub Workspace Fragment
 *
 * Pure presentation component used for both initial SSR (/search) and HTML-over-the-Wire
 * AJAX swaps inside [data-ab-search-root]. Zero SQL queries or POST mutations.
 */
$query = (string) ($query ?? '');
$selectedCategory = is_array($selectedCategory ?? null) ? $selectedCategory : null;
$selectedTag = is_array($selectedTag ?? null) ? $selectedTag : null;
$selectedBrand = trim((string) ($selectedBrand ?? ''));
$brandsList = is_array($brandsList ?? null) ? $brandsList : [];
$onlyAvailable = !empty($onlyAvailable);
$onlyDiscount = !empty($onlyDiscount);
$minPrice = isset($minPrice) && $minPrice !== null ? (int) $minPrice : null;
$maxPrice = isset($maxPrice) && $maxPrice !== null ? (int) $maxPrice : null;
$sort = (string) ($sort ?? ($query !== '' ? 'relevance' : 'newest'));
$page = max(1, (int) ($page ?? 1));
$totalPages = max(1, (int) ($totalPages ?? 1));
$total = (int) ($total ?? 0);
$products = is_array($products ?? null) ? $products : [];
$recoveryProducts = is_array($recoveryProducts ?? null) ? $recoveryProducts : [];
$hasSearchCriteria = !empty($hasSearchCriteria);
$filterParams = is_array($filterParams ?? null) ? $filterParams : [];
$discovery = is_array($discovery ?? null) ? $discovery : [];

$discoveryCategories = is_array($discovery['categories'] ?? null) ? $discovery['categories'] : [];
$discoveryTags = is_array($discovery['tags'] ?? null) ? $discovery['tags'] : [];
$showcaseProducts = is_array($discovery['showcaseProducts'] ?? null) ? $discovery['showcaseProducts'] : [];
$showcaseTitle = (string) ($discovery['showcaseTitle'] ?? 'پیشنهادهای ویژه فروشگاه');
$priceBounds = is_array($discovery['priceBounds'] ?? null) ? $discovery['priceBounds'] : ['min' => 0, 'max' => 0];

$activeFilterCount = 0;
if ($selectedCategory) $activeFilterCount++;
if ($selectedTag) $activeFilterCount++;
if ($selectedBrand !== '') $activeFilterCount++;
if ($onlyAvailable) $activeFilterCount++;
if ($onlyDiscount) $activeFilterCount++;
if ($minPrice !== null || $maxPrice !== null) $activeFilterCount++;

$hasAnyResettable = $activeFilterCount > 0 || $query !== '';

$buildWithoutUrl = static function (array $omitKeys) use ($filterParams): string {
    $next = $filterParams;
    foreach ($omitKeys as $k) {
        unset($next[$k]);
    }
    unset($next['page']);
    $qs = http_build_query($next);
    return '/search' . ($qs !== '' ? '?' . $qs : '');
};

$activeChips = [];
if ($query !== '') {
    $activeChips[] = ['key' => 'q', 'label' => 'عبارت: «' . $query . '»', 'url' => $buildWithoutUrl(['q'])];
}
if ($selectedCategory) {
    $activeChips[] = ['key' => 'category', 'label' => 'دسته: ' . $selectedCategory['name'], 'url' => $buildWithoutUrl(['category'])];
}
if ($selectedTag) {
    $activeChips[] = ['key' => 'tag', 'label' => 'برچسب: ' . $selectedTag['name'], 'url' => $buildWithoutUrl(['tag'])];
}
if ($selectedBrand !== '') {
    $activeChips[] = ['key' => 'brand', 'label' => 'برند: ' . $selectedBrand, 'url' => $buildWithoutUrl(['brand'])];
}
if ($onlyAvailable) {
    $activeChips[] = ['key' => 'available', 'label' => 'فقط کالاهای موجود', 'url' => $buildWithoutUrl(['available'])];
}
if ($onlyDiscount) {
    $activeChips[] = ['key' => 'discount', 'label' => 'فقط تخفیف‌دارها', 'url' => $buildWithoutUrl(['discount'])];
}
if ($minPrice !== null || $maxPrice !== null) {
    $priceLabel = 'قیمت: ';
    if ($minPrice !== null && $maxPrice !== null) {
        $priceLabel .= toPersianDigits(number_format($minPrice)) . ' تا ' . toPersianDigits(number_format($maxPrice)) . ' تومان';
    } elseif ($minPrice !== null) {
        $priceLabel .= 'از ' . toPersianDigits(number_format($minPrice)) . ' تومان';
    } else {
        $priceLabel .= 'تا ' . toPersianDigits(number_format((int) $maxPrice)) . ' تومان';
    }
    $activeChips[] = ['key' => 'price', 'label' => $priceLabel, 'url' => $buildWithoutUrl(['min_price', 'max_price'])];
}

$pricePresets = [
    ['label' => 'تا ۱۵۰ هزار', 'min' => '', 'max' => '150000'],
    ['label' => '۱۵۰ تا ۳۰۰ هزار', 'min' => '150000', 'max' => '300000'],
    ['label' => 'بالای ۳۰۰ هزار', 'min' => '300000', 'max' => ''],
];
?>

<div class="search-hub-shell">
    <div class="search-command-hero">
        <form id="searchHubForm" action="/search" method="get" role="search" class="search-hub-form" data-ab-search-form>
            <?php if ($selectedTag): ?>
                <input type="hidden" name="tag" value="<?= e($selectedTag['slug']) ?>">
            <?php endif; ?>

            <div class="search-hub-bar">
                <div class="search-input-wrap search-hub-input-wrap">
                    <svg class="search-hub-lead-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="search"
                           id="searchHubInput"
                           name="q"
                           value="<?= e($query) ?>"
                           class="c-form-control search-hub-input"
                           placeholder="جستجوی نام جوراب، رنگ یا برچسب…"
                           aria-label="جستجوی محصولات"
                           autocomplete="off"
                           data-ab-hub-input>
                    <kbd class="search-kbd-hint search-hub-kbd" aria-hidden="true" title="میانبر جستجو: /">/</kbd>
                    <span class="search-spinner" data-ab-hub-spinner aria-hidden="true" hidden></span>
                    <button type="button"
                            class="search-clear-btn"
                            data-ab-hub-clear
                            aria-label="پاک کردن عبارت جستجو"<?= $query === '' ? ' hidden' : '' ?>>✕</button>
                </div>
                <button type="submit" class="c-btn c-btn--primary search-hub-submit">جستجو</button>
            </div>

            <div class="search-mobile-toolbar">
                <button type="button"
                        class="c-btn c-btn--outline c-btn--sm search-filter-trigger"
                        data-ab-filter-tray-open
                        aria-expanded="false"
                        aria-controls="searchFilterPanel">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18l-7 8v6l-4 2v-8L3 4z"/>
                    </svg>
                    <span>فیلترها</span>
                    <?php if ($activeFilterCount > 0): ?>
                        <span class="c-badge c-badge--info"><?= toPersianDigits((string) $activeFilterCount) ?></span>
                    <?php endif; ?>
                </button>

                <label class="search-quick-pill<?= $onlyAvailable ? ' is-selected' : '' ?>">
                    <input type="checkbox" data-ab-quick-toggle="available" <?= $onlyAvailable ? 'checked' : '' ?>>
                    <span>فقط موجود</span>
                </label>

                <label class="search-quick-pill<?= $onlyDiscount ? ' is-selected' : '' ?>">
                    <input type="checkbox" data-ab-quick-toggle="discount" <?= $onlyDiscount ? 'checked' : '' ?>>
                    <span>تخفیف‌دار</span>
                </label>

                <select class="search-quick-sort" aria-label="مرتب‌سازی سریع" data-ab-quick-sort>
                    <option value="relevance" <?= $sort === 'relevance' ? 'selected' : '' ?>>مرتبط‌ترین</option>
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
                    <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>ارزان‌ترین</option>
                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>گران‌ترین</option>
                </select>
            </div>
        </form>

        <?php if (!empty($activeChips)): ?>
            <div class="search-active-chips" aria-label="فیلترهای فعال">
                <?php foreach ($activeChips as $chip): ?>
                    <a href="<?= e($chip['url']) ?>"
                       class="search-active-chip"
                       data-ab-remove-filter="<?= e($chip['key']) ?>">
                        <span><?= e($chip['label']) ?></span>
                        <span aria-hidden="true">✕</span>
                    </a>
                <?php endforeach; ?>
                <?php if (count($activeChips) > 1): ?>
                    <a href="/search" class="search-clear-all-link" data-ab-filter-reset>حذف همه فیلترها</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="search-workspace-layout">
        <aside class="search-filter-aside">
            <div class="search-filter-backdrop" data-ab-filter-tray-close hidden></div>

            <div class="search-filter-panel" id="searchFilterPanel" data-ab-filter-panel role="region" aria-label="فیلتر و مرتب‌سازی جستجو">
                <div class="search-filter-sheet-handle" aria-hidden="true"></div>
                <div class="search-filter-panel-head">
                    <h2>فیلتر و مرتب‌سازی</h2>
                    <button type="button" class="search-filter-close" data-ab-filter-tray-close aria-label="بستن فیلترها">✕</button>
                </div>

                <div class="search-filter-grid">
                    <div class="search-filter-field">
                        <label for="searchFilterCategory">دسته‌بندی</label>
                        <select id="searchFilterCategory" name="category" form="searchHubForm" class="c-form-control" data-ab-filter-control>
                            <option value="">همه دسته‌بندی‌ها</option>
                            <?php
                            $catInList = false;
                            foreach ($discoveryCategories as $cat):
                                $isSel = $selectedCategory && (int) $selectedCategory['id'] === (int) $cat['id'];
                                if ($isSel) $catInList = true;
                            ?>
                                <option value="<?= e($cat['slug']) ?>" <?= $isSel ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?> (<?= toPersianDigits((string) ($cat['product_count'] ?? 0)) ?>)
                                </option>
                            <?php endforeach; ?>
                            <?php if ($selectedCategory && !$catInList): ?>
                                <option value="<?= e($selectedCategory['slug']) ?>" selected><?= e($selectedCategory['name']) ?></option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <?php if (!empty($brandsList) || $selectedBrand !== ''): ?>
                    <div class="search-filter-field">
                        <label for="searchFilterBrand">برند</label>
                        <select id="searchFilterBrand" name="brand" form="searchHubForm" class="c-form-control" data-ab-filter-control>
                            <option value="">همه برندها</option>
                            <?php
                            $brandInList = false;
                            foreach ($brandsList as $bName):
                                $isBSel = ($selectedBrand !== '' && $selectedBrand === $bName);
                                if ($isBSel) $brandInList = true;
                            ?>
                                <option value="<?= e($bName) ?>" <?= $isBSel ? 'selected' : '' ?>><?= e($bName) ?></option>
                            <?php endforeach; ?>
                            <?php if ($selectedBrand !== '' && !$brandInList): ?>
                                <option value="<?= e($selectedBrand) ?>" selected><?= e($selectedBrand) ?></option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <div class="search-filter-field">
                        <label for="searchFilterSort">مرتب‌سازی</label>
                        <select id="searchFilterSort" name="sort" form="searchHubForm" class="c-form-control" data-ab-filter-control>
                            <option value="relevance" <?= $sort === 'relevance' ? 'selected' : '' ?>>مرتبط‌ترین</option>
                            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
                            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>ارزان‌ترین</option>
                            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>گران‌ترین</option>
                        </select>
                    </div>

                    <div class="search-filter-field search-filter-field--presets">
                        <span class="search-filter-label">بازه قیمت سریع</span>
                        <div class="search-price-presets">
                            <?php foreach ($pricePresets as $preset):
                                $pMin = $preset['min'] !== '' ? (int) $preset['min'] : null;
                                $pMax = $preset['max'] !== '' ? (int) $preset['max'] : null;
                                $isPresetActive = ($minPrice === $pMin && $maxPrice === $pMax);
                            ?>
                                <button type="button"
                                        class="search-price-preset-btn<?= $isPresetActive ? ' is-selected' : '' ?>"
                                        data-ab-price-preset
                                        data-min="<?= e($preset['min']) ?>"
                                        data-max="<?= e($preset['max']) ?>">
                                    <?= e($preset['label']) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="search-filter-price-row">
                        <div class="search-filter-field search-filter-field--price">
                            <label for="searchMinPrice">حداقل قیمت (تومان)</label>
                            <input type="text"
                                   inputmode="numeric"
                                   id="searchMinPrice"
                                   name="min_price"
                                   form="searchHubForm"
                                   value="<?= $minPrice !== null ? e((string) $minPrice) : '' ?>"
                                   placeholder="<?= $priceBounds['min'] > 0 ? e(toPersianDigits(number_format($priceBounds['min']))) : 'مثلاً ۵۰٬۰۰۰' ?>"
                                   class="c-form-control"
                                   data-ab-filter-price>
                        </div>

                        <div class="search-filter-field search-filter-field--price">
                            <label for="searchMaxPrice">حداکثر قیمت (تومان)</label>
                            <input type="text"
                                   inputmode="numeric"
                                   id="searchMaxPrice"
                                   name="max_price"
                                   form="searchHubForm"
                                   value="<?= $maxPrice !== null ? e((string) $maxPrice) : '' ?>"
                                   placeholder="<?= $priceBounds['max'] > 0 ? e(toPersianDigits(number_format($priceBounds['max']))) : 'مثلاً ۵۰۰٬۰۰۰' ?>"
                                   class="c-form-control"
                                   data-ab-filter-price>
                        </div>
                    </div>

                    <div class="search-filter-checks">
                        <label class="search-filter-check">
                            <input type="checkbox" name="available" value="1" form="searchHubForm" data-ab-filter-control <?= $onlyAvailable ? 'checked' : '' ?>>
                            <span>فقط کالاهای موجود</span>
                        </label>
                        <label class="search-filter-check">
                            <input type="checkbox" name="discount" value="1" form="searchHubForm" data-ab-filter-control <?= $onlyDiscount ? 'checked' : '' ?>>
                            <span>فقط تخفیف‌دارها</span>
                        </label>
                    </div>
                </div>

                <div class="search-filter-panel-actions">
                    <button type="submit" form="searchHubForm" class="c-btn c-btn--primary c-btn--sm" data-ab-filter-apply>اعمال فیلترها</button>
                    <?php if ($hasAnyResettable): ?>
                        <a href="/search" class="c-btn c-btn--outline c-btn--sm" data-ab-filter-reset>پاک کردن همه</a>
                    <?php endif; ?>
                </div>
            </div>
        </aside>

        <div class="search-workspace-main">
            <div class="search-skeleton-grid" data-ab-search-skeleton aria-hidden="true">
                <div class="search-skeleton-card"></div>
                <div class="search-skeleton-card"></div>
                <div class="search-skeleton-card"></div>
                <div class="search-skeleton-card"></div>
            </div>

            <div class="search-workspace-content">
                <?php if (!$hasSearchCriteria): ?>
                    <div class="search-discovery-sections">
                        <section class="search-discovery-block" data-ab-recent-section hidden>
                            <div class="search-discovery-head">
                                <h2>جستجوهای اخیر شما</h2>
                                <button type="button" class="search-text-action" data-ab-recent-clear>پاک کردن تاریخچه</button>
                            </div>
                            <div class="search-chip-list search-chip-rail" data-ab-recent-list></div>
                        </section>

                        <?php if (!empty($discoveryTags)): ?>
                            <section class="search-discovery-block">
                                <div class="search-discovery-head">
                                    <h2>برچسب‌ها و جستجوهای محبوب</h2>
                                </div>
                                <div class="search-chip-list search-chip-rail">
                                    <?php foreach ($discoveryTags as $tagItem): ?>
                                        <a href="/search?tag=<?= e($tagItem['slug']) ?>"
                                           class="search-discovery-chip"
                                           data-ab-search-tag="<?= e($tagItem['slug']) ?>">
                                            <span># <?= e($tagItem['name']) ?></span>
                                            <small><?= toPersianDigits((string) $tagItem['product_count']) ?></small>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        <?php endif; ?>

                        <?php if (!empty($discoveryCategories)): ?>
                            <section class="search-discovery-block">
                                <div class="search-discovery-head">
                                    <h2>دسته‌بندی‌های فروشگاه</h2>
                                    <a href="/categories" class="search-text-action">مشاهده همه ←</a>
                                </div>
                                <div class="search-category-grid">
                                    <?php foreach ($discoveryCategories as $cat): ?>
                                        <a href="/search?category=<?= e($cat['slug']) ?>"
                                           class="search-category-pill<?= (int) ($cat['product_count'] ?? 0) === 0 ? ' is-empty' : '' ?>"
                                           data-ab-search-category="<?= e($cat['slug']) ?>">
                                            <?php if (!empty($cat['image'])):
                                                $searchCatMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $cat['image'], [
                                                    'sizes' => '40px', 'preferredWidth' => 320, 'maxSrcsetWidth' => 640, 'targetWidth' => 40,
                                                ]);
                                            ?>
                                                <img src="<?= e($searchCatMedia['src']) ?>" <?= $searchCatMedia['srcset'] !== '' ? 'srcset="' . e($searchCatMedia['srcset']) . '" sizes="40px"' : '' ?> alt="<?= e($cat['name']) ?>" width="40" height="40" loading="lazy" decoding="async">
                                            <?php endif; ?>
                                            <div class="search-category-pill-meta">
                                                <strong><?= e($cat['name']) ?></strong>
                                                <span><?= toPersianDigits((string) ($cat['product_count'] ?? 0)) ?> محصول</span>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        <?php endif; ?>

                        <?php if (!empty($showcaseProducts)): ?>
                            <section class="search-discovery-block">
                                <div class="search-discovery-head">
                                    <h2><?= e($showcaseTitle) ?></h2>
                                </div>
                                <div class="c-product-grid product-grid search-product-grid">
                                    <?php foreach ($showcaseProducts as $p): site_component('product_card', ['product' => $p]); endforeach; ?>
                                </div>
                            </section>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="search-results-region">
                        <div class="search-results-meta">
                            <p class="c-text-muted c-text-sm">
                                <?php if ($total > 0): ?>
                                    <strong class="search-results-count"><?= toPersianDigits((string) $total) ?></strong> محصول یافت شد
                                    <?php if ($query !== ''): ?>برای «<strong><?= e($query) ?></strong>»<?php endif; ?>
                                <?php else: ?>
                                    نتیجه‌ای مطابق فیلترهای انتخابی یافت نشد.
                                <?php endif; ?>
                            </p>
                        </div>

                        <?php if (!empty($products)): ?>
                            <div class="c-product-grid product-grid search-product-grid">
                                <?php foreach ($products as $p): site_component('product_card', ['product' => $p]); endforeach; ?>
                            </div>

                            <?php site_component('pagination', [
                                'page'       => $page,
                                'totalPages' => $totalPages,
                                'params'     => $filterParams,
                            ]); ?>
                        <?php else: ?>
                            <div class="search-zero-recovery">
                                <?php site_component('empty_state', [
                                    'message'     => $query !== ''
                                        ? 'محصولی مطابق با «' . $query . '» و فیلترهای فعلی پیدا نشد.'
                                        : 'با فیلترهای انتخابی محصولی پیدا نشد.',
                                    'actionUrl'   => '/search',
                                    'actionLabel' => 'پاک کردن فیلترها و جستجوی مجدد',
                                ]); ?>

                                <?php if (!empty($recoveryProducts)): ?>
                                    <section class="search-discovery-block c-mt-6">
                                        <div class="search-discovery-head">
                                            <h2>پیشنهادهای محبوب برای شما</h2>
                                        </div>
                                        <div class="c-product-grid product-grid search-product-grid">
                                            <?php foreach ($recoveryProducts as $p): site_component('product_card', ['product' => $p]); endforeach; ?>
                                        </div>
                                    </section>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
/**
 * Storefront Search & Discovery Hub View — pure presentation (Rule 7 & Rule 13 single <h1>).
 */
require APP_ROOT . '/views/layout/header.php';
?>

<div class="container">
    <?php site_component('breadcrumb', ['items' => $breadcrumbs ?? []]); ?>

    <section class="c-section section search-hub-section">
        <header class="hub-header search-hub-header">
            <h1 class="hub-title">
                <?php if ($query !== ''): ?>
                    نتایج جستجو برای «<?= e($query) ?>»
                <?php elseif (!empty($selectedBrand)): ?>
                    محصولات برند «<?= e($selectedBrand) ?>»
                <?php else: ?>
                    جستجو و کشف محصولات
                <?php endif; ?>
            </h1>
            <p class="hub-subtitle">محصول مورد نظرتان را با نام، برند، دسته‌بندی یا برچسب پیدا و فیلتر کنید.</p>
        </header>

        <div data-ab-search-root>
            <?php site_component('search_workspace', [
                'query'             => $query ?? '',
                'selectedCategory'  => $selectedCategory ?? null,
                'selectedTag'       => $selectedTag ?? null,
                'selectedBrand'     => $selectedBrand ?? '',
                'brandsList'        => $brandsList ?? [],
                'onlyAvailable'     => $onlyAvailable ?? false,
                'onlyDiscount'      => $onlyDiscount ?? false,
                'minPrice'          => $minPrice ?? null,
                'maxPrice'          => $maxPrice ?? null,
                'sort'              => $sort ?? 'newest',
                'page'              => $page ?? 1,
                'totalPages'        => $totalPages ?? 1,
                'total'             => $total ?? 0,
                'products'          => $products ?? [],
                'recoveryProducts'  => $recoveryProducts ?? [],
                'hasSearchCriteria' => $hasSearchCriteria ?? false,
                'filterParams'      => $filterParams ?? [],
                'discovery'         => $discovery ?? [],
            ]); ?>
        </div>
    </section>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

<?php
/**
 * Home page view — pure presentation.
 * Data is assembled by app/controllers/site/home.php via StorefrontService and SettingService.
 * Keeps one visible H1 and reuses the registered product-card component.
 */
require APP_ROOT . '/views/layout/header.php';

$catIcon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>';
$trustIcon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.2 19 6v5.1c0 4.7-3 7.8-7 9.7-4-1.9-7-5-7-9.7V6l7-2.8Z"/><path d="m8.8 12.1 2.1 2.1 4.4-4.5"/></svg>';

$defaultHeroTitle = 'جوراب‌هایی برای هر روز و هر استایل';
$introTitle = trim((string) ($homeIntroTitle ?? ''));
$bannerTitle = trim((string) ($heroBannerTitle ?? ''));
$h1Text = !empty($heroBannerEnabled) && $bannerTitle !== ''
    ? $bannerTitle
    : (!empty($homeIntroEnabled) && $introTitle !== '' ? $introTitle : $defaultHeroTitle);

$heroSubtitle = !empty($heroBannerEnabled)
    ? trim((string) ($heroBannerSubtitle ?? ''))
    : (!empty($homeIntroEnabled) ? trim((string) ($homeIntroSubtitle ?? '')) : '');
$heroBadge = !empty($heroBannerEnabled) ? trim((string) ($heroBannerBadge ?? '')) : '';
$heroCtaText = !empty($heroBannerEnabled) && trim((string) ($heroBannerCtaText ?? '')) !== ''
    ? trim((string) $heroBannerCtaText)
    : 'مشاهده محصولات';
$heroCtaUrl = !empty($heroBannerEnabled) && trim((string) ($heroBannerCtaUrl ?? '')) !== ''
    ? trim((string) $heroBannerCtaUrl)
    : '/categories';

$visibleTrustItems = [];
if (!empty($trustBarEnabled)) {
    foreach (($trustItems ?? []) as $trustItem) {
        if (!empty($trustItem['title'])) {
            $visibleTrustItems[] = $trustItem;
        }
    }
}

$hasCategories = !empty($categories);
$hasHeroImage = !empty($homeHeroImage);
$heroImageIsBanner = ($homeHeroImageKind ?? 'product') === 'banner';
$heroDeckSlides = !empty($homeHeroDeckSlides) && is_array($homeHeroDeckSlides) ? array_values($homeHeroDeckSlides) : [];
$hasHeroDeck = !$heroImageIsBanner && !empty($heroDeckSlides);
$heroDeckMulti = count($heroDeckSlides) >= 2;
$isSpotlightHero = $heroImageIsBanner && $hasHeroImage;
$heroImageWidth = !empty($homeHeroMedia['width']) ? (int) $homeHeroMedia['width'] : 1200;
$heroImageHeight = !empty($homeHeroMedia['height']) ? (int) $homeHeroMedia['height'] : ($heroImageIsBanner ? 420 : 1200);
$heroImageAlt = trim((string) ($homeHeroImageAlt ?? '')) ?: $h1Text;
$categoryJumpTarget = !empty($homeCategoryStripEnabled) ? '#home-category-strip' : '#home-category-grid';

$heroModifier = $isSpotlightHero
    ? ' home-hero--spotlight'
    : ($hasHeroDeck ? ' home-hero--deck' : ($hasHeroImage ? '' : ' home-hero--no-image'));
?>
<div class="home-page">
    <div class="container">
        <section class="home-hero<?= $heroModifier ?>" aria-labelledby="home-hero-title">
            <?php if ($isSpotlightHero): ?>
                <img
                    class="home-hero__backdrop"
                    src="<?= e($homeHeroMedia['src'] ?? $homeHeroImage) ?>"
                    <?= !empty($homeHeroMedia['srcset']) ? 'srcset="' . e($homeHeroMedia['srcset']) . '" sizes="' . e($homeHeroMedia['sizes']) . '" ' : '' ?>
                    alt="<?= e($heroImageAlt) ?>"
                    width="<?= $heroImageWidth ?>"
                    height="<?= $heroImageHeight ?>"
                    loading="eager"
                    decoding="sync"
                    fetchpriority="high">
                <div class="home-hero__scrim" aria-hidden="true"></div>
            <?php endif; ?>

            <div class="home-hero__copy">
                <div class="home-hero__tags">
                    <span class="home-hero__eyebrow">فروشگاه آنلاین جوراب</span>
                    <?php if ($heroBadge !== ''): ?>
                        <span class="home-hero__badge"><?= e($heroBadge) ?></span>
                    <?php endif; ?>
                </div>
                <h1 id="home-hero-title" class="home-hero__title"><?= e($h1Text) ?></h1>
                <?php if ($heroSubtitle !== ''): ?>
                    <p class="home-hero__subtitle"><?= e($heroSubtitle) ?></p>
                <?php endif; ?>
                <div class="home-hero__actions">
                    <a href="<?= e($heroCtaUrl) ?>" class="home-hero__cta">
                        <span><?= e($heroCtaText) ?></span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                    </a>
                    <?php if ($hasCategories): ?>
                        <a href="<?= e($categoryJumpTarget) ?>" class="home-hero__secondary">دسته‌بندی‌ها</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($hasHeroDeck): ?>
                <div class="home-hero__stage"
                     <?= $heroDeckMulti ? 'data-ab-hero-deck tabindex="0" role="region" aria-roledescription="carousel" aria-label="محصولات منتخب فروشگاه"' : '' ?>>
                    <div class="home-hero__deck" data-deck-track>
                        <?php
                        $slideTotal = count($heroDeckSlides);
                        foreach ($heroDeckSlides as $slideIndex => $slide):
                            $slideMedia = $slide['media'] ?? [];
                            $slideDiscount = (int) ($slide['discount'] ?? 0);
                            $slideLabel = $slideDiscount > 0
                                ? toPersianDigits((string) $slideDiscount) . '٪ تخفیف'
                                : (!empty($slide['is_featured']) ? 'پیشنهاد ویژه' : 'جدید');
                            if ($slideIndex === 0) {
                                $slidePos = '0';
                            } elseif ($slideIndex === 1) {
                                $slidePos = '1';
                            } elseif ($slideIndex === $slideTotal - 1 && $slideTotal >= 3) {
                                $slidePos = '-1';
                            } elseif ($slideIndex === 2) {
                                $slidePos = '2';
                            } else {
                                $slidePos = 'rest';
                            }
                            $slideWidth = !empty($slideMedia['width']) ? (int) $slideMedia['width'] : 640;
                            $slideHeight = !empty($slideMedia['height']) ? (int) $slideMedia['height'] : 640;
                        ?>
                            <a href="/product/<?= e($slide['slug']) ?>"
                               class="home-hero__card"
                               draggable="false"
                               data-deck-card
                               data-index="<?= (int) $slideIndex ?>"
                               data-pos="<?= e($slidePos) ?>"
                               aria-label="<?= e($slide['name']) ?>">
                                <img
                                    class="home-hero__card-img"
                                    draggable="false"
                                    src="<?= e($slideMedia['src'] ?? '') ?>"
                                    <?= !empty($slideMedia['srcset']) ? 'srcset="' . e($slideMedia['srcset']) . '" sizes="' . e($slideMedia['sizes']) . '" ' : '' ?>
                                    alt="<?= e($slide['alt']) ?>"
                                    width="<?= $slideWidth ?>"
                                    height="<?= $slideHeight ?>"
                                    loading="<?= $slideIndex === 0 ? 'eager' : 'lazy' ?>"
                                    decoding="<?= $slideIndex === 0 ? 'sync' : 'async' ?>"
                                    <?= $slideIndex === 0 ? 'fetchpriority="high"' : '' ?>>
                                <span class="home-hero__card-pill<?= $slideDiscount > 0 ? ' home-hero__card-pill--sale' : '' ?>"><?= e($slideLabel) ?></span>
                                <span class="home-hero__card-glass">
                                    <span class="home-hero__card-info">
                                        <span class="home-hero__card-name"><?= e($slide['name']) ?></span>
                                        <span class="home-hero__card-price">
                                            <strong><?= formatPrice($slide['final_price']) ?></strong>
                                            <?php if ($slideDiscount > 0 && $slide['price'] > 0): ?>
                                                <s><?= formatPrice($slide['price']) ?></s>
                                            <?php endif; ?>
                                        </span>
                                    </span>
                                    <span class="home-hero__card-go" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                                    </span>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($heroDeckMulti): ?>
                        <div class="home-hero__deck-controls">
                            <button type="button" class="home-hero__deck-btn" data-deck-prev aria-label="محصول قبلی">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            </button>
                            <div class="home-hero__deck-dots" role="group" aria-label="انتخاب اسلاید محصول">
                                <?php foreach ($heroDeckSlides as $dotIndex => $dotSlide): ?>
                                    <button type="button"
                                            class="home-hero__deck-dot<?= $dotIndex === 0 ? ' is-active' : '' ?>"
                                            data-deck-dot="<?= (int) $dotIndex ?>"
                                            aria-label="<?= e('نمایش ' . $dotSlide['name']) ?>"
                                            aria-pressed="<?= $dotIndex === 0 ? 'true' : 'false' ?>"></button>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="home-hero__deck-btn" data-deck-next aria-label="محصول بعدی">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($hasHeroImage && !$isSpotlightHero): ?>
                <div class="home-hero__media">
                    <img
                        class="home-hero__image"
                        src="<?= e($homeHeroMedia['src'] ?? $homeHeroImage) ?>"
                        <?= !empty($homeHeroMedia['srcset']) ? 'srcset="' . e($homeHeroMedia['srcset']) . '" sizes="' . e($homeHeroMedia['sizes']) . '" ' : '' ?>
                        alt="<?= e($heroImageAlt) ?>"
                        width="<?= $heroImageWidth ?>"
                        height="<?= $heroImageHeight ?>"
                        loading="eager"
                        decoding="sync"
                        fetchpriority="high">
                </div>
            <?php endif; ?>
        </section>

        <?php if ($visibleTrustItems): ?>
            <section class="home-trust" aria-label="مزایای خرید از فروشگاه">
                <div class="home-trust__grid">
                    <?php foreach ($visibleTrustItems as $trustItem): ?>
                        <article class="home-trust__item">
                            <span class="home-trust__icon"><?= $trustIcon ?></span>
                            <span class="home-trust__copy">
                                <strong><?= e($trustItem['title']) ?></strong>
                                <?php if (!empty($trustItem['desc'])): ?>
                                    <span><?= e($trustItem['desc']) ?></span>
                                <?php endif; ?>
                            </span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($boxTemplates)): ?>
            <?php require APP_ROOT . '/views/site/partials/home_box_showcase.php'; ?>
        <?php endif; ?>

        <?php if (!empty($homeCategoryStripEnabled) && $hasCategories): ?>
            <section class="home-category-strip" id="home-category-strip" aria-labelledby="home-category-strip-title">
                <div class="home-section__heading home-category-strip__heading">
                    <div>
                        <span class="home-section__eyebrow">شروع سریع</span>
                        <h2 id="home-category-strip-title" class="home-section__title"><?= e($homeCategoryStripTitle ?: 'دسته‌بندی‌ها') ?></h2>
                    </div>
                    <a href="/categories" class="home-section__more">همه دسته‌ها</a>
                </div>
                <div class="home-category-strip__track">
                    <?php foreach ($categories as $cat): ?>
                        <a href="/category/<?= e($cat['slug']) ?>" class="home-category-chip">
                            <span class="home-category-chip__image">
                                <?php if (!empty($cat['image'])):
                                    $chipMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $cat['image'], [
                                        'sizes' => '44px', 'preferredWidth' => 320, 'maxSrcsetWidth' => 640, 'targetWidth' => 56,
                                    ]);
                                ?>
                                    <img src="<?= e($chipMedia['src']) ?>" <?= $chipMedia['srcset'] !== '' ? 'srcset="' . e($chipMedia['srcset']) . '" sizes="44px"' : '' ?> alt="" width="<?= (int) ($chipMedia['width'] ?: 56) ?>" height="<?= (int) ($chipMedia['height'] ?: 56) ?>" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <?= $catIcon ?>
                                <?php endif; ?>
                            </span>
                            <span><?= e($cat['name']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($homeFeaturedEnabled) && !empty($featured)): ?>
            <section class="home-section" aria-labelledby="home-featured-title">
                <div class="home-section__heading">
                    <div>
                        <span class="home-section__eyebrow">برای شروع</span>
                        <h2 id="home-featured-title" class="home-section__title"><?= e($homeFeaturedTitle ?: 'پیشنهاد ویژه') ?></h2>
                    </div>
                    <a href="/categories" class="home-section__more">دیدن دسته‌ها</a>
                </div>
                <div class="home-products-grid">
                    <?php foreach ($featured as $product): ?>
                        <?php site_component('product_card', ['product' => $product]); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($homeCategoriesEnabled) && $hasCategories): ?>
            <section class="home-section home-category-section" id="home-category-grid" aria-labelledby="home-category-grid-title">
                <div class="home-section__heading">
                    <div>
                        <span class="home-section__eyebrow">پیدا کردن مدل دلخواه</span>
                        <h2 id="home-category-grid-title" class="home-section__title"><?= e($homeCategoriesTitle ?: 'دسته‌بندی‌ها') ?></h2>
                    </div>
                    <a href="/categories" class="home-section__more">همه دسته‌ها</a>
                </div>
                <div class="home-category-grid">
                    <?php foreach ($categories as $cat): ?>
                        <a href="/category/<?= e($cat['slug']) ?>" class="home-category-card">
                            <span class="home-category-card__media<?= empty($cat['image']) ? ' home-category-card__media--empty' : '' ?>">
                                <?php if (!empty($cat['image'])):
                                    $catCardMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $cat['image'], [
                                        'sizes' => '(max-width: 639px) 46vw, (max-width: 859px) 23vw, 220px', 'preferredWidth' => 480, 'maxSrcsetWidth' => 960, 'targetWidth' => 320,
                                    ]);
                                ?>
                                    <img src="<?= e($catCardMedia['src']) ?>" <?= $catCardMedia['srcset'] !== '' ? 'srcset="' . e($catCardMedia['srcset']) . '" sizes="' . e($catCardMedia['sizes']) . '"' : '' ?> alt="" width="<?= (int) ($catCardMedia['width'] ?: 320) ?>" height="<?= (int) ($catCardMedia['height'] ?: 320) ?>" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <?= $catIcon ?>
                                <?php endif; ?>
                            </span>
                            <span class="home-category-card__name"><?= e($cat['name']) ?></span>
                            <span class="home-category-card__arrow" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($homeNewestEnabled) && !empty($newest)):
            $newestHasNav = count($newest) > 5;
        ?>
            <section class="home-section" aria-labelledby="home-newest-title">
                <div class="home-section__heading">
                    <div>
                        <span class="home-section__eyebrow">تازه به فروشگاه اضافه شده</span>
                        <h2 id="home-newest-title" class="home-section__title"><?= e($homeNewestTitle ?: 'آخرین محصولات') ?></h2>
                    </div>
                    <a href="/categories" class="home-section__more">دیدن دسته‌ها</a>
                </div>
                <div class="home-newest-rail carousel-wrap" data-ab-carousel>
                    <?php if ($newestHasNav): ?>
                        <button type="button" class="carousel-nav prev home-newest-nav" aria-label="محصولات قبلی">›</button>
                    <?php endif; ?>
                    <div class="home-products-grid carousel-track">
                        <?php foreach ($newest as $product): ?>
                            <?php site_component('product_card', ['product' => $product]); ?>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($newestHasNav): ?>
                        <button type="button" class="carousel-nav next home-newest-nav" aria-label="محصولات بعدی">‹</button>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/views/layout/footer.php'; ?>

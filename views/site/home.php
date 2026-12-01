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
$heroImageWidth = !empty($homeHeroMedia['width']) ? (int) $homeHeroMedia['width'] : 1200;
$heroImageHeight = !empty($homeHeroMedia['height']) ? (int) $homeHeroMedia['height'] : ($heroImageIsBanner ? 420 : 1200);
$heroImageAlt = trim((string) ($homeHeroImageAlt ?? '')) ?: $h1Text;
$categoryJumpTarget = !empty($homeCategoryStripEnabled) ? '#home-category-strip' : '#home-category-grid';
$homeLogoMedia = !empty($homeLogoUrl)
    ? mediaBuildResponsiveAttrs(BRANDING_UPLOAD_DIR, BRANDING_UPLOAD_URL, getSetting('site_logo', ''), [
        'widths'         => MEDIA_LOGO_WIDTHS,
        'sizes'          => '44px',
        'preferredWidth' => 96,
        'targetHeight'   => 44,
        'fallbackUrl'    => $homeLogoUrl,
    ])
    : null;
?>
<div class="home-page">
    <div class="container">
        <section class="home-hero<?= $hasHeroImage ? '' : ' home-hero--no-image' ?>" aria-labelledby="home-hero-title">
            <div class="home-hero__copy">
                <div class="home-hero__brand">
                    <?php if ($homeLogoMedia): ?>
                        <img src="<?= e($homeLogoMedia['src']) ?>"
                             <?= $homeLogoMedia['srcset'] !== '' ? 'srcset="' . e($homeLogoMedia['srcset']) . '" sizes="' . e($homeLogoMedia['sizes']) . '"' : '' ?>
                             alt=""
                             width="<?= (int) ($homeLogoMedia['width'] ?: 44) ?>"
                             height="<?= (int) ($homeLogoMedia['height'] ?: 44) ?>"
                             loading="eager"
                             decoding="async">
                    <?php endif; ?>
                    <span><?= e(SITE_NAME) ?></span>
                </div>
                <span class="home-hero__eyebrow">فروشگاه آنلاین جوراب</span>
                <?php if ($heroBadge !== ''): ?>
                    <span class="home-hero__badge"><?= e($heroBadge) ?></span>
                <?php endif; ?>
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

            <?php if ($hasHeroImage): ?>
                <div class="home-hero__media home-hero__media--<?= $heroImageIsBanner ? 'banner' : 'product' ?>">
                    <span class="home-hero__orbit home-hero__orbit--one" aria-hidden="true"></span>
                    <span class="home-hero__orbit home-hero__orbit--two" aria-hidden="true"></span>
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

        <?php if (!empty($homeNewestEnabled) && !empty($newest)): ?>
            <section class="home-section" aria-labelledby="home-newest-title">
                <div class="home-section__heading">
                    <div>
                        <span class="home-section__eyebrow">تازه به فروشگاه اضافه شده</span>
                        <h2 id="home-newest-title" class="home-section__title"><?= e($homeNewestTitle ?: 'آخرین محصولات') ?></h2>
                    </div>
                    <a href="/categories" class="home-section__more">دیدن دسته‌ها</a>
                </div>
                <div class="home-products-grid">
                    <?php foreach ($newest as $product): ?>
                        <?php site_component('product_card', ['product' => $product]); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/views/layout/footer.php'; ?>

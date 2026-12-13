<?php
/**
 * Home page controller — data fetching and SEO wiring only; no HTML here.
 * Respects storefront section visibility and admin-managed homepage content.
 */

$pageTitle = 'خانه';
$canonicalUrl = rtrim(SITE_URL, '/') . '/';
$metaDescription = getSetting(
    'meta_description',
    'فروشگاه آنلاین جوراب‌های دست‌باف و خاص ای‌بی ساکس؛ خرید اینترنتی جوراب مردانه، زنانه و بچگانه با ارسال سریع.'
);
$jsonLd = [seoBuildOrganizationJsonLd()];

$homeIntroEnabled = getSetting('home_intro_enabled', '0') === '1';
$homeIntroTitle = getSetting('home_intro_title', '');
$homeIntroSubtitle = getSetting('home_intro_subtitle', '');

$heroBannerEnabled = getSetting('hero_banner_enabled', '0') === '1';
$heroBannerImage = heroBannerImageUrl();
$heroBannerBadge = getSetting('hero_banner_badge', '');
$heroBannerTitle = getSetting('hero_banner_title', '');
$heroBannerSubtitle = getSetting('hero_banner_subtitle', '');
$heroBannerCtaText = getSetting('hero_banner_cta_text', '');
$heroBannerCtaUrl = getSetting('hero_banner_cta_url', '');

$trustBarEnabled = getSetting('trust_bar_enabled', '1') === '1';
$trustItems = [];
if ($trustBarEnabled) {
    for ($i = 1; $i <= 4; $i++) {
        $trustItems[] = [
            'title' => getSetting("trust_item_{$i}_title", ''),
            'desc'  => getSetting("trust_item_{$i}_desc", ''),
        ];
    }
}

$homeCategoriesEnabled = getSetting('home_categories_enabled', '0') === '1';
$homeCategoriesTitle = getSetting('home_categories_title', 'دسته‌بندی‌ها');
$homeFeaturedEnabled = getSetting('home_featured_enabled', '1') === '1';
$homeFeaturedTitle = getSetting('home_featured_title', 'پیشنهاد ویژه');
$homeFeaturedLimit = max(2, min(24, (int) getSetting('home_featured_limit', '6')));
$homeNewestEnabled = getSetting('home_newest_enabled', '1') === '1';
$homeNewestTitle = getSetting('home_newest_title', 'آخرین محصولات');
$homeNewestLimit = max(2, min(24, (int) getSetting('home_newest_limit', '6')));
$homeCategoryStripEnabled = getSetting('home_category_strip_enabled', '1') === '1';
$homeCategoryStripTitle = getSetting('home_category_strip_title', 'دسته‌بندی‌ها را از همین‌جا هم می‌بینید');

$categories = ($homeCategoriesEnabled || $homeCategoryStripEnabled) ? getHomeCategories() : [];
$featured = $homeFeaturedEnabled ? getHomeFeaturedProducts($homeFeaturedLimit) : [];
$newest = $homeNewestEnabled ? getHomeNewestProducts($homeNewestLimit) : [];

// Prefer the admin-managed hero asset; otherwise use a real catalog image already on disk.
$homeHeroImage = null;
$homeHeroMedia = null;
$homeHeroImageKind = 'product';
$homeHeroImageAlt = SITE_NAME;
$heroDir = UPLOAD_DIR;
$heroUrlPrefix = UPLOAD_URL;
$heroFilename = '';
if ($heroBannerEnabled && !empty($heroBannerImage)) {
    $heroDir = BRANDING_UPLOAD_DIR;
    $heroUrlPrefix = BRANDING_UPLOAD_URL;
    $heroFilename = getSetting('hero_banner_image', '');
    $homeHeroImageKind = 'banner';
    $homeHeroImageAlt = $heroBannerTitle !== '' ? $heroBannerTitle : SITE_NAME;
} else {
    $fallbackHeroProduct = null;
    foreach ([$featured, $newest] as $productList) {
        foreach ($productList as $heroProduct) {
            if (empty($heroProduct['image']) || !is_file(UPLOAD_DIR . $heroProduct['image'])) continue;
            if ((int) ($heroProduct['effective_stock'] ?? 0) > 0) {
                $heroFilename = $heroProduct['image'];
                $homeHeroImageAlt = $heroProduct['name'] ?? SITE_NAME;
                $fallbackHeroProduct = null;
                break 2;
            }
            $fallbackHeroProduct ??= $heroProduct;
        }
    }
    if ($heroFilename === '' && $fallbackHeroProduct !== null) {
        [$heroFilename, $homeHeroImageAlt] = [$fallbackHeroProduct['image'], $fallbackHeroProduct['name'] ?? SITE_NAME];
    }
    if ($heroFilename === '') {
        foreach ($categories as $heroCategory) {
            if (empty($heroCategory['image']) || !is_file(UPLOAD_DIR . $heroCategory['image'])) continue;
            [$heroFilename, $homeHeroImageKind, $homeHeroImageAlt] = [$heroCategory['image'], 'category', $heroCategory['name'] ?? SITE_NAME];
            break;
        }
    }
}
if ($heroFilename !== '') {
    $homeHeroMedia = mediaBuildResponsiveAttrs($heroDir, $heroUrlPrefix, $heroFilename, [
        'widths'         => MEDIA_PRODUCT_WIDTHS,
        'sizes'          => '(max-width: 639px) min(320px, calc(100vw - 64px)), (max-width: 1179px) 45vw, 520px',
        'preferredWidth' => 640,
        'maxSrcsetWidth' => 1280,
    ]);
    $homeHeroImage = $homeHeroMedia['src'];
}

$preloadHeroImageAttrs = $homeHeroMedia;
$preloadHeroImage = $homeHeroImage ?: null;
$homeLogoUrl = siteLogoUrl();
$pageStylesheets = ['/assets/css/client-home.css'];

renderView('site/home', compact(
    'pageTitle', 'canonicalUrl', 'metaDescription', 'jsonLd', 'preloadHeroImage', 'preloadHeroImageAttrs', 'pageStylesheets',
    'categories', 'featured', 'newest',
    'homeIntroEnabled', 'homeIntroTitle', 'homeIntroSubtitle',
    'heroBannerEnabled', 'heroBannerImage', 'heroBannerBadge',
    'heroBannerTitle', 'heroBannerSubtitle', 'heroBannerCtaText', 'heroBannerCtaUrl',
    'homeHeroImage', 'homeHeroMedia', 'homeHeroImageKind', 'homeHeroImageAlt', 'homeLogoUrl',
    'trustBarEnabled', 'trustItems',
    'homeCategoriesEnabled', 'homeCategoriesTitle',
    'homeFeaturedEnabled', 'homeFeaturedTitle',
    'homeNewestEnabled', 'homeNewestTitle',
    'homeCategoryStripEnabled', 'homeCategoryStripTitle'
));

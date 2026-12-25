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
$boxTemplates = getBoxTemplates(true);

// Prefer the admin-managed wide banner; otherwise build a real-product interactive hero deck.
$homeHeroImage = null;
$homeHeroMedia = null;
$homeHeroImageKind = 'product';
$homeHeroImageAlt = SITE_NAME;
$homeHeroDeckSlides = [];

if ($heroBannerEnabled && !empty($heroBannerImage)) {
    $homeHeroImageKind = 'banner';
    $homeHeroImageAlt = $heroBannerTitle !== '' ? $heroBannerTitle : SITE_NAME;
    $homeHeroMedia = mediaBuildResponsiveAttrs(BRANDING_UPLOAD_DIR, BRANDING_UPLOAD_URL, getSetting('hero_banner_image', ''), [
        'widths'         => MEDIA_PRODUCT_WIDTHS,
        'sizes'          => '(max-width: 639px) calc(100vw - 24px), min(1140px, 94vw)',
        'preferredWidth' => 1280,
        'maxSrcsetWidth' => 1280,
    ]);
    $homeHeroImage = $homeHeroMedia['src'];
} else {
    $homeHeroDeckSlides = getHomeHeroDeckProducts($featured, $newest, 5);
    if (!empty($homeHeroDeckSlides)) {
        $homeHeroMedia = $homeHeroDeckSlides[0]['media'];
        $homeHeroImage = $homeHeroMedia['src'];
        $homeHeroImageAlt = $homeHeroDeckSlides[0]['alt'];
    } else {
        foreach ($categories as $heroCategory) {
            if (empty($heroCategory['image']) || !is_file(UPLOAD_DIR . $heroCategory['image'])) continue;
            $homeHeroImageKind = 'category';
            $homeHeroImageAlt = $heroCategory['name'] ?? SITE_NAME;
            $homeHeroMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $heroCategory['image'], [
                'widths'         => MEDIA_PRODUCT_WIDTHS,
                'sizes'          => '(max-width: 639px) 82vw, (max-width: 1179px) 38vw, 390px',
                'preferredWidth' => 640,
                'maxSrcsetWidth' => 1280,
            ]);
            $homeHeroImage = $homeHeroMedia['src'];
            break;
        }
    }
}

$preloadHeroImageAttrs = $homeHeroMedia;
$preloadHeroImage = $homeHeroImage ?: null;
$pageStylesheets = ['/assets/css/client-home.css'];
$pageScripts = count($homeHeroDeckSlides) >= 2 ? ['/assets/js/client/hero-deck.js'] : [];

renderView('site/home', compact(
    'pageTitle', 'canonicalUrl', 'metaDescription', 'jsonLd', 'preloadHeroImage', 'preloadHeroImageAttrs', 'pageStylesheets', 'pageScripts',
    'categories', 'featured', 'newest', 'boxTemplates',
    'homeIntroEnabled', 'homeIntroTitle', 'homeIntroSubtitle',
    'heroBannerEnabled', 'heroBannerImage', 'heroBannerBadge',
    'heroBannerTitle', 'heroBannerSubtitle', 'heroBannerCtaText', 'heroBannerCtaUrl',
    'homeHeroImage', 'homeHeroMedia', 'homeHeroImageKind', 'homeHeroImageAlt', 'homeHeroDeckSlides',
    'trustBarEnabled', 'trustItems',
    'homeCategoriesEnabled', 'homeCategoriesTitle',
    'homeFeaturedEnabled', 'homeFeaturedTitle',
    'homeNewestEnabled', 'homeNewestTitle',
    'homeCategoryStripEnabled', 'homeCategoryStripTitle'
));

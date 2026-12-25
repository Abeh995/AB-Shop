<?php
/**
 * Shared site header.
 * Expects $pageTitle to be set before this file is included (optional).
 * Optional per-page SEO variables: $metaDescription, $ogImage, $jsonLd
 */
$pageTitle = $pageTitle ?? SITE_NAME;
$flash = getFlash();

// Top-level categories for the main nav (subcategories are shown inside the parent category page)
$navCategories = getNavCategories();

// ---------- SEO: control search-engine indexing & webmaster verification ----------
$seoIndexingEnabled = getSetting('seo_indexing_enabled', '0') === '1';
$canonicalUrl = $canonicalUrl ?? (rtrim(SITE_URL, '/') . strtok($_SERVER['REQUEST_URI'] ?? '/', '?'));
$metaDescription = $metaDescription ?? 'فروشگاه اینترنتی جوراب؛ خرید آنلاین جوراب مردانه، زنانه و بچگانه با ارسال سریع';
$googleVerification = getSetting('google_site_verification', '');
$bingVerification = getSetting('bing_site_verification', '');

$logoUrl = siteLogoUrl();
$logoMedia = ($logoUrl !== null)
    ? mediaBuildResponsiveAttrs(BRANDING_UPLOAD_DIR, BRANDING_UPLOAD_URL, getSetting('site_logo', ''), [
        'widths'         => MEDIA_LOGO_WIDTHS,
        'sizes'          => '44px',
        'preferredWidth' => 96,
        'targetHeight'   => 42,
        'fallbackUrl'    => $logoUrl,
    ])
    : null;
$announcementBarEnabled = getSetting('announcement_bar_enabled', '0') === '1';
$announcementBarText = getSetting('announcement_bar_text', '');
$announcementBarLink = getSetting('announcement_bar_link', '');
$searchQuery = $_GET['q'] ?? '';
$searchLiveEnabled = getSetting('search_live_enabled', '1') === '1';
$searchMinChars = max(1, min(5, (int) getSetting('search_min_chars', '2')));
$desktopActiveHub = resolveStorefrontActiveHub(null, true);
$headerCartQty = cartCount();
$headerLoggedIn = isCustomerLoggedIn();
$headerFreeShipping = getSetting('box_free_shipping_bar_enabled', '1') === '1'
    ? getFreeShippingProgress(cartDetails())
    : ['bar_enabled' => false];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> | <?= e(SITE_NAME) ?></title>
<meta name="description" content="<?= e($metaDescription) ?>">
<?php if ($seoIndexingEnabled): ?>
<?php $robotsContent = !empty($metaRobots) ? $metaRobots : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1'; ?>
<meta name="robots" content="<?= e($robotsContent) ?>">
<link rel="canonical" href="<?= e($canonicalUrl) ?>">
<?php else: ?>
<meta name="robots" content="noindex, nofollow">
<?php endif; ?>

<?php if ($googleVerification !== ''): ?>
<meta name="google-site-verification" content="<?= e($googleVerification) ?>">
<?php endif; ?>
<?php if ($bingVerification !== ''): ?>
<meta name="msvalidate.01" content="<?= e($bingVerification) ?>">
<?php endif; ?>

<!-- Open Graph / Facebook -->
<meta property="og:site_name" content="<?= e(SITE_NAME) ?>">
<meta property="og:locale" content="fa_IR">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:description" content="<?= e($metaDescription) ?>">
<meta property="og:type" content="<?= isset($ogImage) ? 'product' : 'website' ?>">
<meta property="og:url" content="<?= e($canonicalUrl) ?>">
<?php if (!empty($ogImage)): ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
<meta property="og:image:alt" content="<?= e($pageTitle) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<?php endif; ?>

<!-- Twitter Card -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($pageTitle) ?>">
<meta name="twitter:description" content="<?= e($metaDescription) ?>">
<?php if (!empty($ogImage)): ?>
<meta name="twitter:image" content="<?= e($ogImage) ?>">
<?php endif; ?>

<?php if (!empty($preloadHeroImageAttrs) && is_array($preloadHeroImageAttrs)): ?>
<!-- Core Web Vitals: Preload LCP Candidate Image -->
<link rel="preload" as="image"
      <?php if (!empty($preloadHeroImageAttrs['srcset'])): ?>
      imagesrcset="<?= e($preloadHeroImageAttrs['srcset']) ?>"
      <?= !empty($preloadHeroImageAttrs['sizes']) ? 'imagesizes="' . e($preloadHeroImageAttrs['sizes']) . '" ' : '' ?>
      <?php else: ?>
      href="<?= e($preloadHeroImageAttrs['src']) ?>"
      <?php endif; ?>
      type="<?= e($preloadHeroImageAttrs['type'] ?? 'image/webp') ?>"
      fetchpriority="high">
<?php elseif (!empty($preloadHeroImage)): ?>
<!-- Core Web Vitals: Preload LCP Candidate Image -->
<link rel="preload" as="image" href="<?= e($preloadHeroImage) ?>" type="image/webp" fetchpriority="high">
<?php endif; ?>

<?php $siteFavicon = siteFaviconUrl(); ?>
<?php if ($siteFavicon): ?>
<link rel="icon" href="<?= e($siteFavicon) ?>">
<link rel="apple-touch-icon" href="<?= e($siteFavicon) ?>">
<?php else: ?>
<link rel="icon" type="image/x-icon" href="/favicon.ico">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<?php endif; ?>
<?php
$themeCss = activeThemeCssVars();
$themeColorHex = '#582B1C';
if ($themeCss !== '' && preg_match('/--color-primary:\s*([^;}\s]+)/', $themeCss, $mThemeColor)) {
    $themeColorHex = $mThemeColor[1];
}
?>
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="<?= e($themeColorHex) ?>">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>">
<link rel="preload" href="/assets/fonts/Vazirmatn-wght-v33.003.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('/assets/css/client-tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/client-base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/client-layout.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/client-components.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/client-patterns.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/client-utilities.css')) ?>">
<?php if (!$headerLoggedIn): ?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/client-auth.css')) ?>">
<?php endif; ?>
<?php if (!empty($pageStylesheets)): ?>
    <?php foreach ((array)$pageStylesheets as $cssFile): ?>
        <link rel="stylesheet" href="<?= e(asset($cssFile)) ?>">
    <?php endforeach; ?>
<?php endif; ?>
<?php if ($themeCss !== ''): ?>
<style id="active-theme-vars"><?= $themeCss ?></style>
<?php endif; ?>
<?php $footerBgCss = activeFooterBgCssVars(); ?>
<?php if ($footerBgCss !== ''): ?>
<style id="footer-bg-vars"><?= $footerBgCss ?></style>
<?php endif; ?>
<?php $productBgCss = activeProductBackgroundsCss(); ?>
<?php if ($productBgCss !== ''): ?>
<style id="product-backgrounds-css"><?= $productBgCss ?></style>
<?php endif; ?>

<?php
// Multi-schema JSON-LD Injection
if (!empty($jsonLd)) {
    if (isset($jsonLd['@context'])) {
        echo "<script type=\"application/ld+json\">\n" . json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n</script>\n";
    } elseif (is_array($jsonLd)) {
        echo seoRenderJsonLd($jsonLd);
    }
}
?>
</head>
<body>

<header class="site-header">
    <div class="container header-inner">
        <button class="nav-toggle" id="navToggle" data-ab-nav-toggle="#mainNav" aria-label="باز کردن منو" aria-expanded="false" aria-controls="mainNav">
            <span></span><span></span><span></span>
        </button>

        <nav class="desktop-dock" id="desktopDock" data-ab-desktop-dock aria-label="ناوبری دسکتاپ فروشگاه">
            <div class="liquid-drop" id="desktopLiquidDrop" aria-hidden="true"></div>

            <a href="/" class="desktop-dock-item<?= $desktopActiveHub === 'home' ? ' active' : '' ?>"
               data-index="0" draggable="false"<?= $desktopActiveHub === 'home' ? ' aria-current="page"' : '' ?>>
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l9-9 9 9M5 10v10a1 1 0 001 1h3a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1h3a1 1 0 001-1V10"></path>
                </svg>
                <span class="desktop-dock-label">خانه</span>
            </a>

            <div class="desktop-hub-dropdown" data-ab-hub-dropdown="hover">
                <a href="/categories" class="desktop-dock-item<?= $desktopActiveHub === 'categories' ? ' active' : '' ?>"
                   data-index="1" draggable="false" aria-haspopup="true" aria-expanded="false"
                   aria-controls="desktopCategoriesMenu"<?= $desktopActiveHub === 'categories' ? ' aria-current="page"' : '' ?>>
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path>
                    </svg>
                    <span class="desktop-dock-label">دسته‌ها</span>
                    <svg class="desktop-hub-chevron" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"></path>
                    </svg>
                </a>
                <div class="desktop-hub-menu" id="desktopCategoriesMenu" role="menu" aria-label="دسته‌بندی‌های محصولات">
                    <?php if (!empty($navCategories)): ?>
                        <div class="desktop-hub-menu-grid">
                            <?php foreach ($navCategories as $cat): ?>
                                <a href="/category/<?= e($cat['slug']) ?>" class="desktop-hub-menu-link" role="menuitem">
                                    <span><?= e($cat['name']) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <a href="/categories" class="desktop-hub-menu-all" role="menuitem">مشاهده همه دسته‌بندی‌ها ←</a>
                </div>
            </div>

            <a href="/cart" class="desktop-dock-item desktop-dock-item--cart<?= $desktopActiveHub === 'cart' ? ' active' : '' ?>"
               data-index="2" draggable="false"<?= $desktopActiveHub === 'cart' ? ' aria-current="page"' : '' ?>>
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path>
                </svg>
                <span class="desktop-dock-label">سبد خرید</span>
                <span class="desktop-dock-badge<?= $headerCartQty > 0 ? ' has-items' : '' ?>"
                      id="desktopCartBadge"<?= $headerCartQty <= 0 ? ' hidden' : '' ?>><?= toPersianDigits((string) max(0, $headerCartQty)) ?></span>
            </a>

            <div class="desktop-hub-dropdown desktop-hub-dropdown--search" data-ab-hub-dropdown="hover-pin">
                <a href="/search" class="desktop-dock-item<?= $desktopActiveHub === 'search' ? ' active' : '' ?>"
                   data-index="3" draggable="false" data-ab-desktop-search-link aria-haspopup="true" aria-expanded="false"
                   aria-controls="desktopSearchMenu"<?= $desktopActiveHub === 'search' ? ' aria-current="page"' : '' ?>>
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                    <span class="desktop-dock-label">جستجو</span>
                    <svg class="desktop-hub-chevron" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"></path>
                    </svg>
                </a>
                <div class="desktop-hub-menu desktop-hub-menu--search" id="desktopSearchMenu" role="region" aria-label="جستجوی سریع محصولات">
                    <form action="/search" method="get" role="search" class="desktop-search-form" autocomplete="off"
                          data-ab-live-search
                          data-live-enabled="<?= $searchLiveEnabled ? '1' : '0' ?>"
                          data-min-chars="<?= (int) $searchMinChars ?>">
                        <div class="search-input-wrap">
                            <input type="search" name="q" class="c-form-control" value="<?= e($searchQuery) ?>"
                                   placeholder="نام محصول، دسته یا برچسب…"
                                   aria-label="جستجوی سریع محصول"
                                   data-ab-search-input
                                   role="combobox" aria-autocomplete="list" aria-expanded="false"
                                   aria-controls="desktopSearchSuggestions" aria-haspopup="listbox" autocomplete="off">
                            <kbd class="search-kbd-hint" aria-hidden="true" title="میانبر جستجو: /">/</kbd>
                            <span class="search-spinner" data-ab-search-spinner aria-hidden="true" hidden></span>
                            <button type="button" class="search-clear-btn" data-ab-search-clear aria-label="پاک کردن متن"<?= $searchQuery === '' ? ' hidden' : '' ?>>✕</button>
                        </div>
                        <div class="search-suggestions" id="desktopSearchSuggestions" data-ab-search-suggestions role="listbox" aria-label="پیشنهادات جستجو" hidden></div>
                        <button type="submit" class="c-btn c-btn--primary c-btn--sm">جستجو</button>
                    </form>
                    <a href="/search" class="desktop-hub-menu-all">صفحه جستجو و فیلترهای پیشرفته ←</a>
                </div>
            </div>

            <a href="<?= $headerLoggedIn ? '/account' : '/login' ?>" class="desktop-dock-item<?= $desktopActiveHub === 'account' ? ' active' : '' ?>"
               data-index="4" draggable="false"<?= !$headerLoggedIn ? ' data-ab-auth-trigger data-ab-auth-next="/account" data-ab-auth-tab="login"' : '' ?><?= $desktopActiveHub === 'account' ? ' aria-current="page"' : '' ?>>
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                </svg>
                <span class="desktop-dock-label"><?= $headerLoggedIn ? 'حساب من' : 'ورود' ?></span>
            </a>

            <div class="desktop-hub-dropdown" data-ab-hub-dropdown="click">
                <button type="button" class="desktop-dock-item<?= $desktopActiveHub === 'more' ? ' active' : '' ?>"
                        data-index="5" aria-haspopup="true" aria-expanded="false" aria-controls="desktopMoreMenu">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span class="desktop-dock-label">بیشتر</span>
                    <svg class="desktop-hub-chevron" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"></path>
                    </svg>
                </button>
                <div class="desktop-hub-menu desktop-hub-menu--end" id="desktopMoreMenu" role="menu" aria-label="اطلاعات و صفحات فروشگاه">
                    <a href="/about" class="desktop-hub-menu-link" role="menuitem">درباره ما</a>
                    <a href="/contact" class="desktop-hub-menu-link" role="menuitem">تماس با ما</a>
                    <a href="/terms" class="desktop-hub-menu-link" role="menuitem">قوانین و مقررات</a>
                    <a href="/privacy" class="desktop-hub-menu-link" role="menuitem">حریم خصوصی</a>
                </div>
            </div>
        </nav>

        <a href="/" class="logo">
            <?php if ($logoMedia): ?>
                <img src="<?= e($logoMedia['src']) ?>"
                     <?= $logoMedia['srcset'] !== '' ? 'srcset="' . e($logoMedia['srcset']) . '" sizes="' . e($logoMedia['sizes']) . '"' : '' ?>
                     alt="<?= e(SITE_NAME) ?>"
                     width="<?= (int) ($logoMedia['width'] ?: 42) ?>"
                     height="<?= (int) ($logoMedia['height'] ?: 42) ?>"
                     decoding="async"
                     class="logo-img">
            <?php else: ?>
                <?= e(SITE_NAME) ?>
            <?php endif; ?>
        </a>

        <nav class="main-nav" id="mainNav">
            <a href="/">خانه</a>
            <a href="/categories">دسته‌بندی‌ها</a>
            <?php foreach ($navCategories as $cat): ?>
                <a href="/category/<?= e($cat['slug']) ?>"><?= e($cat['name']) ?></a>
            <?php endforeach; ?>
            <a href="/about">درباره ما</a>
            <a href="/contact">تماس با ما</a>
        </nav>

        <button class="search-toggle" id="searchToggle" data-ab-search-toggle aria-label="جستجو" aria-expanded="false" aria-controls="searchBarPanel">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        </button>

        <a href="/cart" class="cart-link">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            <span class="cart-count" id="cartCount"<?= $headerCartQty <= 0 ? ' hidden' : '' ?>><?= max(0, $headerCartQty) ?></span>
        </a>

        <?php if (isCustomerLoggedIn()): ?>
            <a href="/account" class="account-link" title="حساب کاربری">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </a>
        <?php else: ?>
            <a href="/login" class="account-link" title="ورود / ثبت‌نام" data-ab-auth-trigger data-ab-auth-next="/account" data-ab-auth-tab="login">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
            </a>
        <?php endif; ?>
    </div>

    <div class="search-bar-panel" id="searchBarPanel">
        <div class="container">
            <form action="/search" method="get" role="search" id="headerSearchForm" autocomplete="off"
                  data-ab-live-search
                  data-live-enabled="<?= $searchLiveEnabled ? '1' : '0' ?>"
                  data-min-chars="<?= (int) $searchMinChars ?>">
                <div class="search-input-wrap">
                    <input type="search" name="q" class="c-form-control" value="<?= e($searchQuery) ?>"
                           placeholder="نام محصول یا دسته‌بندی را جستجو کنید…"
                           aria-label="جستجوی محصول" id="searchBarInput" data-ab-search-input
                           role="combobox" aria-autocomplete="list" aria-expanded="false"
                           aria-controls="searchSuggestions" aria-haspopup="listbox" autocomplete="off">
                    <span class="search-spinner" id="searchSpinner" data-ab-search-spinner aria-hidden="true" hidden></span>
                    <button type="button" class="search-clear-btn" id="searchClearBtn" data-ab-search-clear aria-label="پاک کردن متن"<?= $searchQuery === '' ? ' hidden' : '' ?>>✕</button>
                    <div class="search-suggestions" id="searchSuggestions" data-ab-search-suggestions role="listbox" aria-label="پیشنهادات جستجو" hidden></div>
                </div>
                <button type="submit" class="c-btn c-btn--primary c-btn--sm">جستجو</button>
            </form>
        </div>
    </div>
</header>

<?php if ($announcementBarEnabled && $announcementBarText !== ''):
    $announcementSafeHtml = preg_replace(
        '/(?<!\w)(@[A-Za-z0-9._-]+|[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})/',
        '<bdi dir="ltr">$1</bdi>',
        e($announcementBarText)
    );
?>
<div class="announcement-bar">
    <div class="container">
        <?php if ($announcementBarLink !== ''): ?>
            <a href="<?= e($announcementBarLink) ?>" target="_blank" rel="noopener"><?= $announcementSafeHtml ?></a>
        <?php else: ?>
            <span><?= $announcementSafeHtml ?></span>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($headerFreeShipping['bar_enabled'])): ?>
    <?php
    $freeShipping = $headerFreeShipping;
    $fsCompact = false;
    require APP_ROOT . '/views/site/partials/free_shipping_bar.php';
    ?>
<?php endif; ?>

<div id="abFlashContainer" data-ab-pjax-flash>
<?php if ($flash): ?>
    <div class="container">
        <?php site_component('alert', [
            'state' => $flash['type'] ?? 'info',
            'message' => $flash['message'] ?? '',
        ]); ?>
    </div>
<?php endif; ?>
</div>

<main id="abMain" data-ab-pjax-main>

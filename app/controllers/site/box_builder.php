<?php
/**
 * Storefront Box Builder Studio controller — data fetching and SEO wiring only.
 */

$pageTitle = 'استودیوی ساخت باکس جوراب';
$canonicalUrl = rtrim(SITE_URL, '/') . '/box-builder';
$metaDescription = 'باکس هدیه یا روزمره جوراب خودتان را با ترکیب دلخواه بسازید و از تخفیف پکیج و ارسال رایگان بهره‌مند شوید.';

$templates = getBoxTemplates(true);
$requestedTemplate = trim((string) ($_GET['template'] ?? ''));
$activeTemplate = null;

if ($requestedTemplate !== '' && !empty($templates)) {
    foreach ($templates as $tpl) {
        if ($tpl['slug'] === $requestedTemplate || (string) $tpl['id'] === $requestedTemplate) {
            $activeTemplate = $tpl;
            break;
        }
    }
}
if ($activeTemplate === null && !empty($templates)) {
    $activeTemplate = $templates[0];
}

$catalog = getBoxBuilderCatalog(['in_stock_only' => true]);

$categoriesMap = [];
foreach ($catalog as $prod) {
    $cid = (int) ($prod['category_id'] ?? 0);
    if ($cid > 0 && !isset($categoriesMap[$cid])) {
        $categoriesMap[$cid] = [
            'id' => $cid,
            'name' => (string) ($prod['category_name'] ?? 'سایر'),
        ];
    }
}
$shelfCategories = array_values($categoriesMap);

$pageStylesheets = ['/assets/css/client-box-builder.css'];
$pageScripts = ['/assets/js/client/box-builder.js'];

renderView('site/box_builder', compact(
    'pageTitle',
    'canonicalUrl',
    'metaDescription',
    'templates',
    'activeTemplate',
    'catalog',
    'shelfCategories',
    'pageStylesheets',
    'pageScripts'
));

<?php
/**
 * Storefront Search & Discovery Hub controller — thin delegator (Rule 7).
 */

$searchData = searchStorefrontCatalog($_GET);
$discovery = getSearchHubDiscoveryData();

$query = $searchData['query'];
$selectedCategory = $searchData['selectedCategory'];
$selectedTag = $searchData['selectedTag'];
$selectedBrand = $searchData['selectedBrand'] ?? '';
$brandsList = getDistinctProductBrands(true);

if ($query !== '') {
    $pageTitle = 'نتایج جستجو برای «' . $query . '»';
} elseif ($selectedBrand !== '') {
    $pageTitle = 'محصولات برند «' . $selectedBrand . '»';
} elseif ($selectedCategory) {
    $pageTitle = 'جستجو در ' . $selectedCategory['name'];
} elseif ($selectedTag) {
    $pageTitle = 'جستجوی برچسب «' . $selectedTag['name'] . '»';
} else {
    $pageTitle = 'جستجو و کشف محصولات';
}

$metaDescription = 'جستجوی پیشرفته و فیلتر محصولات در ' . SITE_NAME;
$canonicalUrl = rtrim(SITE_URL, '/') . '/search';
$metaRobots = !empty($searchData['hasSearchCriteria']) ? 'noindex, follow' : null;

$breadcrumbs = [
    ['name' => 'خانه', 'url' => '/'],
    ['name' => 'جستجو', 'url' => '/search'],
];
$jsonLd = [seoBuildBreadcrumbsJsonLd($breadcrumbs)];

$pageStylesheets = ['/assets/css/client-search.css'];
$pageScripts = ['/assets/js/client/search.js'];

renderView('site/search', array_merge($searchData, [
    'pageTitle'       => $pageTitle,
    'metaDescription' => $metaDescription,
    'canonicalUrl'    => $canonicalUrl,
    'metaRobots'      => $metaRobots,
    'breadcrumbs'     => $breadcrumbs,
    'jsonLd'          => $jsonLd,
    'discovery'       => $discovery,
    'brandsList'      => $brandsList,
    'pageStylesheets' => $pageStylesheets,
    'pageScripts'     => $pageScripts,
]));

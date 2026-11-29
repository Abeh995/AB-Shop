<?php
/**
 * Storefront Search Hub AJAX endpoint (HTML-over-the-Wire).
 *
 * Returns the rendered search_workspace fragment alongside metadata and canonical query URL
 * so client filtering, sorting, and pagination update smoothly without full page reloads.
 */

require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است'], 405);
}

$searchData = searchStorefrontCatalog($_GET);
$discoveryData = getSearchHubDiscoveryData();
$payload = array_merge($searchData, [
    'discovery' => $discoveryData,
]);

$queryString = http_build_query($searchData['filterParams']);
$canonicalQueryUrl = '/search' . ($queryString !== '' ? '?' . $queryString : '');

jsonResponse([
    'ok' => true,
    'total' => (int) $searchData['total'],
    'hasSearchCriteria' => (bool) $searchData['hasSearchCriteria'],
    'query' => (string) $searchData['query'],
    'url' => $canonicalQueryUrl,
    'html' => render_site_component('search_workspace', $payload),
]);

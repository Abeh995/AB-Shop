<?php
/**
 * Products Catalog Controller
 * Thin controller managing catalog listing, quick toggles, filters, and deletions.
 */

$pageTitle = 'محصولات';

// Handle POST actions (delete, toggle, quick_stock, bulk mutations)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_POST['ajax']) && $_POST['ajax'] === '1');

    $result = match ($action) {
        'delete' => $id > 0 ? deleteProduct($id) : ['ok' => false, 'error' => 'شناسه نامعتبر است.'],
        'toggle' => $id > 0 ? quickToggleProductField($id, $_POST['field'] ?? '') : ['ok' => false, 'error' => 'شناسه نامعتبر است.'],
        'quick_stock' => $id > 0 ? quickUpdateProductStock($id, (array)($_POST['variant_stocks'] ?? []), isset($_POST['stock']) ? (int)$_POST['stock'] : null) : ['ok' => false, 'error' => 'شناسه نامعتبر است.'],
        'bulk_status' => bulkUpdateProductsStatus((array)($_POST['ids'] ?? []), $_POST['field'] ?? 'is_active', (int)($_POST['value'] ?? 1)),
        'bulk_category' => bulkUpdateProductsCategory((array)($_POST['ids'] ?? []), (int)($_POST['category_id'] ?? 0)),
        'bulk_brand' => bulkUpdateProductsBrand((array)($_POST['ids'] ?? []), (string)($_POST['brand_name'] ?? '')),
        'bulk_delete' => bulkDeleteProducts((array)($_POST['ids'] ?? [])),
        default => ['ok' => false, 'error' => 'عملیات نامعتبر است.'],
    };

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result);
        exit;
    }

    if ($result['ok']) {
        setFlash('success', 'عملیات با موفقیت انجام شد.');
    } else {
        setFlash('error', $result['error'] ?? 'خطا در انجام عملیات.');
    }
    redirect($_POST['return_url'] ?? 'products.php');
}

// Map query parameters and filters
$search = trim($_GET['q'] ?? '');
$categoryId = (int) ($_GET['category_id'] ?? 0);
$tagId = (int) ($_GET['tag_id'] ?? 0);
$brand = trim($_GET['brand'] ?? '');
$status = trim($_GET['status'] ?? '');
if ($status === '' && isset($_GET['featured'])) $status = 'featured';
$status = $status === '' ? 'all' : $status;
$sort = trim($_GET['sort'] ?? 'newest');
$pagination = getPaginationParams([20, 50, 100], 20);
$page = $pagination['page'];
$perPage = $pagination['per_page'];

$filters = ['q' => $search, 'category_id' => $categoryId, 'tag_id' => $tagId, 'brand' => $brand, 'status' => $status, 'sort' => $sort];

// Delegate to service
$catalog = getProductsCatalog($filters, $page, $perPage);
$stats = getProductCatalogStats();
$categories = getCategoriesForDropdown();
$allTags = getAllTags();
$brands = getDistinctProductBrands(false);
$activeTag = $tagId > 0 ? TagService::getById($tagId) : null;

renderView('admin/products', compact(
    'pageTitle', 'search', 'categoryId', 'tagId', 'brand', 'brands', 'activeTag', 'allTags',
    'status', 'sort', 'catalog', 'stats', 'categories', 'perPage'
));

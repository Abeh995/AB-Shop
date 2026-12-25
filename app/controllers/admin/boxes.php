<?php
/**
 * Admin Box Builder & Free-Shipping Workstation controller.
 * Encapsulates box template CRUD, slot rules, and free-shipping bar settings (Rule 7).
 */

$pageTitle = 'باکس‌ساز و ارسال رایگان';
$error = $_GET['error'] ?? null;

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_GET['ajax']) && $_GET['ajax'] === '1')
    || (isset($_POST['ajax']) && $_POST['ajax'] === '1');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $minItems = max(1, min(20, (int)($_POST['box_free_shipping_min_items'] ?? 4)));
        $barEnabled = !empty($_POST['box_free_shipping_bar_enabled']) ? '1' : '0';
        setSetting('box_free_shipping_min_items', (string)$minItems);
        setSetting('box_free_shipping_bar_enabled', $barEnabled);
        redirect('/admin/boxes.php?settings_saved=1');
    } elseif ($action === 'save_template') {
        $slots = is_array($_POST['slots'] ?? null) ? $_POST['slots'] : [];
        $res = saveBoxTemplate($_POST, $slots);
        if ($res['ok']) {
            redirect('/admin/boxes.php?saved=1');
        }
        $error = $res['error'];
    } elseif ($action === 'toggle_template') {
        $res = toggleBoxTemplate((int)($_POST['id'] ?? 0));
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($res);
            exit;
        }
        redirect('/admin/boxes.php' . ($res['ok'] ? '?toggled=1' : '?error=' . urlencode($res['error'])));
    } elseif ($action === 'delete_template') {
        $res = deleteBoxTemplate((int)($_POST['id'] ?? 0));
        redirect('/admin/boxes.php' . ($res['ok'] ? '?deleted=1' : '?error=' . urlencode($res['error'])));
    }
}

$templates = getBoxTemplates(false);
$kpis = getAdminBoxKpis();
$editId = (int)($_GET['edit'] ?? 0);
$editTemplate = $editId > 0 ? getBoxTemplateByIdOrSlug($editId) : null;

$categories = getCategoriesForDropdown();
$tags = getAllTags();
$catalog = getBoxBuilderCatalog();

$freeShippingMinItems = (int)getSetting('box_free_shipping_min_items', '4');
$freeShippingBarEnabled = getSetting('box_free_shipping_bar_enabled', '1') === '1';

renderView('admin/boxes', compact(
    'pageTitle',
    'templates',
    'kpis',
    'editTemplate',
    'categories',
    'tags',
    'catalog',
    'freeShippingMinItems',
    'freeShippingBarEnabled',
    'error'
));

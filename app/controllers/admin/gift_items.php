<?php
/**
 * Gift Box & Post-Order Catalog Workstation Controller (ABKit v2)
 * Thin controller managing the list, metrics, and instant CRUD/bulk operations.
 */

$pageTitle = 'هدایای سبد و جانبی';
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

$respondJson = static function (array $payload) use ($isAjax): void {
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete' && $id > 0) {
        $respondJson(deleteGiftItem($id));
        setFlash('success', 'آیتم با موفقیت حذف شد.');
        redirect('gift_items.php');
    }
    if ($action === 'duplicate' && $id > 0) {
        $res = duplicateGiftItem($id);
        $respondJson($res);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'نسخه کپی با موفقیت ایجاد شد.' : ($res['error'] ?? 'خطا در تکثیر قلم.'));
        redirect('gift_items.php');
    }
    if ($action === 'bulk') {
        $res = bulkUpdateGiftItems((array) ($_POST['ids'] ?? []), (string) ($_POST['operation'] ?? ''));
        $respondJson($res);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'عملیات گروهی انجام شد.' : ($res['error'] ?? 'خطا در عملیات گروهی.'));
        redirect('gift_items.php');
    }
    if ($action === 'toggle_active' && $id > 0) {
        $respondJson(toggleGiftItemActive($id));
        redirect('gift_items.php');
    }
    if ($action === 'quick_stock' && $id > 0) {
        $respondJson(updateGiftItemStock($id, (int) ($_POST['stock'] ?? 0)));
        redirect('gift_items.php');
    }
    if ($action === 'reorder') {
        $respondJson(reorderGiftItems(array_map('intval', (array) ($_POST['order'] ?? []))));
        redirect('gift_items.php');
    }
    if ($action === 'save') {
        $res = saveGiftItem($_POST, $_FILES['image'] ?? null, (int) ($_SESSION['admin_id'] ?? 0));
        $respondJson($res);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? ($id > 0 ? 'آیتم به‌روزرسانی شد.' : 'آیتم جدید با موفقیت اضافه شد.') : implode(' ', $res['errors'] ?? ['خطا در ثبت اطلاعات.']));
        redirect('gift_items.php');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? 'all'));
$editId = (int) ($_GET['edit'] ?? 0);

$metrics = getAdminGiftItemsMetrics();
$items = getAdminGiftItemsList($search, $roleFilter);
$editItem = $editId > 0 ? getAdminGiftItemById($editId) : null;

renderView('admin/gift_items', compact('pageTitle', 'search', 'roleFilter', 'metrics', 'items', 'editItem'));

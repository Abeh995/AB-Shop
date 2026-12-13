<?php
/**
 * Modern Admin Orders Tab Controller
 * Handles filtering, pagination, live actions, and hands data to views/admin/orders.php.
 */
$pageTitle = 'مدیریت سفارش‌ها';

$statusLabels = OrderService::statusLabels();

// Opportunistically expire stale unpaid orders at most once every 5 minutes (shared-hosting safe).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $now = time();
    if ($now - (int) ($_SESSION['last_order_expiry_run'] ?? 0) >= 300) {
        $_SESSION['last_order_expiry_run'] = $now;
        OrderService::expireStaleUnpaidOrders();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = OrderService::deleteOrder($id);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'سفارش با موفقیت حذف شد.' : $res['error']);
        redirect('orders.php');
    }

    if ($action === 'update_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $newStatus = trim($_POST['status'] ?? '');
        $trackingRaw = isset($_POST['tracking_code']) ? trim($_POST['tracking_code']) : '';
        $trackingCode = $trackingRaw !== '' ? $trackingRaw : null;
        $res = OrderService::updateOrderStatus($id, $newStatus, $trackingCode);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'وضعیت سفارش به‌روزرسانی شد.' : $res['error']);
        redirect('orders.php');
    }

    if ($action === 'update_tracking') {
        $id = (int) ($_POST['id'] ?? 0);
        $code = trim($_POST['tracking_code'] ?? '');
        $res = OrderService::updateTrackingCode($id, $code);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'کد رهگیری پستی ذخیره شد.' : $res['error']);
        redirect('orders.php');
    }

    if ($action === 'verify_c2c') {
        $id = (int) ($_POST['id'] ?? 0);
        $decision = ($_POST['decision'] ?? '') === 'approved';
        if ($decision) {
            $res = OrderService::verifyCardToCardReceipt($id, true);
            $okMsg = 'فیش کارت‌به‌کارت تأیید و وضعیت به تأییدشده تغییر یافت.';
        } else {
            $reason = trim((string) ($_POST['reason'] ?? ''));
            $rejectMode = ($_POST['reject_mode'] ?? 'await_resubmit') === 'cancel' ? 'cancel' : 'await_resubmit';
            $res = OrderService::rejectCardToCardReceiptWithReason($id, $reason, $rejectMode);
            $okMsg = $rejectMode === 'cancel'
                ? 'فیش کارت‌به‌کارت رد شد، سفارش لغو گردید و موجودی به انبار بازگردانده شد.'
                : 'فیش کارت‌به‌کارت رد شد و سفارش در انتظار ارسال فیش اصلاح‌شده باقی ماند.';
        }
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? $okMsg : $res['error']);
        redirect('orders.php');
    }

    if ($action === 'bulk_status') {
        $orderIds = explode(',', (string)($_POST['order_ids'] ?? ''));
        $newStatus = trim($_POST['bulk_new_status'] ?? '');
        $res = OrderService::bulkUpdateStatus($orderIds, $newStatus);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? "وضعیت {$res['count']} سفارش تغییر یافت." : $res['error']);
        redirect('orders.php');
    }
}

// Read Filter and Pagination Parameters
$filters = [
    'status'         => trim($_GET['status'] ?? ''),
    'search'         => trim($_GET['search'] ?? ''),
    'payment_method' => trim($_GET['payment_method'] ?? ''),
    'payment_status' => trim($_GET['payment_status'] ?? ''),
    'date_range'     => trim($_GET['date_range'] ?? ''),
];
$page = (int) ($_GET['page'] ?? 1);
$perPage = 15;

$ordersData   = OrderService::getAdminOrders($filters, $page, $perPage);
$orderStats   = OrderService::getAdminOrderStats();
$statusCounts = OrderService::getAdminStatusCounts();

renderView('admin/orders', compact('pageTitle', 'statusLabels', 'filters', 'ordersData', 'orderStats', 'statusCounts'));

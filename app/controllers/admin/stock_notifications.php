<?php
/**
 * Admin Stock Notifications Workstation Controller
 *
 * Manages Back-in-Stock demand leaderboard, pending/notified queue,
 * manual batch dispatch, and SMS/Email notification settings.
 */

$pageTitle = 'لیست انتظار موجودی (خبرم کن)';
$tab = in_array($_GET['tab'] ?? '', ['demand', 'queue', 'settings'], true) ? $_GET['tab'] : 'demand';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $res = StockNotificationService::saveSettings($_POST);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'تنظیمات و قالب ایمیل اطلاع‌رسانی ذخیره شد.' : ($res['error'] ?? 'خطا در ذخیره تنظیمات.'));
        redirect('stock_notifications.php?tab=settings');
    }

    if ($action === 'dispatch_manual') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $variantId = !empty($_POST['variant_id']) ? (int) $_POST['variant_id'] : null;
        $settings = StockNotificationService::getSettings();
        $res = StockNotificationService::dispatchPendingManual($productId, $variantId, $settings['batch_limit']);
        if ($res['ok']) {
            setFlash('success', 'تعداد ' . toPersianDigits((string) $res['dispatched']) . ' اطلاع‌رسانی از صف ارسال شد.');
        } else {
            setFlash('error', $res['error'] ?? 'ارسال ناموفق بود.');
        }
        $returnTab = in_array($_POST['return_tab'] ?? '', ['demand', 'queue'], true) ? $_POST['return_tab'] : 'demand';
        redirect('stock_notifications.php?tab=' . $returnTab);
    }

    redirect('stock_notifications.php?tab=' . $tab);
}

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));

$settings = StockNotificationService::getSettings();
$demandList = StockNotificationService::getDemandLeaderboard($search, 60);
$queueData = StockNotificationService::getQueueList(['status' => $statusFilter, 'q' => $search], $page, 25);
$coupons = class_exists('CouponService') ? CouponService::getAllFiltered(['status' => 'active']) : [];

renderView('admin/stock_notifications', compact(
    'pageTitle',
    'tab',
    'search',
    'statusFilter',
    'settings',
    'demandList',
    'queueData',
    'coupons'
));

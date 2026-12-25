<?php
$id = (int) ($_GET['id'] ?? 0);
$order = OrderService::getOrder($id);
if (!$order) redirect('orders.php');

$statusLabels = [
    'pending' => 'در انتظار بررسی', 'confirmed' => 'تأیید شده', 'processing' => 'در حال پردازش',
    'shipped' => 'ارسال شده', 'delivered' => 'تحویل داده شده', 'cancelled' => 'لغو شده',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $res = OrderService::deleteOrder($id);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'سفارش ' . $order['order_code'] . ' حذف شد.' : $res['error']);
        redirect('orders.php');
    }

    if ($action === 'assign_gift') {
        $giftItemId = (int) ($_POST['gift_item_id'] ?? 0);
        $qty = (int) ($_POST['quantity'] ?? 1);
        $note = trim($_POST['note'] ?? '') ?: null;
        $rawAdminId = (int) ($_SESSION['admin_id'] ?? 0);
        $adminId = $rawAdminId > 0 ? $rawAdminId : null;

        $result = assignGiftToOrder($id, $giftItemId, $qty, $adminId, $note);
        setFlash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'هدیه به سفارش اضافه شد.' : $result['error']);
        redirect('order_detail.php?id=' . $id);
    }

    if ($action === 'remove_gift') {
        $result = removeGiftFromOrder((int) ($_POST['order_gift_item_id'] ?? 0), $id);
        setFlash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'هدیه از سفارش حذف شد و موجودی آن به انبار بازگشت.' : $result['error']);
        redirect('order_detail.php?id=' . $id);
    }

    if ($action === 'payment_status') {
        $newPaymentStatus = trim($_POST['payment_status'] ?? '');
        $res = OrderService::updatePaymentStatus($id, $newPaymentStatus);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'وضعیت پرداخت به‌روزرسانی شد.' : $res['error']);
        redirect('order_detail.php?id=' . $id);
    }

    if ($action === 'update_tracking') {
        $code = trim($_POST['tracking_code'] ?? '');
        $setShipped = !empty($_POST['set_shipped']) && in_array($order['status'], ['pending', 'confirmed', 'processing'], true);
        if ($setShipped && $code !== '') {
            $res = OrderService::updateOrderStatus($id, 'shipped', $code);
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'کد رهگیری ذخیره شد و وضعیت سفارش به «ارسال شده» تغییر یافت.' : $res['error']);
        } else {
            $res = OrderService::updateTrackingCode($id, $code);
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'کد رهگیری پستی ذخیره شد.' : $res['error']);
        }
        redirect('order_detail.php?id=' . $id);
    }

    if ($action === 'verify_c2c') {
        $decision = ($_POST['decision'] ?? '') === 'approved';
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $rejectMode = ($_POST['reject_mode'] ?? 'await_resubmit') === 'cancel' ? 'cancel' : 'await_resubmit';
        if ($decision) {
            $res = OrderService::verifyCardToCardReceipt($id, true);
            $okMsg = 'فیش کارت‌به‌کارت تأیید شد.';
        } else {
            $res = OrderService::rejectCardToCardReceiptWithReason($id, $reason, $rejectMode);
            $okMsg = $rejectMode === 'cancel'
                ? 'فیش کارت‌به‌کارت رد شد، سفارش لغو گردید و موجودی به انبار بازگردانده شد.'
                : 'فیش کارت‌به‌کارت رد شد و سفارش در انتظار ارسال فیش اصلاح‌شده باقی ماند.';
        }
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? $okMsg : $res['error']);
        redirect('order_detail.php?id=' . $id);
    }

    if ($action === 'update_status') {
        $newStatus = trim($_POST['status'] ?? '');
        if (isset($statusLabels[$newStatus])) {
            if ($newStatus !== $order['status']) {
                $trackingRaw = isset($_POST['tracking_code']) ? trim($_POST['tracking_code']) : '';
                $tracking = $trackingRaw !== '' ? $trackingRaw : null;
                $res = OrderService::updateOrderStatus($id, $newStatus, $tracking);
                setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'وضعیت سفارش به‌روزرسانی شد.' : $res['error']);
            } else {
                setFlash('info', 'وضعیت سفارش تغییری نکرد.');
            }
        }
        redirect('order_detail.php?id=' . $id);
    }
}

$items = OrderService::getOrderItemsWithGallery($id);
$orderBoxes = OrderService::getOrderBoxes($id);
$boxItemsByBoxId = [];
$standaloneItems = [];
foreach ($items as $it) {
    $bid = (int) ($it['order_box_id'] ?? 0);
    if ($bid > 0) {
        $boxItemsByBoxId[$bid][] = $it;
    } else {
        $standaloneItems[] = $it;
    }
}
$orderGiftItems = getOrderGiftItems($id);
$giftableItems = getGiftableItems();

$pageTitle = 'سفارش ' . $order['order_code'];
$profitability = getOrderProfitability($id);
$invoiceFooterNote = getSetting('invoice_footer_note', 'از خرید و اعتماد شما به جوراب AB سپاسگزاریم.');

renderView('admin/order_detail', compact('pageTitle', 'order', 'items', 'orderBoxes', 'boxItemsByBoxId', 'standaloneItems', 'statusLabels', 'orderGiftItems', 'giftableItems', 'profitability', 'invoiceFooterNote'));


<?php
/**
 * Retry payment for an existing order whose payment previously failed or
 * wasn't completed. The order and its items already exist; this page just
 * fires a new request to Zarinpal.
 */

require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/');
}

verifyCsrf();
$code = $_POST['code'] ?? '';

$order = OrderService::findByCodeForCurrentViewer(is_string($code) ? $code : '');

if (!$order) {
    redirect('/');
}

if (($order['payment_method'] ?? 'zarinpal') !== 'zarinpal') {
    redirect('/order/success/' . $order['order_code']);
}

if (getSetting('payment_zarinpal_enabled', '1') !== '1') {
    redirect('/order/failed/' . $order['order_code'] . '?err=' . urlencode('پرداخت زرین‌پال در حال حاضر غیرفعال است.'));
}

if ($order['payment_status'] === 'paid') {
    redirect('/order/success/' . $order['order_code']);
}

if (in_array($order['status'], ['cancelled', 'processing', 'shipped', 'delivered'], true)) {
    $msg = $order['status'] === 'cancelled'
        ? 'این سفارش لغو شده و امکان پرداخت آن وجود ندارد.'
        : 'این سفارش در وضعیت فعلی امکان پرداخت مجدد ندارد.';
    redirect('/order/failed/' . $order['order_code'] . '?err=' . urlencode($msg));
}

$callbackUrl = rtrim(SITE_URL, '/') . '/payment/zarinpal_callback.php';
$payResult = ZarinpalService::request((int) $order['total'], 'پرداخت سفارش ' . $order['order_code'], $callbackUrl, $order['phone'], $order['email']);

if ($payResult['ok']) {
    OrderService::setPaymentAuthority((int) $order['id'], (string) $payResult['authority'], (int) $order['total'], 'zarinpal');
    redirect($payResult['pay_url']);
}

redirect('/order/failed/' . $order['order_code'] . '?err=' . urlencode($payResult['error']));

<?php
/**
 * Payment-failure page controller (after an unsuccessful return from
 * Zarinpal, or a gateway connection error)
 */

$code = $_GET['code'] ?? '';
$errorMessage = $_GET['err'] ?? null;
$order = OrderService::findByCodeForCurrentViewer($code);

if (!$order) {
    http_response_code(404);
    require __DIR__ . '/not_found.php';
    return;
}

if (($order['payment_status'] ?? '') === 'paid' && ($order['status'] ?? '') !== 'cancelled') {
    redirect('/order/success/' . $order['order_code']);
}

if (is_string($errorMessage) && mb_strlen($errorMessage) > 250) {
    $errorMessage = mb_substr($errorMessage, 0, 250);
}

$canRetryPayment = OrderService::canRetryZarinpalPayment($order);
$pageTitle = 'پرداخت ناموفق';
renderView('site/order_failed', compact('pageTitle', 'order', 'errorMessage', 'canRetryPayment'));

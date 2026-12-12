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

$canRetryPayment = OrderService::canRetryZarinpalPayment($order);
$pageTitle = 'پرداخت ناموفق';
renderView('site/order_failed', compact('pageTitle', 'order', 'errorMessage', 'canRetryPayment'));

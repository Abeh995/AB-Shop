<?php
/**
 * Order-success page controller
 */

$code = $_GET['code'] ?? '';
$order = OrderService::findByCodeForCurrentViewer($code);

if (!$order) {
    http_response_code(404);
    require __DIR__ . '/not_found.php';
    return;
}

if (
    ($order['status'] ?? '') === 'cancelled'
    || (($order['payment_method'] ?? '') === 'card_to_card' && ($order['payment_status'] ?? '') === 'failed')
    || (
        ($order['payment_method'] ?? '') === 'zarinpal'
        && in_array((string) ($order['payment_status'] ?? ''), ['unpaid', 'failed'], true)
        && (float) ($order['total'] ?? 0) > 0
    )
) {
    redirect('/order/failed/' . $order['order_code']);
}

$pageTitle = 'ثبت سفارش موفق';
$cardToCardPendingReview = $order['payment_method'] === 'card_to_card' && $order['payment_status'] === 'unpaid';
renderView('site/order_success', compact('pageTitle', 'order', 'cardToCardPendingReview'));

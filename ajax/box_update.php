<?php
require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isStorefrontAjaxRequest()) {
        jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است.'], 405);
    }
    redirect('/cart');
}

verifyCsrf();

$boxUuid = trim((string) ($_POST['box_uuid'] ?? ''));
$qty = max(0, (int) ($_POST['qty'] ?? 1));

if ($boxUuid === '') {
    respondCartMutation(false, 'شناسه باکس معتبر نیست.', true);
}

cartUpdateBoxQty($boxUuid, $qty);

$msg = $qty <= 0
    ? 'باکس از سبد خرید حذف شد.'
    : 'تعداد باکس در سبد خرید به‌روزرسانی شد.';

respondCartMutation(true, $msg, true, [
    'free_shipping' => getFreeShippingProgress(cartDetails()),
]);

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
if ($boxUuid === '') {
    respondCartMutation(false, 'شناسه باکس معتبر نیست.', true);
}

cartRemoveBox($boxUuid);

respondCartMutation(true, 'باکس از سبد خرید حذف شد.', true, [
    'free_shipping' => getFreeShippingProgress(cartDetails()),
]);

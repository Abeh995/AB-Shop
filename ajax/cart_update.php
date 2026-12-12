<?php
require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isStorefrontAjaxRequest()) {
        jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است'], 405);
    }
    redirect('/cart');
}

verifyCsrf();
$key = (string) ($_POST['key'] ?? '');
$qty = max(0, (int) ($_POST['qty'] ?? 1));

if ($qty <= 0) {
    cartUpdateQty($key, 0);
    respondCartMutation(true, 'محصول از سبد خرید حذف شد.', true, ['clamped' => false]);
}

[$productId, $variantId] = array_pad(array_map('intval', explode('-', $key)), 2, 0);
$availableStock = cartGetLiveStock($productId, $variantId > 0 ? $variantId : null);

if ($availableStock === null || $availableStock <= 0) {
    respondCartMutation(false, 'این کالا یا تنوع انتخاب‌شده در حال حاضر ناموجود است.', true, [
        'clamped' => true,
        'available_stock' => 0,
    ]);
}

$clamped = false;
if ($qty > $availableStock) {
    $qty = $availableStock;
    $clamped = true;
}

cartUpdateQty($key, $qty);

$msg = $clamped
    ? 'موجودی این کالا ' . toPersianDigits((string) $availableStock) . ' عدد است و تعداد در سبد به حداکثر موجودی تنظیم شد.'
    : 'تعداد محصول در سبد خرید به‌روزرسانی شد.';
respondCartMutation(true, $msg, true, [
    'clamped' => $clamped,
    'available_stock' => $availableStock,
]);

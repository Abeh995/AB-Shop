<?php
require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است.'], 405);
}

verifyCsrf();

$templateId = (int) ($_POST['template_id'] ?? 0);
$rawSlots = $_POST['slots'] ?? [];
if (is_string($rawSlots)) {
    $decoded = json_decode($rawSlots, true);
    $rawSlots = is_array($decoded) ? $decoded : [];
}
if (!is_array($rawSlots)) {
    $rawSlots = [];
}

$giftWrap = !empty($_POST['gift_wrap']);
$giftNote = trim((string) ($_POST['gift_note'] ?? ''));
$qty = max(1, (int) ($_POST['qty'] ?? 1));

$result = cartAddBox($templateId, $rawSlots, $giftWrap, $giftNote, $qty);
if (empty($result['ok'])) {
    jsonResponse([
        'ok' => false,
        'message' => (string) ($result['error'] ?? 'خطا در افزودن باکس به سبد خرید.'),
    ], 200);
}

$cartCount = cartCount();
$freeShipping = getFreeShippingProgress(cartDetails());

jsonResponse([
    'ok' => true,
    'message' => 'باکس اختصاصی شما به سبد خرید اضافه شد.',
    'box_uuid' => $result['box_uuid'] ?? '',
    'cartCount' => $cartCount,
    'cart_count' => $cartCount,
    'free_shipping' => $freeShipping,
]);

<?php
/**
 * Card-to-card payment page — shown after checkout details are validated.
 * The order is created only after a receipt has been uploaded and submitted.
 */

requireCustomer();
requireVerifiedCustomerPhone('/payment/card-to-card');

$pending = $_SESSION['pending_card_to_card_checkout'] ?? null;
if (!is_array($pending)) {
    redirect('/checkout');
}

$cardNumber = trim((string) getSetting('card_to_card_number', ''));
$cardHolder = trim((string) getSetting('card_to_card_holder', ''));
$cardNote = trim((string) getSetting('card_to_card_note', ''));
$storeBankName = trim((string) getSetting('store_bank_name', ''));
$storeShaba = trim((string) getSetting('store_shaba', ''));
if ($cardNumber === '' || $cardHolder === '') {
    unset($_SESSION['pending_card_to_card_checkout']);
    setFlash('error', 'اطلاعات پرداخت کارت‌به‌کارت هنوز توسط فروشگاه تکمیل نشده است.');
    redirect('/checkout');
}

$pageTitle = 'پرداخت کارت‌به‌کارت';
$errors = [];

$cart = cartDetails();
if (empty($cart['items'])) {
    unset($_SESSION['pending_card_to_card_checkout']);
    redirect('/cart');
}
if (getSetting('store_order_status', 'active') === 'paused') {
    setFlash('error', getSetting('store_paused_message', 'ثبت سفارش موقتاً متوقف شده است.'));
    redirect('/cart');
}
$minOrderAmount = (int) getSetting('min_order_amount', '0');
if ($minOrderAmount > 0 && $cart['subtotal'] < $minOrderAmount) {
    setFlash('error', 'حداقل مبلغ سفارش ' . number_format($minOrderAmount) . ' تومان است.');
    redirect('/cart');
}

$shippingPreview = calculateShippingCost($pending['province'], $cart['subtotal']);
$appliedCoupon = $_SESSION['coupon'] ?? null;
$discount = 0;
if ($appliedCoupon) {
    $check = CouponService::validate($appliedCoupon['code'], $cart['subtotal'], $pending['phone'] ?? null, (int) ($shippingPreview['cost'] ?? 0), $cart['items'] ?? [], (int) ($_SESSION['customer_id'] ?? 0) ?: null);
    if ($check['ok']) {
        $discount = $check['discount'];
    } else {
        unset($_SESSION['coupon']);
        $appliedCoupon = null;
    }
}
$postOrderResult = validatePostOrderSelection($_SESSION['post_order_selection'] ?? [], (int) $cart['subtotal']);
$grandTotal = (int) max(0, $cart['subtotal'] - $discount + $shippingPreview['cost'] + $postOrderResult['total']);
$receiptUploaded = CardToCardReceiptService::hasPending();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if ($grandTotal > 0 && !CardToCardReceiptService::hasPending()) {
        $errors[] = 'لطفاً تصویر فیش واریز را بارگذاری کنید.';
    } else {
        $result = OrderService::createFromCheckout($pending, 'card_to_card');
        if ($result['ok']) {
            unset($_SESSION['pending_card_to_card_checkout']);
            if ((int) ($result['total'] ?? 0) <= 0) {
                $done = OrderService::completeFreeOrder((int) $result['order_id']);
                if ($done['ok']) redirect('/order/success/' . $result['order_code']);
                redirect('/order/failed/' . $result['order_code'] . '?err=' . urlencode($done['error']));
            }
            dispatchSmsEvent('admin_c2c_receipt', [
                'order_code'     => $result['order_code'],
                'customer_name'  => $pending['customer_name'] ?? '',
                'customer_phone' => $pending['phone'] ?? '',
                'total_price'    => number_format((int) ($result['total'] ?? 0)),
                'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
            ]);
            redirect('/order/success/' . $result['order_code']);
        }
        $errors[] = $result['error'];
    }
    $receiptUploaded = CardToCardReceiptService::hasPending();
}

renderView('site/card_to_card', compact(
    'pageTitle', 'errors', 'pending', 'cardNumber', 'cardHolder', 'cardNote',
    'storeBankName', 'storeShaba',
    'cart', 'discount', 'appliedCoupon', 'postOrderResult', 'shippingPreview',
    'grandTotal', 'receiptUploaded'
));

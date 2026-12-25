<?php
/**
 * Checkout controller — collects customer details and routes to payment flow.
 */
if (!isCustomerLoggedIn()) {
    setFlash('info', 'برای نهایی کردن سفارش ابتدا وارد حساب شوید.');
    redirect('/login?next=' . urlencode('/checkout'));
}
requireVerifiedCustomerPhone('/checkout');

$pageTitle = 'تسویه حساب';
$errors = [];
$prefillCustomer = currentCustomer() ?: [];
$cart = cartDetails();
if (empty($cart['items']) && empty($cart['boxes'])) redirect('/cart');
if (getSetting('store_order_status', 'active') === 'paused') { setFlash('error', getSetting('store_paused_message', 'ثبت سفارش موقتاً متوقف شده است.')); redirect('/cart'); }
$minOrderAmount = (int) getSetting('min_order_amount', '0');
if ($minOrderAmount > 0 && $cart['subtotal'] < $minOrderAmount) { setFlash('error', 'حداقل مبلغ سفارش ' . number_format($minOrderAmount) . ' تومان است.'); redirect('/cart'); }

$postOrderResult = validatePostOrderSelection($_SESSION['post_order_selection'] ?? [], (int) ($cart['subtotal'] ?? 0));
$zarinpalEnabled = getSetting('payment_zarinpal_enabled', '1') === '1';
$cardToCardConfigured = getSetting('card_to_card_number', '') !== '' && getSetting('card_to_card_holder', '') !== '';
$paymentMethodsAvailable = $zarinpalEnabled || $cardToCardConfigured;

$formData = [
    'customer_name' => $prefillCustomer['full_name'] ?? '',
    'phone' => $prefillCustomer['phone'] ?? '',
    'email' => $prefillCustomer['email'] ?? '',
    'province' => '', 'city' => '', 'address' => '', 'postal_code' => '', 'notes' => '',
];
$acceptTerms = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    foreach ($formData as $k => $v) $formData[$k] = trim($_POST[$k] ?? '');
    $paymentMethod = $_POST['payment_method'] ?? '';
    $acceptTerms = ($_POST['accept_terms'] ?? '') === '1';
    $errors = OrderService::validateCheckoutData($formData);
    if (!$acceptTerms) $errors[] = 'لطفاً برای ثبت سفارش، قوانین و مقررات فروشگاه را مطالعه و تایید کنید.';

    if (!$paymentMethodsAvailable) $errors[] = 'هیچ روش پرداخت فعالی تنظیم نشده است.';
    elseif ($paymentMethod === 'zarinpal' && !$zarinpalEnabled) $errors[] = 'پرداخت زرین‌پال غیرفعال است.';
    elseif ($paymentMethod === 'card_to_card' && !$cardToCardConfigured) $errors[] = 'پرداخت کارت‌به‌کارت پیکربندی نشده است.';
    elseif (!in_array($paymentMethod, ['zarinpal', 'card_to_card'], true)) $errors[] = 'روش پرداخت نامعتبر است.';

    if (!$errors && $paymentMethod === 'card_to_card') {
        $shipEst = calculateShippingCost($formData['province'], $cart['subtotal'], [
            'has_box' => !empty($cart['has_box']),
            'total_units_count' => (int) ($cart['total_units_count'] ?? 0),
        ]);
        $estDiscount = 0;
        if (!empty($_SESSION['coupon'])) {
            $estCheck = CouponService::validate($_SESSION['coupon']['code'], $cart['subtotal'], $formData['phone'] ?: ($prefillCustomer['phone'] ?? null), (int) $shipEst['cost'], $cart['items'] ?? [], (int) ($_SESSION['customer_id'] ?? 0) ?: null);
            if ($estCheck['ok']) {
                $estDiscount = (int) $estCheck['discount'];
            }
        }
        $estTotal = (int) max(0, $cart['subtotal'] - $estDiscount + (int) $shipEst['cost'] + (int) $postOrderResult['total']);
        if ($estTotal <= 0) {
            $result = OrderService::createFromCheckout($formData, 'card_to_card');
            if ($result['ok']) {
                $done = OrderService::completeFreeOrder((int) $result['order_id']);
                if ($done['ok']) redirect('/order/success/' . $result['order_code']);
                redirect('/order/failed/' . $result['order_code'] . '?err=' . urlencode($done['error']));
            }
            $errors[] = $result['error'];
        } else {
            $_SESSION['pending_card_to_card_checkout'] = $formData;
            CardToCardReceiptService::discardPending();
            redirect('/payment/card-to-card');
        }
    } elseif (!$errors && $paymentMethod === 'zarinpal') {
        $result = OrderService::createFromCheckout($formData, 'zarinpal');
        if ($result['ok']) {
            if ((int) $result['total'] <= 0) {
                $done = OrderService::completeFreeOrder((int) $result['order_id']);
                if ($done['ok']) redirect('/order/success/' . $result['order_code']);
                redirect('/order/failed/' . $result['order_code'] . '?err=' . urlencode($done['error']));
            }
            $callbackUrl = rtrim(SITE_URL, '/') . '/payment/zarinpal_callback.php';
            $pay = ZarinpalService::request((int)$result['total'], 'پرداخت سفارش ' . $result['order_code'], $callbackUrl, $formData['phone'], $formData['email'] ?: null);
            if ($pay['ok']) {
                OrderService::setPaymentAuthority((int)$result['order_id'], (string)$pay['authority'], (int)$result['total'], 'zarinpal');
                redirect($pay['pay_url']);
            }
            redirect('/order/failed/' . $result['order_code'] . '?err=' . urlencode($pay['error']));
        }
        $errors[] = $result['error'];
    }
}

$shippingPreview = calculateShippingCost($formData['province'], $cart['subtotal'], [
    'has_box' => !empty($cart['has_box']),
    'total_units_count' => (int) ($cart['total_units_count'] ?? 0),
]);
$appliedCoupon = $_SESSION['coupon'] ?? null;
$discount = 0;
if ($appliedCoupon) {
    $custPhone = $formData['phone'] ?: ($prefillCustomer['phone'] ?? null);
    $check = CouponService::validate($appliedCoupon['code'], $cart['subtotal'], $custPhone, (int)$shippingPreview['cost'], $cart['items'] ?? [], (int) ($_SESSION['customer_id'] ?? 0) ?: null);
    if ($check['ok']) {
        $discount = $check['discount'];
    } else {
        unset($_SESSION['coupon']);
        $appliedCoupon = null;
    }
}

renderView('site/checkout', compact('pageTitle', 'errors', 'cart', 'appliedCoupon', 'discount', 'formData', 'acceptTerms', 'postOrderResult', 'shippingPreview', 'zarinpalEnabled', 'cardToCardConfigured', 'paymentMethodsAvailable'));

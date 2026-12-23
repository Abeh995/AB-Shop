<?php
/**
 * Customer account page — editable profile info, current cart, order history
 */

requireCustomer();
$customer = currentCustomer();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (($_POST['form_action'] ?? '') === 'cancel_waitlist') {
        $wPid = (int) ($_POST['product_id'] ?? 0);
        $wVid = !empty($_POST['variant_id']) ? (int) $_POST['variant_id'] : null;
        StockNotificationService::unsubscribe((int) $customer['id'], $wPid, $wVid);
        setFlash('success', 'درخواست اطلاع‌رسانی موجودی لغو شد.');
        redirect('/account');
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    $res = CustomerService::updateProfile((int) $customer['id'], $fullName, $email);
    if (!$res['ok']) {
        $errors[] = $res['error'];
    } else {
        setFlash('success', 'اطلاعات پروفایل به‌روزرسانی شد.' . ($res['email_changed'] && $email !== '' ? ' برای فعال‌سازی، ایمیل جدید را تایید کنید.' : ''));
        redirect('/account');
    }
}

$customer = CustomerService::getById((int) $customer['id']) ?? $customer;
$cart = cartDetails();
$postOrderResult = validatePostOrderSelection($_SESSION['post_order_selection'] ?? [], (int) ($cart['subtotal'] ?? 0), false);
$orders = CustomerService::getOrders((int) $customer['id']);
$waitlistItems = StockNotificationService::getCustomerActiveWaitlist((int) $customer['id']);
$statusLabels = OrderService::statusLabels();
$paymentLabels = ['unpaid' => 'در انتظار پرداخت', 'paid' => 'پرداخت‌شده', 'failed' => 'ناموفق'];
$paymentMethodLabels = ['zarinpal' => 'زرین‌پال', 'card_to_card' => 'کارت‌به‌کارت'];

$pageTitle = 'حساب کاربری';
renderView('site/account', compact('pageTitle', 'customer', 'cart', 'postOrderResult', 'orders', 'waitlistItems', 'statusLabels', 'paymentLabels', 'paymentMethodLabels', 'errors'));

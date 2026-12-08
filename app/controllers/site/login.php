<?php
/**
 * Customer login controller (unified phone/email + password/OTP).
 */

$next = sanitizeAuthNextPath($_GET['next'] ?? $_POST['next'] ?? '/account');

if (isCustomerLoggedIn()) {
    redirect($next);
}

$pageTitle = 'ورود به حساب کاربری';
$activeTab = 'login';
$error = '';
$identifierValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $identifierValue = trim($_POST['identifier'] ?? ($_POST['phone'] ?? ''));
    $secret = $_POST['secret'] ?? ($_POST['password'] ?? '');

    $result = attemptCustomerLoginByIdentifier($identifierValue, $secret);
    if ($result['ok']) {
        redirect($next);
    } elseif (!empty($result['needs_verification']) && !empty($result['customer_id']) && !empty($result['phone'])) {
        $_SESSION['pending_auth_next'] = $next;
        VerificationService::sendCode((int) $result['customer_id'], 'phone', (string) $result['phone']);
        setFlash('info', 'حساب شما هنوز احراز نشده؛ کد تایید مجدد برای شما پیامک شد.');
        redirect('/verify-phone');
    } else {
        $error = $result['error'] ?? 'اطلاعات ورود نادرست است.';
    }
}

renderView('site/login', compact('pageTitle', 'activeTab', 'error', 'identifierValue', 'next'));

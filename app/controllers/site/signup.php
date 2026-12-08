<?php
/**
 * Customer signup controller (minimal mobile-first registration).
 */

$next = sanitizeAuthNextPath($_GET['next'] ?? $_POST['next'] ?? '/account');

if (isCustomerLoggedIn()) {
    redirect($next);
}

$pageTitle = 'ثبت‌نام حساب کاربری';
$activeTab = 'signup';
$errors = [];

$formData = [
    'phone' => '',
    'full_name' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $formData['phone'] = trim($_POST['phone'] ?? '');
    $formData['full_name'] = trim($_POST['full_name'] ?? '');
    $password = $_POST['password'] ?? '';
    $_SESSION['pending_auth_next'] = $next;

    $result = customerSignup($formData['phone'], $password, $formData['full_name'] ?: null, null);
    if ($result['ok']) {
        $normalizedPhone = normalizeCustomerDigits($formData['phone']);
        if (preg_match('/^\+?98(9[0-9]{9})$/', $normalizedPhone, $m)) {
            $normalizedPhone = '0' . $m[1];
        }
        VerificationService::sendCode((int) $result['customer_id'], 'phone', $normalizedPhone);
        redirect('/verify-phone');
    } else {
        $errors[] = $result['error'];
    }
}

renderView('site/signup', compact('pageTitle', 'activeTab', 'errors', 'next', 'formData'));

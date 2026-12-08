<?php
require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است.'], 405);
}

verifyCsrf();

$next = sanitizeAuthNextPath($_POST['next'] ?? '/account');

if (isCustomerLoggedIn()) {
    jsonResponse(['ok' => true, 'redirect' => $next]);
}

$phone = trim($_POST['phone'] ?? '');
$fullName = trim($_POST['full_name'] ?? '');
$password = $_POST['password'] ?? '';

$_SESSION['pending_auth_next'] = $next;

$result = customerSignup($phone, $password, $fullName !== '' ? $fullName : null, null);
if (!$result['ok'] || empty($result['customer_id'])) {
    jsonResponse([
        'ok' => false,
        'message' => $result['error'] ?? 'خطا در ثبت اطلاعات.',
    ], 422);
}

$normalizedPhone = normalizeCustomerDigits($phone);
if (preg_match('/^\+?98(9[0-9]{9})$/', $normalizedPhone, $m)) {
    $normalizedPhone = '0' . $m[1];
}

$sendResult = VerificationService::sendCode((int) $result['customer_id'], 'phone', $normalizedPhone);
$maskedPhone = maskCustomerTarget($normalizedPhone, 'phone');

jsonResponse([
    'ok' => true,
    'step' => 'verify_phone',
    'masked_phone' => $maskedPhone,
    'wait_seconds' => $sendResult['wait_seconds'] ?? 60,
    'message' => $sendResult['ok']
        ? "کد تایید ۶ رقمی به شماره {$maskedPhone} پیامک شد."
        : ($sendResult['error'] ?? 'کد تایید برای شما ارسال شد.'),
]);

<?php
require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است.'], 405);
}

verifyCsrf();

$customerId = pendingCustomerId();
if (!$customerId) {
    jsonResponse(['ok' => false, 'message' => 'نشست ثبت‌نام منقضی شده است. لطفاً دوباره تلاش کنید.'], 401);
}

$customer = CustomerService::getById($customerId);
if (!$customer) {
    jsonResponse(['ok' => false, 'message' => 'حساب کاربری یافت نشد.'], 404);
}

$action = $_POST['action'] ?? 'verify';
if ($action === 'resend') {
    $res = VerificationService::sendCode($customerId, 'phone', (string) $customer['phone']);
    if (!$res['ok']) {
        $status = !empty($res['wait_seconds']) ? 429 : 503;
        jsonResponse([
            'ok' => false,
            'message' => $res['error'] ?? 'امکان ارسال مجدد وجود ندارد.',
            'wait_seconds' => $res['wait_seconds'] ?? null,
        ], $status);
    }
    if (!empty($res['not_configured'])) {
        jsonResponse([
            'ok' => false,
            'not_configured' => true,
            'message' => 'سرویس پیامک در حال حاضر پیکربندی نشده است؛ لطفاً با پشتیبانی تماس بگیرید.',
        ], 503);
    }
    jsonResponse([
        'ok' => true,
        'wait_seconds' => 60,
        'message' => 'کد تایید جدید به شماره موبایل شما پیامک شد.',
    ]);
}

$code = normalizeCustomerDigits(trim($_POST['code'] ?? ''));
if (!preg_match('/^[0-9]{6}$/', $code)) {
    jsonResponse(['ok' => false, 'message' => 'لطفاً کد ۶ رقمی معتبر وارد کنید.'], 422);
}

$verifyResult = VerificationService::verifyCode($customerId, 'phone', $code);
if (!$verifyResult['ok']) {
    jsonResponse(['ok' => false, 'message' => $verifyResult['error'] ?? 'کد وارد شده نادرست است.'], 422);
}

completeCustomerLogin($customerId);
$next = sanitizeAuthNextPath($_SESSION['pending_auth_next'] ?? '/account');
unset($_SESSION['pending_auth_next']);

jsonResponse([
    'ok' => true,
    'redirect' => $next,
    'message' => 'شماره موبایل تایید شد و به حساب خود وارد شدید.',
]);

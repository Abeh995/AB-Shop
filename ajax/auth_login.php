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

$identifier = trim($_POST['identifier'] ?? ($_POST['phone'] ?? ''));
$secret = $_POST['secret'] ?? ($_POST['password'] ?? '');

if ($identifier === '' || $secret === '') {
    jsonResponse(['ok' => false, 'message' => 'لطفاً شماره موبایل/ایمیل و رمز عبور یا کد یک‌بارمصرف را وارد کنید.'], 422);
}

$result = attemptCustomerLoginByIdentifier($identifier, $secret);
if ($result['ok']) {
    jsonResponse([
        'ok' => true,
        'redirect' => $next,
        'message' => 'ورود با موفقیت انجام شد.',
    ]);
}

if (!empty($result['needs_verification']) && !empty($result['customer_id']) && !empty($result['phone'])) {
    $_SESSION['pending_auth_next'] = $next;
    $sendResult = VerificationService::sendCode((int) $result['customer_id'], 'phone', (string) $result['phone']);
    if (!$sendResult['ok']) {
        $status = !empty($sendResult['wait_seconds']) ? 429 : 503;
        jsonResponse([
            'ok' => false,
            'needs_verification' => true,
            'masked_phone' => maskCustomerTarget((string) $result['phone'], 'phone'),
            'wait_seconds' => $sendResult['wait_seconds'] ?? null,
            'message' => $sendResult['error'] ?? 'حساب شما هنوز تایید نشده است و ارسال پیامک با خطا مواجه شد.',
        ], $status);
    }
    $msg = !empty($sendResult['not_configured'])
        ? 'حساب شما هنوز تایید نشده است، اما سرویس پیامک در حال حاضر پیکربندی نشده است.'
        : 'حساب شما هنوز تایید نشده است؛ کد ۶ رقمی به شماره موبایل شما پیامک شد.';
    jsonResponse([
        'ok' => false,
        'needs_verification' => true,
        'not_configured' => !empty($sendResult['not_configured']),
        'masked_phone' => maskCustomerTarget((string) $result['phone'], 'phone'),
        'wait_seconds' => 60,
        'message' => $msg,
    ]);
}

jsonResponse([
    'ok' => false,
    'message' => $result['error'] ?? 'اطلاعات ورود نادرست است.',
], 401);

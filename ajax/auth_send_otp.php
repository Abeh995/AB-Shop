<?php
require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است.'], 405);
}

verifyCsrf();

$identifier = trim($_POST['identifier'] ?? '');
if ($identifier === '') {
    jsonResponse(['ok' => false, 'message' => 'لطفاً شماره موبایل یا ایمیل خود را وارد کنید.'], 422);
}

$lookup = findCustomerByIdentifier($identifier);
if ($lookup['channel'] === null) {
    jsonResponse(['ok' => false, 'message' => $lookup['error'] ?? 'شناسه وارد شده معتبر نیست.'], 422);
}

// If the identifier is valid in format but no customer exists, return neutral error or specific guidance
if (!$lookup['ok'] || !$lookup['customer']) {
    usleep(300000);
    jsonResponse([
        'ok' => false,
        'message' => $lookup['error'] ?? 'حسابی با این مشخصات یافت نشد. لطفاً ابتدا ثبت‌نام کنید.',
    ], 404);
}

$customer = $lookup['customer'];
$channel = $lookup['channel'];
$target = $lookup['target'];

$sendResult = VerificationService::sendCode((int) $customer['id'], $channel, $target);
if (!$sendResult['ok']) {
    $status = !empty($sendResult['wait_seconds']) ? 429 : 503;
    jsonResponse([
        'ok' => false,
        'message' => $sendResult['error'] ?? 'امکان ارسال کد در حال حاضر وجود ندارد.',
        'wait_seconds' => $sendResult['wait_seconds'] ?? null,
    ], $status);
}

if (!empty($sendResult['not_configured'])) {
    jsonResponse([
        'ok' => false,
        'not_configured' => true,
        'message' => $channel === 'phone'
            ? 'سرویس پیامک در حال حاضر پیکربندی نشده است؛ لطفاً با پشتیبانی تماس بگیرید.'
            : 'سرویس ایمیل در حال حاضر پیکربندی نشده است؛ لطفاً با پشتیبانی تماس بگیرید.',
    ], 503);
}

$masked = maskCustomerTarget($target, $channel);
$channelLabel = $channel === 'phone' ? 'پیامک' : 'ایمیل';

jsonResponse([
    'ok' => true,
    'channel' => $channel,
    'masked_target' => $masked,
    'wait_seconds' => 60,
    'message' => "کد تایید ۶ رقمی به {$masked} ({$channelLabel}) ارسال شد.",
]);

<?php
require_once __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'روش درخواست نامعتبر است.'], 405);
}

verifyCsrf();

$customer = currentCustomer();
$productId = (int) ($_POST['product_id'] ?? 0);
$rawVariant = trim((string) ($_POST['variant_id'] ?? ''));
$variantId = ($rawVariant !== '' && (int) $rawVariant > 0) ? (int) $rawVariant : null;
$action = ($_POST['action'] ?? 'subscribe') === 'unsubscribe' ? 'unsubscribe' : 'subscribe';

if (!$customer) {
    $redirectTarget = trim((string) ($_POST['redirect'] ?? ''));
    if ($redirectTarget === '' || $redirectTarget[0] !== '/') {
        $redirectTarget = '/';
        if ($productId > 0) {
            $slugStmt = db()->prepare('SELECT slug FROM products WHERE id = ? LIMIT 1');
            $slugStmt->execute([$productId]);
            $slug = $slugStmt->fetchColumn();
            if ($slug) {
                $redirectTarget = '/product/' . rawurlencode((string) $slug);
            }
        }
    }
    jsonResponse([
        'ok'            => false,
        'requires_auth' => true,
        'login_url'     => '/login?redirect=' . rawurlencode($redirectTarget),
        'message'       => 'برای ثبت اطلاع‌رسانی موجود شدن، ابتدا وارد حساب کاربری خود شوید.',
    ], 401);
}

$customerId = (int) $customer['id'];
if ($action === 'unsubscribe') {
    $res = StockNotificationService::unsubscribe($customerId, $productId, $variantId);
    $message = $res['ok'] ? 'اطلاع‌رسانی برای این گزینه لغو شد.' : ($res['error'] ?? 'خطا در لغو اطلاع‌رسانی.');
} else {
    $res = StockNotificationService::subscribe($customerId, $productId, $variantId);
    if ($res['ok']) {
        $message = !empty($res['already_subscribed'])
            ? 'شما قبلاً در لیست انتظار این گزینه ثبت شده‌اید.'
            : 'ثبت شد! به محض موجود شدن به شما اطلاع می‌دهیم.';
    } else {
        $message = $res['error'] ?? 'خطا در ثبت درخواست.';
    }
}

$settings = StockNotificationService::getSettings();
$counts = StockNotificationService::getProductWaitlistCounts($productId);

jsonResponse([
    'ok'                 => (bool) $res['ok'],
    'subscribed'         => (bool) ($res['subscribed'] ?? false),
    'message'            => $message,
    'target_count'       => (int) ($res['count'] ?? 0),
    'total_count'        => (int) ($counts['total'] ?? 0),
    'social_proof_min'   => (int) ($settings['social_proof_min'] ?? 3),
    'variant_id'         => $variantId,
], $res['ok'] ? 200 : 422);

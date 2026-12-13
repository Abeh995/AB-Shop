<?php
/**
 * Return point from the Zarinpal gateway after payment (successful or not)
 * Zarinpal redirects the customer to this URL with these parameters:
 * ?Authority=...&Status=OK|NOK
 */

require_once __DIR__ . '/../app/bootstrap.php';

$authority = $_GET['Authority'] ?? '';
$status = $_GET['Status'] ?? '';

if ($authority === '') {
    redirect('/');
}

$pdo = db();
$order = OrderService::findOrderByPaymentAuthority($authority, 'zarinpal');

if (!$order) {
    // No order was found with this Authority (an invalid/duplicate link)
    redirect('/');
}

// Fast path: if it was already verified and paid, avoid calling the gateway again.
if ($order['payment_status'] === 'paid') {
    OrderService::grantOrderSessionAccess($order['order_code']);
    redirect('/order/success/' . $order['order_code']);
}

if ($status !== 'OK') {
    try {
        $pdo->beginTransaction();
        $lockStmt = $pdo->prepare("SELECT payment_status, order_code FROM orders WHERE id = ? FOR UPDATE");
        $lockStmt->execute([(int) $order['id']]);
        $locked = $lockStmt->fetch();
        if ($locked && $locked['payment_status'] === 'paid') {
            $pdo->commit();
            OrderService::grantOrderSessionAccess($order['order_code']);
            redirect('/order/success/' . $order['order_code']);
        }
        $pdo->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ? AND payment_status != 'paid'")
            ->execute([(int) $order['id']]);
        $pdo->commit();
        OrderService::updatePaymentAttemptStatus($authority, 'failed');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Zarinpal NOK callback update failed for order ' . $order['id'] . ': ' . $e->getMessage());
    }
    OrderService::grantOrderSessionAccess($order['order_code']);
    redirect('/order/failed/' . $order['order_code'] . '?err=' . urlencode('پرداخت توسط شما لغو شد.'));
}

// Call external gateway outside the DB row lock, then re-lock and validate inside a transaction.
$verify = ZarinpalService::verify((int) $order['total'], $authority);

if ($verify['ok']) {
    $refId = (string) ($verify['ref_id'] ?? '');
    $alreadyPaid = false;
    $wasCancelled = false;

    try {
        $pdo->beginTransaction();
        $lockStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
        $lockStmt->execute([(int) $order['id']]);
        $locked = $lockStmt->fetch();

        if (!$locked) {
            $pdo->rollBack();
            redirect('/');
        }
        if ($locked['payment_status'] === 'paid') {
            $alreadyPaid = true;
            $pdo->commit();
        } elseif ($locked['status'] === 'cancelled') {
            // Do not reactivate a cancelled order (its stock/coupon may already be restored).
            $wasCancelled = true;
            $pdo->prepare("UPDATE orders SET payment_ref_id = COALESCE(NULLIF(payment_ref_id, ''), ?) WHERE id = ?")
                ->execute([$refId, (int) $locked['id']]);
            $pdo->commit();
            OrderService::updatePaymentAttemptStatus($authority, 'paid', $refId);
            error_log(sprintf(
                'Manual refund/review required: Zarinpal verified payment (ref_id=%s, authority=%s, total=%s) for cancelled order #%d (%s).',
                $refId,
                $authority,
                (string) $locked['total'],
                (int) $locked['id'],
                (string) $locked['order_code']
            ));
        } else {
            $nextStatus = ($locked['status'] === 'pending') ? 'confirmed' : $locked['status'];
            $pdo->prepare("UPDATE orders SET payment_status = 'paid', payment_ref_id = ?, status = ? WHERE id = ?")
                ->execute([$refId, $nextStatus, (int) $locked['id']]);
            $order = $locked;
            $pdo->commit();
            OrderService::updatePaymentAttemptStatus($authority, 'paid', $refId);
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Zarinpal verify callback DB error for order ' . $order['id'] . ': ' . $e->getMessage());
        OrderService::grantOrderSessionAccess($order['order_code']);
        redirect('/order/failed/' . $order['order_code'] . '?err=' . urlencode('خطا در ثبت نهایی پرداخت. در صورت کسر وجه با پشتیبانی تماس بگیرید.'));
    }

    OrderService::grantOrderSessionAccess($order['order_code']);

    if ($wasCancelled) {
        dispatchSmsEvent('admin_new_order', [
            'order_code'     => $order['order_code'],
            'customer_name'  => ($order['customer_name'] ?? '') . ' [نیاز به استرداد - لغوشده]',
            'customer_phone' => $order['phone'] ?? '',
            'total_price'    => number_format((int) ($order['total'] ?? 0)),
            'payment_method' => 'زرین‌پال (پیگیری: ' . $refId . ')',
            'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
        ]);
        redirect('/order/failed/' . $order['order_code'] . '?err=' . urlencode('این سفارش قبلاً لغو شده است. در صورت کسر وجه، شماره پیگیری ' . $refId . ' برای بررسی و استرداد ثبت شد؛ لطفاً با پشتیبانی تماس بگیرید.'));
    }

    if (!$alreadyPaid) {
        SmsService::notifyOrderConfirmed($order['phone'], $order['order_code']);
        dispatchSmsEvent('order_paid', [
            'order_code'     => $order['order_code'],
            'customer_name'  => $order['customer_name'] ?? '',
            'customer_phone' => $order['phone'] ?? '',
            'total_price'    => number_format((int) ($order['total'] ?? 0)),
            'ref_id'         => $refId,
            'site_title'     => defined('SITE_NAME') ? SITE_NAME : '',
        ], $order['phone']);
    }

    redirect('/order/success/' . $order['order_code']);
} else {
    try {
        $pdo->beginTransaction();
        $lockStmt = $pdo->prepare("SELECT payment_status FROM orders WHERE id = ? FOR UPDATE");
        $lockStmt->execute([(int) $order['id']]);
        $locked = $lockStmt->fetch();
        if ($locked && $locked['payment_status'] === 'paid') {
            $pdo->commit();
            OrderService::grantOrderSessionAccess($order['order_code']);
            redirect('/order/success/' . $order['order_code']);
        }
        $pdo->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ? AND payment_status != 'paid'")
            ->execute([(int) $order['id']]);
        $pdo->commit();
        OrderService::updatePaymentAttemptStatus($authority, 'failed');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Zarinpal verify-fail callback update failed for order ' . $order['id'] . ': ' . $e->getMessage());
    }
    OrderService::grantOrderSessionAccess($order['order_code']);
    redirect('/order/failed/' . $order['order_code'] . '?err=' . urlencode($verify['error']));
}

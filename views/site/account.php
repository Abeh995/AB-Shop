<?php
/**
 * Customer Account Hub — Profile settings, order history, and active cart.
 * Pure presentation; all data prepared by CustomerService and OrderService.
 */
require APP_ROOT . '/views/layout/header.php';
?>

<div class="container section">
    <div class="account-hub-header">
        <div class="account-user-meta">
            <div class="account-avatar">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
            </div>
            <div>
                <h1 class="account-title"><?= !empty($customer['full_name']) ? e($customer['full_name']) : 'کاربر گرامی' ?></h1>
                <p class="account-subtitle">
                    شماره همراه: <span dir="ltr"><?= e($customer['phone']) ?></span>
                    <?php if (!empty($customer['phone_verified_at'])): ?>
                        <span class="badge-verified">✓ تایید شده</span>
                    <?php else: ?>
                        <span class="customer-field-note note-warning">⚠ تایید نشده — <a href="/verify-phone">تایید شماره</a></span>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <a href="/logout" class="account-logout-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            خروج از حساب
        </a>
    </div>

    <?php site_component('alert', ['state' => 'error', 'messages' => $errors ?? []]); ?>

    <div class="account-hub-grid">
        <div class="account-main-col">
            <!-- 1. Orders Section -->
            <div class="customer-card">
                <div class="customer-card-header">
                    <h2>سفارش‌های من</h2>
                    <span class="customer-card-badge"><?= toPersianDigits((string)count($orders)) ?> سفارش</span>
                </div>

                <?php if (!$orders): ?>
                    <?php site_component('empty_state', [
                        'message' => 'هنوز سفارشی ثبت نکرده‌اید.',
                        'actionUrl' => '/',
                        'actionLabel' => 'مشاهده و خرید محصولات',
                        'compact' => true,
                    ]); ?>
                <?php else: ?>
                    <div class="customer-orders-list">
                        <?php foreach ($orders as $o): ?>
                        <div class="customer-order-card">
                            <div class="customer-order-header">
                                <div class="customer-order-code-wrap">
                                    <span class="customer-order-label">کد سفارش:</span>
                                    <strong class="customer-order-code" dir="ltr"><?= e($o['order_code']) ?></strong>
                                </div>
                                <span class="status-pill status-<?= e($o['status']) ?>">
                                    <?= e($statusLabels[$o['status']] ?? $o['status']) ?>
                                </span>
                            </div>
                            <div class="customer-order-details">
                                <div class="customer-order-detail-item">
                                    <span class="customer-order-detail-label">مبلغ کل:</span>
                                    <strong class="customer-order-price"><?= formatPrice($o['total']) ?></strong>
                                </div>
                                <div class="customer-order-detail-item">
                                    <span class="customer-order-detail-label">وضعیت پرداخت:</span>
                                    <span><?= e($paymentLabels[$o['payment_status'] ?? ''] ?? ($o['payment_status'] ?? '—')) ?> (<?= e($paymentMethodLabels[$o['payment_method'] ?? ''] ?? ($o['payment_method'] ?? '—')) ?>)</span>
                                </div>
                                <div class="customer-order-detail-item">
                                    <span class="customer-order-detail-label">تاریخ ثبت:</span>
                                    <span><?= e(appDateTime($o['created_at'], 'shamsi')) ?></span>
                                </div>
                            </div>
                            <div class="customer-order-footer">
                                <a href="/account/order/<?= e($o['order_code']) ?>" class="c-btn c-btn--sm c-btn--outline customer-order-btn">
                                    مشاهده جزئیات و فاکتور &larr;
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2. Profile Edit Card -->
            <div class="customer-card c-mt-6">
                <div class="customer-card-header">
                    <h2>اطلاعات حساب کاربری</h2>
                </div>
                <form method="post" action="/account">
                    <?= csrfField() ?>
                    <div class="c-form-row">
                        <div class="c-form-group">
                            <label for="accFullName">نام و نام‌خانوادگی</label>
                            <input class="c-form-control" id="accFullName" type="text" name="full_name" value="<?= e($customer['full_name'] ?? '') ?>" placeholder="نام خود را وارد کنید">
                        </div>
                        <div class="c-form-group">
                            <label for="accPhone">شماره موبایل</label>
                            <input class="c-form-control" id="accPhone" type="text" dir="ltr" value="<?= e($customer['phone']) ?>" disabled>
                        </div>
                    </div>
                    <div class="c-form-group">
                        <label for="accEmail">ایمیل</label>
                        <input class="c-form-control" id="accEmail" type="email" name="email" dir="ltr" value="<?= e($customer['email'] ?? '') ?>" placeholder="example@email.com">
                        <?php if (!empty($customer['email'])): ?>
                            <?php if (!empty($customer['email_verified_at'])): ?>
                                <span class="customer-field-note note-success">✓ ایمیل تایید شده است</span>
                            <?php else: ?>
                                <span class="customer-field-note note-warning">
                                    ⚠ ایمیل تایید نشده — <a href="/verify-email">تایید ایمیل</a>
                                </span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="c-btn c-btn--primary">ذخیره تغییرات مشخصات</button>
                </form>
            </div>
        </div>

        <!-- 3. Sidebar: Active Cart & Quick Links -->
        <aside class="account-side-col">
            <div class="customer-card">
                <div class="customer-card-header">
                    <h2>سبد خرید فعلی</h2>
                </div>
                <?php if (empty($cart['items'])): ?>
                    <p class="c-text-muted c-text-sm c-mb-0">سبد خرید شما در حال حاضر خالی است.</p>
                <?php else: ?>
                    <div class="account-cart-items">
                        <?php foreach ($cart['items'] as $item): ?>
                            <div class="account-cart-row">
                                <span class="account-cart-name"><?= e($item['product']['name']) ?> <small>× <?= toPersianDigits((string)$item['qty']) ?></small></span>
                                <strong class="account-cart-price"><?= formatPrice($item['line_total']) ?></strong>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach (($postOrderResult['lines'] ?? []) as $line): ?>
                            <div class="account-cart-row">
                                <span class="account-cart-name"><?= e($line['name']) ?> <small>× <?= toPersianDigits((string)$line['quantity']) ?></small></span>
                                <strong class="account-cart-price"><?= formatPrice($line['line_total']) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="account-cart-total">
                        <span>جمع کل سبد:</span>
                        <strong><?= formatPrice((float) $cart['subtotal'] + (float) ($postOrderResult['total'] ?? 0)) ?></strong>
                    </div>
                    <a href="/cart" class="c-btn c-btn--primary c-btn--block c-mt-3">تکمیل و نهایی کردن خرید</a>
                <?php endif; ?>
            </div>

            <div class="customer-card c-mt-4">
                <div class="customer-card-header">
                    <h2>لیست انتظار موجودی</h2>
                </div>
                <?php if (empty($waitlistItems)): ?>
                    <p class="c-text-muted c-text-sm c-mb-0">محصولی در لیست انتظار شما ثبت نشده است.</p>
                <?php else: ?>
                    <div class="account-cart-items">
                        <?php foreach ($waitlistItems as $wi):
                            $wLabel = trim(($wi['variant_size'] ?? '') . ' ' . ($wi['variant_color'] ?? ''));
                        ?>
                            <div class="account-cart-row account-waitlist-row">
                                <div class="account-waitlist-meta">
                                    <a href="/product/<?= e($wi['product_slug']) ?>" class="account-cart-name account-waitlist-link"><?= e($wi['product_name']) ?></a>
                                    <small class="c-text-muted"><?= e($wLabel ?: 'هر سایز / رنگ موجود') ?></small>
                                </div>
                                <form method="post" action="/account" data-no-pjax>
                                    <?= csrfField() ?>
                                    <input type="hidden" name="form_action" value="cancel_waitlist">
                                    <input type="hidden" name="product_id" value="<?= (int) $wi['product_id'] ?>">
                                    <input type="hidden" name="variant_id" value="<?= $wi['variant_id'] !== null ? (int) $wi['variant_id'] : '' ?>">
                                    <button type="submit" class="c-btn c-btn--outline c-btn--sm">لغو</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

<?php
$activeTab = ($activeTab ?? 'login') === 'signup' ? 'signup' : 'login';
require APP_ROOT . '/views/layout/header.php';
?>

<div class="c-auth-page">
    <div class="c-auth-split">
        <div class="c-auth-split__form">
            <?php site_component('auth_workspace', [
                'mode' => 'page',
                'activeTab' => $activeTab,
                'next' => $next ?? '/account',
                'error' => $error ?? '',
                'errors' => $errors ?? [],
                'identifierValue' => $identifierValue ?? '',
                'formData' => $formData ?? ['phone' => '', 'full_name' => ''],
                'idPrefix' => 'page-auth',
            ]); ?>
        </div>

        <aside class="c-auth-split__brand" aria-label="مزایای حساب کاربری">
            <div class="c-auth-brand-card">
                <span class="c-auth-brand-card__badge"><?= e(SITE_NAME) ?></span>
                <h2 class="c-auth-brand-card__title">تجربه خرید سریع و مطمئن</h2>
                <p class="c-auth-brand-card__desc">
                    با یک حساب کاربری، وضعیت سفارش‌ها را لحظه‌ای پیگیری کنید و در خریدهای بعدی بدون معطلی تسویه کنید.
                </p>
                <ul class="c-auth-brand-list">
                    <li>
                        <span class="c-auth-brand-list__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        </span>
                        <span>ورود سریع با کد یک‌بارمصرف پیامکی یا ایمیلی</span>
                    </li>
                    <li>
                        <span class="c-auth-brand-list__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                        </span>
                        <span>پیگیری لحظه‌ای ارسال و کد رهگیری مرسوله</span>
                    </li>
                    <li>
                        <span class="c-auth-brand-list__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        </span>
                        <span>ذخیره امن سبد خرید و تاریخچه سفارش‌ها</span>
                    </li>
                </ul>
            </div>
        </aside>
    </div>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

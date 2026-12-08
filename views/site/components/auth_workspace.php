<?php
/**
 * Unified Customer Auth Workspace Component (Login + Signup + In-Place OTP Verify)
 *
 * Props:
 * - mode (string): 'page' | 'modal'
 * - activeTab (string): 'login' | 'signup'
 * - next (string): post-auth redirect path
 * - error (string): optional SSR login error
 * - errors (array): optional SSR signup errors
 * - identifierValue (string): sticky login identifier
 * - formData (array): sticky signup form fields
 * - idPrefix (string): unique DOM ID prefix
 */
$mode = ($mode ?? 'page') === 'modal' ? 'modal' : 'page';
$activeTab = ($activeTab ?? 'login') === 'signup' ? 'signup' : 'login';
$next = $next ?? '/account';
$error = $error ?? '';
$errors = $errors ?? [];
$identifierValue = $identifierValue ?? '';
$formData = $formData ?? ['phone' => '', 'full_name' => ''];
$idPrefix = $idPrefix ?? ($mode === 'modal' ? 'modal-auth' : 'page-auth');
$headingTag = $mode === 'page' ? 'h1' : 'h2';
?>
<div class="c-auth-workspace" data-ab-auth-workspace data-active-tab="<?= e($activeTab) ?>" data-auth-mode="<?= e($mode) ?>">
    <div class="c-auth-workspace__header">
        <<?= $headingTag ?> class="c-auth-workspace__title" id="<?= e($idPrefix) ?>-title">
            <?= $activeTab === 'signup' ? 'ساخت حساب کاربری' : 'خوش آمدید' ?>
        </<?= $headingTag ?>>
        <p class="c-auth-workspace__subtitle" data-ab-auth-subtitle>
            <?= $activeTab === 'signup'
                ? 'با شماره موبایل حساب بسازید و سفارش‌هایتان را آسان پیگیری کنید.'
                : 'با شماره موبایل یا ایمیل وارد شوید؛ هم با رمز ثابت و هم با کد یک‌بارمصرف.' ?>
        </p>
    </div>

    <div class="c-auth-tabs" role="tablist" aria-label="انتخاب نوع عملیات حساب کاربری">
        <span class="c-auth-tabs__indicator" aria-hidden="true"></span>
        <button type="button"
                class="c-auth-tab<?= $activeTab === 'login' ? ' is-active' : '' ?>"
                role="tab"
                id="<?= e($idPrefix) ?>-tab-login"
                aria-selected="<?= $activeTab === 'login' ? 'true' : 'false' ?>"
                aria-controls="<?= e($idPrefix) ?>-panel-login"
                data-ab-auth-tab="login">
            ورود به حساب
        </button>
        <button type="button"
                class="c-auth-tab<?= $activeTab === 'signup' ? ' is-active' : '' ?>"
                role="tab"
                id="<?= e($idPrefix) ?>-tab-signup"
                aria-selected="<?= $activeTab === 'signup' ? 'true' : 'false' ?>"
                aria-controls="<?= e($idPrefix) ?>-panel-signup"
                data-ab-auth-tab="signup">
            ثبت‌نام جدید
        </button>
    </div>

    <?php if ($error !== ''): ?>
        <?php site_component('alert', ['state' => 'error', 'message' => $error]); ?>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <?php site_component('alert', ['state' => 'error', 'messages' => $errors]); ?>
    <?php endif; ?>

    <div class="c-auth-feedback" data-ab-auth-feedback role="status" aria-live="polite" hidden></div>

    <!-- Panel 1: Unified Login (Phone/Email + Password/OTP) -->
    <div class="c-auth-panel<?= $activeTab === 'login' ? ' is-active' : '' ?>"
         id="<?= e($idPrefix) ?>-panel-login"
         role="tabpanel"
         aria-labelledby="<?= e($idPrefix) ?>-tab-login"
         data-ab-auth-panel="login"<?= $activeTab !== 'login' ? ' hidden' : '' ?>>

        <form method="post" action="/login" class="c-auth-form" data-ab-auth-login-form novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">

            <div class="c-form-group c-auth-field">
                <div class="c-auth-label-row">
                    <label for="<?= e($idPrefix) ?>-identifier">شماره موبایل یا ایمیل</label>
                    <span class="c-auth-channel-badge" data-ab-channel-badge hidden></span>
                </div>
                <div class="c-auth-input-wrap">
                    <input class="c-form-control c-auth-input"
                           id="<?= e($idPrefix) ?>-identifier"
                           type="text"
                           name="identifier"
                           inputmode="email"
                           autocomplete="username"
                           dir="ltr"
                           placeholder="09123456789 یا email@example.com"
                           value="<?= e($identifierValue) ?>"
                           data-ab-identifier-input
                           required<?= $mode === 'page' && $activeTab === 'login' ? ' autofocus' : '' ?>>
                </div>
            </div>

            <div class="c-form-group c-auth-field" data-ab-secret-group>
                <div class="c-auth-label-row">
                    <label for="<?= e($idPrefix) ?>-secret" data-ab-secret-label>رمز عبور یا کد یک‌بارمصرف</label>
                    <button type="button" class="c-auth-mode-switch" data-ab-switch-password hidden>
                        ورود با رمز ثابت
                    </button>
                </div>
                <div class="c-auth-secret-row">
                    <div class="c-auth-secret-wrap">
                        <input class="c-form-control c-auth-input c-auth-input--password-only"
                               id="<?= e($idPrefix) ?>-secret"
                               type="password"
                               name="secret"
                               autocomplete="current-password"
                               dir="ltr"
                               placeholder="رمز عبور یا کد ۶ رقمی"
                               data-ab-secret-input
                               required>
                        <button type="button"
                                class="c-auth-eye-btn"
                                data-ab-toggle-visibility
                                aria-label="نمایش یا مخفی کردن رمز"
                                aria-pressed="false">
                            <svg class="c-auth-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg class="c-auth-eye-closed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" hidden>
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                                <line x1="1" y1="1" x2="23" y2="23"/>
                            </svg>
                        </button>
                    </div>
                    <button type="button"
                            class="c-auth-otp-btn"
                            data-ab-send-otp>
                        دریافت کد
                    </button>
                </div>
                <p class="c-auth-hint" data-ab-secret-hint>
                    رمزتان را فراموش کرده‌اید؟ با دکمه «دریافت کد» پیامک یا ایمیل یک‌بارمصرف بگیرید.
                </p>
            </div>

            <button type="submit" class="c-btn c-btn--primary c-btn--block c-auth-submit">
                ورود به حساب
            </button>
        </form>
    </div>

    <!-- Panel 2: Minimal Mobile-First Signup -->
    <div class="c-auth-panel<?= $activeTab === 'signup' ? ' is-active' : '' ?>"
         id="<?= e($idPrefix) ?>-panel-signup"
         role="tabpanel"
         aria-labelledby="<?= e($idPrefix) ?>-tab-signup"
         data-ab-auth-panel="signup"<?= $activeTab !== 'signup' ? ' hidden' : '' ?>>

        <form method="post" action="/signup" class="c-auth-form" data-ab-auth-signup-form novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">

            <div class="c-form-group c-auth-field">
                <label for="<?= e($idPrefix) ?>-signup-phone">شماره موبایل</label>
                <input class="c-form-control c-auth-input"
                       id="<?= e($idPrefix) ?>-signup-phone"
                       type="tel"
                       name="phone"
                       inputmode="tel"
                       autocomplete="tel"
                       dir="ltr"
                       placeholder="09123456789"
                       value="<?= e($formData['phone'] ?? '') ?>"
                       data-ab-phone-input
                       required>
            </div>

            <div class="c-form-group c-auth-field">
                <label for="<?= e($idPrefix) ?>-signup-password">رمز عبور (حداقل ۶ کاراکتر)</label>
                <div class="c-auth-secret-wrap">
                    <input class="c-form-control c-auth-input c-auth-input--password-only"
                           id="<?= e($idPrefix) ?>-signup-password"
                           type="password"
                           name="password"
                           autocomplete="new-password"
                           minlength="6"
                           dir="ltr"
                           placeholder="حداقل ۶ کاراکتر"
                           required>
                    <button type="button"
                            class="c-auth-eye-btn"
                            data-ab-toggle-visibility
                            aria-label="نمایش یا مخفی کردن رمز"
                            aria-pressed="false">
                        <svg class="c-auth-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                        <svg class="c-auth-eye-closed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" hidden>
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                            <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                            <line x1="1" y1="1" x2="23" y2="23"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="c-form-group c-auth-field">
                <label for="<?= e($idPrefix) ?>-signup-name">نام و نام خانوادگی (اختیاری)</label>
                <input class="c-form-control c-auth-input"
                       id="<?= e($idPrefix) ?>-signup-name"
                       type="text"
                       name="full_name"
                       autocomplete="name"
                       placeholder="مثلاً: علی محمدی"
                       value="<?= e($formData['full_name'] ?? '') ?>">
            </div>

            <button type="submit" class="c-btn c-btn--primary c-btn--block c-auth-submit">
                ثبت‌نام و دریافت کد تایید
            </button>
        </form>
    </div>

    <!-- Panel 3: In-Place 6-Digit SMS OTP Verification -->
    <div class="c-auth-panel"
         id="<?= e($idPrefix) ?>-panel-verify"
         data-ab-auth-panel="verify"
         hidden>
        <p class="c-auth-verify-desc">
            کد ۶ رقمی ارسال‌شده به شماره
            <span class="c-fw-bold" dir="ltr" data-ab-verify-target></span>
            را وارد کنید.
        </p>

        <form method="post" action="/verify-phone" class="c-auth-form" data-ab-auth-verify-form data-ab-webotp novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="verify">

            <div class="c-form-group c-auth-field">
                <label for="<?= e($idPrefix) ?>-verify-code">کد تایید پیامکی</label>
                <input class="c-form-control c-tracking-otp c-auth-otp-input"
                       id="<?= e($idPrefix) ?>-verify-code"
                       type="text"
                       name="code"
                       inputmode="numeric"
                       autocomplete="one-time-code"
                       pattern="[0-9]{6}"
                       maxlength="6"
                       dir="ltr"
                       placeholder="------"
                       required>
            </div>

            <button type="submit" class="c-btn c-btn--primary c-btn--block c-auth-submit">
                تایید و ورود به حساب
            </button>
        </form>

        <div class="c-auth-verify-actions">
            <button type="button" class="c-auth-link-btn" data-ab-resend-otp>
                ارسال مجدد کد
            </button>
            <button type="button" class="c-auth-link-btn" data-ab-verify-back>
                ویرایش شماره موبایل
            </button>
        </div>
    </div>
</div>

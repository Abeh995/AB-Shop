<?php
/**
 * Customer authentication (storefront, not the admin panel) — based on
 * mobile number + password.
 *
 * Design decision (unchanged since 1.2.0): login with mobile number +
 * password, not OTP, since a password works from day one without needing
 * a real SMS service.
 *
 * Important change in 1.2.1: from this version on, the mobile number must
 * be verified with an SMS code before the account is fully "active". Steps:
 *   1) customerSignup() creates the account but doesn't grant a full
 *      session yet; instead it sets $_SESSION['pending_customer_id'] and
 *      the controller sends the user to /verify-phone.
 *   2) After entering the correct code (VerificationService::verifyCode),
 *      completeCustomerLogin() is called, which creates the full session
 *      (customer_id).
 * Customers who signed up before this version automatically got
 * phone_verified_at set during the migration (since this requirement
 * didn't exist when they signed up), so their login isn't affected.
 */

function isCustomerLoggedIn(): bool
{
    return !empty($_SESSION['customer_id']);
}

function requireCustomer(): void
{
    if (!isCustomerLoggedIn()) {
        setFlash('error', 'برای ادامه ابتدا وارد حساب کاربری خود شوید.');
        redirect('/login?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
    }
}

/**
 * Ensure the logged-in customer has verified their mobile phone before entering
 * checkout or card-to-card upload flows. Redirects to /verify-phone with a safe return path.
 */
function requireVerifiedCustomerPhone(string $nextPath = '/checkout'): void
{
    $customer = currentCustomer();
    if (!$customer) {
        redirect('/login?next=' . urlencode(sanitizeAuthNextPath($nextPath, '/checkout')));
    }
    if (empty($customer['phone_verified_at'])) {
        $_SESSION['pending_customer_id'] = (int) $customer['id'];
        $_SESSION['pending_auth_next'] = sanitizeAuthNextPath($nextPath, '/checkout');
        setFlash('info', 'برای ادامه ثبت سفارش، ابتدا شماره موبایل خود را تایید کنید.');
        redirect('/verify-phone');
    }
}

function currentCustomer(): ?array
{
    if (!isCustomerLoggedIn()) return null;
    static $cached = null;
    if ($cached === null) {
        $stmt = db()->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$_SESSION['customer_id']]);
        $cached = $stmt->fetch() ?: null;
    }
    return $cached;
}

/**
 * Normalize Persian/Arabic numerals to ASCII digits and trim whitespace.
 */
function normalizeCustomerDigits(string $value): string
{
    $persian = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    $arabic  = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
    $ascii   = ['0','1','2','3','4','5','6','7','8','9'];
    $normalized = str_replace($persian, $ascii, trim($value));
    return str_replace($arabic, $ascii, $normalized);
}

/**
 * Mask a phone number or email address for safe UI feedback.
 */
function maskCustomerTarget(string $target, string $channel): string
{
    if ($channel === 'phone' && strlen($target) >= 7) {
        return substr($target, 0, 4) . '***' . substr($target, -4);
    }
    if ($channel === 'email' && strpos($target, '@') !== false) {
        [$local, $domain] = explode('@', $target, 2);
        $prefix = mb_substr($local, 0, min(2, mb_strlen($local)));
        return $prefix . '***@' . $domain;
    }
    return $target;
}

/**
 * Resolve a customer account from a unified phone/email identifier.
 * Email login is restricted to verified, unique email addresses.
 *
 * @return array{ok: bool, channel: ?string, target: string, customer: ?array, error: ?string}
 */
function findCustomerByIdentifier(string $identifier): array
{
    $raw = trim($identifier);
    $normalized = normalizeCustomerDigits($raw);

    // Support +989... or 989... mobile formats cleanly
    if (preg_match('/^\+?98(9[0-9]{9})$/', $normalized, $m)) {
        $normalized = '0' . $m[1];
    }

    if (isValidIranPhone($normalized)) {
        $stmt = db()->prepare("SELECT * FROM customers WHERE phone = ? LIMIT 1");
        $stmt->execute([$normalized]);
        $customer = $stmt->fetch() ?: null;
        return [
            'ok' => $customer !== null,
            'channel' => 'phone',
            'target' => $normalized,
            'customer' => $customer,
            'error' => $customer ? null : 'حسابی با این شماره موبایل یافت نشد.',
        ];
    }

    if (filter_var($raw, FILTER_VALIDATE_EMAIL)) {
        $stmt = db()->prepare("SELECT * FROM customers WHERE LOWER(email) = LOWER(?) AND email_verified_at IS NOT NULL ORDER BY id ASC LIMIT 2");
        $stmt->execute([$raw]);
        $rows = $stmt->fetchAll();

        if (count($rows) === 1) {
            return [
                'ok' => true,
                'channel' => 'email',
                'target' => $rows[0]['email'],
                'customer' => $rows[0],
                'error' => null,
            ];
        }
        if (count($rows) > 1) {
            return [
                'ok' => false,
                'channel' => 'email',
                'target' => $raw,
                'customer' => null,
                'error' => 'برای این ایمیل بیش از یک حساب وجود دارد؛ لطفاً با شماره موبایل وارد شوید.',
            ];
        }

        // Check if an unverified account exists with this email
        $unverified = db()->prepare("SELECT id FROM customers WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $unverified->execute([$raw]);
        if ($unverified->fetch()) {
            return [
                'ok' => false,
                'channel' => 'email',
                'target' => $raw,
                'customer' => null,
                'error' => 'این ایمیل هنوز تایید نشده است؛ لطفاً با شماره موبایل وارد شوید.',
            ];
        }

        return [
            'ok' => false,
            'channel' => 'email',
            'target' => $raw,
            'customer' => null,
            'error' => 'حسابی با این ایمیل یافت نشد.',
        ];
    }

    return [
        'ok' => false,
        'channel' => null,
        'target' => $raw,
        'customer' => null,
        'error' => 'لطفاً شماره موبایل معتبر (مثال: 09123456789) یا ایمیل معتبر وارد کنید.',
    ];
}

/**
 * Register a new customer — the account is created but no full session is
 * granted; the customer must first verify their mobile number with an SMS
 * code (completeCustomerLogin).
 * @return array ['ok'=>bool, 'error'=>string|null, 'customer_id'=>int|null]
 */
function customerSignup(string $phone, string $password, ?string $fullName, ?string $email = null): array
{
    $phone = normalizeCustomerDigits($phone);
    if (preg_match('/^\+?98(9[0-9]{9})$/', $phone, $m)) {
        $phone = '0' . $m[1];
    }

    if (!isValidIranPhone($phone)) {
        return ['ok' => false, 'error' => 'شماره موبایل معتبر نیست (مثال: 09123456789).', 'customer_id' => null];
    }
    if (mb_strlen($password) < 6) {
        return ['ok' => false, 'error' => 'رمز عبور باید حداقل ۶ کاراکتر باشد.', 'customer_id' => null];
    }
    if ($email !== null && $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'ایمیل وارد شده معتبر نیست.', 'customer_id' => null];
    }

    $check = db()->prepare("SELECT id, phone_verified_at FROM customers WHERE phone = ? LIMIT 1");
    $check->execute([$phone]);
    $existing = $check->fetch();
    if ($existing) {
        if (!empty($existing['phone_verified_at'])) {
            return ['ok' => false, 'error' => 'حسابی با این شماره موبایل قبلاً ثبت شده است. لطفاً وارد شوید.', 'customer_id' => null];
        }
        // Resume unverified registration cleanly
        db()->prepare("UPDATE customers SET email = ?, password_hash = ?, full_name = ? WHERE id = ?")
            ->execute([$email ?: null, password_hash($password, PASSWORD_BCRYPT), $fullName ?: null, (int) $existing['id']]);
        $_SESSION['pending_customer_id'] = (int) $existing['id'];
        return ['ok' => true, 'error' => null, 'customer_id' => (int) $existing['id']];
    }

    $stmt = db()->prepare("INSERT INTO customers (phone, email, password_hash, full_name) VALUES (?, ?, ?, ?)");
    $stmt->execute([$phone, $email ?: null, password_hash($password, PASSWORD_BCRYPT), $fullName ?: null]);
    $customerId = (int) db()->lastInsertId();

    $_SESSION['pending_customer_id'] = $customerId;

    return ['ok' => true, 'error' => null, 'customer_id' => $customerId];
}

/**
 * Unified customer login accepting either a static password or a 6-digit OTP
 * for a phone number or verified email identifier.
 *
 * @return array{ok: bool, error: ?string, needs_verification: bool, customer_id: ?int, phone: ?string}
 */
function attemptCustomerLoginByIdentifier(string $identifier, string $secret): array
{
    $lookup = findCustomerByIdentifier($identifier);
    if (!$lookup['ok'] || !$lookup['customer']) {
        usleep(400000); // Slow down brute-force enumeration
        $error = ($lookup['channel'] === null || $lookup['error'] === 'این ایمیل هنوز تایید نشده است؛ لطفاً با شماره موبایل وارد شوید.' || $lookup['error'] === 'برای این ایمیل بیش از یک حساب وجود دارد؛ لطفاً با شماره موبایل وارد شوید.')
            ? $lookup['error']
            : 'شماره موبایل/ایمیل یا رمز عبور نادرست است.';
        return ['ok' => false, 'error' => $error, 'needs_verification' => false, 'customer_id' => null, 'phone' => null];
    }

    $customer = $lookup['customer'];
    $channel = $lookup['channel'];
    $customerId = (int) $customer['id'];

    // 1. Try static password first
    if ($secret !== '' && password_verify($secret, $customer['password_hash'])) {
        if (empty($customer['phone_verified_at'])) {
            $_SESSION['pending_customer_id'] = $customerId;
            return ['ok' => false, 'error' => null, 'needs_verification' => true, 'customer_id' => $customerId, 'phone' => $customer['phone']];
        }
        completeCustomerLogin($customerId);
        return ['ok' => true, 'error' => null, 'needs_verification' => false, 'customer_id' => $customerId, 'phone' => $customer['phone']];
    }

    // 2. Try 6-digit OTP code if secret looks like a 6-digit code
    $normalizedOtp = normalizeCustomerDigits($secret);
    if (preg_match('/^[0-9]{6}$/', $normalizedOtp) && $channel !== null) {
        $otpResult = VerificationService::verifyCode($customerId, $channel, $normalizedOtp);
        if ($otpResult['ok']) {
            completeCustomerLogin($customerId);
            return ['ok' => true, 'error' => null, 'needs_verification' => false, 'customer_id' => $customerId, 'phone' => $customer['phone']];
        }
    }

    usleep(400000);
    return ['ok' => false, 'error' => 'شماره موبایل/ایمیل یا رمز عبور (کد یک‌بارمصرف) نادرست است.', 'needs_verification' => false, 'customer_id' => null, 'phone' => null];
}

/**
 * Customer login with a mobile number and password (legacy wrapper).
 * @return array ['ok'=>bool, 'error'=>string|null, 'needs_verification'=>bool, 'customer_id'=>int|null]
 */
function attemptCustomerLogin(string $phone, string $password): array
{
    return attemptCustomerLoginByIdentifier($phone, $password);
}

/**
 * Finalize the login after successful mobile-number verification (whether
 * reached via signup or login).
 */
function completeCustomerLogin(int $customerId): void
{
    session_regenerate_id(true);
    unset($_SESSION['pending_customer_id']);
    $_SESSION['customer_id'] = $customerId;
    mergeGuestCartIntoCustomerCart($customerId);
}

function pendingCustomerId(): ?int
{
    return isset($_SESSION['pending_customer_id']) ? (int) $_SESSION['pending_customer_id'] : null;
}

/**
 * Sanitize an internal redirect path to prevent open-redirect vulnerabilities.
 */
function sanitizeAuthNextPath($next, string $default = '/account'): string
{
    if (!is_string($next) || $next === '' || strpos($next, '/') !== 0 || strpos($next, '//') === 0) {
        return $default;
    }
    $path = parse_url($next, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return $default;
    }
    // Prevent redirect loops back into auth-only routes
    $blockedPrefixes = ['/login', '/signup', '/verify-phone', '/verify-email', '/logout'];
    foreach ($blockedPrefixes as $prefix) {
        if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
            return $default;
        }
    }
    return $next;
}

function customerLogout(): void
{
    unset($_SESSION['customer_id'], $_SESSION['pending_customer_id'], $_SESSION['pending_auth_next'], $_SESSION['coupon'], $_SESSION['cart'], $_SESSION['pending_card_to_card_checkout'], $_SESSION['card_to_card_receipt']);
    session_regenerate_id(true);
}

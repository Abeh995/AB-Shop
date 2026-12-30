<?php
/**
 * Shared application bootstrap.
 * Every entry point (site index.php, admin/*.php, ajax/*.php, payment/*.php) requires this file.
 *
 * Load order:
 * 1) Base constants (version, root path)
 * 2) Secure session settings and session start
 * 3) Load config
 * 4) Load application core (app/core)
 * 5) Load services (app/services) — payment gateway, SMS, coupons
 */

define('APP_VERSION', '1.62.1');
define('APP_ROOT', dirname(__DIR__));

// ---------- Secure session settings, applied before the session starts ----------
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Lax');
if (!empty($_SERVER['HTTPS'])) {
    ini_set('session.cookie_secure', 1);
}

session_start();

// ---------- Config ----------
require_once __DIR__ . '/../config/config.php';

// Storage for site-branding assets (logo). Derived from the existing product
// upload path so it works on already-deployed sites without requiring a new
// constant to be added to config.php on the live server.
if (!defined('BRANDING_UPLOAD_DIR')) {
    define('BRANDING_UPLOAD_DIR', dirname(rtrim(UPLOAD_DIR, '/')) . '/branding/');
}
if (!defined('BRANDING_UPLOAD_URL')) {
    define('BRANDING_UPLOAD_URL', dirname(rtrim(UPLOAD_URL, '/')) . '/branding/');
}

// Storage for brand/label reference assets used by Gemini Vision and Media Library.
if (!defined('BRANDS_UPLOAD_DIR')) {
    define('BRANDS_UPLOAD_DIR', dirname(rtrim(UPLOAD_DIR, '/')) . '/brands/');
}
if (!defined('BRANDS_UPLOAD_URL')) {
    define('BRANDS_UPLOAD_URL', dirname(rtrim(UPLOAD_URL, '/')) . '/brands/');
}

// Private storage for card-to-card payment receipts; files are never served directly.
if (!defined('CARD_TO_CARD_UPLOAD_DIR')) {
    define('CARD_TO_CARD_UPLOAD_DIR', dirname(rtrim(UPLOAD_DIR, '/')) . '/card_to_card/');
}
if (!defined('CARD_TO_CARD_TMP_DIR')) {
    define('CARD_TO_CARD_TMP_DIR', CARD_TO_CARD_UPLOAD_DIR . 'tmp/');
}

// Storage for expense receipt attachments and invoices.
if (!defined('EXPENSE_UPLOAD_DIR')) {
    define('EXPENSE_UPLOAD_DIR', dirname(rtrim(UPLOAD_DIR, '/')) . '/expenses/');
}
if (!defined('EXPENSE_UPLOAD_URL')) {
    define('EXPENSE_UPLOAD_URL', dirname(rtrim(UPLOAD_URL, '/')) . '/expenses/');
}

// Optional outbound HTTP proxy for Gemini API (e.g. http://vpn-proxy:10809 on self-hosted VPS).
if (!defined('GEMINI_PROXY_URL')) {
    define('GEMINI_PROXY_URL', '');
}

// ---------- Core ----------
require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/csrf.php';
require_once __DIR__ . '/core/settings.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/customer_auth.php';
require_once __DIR__ . '/core/cart.php';
require_once __DIR__ . '/core/crypto.php';
require_once __DIR__ . '/core/mailbox.php';

// ---------- Services ----------
require_once __DIR__ . '/services/ZarinpalService.php';
require_once __DIR__ . '/services/SmsService.php';
require_once __DIR__ . '/services/CouponService.php';
require_once __DIR__ . '/services/FarazSmsService.php';
require_once __DIR__ . '/services/EmailService.php';
require_once __DIR__ . '/services/VerificationService.php';
require_once __DIR__ . '/services/PricingService.php';
require_once __DIR__ . '/services/GiftService.php';
require_once __DIR__ . '/services/BoxService.php';
require_once __DIR__ . '/services/ShippingService.php';
require_once __DIR__ . '/services/AccountingService.php';
require_once __DIR__ . '/services/ExpenseService.php';
require_once __DIR__ . '/services/OrderService.php';
require_once __DIR__ . '/services/CardToCardReceiptService.php';
require_once __DIR__ . '/services/MailboxService.php';
require_once __DIR__ . '/services/ProductService.php';
require_once __DIR__ . '/services/ProductGroupService.php';
require_once __DIR__ . '/services/MediaService.php';
require_once __DIR__ . '/services/MediaLibraryService.php';
require_once __DIR__ . '/services/SettingService.php';
require_once __DIR__ . '/services/StorefrontService.php';
require_once __DIR__ . '/services/ThemeService.php';
require_once __DIR__ . '/services/ProductBackgroundService.php';
require_once __DIR__ . '/services/SmsPatternService.php';
require_once __DIR__ . '/services/StockNotificationService.php';
require_once __DIR__ . '/services/AdminUserService.php';
require_once __DIR__ . '/services/CustomerService.php';
require_once __DIR__ . '/services/DiagnosticService.php';
require_once __DIR__ . '/services/TagService.php';
require_once __DIR__ . '/services/SpecPresetService.php';
require_once __DIR__ . '/services/SearchService.php';
require_once __DIR__ . '/services/SeoService.php';
require_once __DIR__ . '/services/DohResolverService.php';
require_once __DIR__ . '/services/GeminiService.php';

/**
 * Render a view with a given set of variables (keeps logic separate from presentation).
 * @param string $__view Relative path inside views/ without extension, e.g. 'site/home' or 'admin/products'
 * @param array  $__data Associative array of variables made available to the view
 */
function renderView(string $__view, array $__data = []): void
{
    extract($__data, EXTR_SKIP);
    require APP_ROOT . '/views/' . $__view . '.php';
}

<?php
/**
 * General-purpose helper functions
 */

// Escape output to prevent XSS
function e(?string $str): string
{
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

// Format a price in Toman with thousands separators and Persian digits
function formatPrice($amount): string
{
    $amount = (float) $amount;
    $formatted = number_format($amount, 0);
    return toPersianDigits($formatted) . ' ' . CURRENCY_LABEL;
}

// Convert Latin digits to Persian digits for a more native display
function toPersianDigits(string $str): string
{
    $en = ['0','1','2','3','4','5','6','7','8','9'];
    $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    return str_replace($en, $fa, $str);
}

// Build a URL slug from a Persian/English string
function slugify(string $text): string
{
    $text = trim($text);
    $text = preg_replace('/\s+/u', '-', $text);
    $text = preg_replace('/[^\p{L}\p{N}\-]/u', '', $text);
    $text = preg_replace('/-+/', '-', $text);
    return trim($text, '-') ?: 'item-' . substr(md5(uniqid('', true)), 0, 8);
}

// Simple redirect helper
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

// Session-based flash messages (persist across a redirect)
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

// Generate a unique order code, e.g. SK-4F82A1
function generateOrderCode(): string
{
    return 'SK-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
}

/**
 * Generate a unique SKU for a new product, e.g. SOCK-042817.
 * Before returning, always checks the database to make sure the code hasn't
 * been used already (collisions are extremely unlikely, but it retries a
 * few times just to be safe).
 */
function generateUniqueSku(): string
{
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $candidate = 'SOCK-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $stmt = db()->prepare("SELECT id FROM products WHERE sku = ?");
        $stmt->execute([$candidate]);
        if (!$stmt->fetch()) {
            return $candidate;
        }
    }
    // Extremely unlikely fallback: mix in microtime uniqueness for a guaranteed-unique value
    return 'SOCK-' . strtoupper(substr(md5(uniqid('', true)), 0, 8));
}

// Effective product price (accounting for a discount)
function effectivePrice(array $product): float
{
    if (!empty($product['discount_price']) && $product['discount_price'] < $product['price']) {
        return (float) $product['discount_price'];
    }
    return (float) $product['price'];
}

// Discount percentage, for the badge shown on product cards
function discountPercent(array $product): int
{
    if (!empty($product['discount_price']) && $product['discount_price'] < $product['price'] && $product['price'] > 0) {
        return (int) round((1 - ($product['discount_price'] / $product['price'])) * 100);
    }
    return 0;
}

// Simple validation for an Iranian mobile number
function isValidIranPhone(string $phone): bool
{
    return (bool) preg_match('/^09[0-9]{9}$/', $phone);
}

/**
 * Categories as a hierarchical list (a parent category followed by its indented
 * children) for use in the admin panel's <select>. Each item has a 'depth'
 * field (0 = top-level category).
 */
function getCategoriesForDropdown(): array
{
    $all = db()->query("SELECT id, parent_id, name FROM categories ORDER BY parent_id IS NULL DESC, sort_order ASC")->fetchAll();

    $byParent = [];
    foreach ($all as $cat) {
        $byParent[$cat['parent_id'] ?? 0][] = $cat;
    }

    $result = [];
    $walk = function ($parentId, $depth) use (&$walk, &$byParent, &$result) {
        foreach ($byParent[$parentId] ?? [] as $cat) {
            $cat['depth'] = $depth;
            $result[] = $cat;
            $walk($cat['id'], $depth + 1);
        }
    };
    $walk(0, 0);

    return $result;
}

/**
 * A category's id plus the ids of all its direct children (one level deep).
 * Lets a parent category page also show products from its subcategories.
 */
function getCategoryAndChildIds(int $categoryId): array
{
    $ids = [$categoryId];
    $stmt = db()->prepare("SELECT id FROM categories WHERE parent_id = ? AND is_active = 1");
    $stmt->execute([$categoryId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $childId) {
        $ids[] = (int) $childId;
    }
    return $ids;
}

/**
 * Top-level active categories for site navigation header.
 */
function getNavCategories(): array
{
    static $cats = null;
    if ($cats === null) {
        $cats = db()->query("SELECT id, name, slug FROM categories WHERE is_active = 1 AND parent_id IS NULL ORDER BY sort_order ASC LIMIT 8")->fetchAll();
    }
    return $cats;
}

/**
 * Resolve the active storefront navigation hub key from a request URI.
 * Shared between SiteHeader (desktop 6-hub dock) and SiteBottomDock (mobile 5-hub dock).
 */
function resolveStorefrontActiveHub(?string $requestUri = null, bool $includeDesktopMore = false): string
{
    $reqPath = parse_url($requestUri ?? ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    $matchedHub = null;

    if ($reqPath === '/' || $reqPath === '/index.php') {
        $matchedHub = 'home';
    } elseif (str_starts_with($reqPath, '/categories') || str_starts_with($reqPath, '/category')) {
        $matchedHub = 'categories';
    } elseif (str_starts_with($reqPath, '/cart') || str_starts_with($reqPath, '/checkout')) {
        $matchedHub = 'cart';
    } elseif (str_starts_with($reqPath, '/search')) {
        $matchedHub = 'search';
    } elseif (
        str_starts_with($reqPath, '/account') ||
        str_starts_with($reqPath, '/login') ||
        str_starts_with($reqPath, '/signup') ||
        str_starts_with($reqPath, '/verify')
    ) {
        $matchedHub = 'account';
    } elseif (
        str_starts_with($reqPath, '/about') ||
        str_starts_with($reqPath, '/contact') ||
        str_starts_with($reqPath, '/terms') ||
        str_starts_with($reqPath, '/privacy')
    ) {
        $matchedHub = 'more';
    }

    if ($matchedHub !== null) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['ab_active_hub'] = $matchedHub;
        }
        $hub = $matchedHub;
    } else {
        $stored = (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['ab_active_hub']))
            ? (string) $_SESSION['ab_active_hub']
            : 'home';
        $allowed = ['home', 'categories', 'cart', 'search', 'account', 'more'];
        $hub = in_array($stored, $allowed, true) ? $stored : 'home';
    }

    if (!$includeDesktopMore && $hub === 'more') {
        return 'home';
    }

    return $hub;
}

/**
 * SQL fragment that computes a product's "effective stock" for listing
 * queries (product cards): the sum of its variants' stock when it has
 * variants, otherwise its own stock column.
 * Bug fix: product cards used to read only p.stock (which is always stored
 * as 0 for products with variants, per the 1.2.0 design) and so incorrectly
 * showed every product with variants as "out of stock", even when its
 * variants had stock.
 */
function effectiveStockSqlFragment(string $productAlias = 'p'): string
{
    return "COALESCE((SELECT SUM(v.stock) FROM product_variants v WHERE v.product_id = $productAlias.id), $productAlias.stock)";
}

/**
 * URL of the uploaded site logo, or null when no logo has been uploaded yet
 * (or the stored file is missing), so callers can fall back to the text logo.
 */
function siteLogoUrl(): ?string
{
    $filename = getSetting('site_logo', '');
    if (!$filename || !file_exists(BRANDING_UPLOAD_DIR . $filename)) {
        return null;
    }
    return BRANDING_UPLOAD_URL . $filename;
}

/**
 * URL of the uploaded site favicon, or null when no favicon has been uploaded yet
 * (or the stored file is missing), so callers can fall back to the default favicon.
 */
function siteFaviconUrl(): ?string
{
    $filename = getSetting('site_favicon', '');
    if (!$filename || !file_exists(BRANDING_UPLOAD_DIR . $filename)) {
        return null;
    }
    return BRANDING_UPLOAD_URL . $filename;
}

/**
 * URL of the uploaded hero promo banner image, or null when no image has been uploaded yet.
 */
function heroBannerImageUrl(): ?string
{
    $filename = getSetting('hero_banner_image', '');
    if (!$filename || !file_exists(BRANDING_UPLOAD_DIR . $filename)) {
        return null;
    }
    return BRANDING_UPLOAD_URL . $filename;
}

/**
 * Build a standardized filename for an uploaded asset.
 *
 * Pattern: {entityType}-{entityId}-{role}-{hash4}.{ext}
 * Examples: product-5-main-a3f4.jpg, giftitem-3-main-d4e5.webp
 *
 * The 4-char random suffix acts as a cache-buster so browsers fetch the new
 * version when an image is replaced without changing the URL structure.
 *
 * @param string $entityType  e.g. 'product', 'giftitem', 'logo'
 * @param int    $entityId    Row id (0 for singletons like the site logo)
 * @param string $role        e.g. 'main', 'g1', 'g2', 'site'
 * @param string $ext         File extension without the dot, e.g. 'jpg'
 */
function generateStandardFilename(string $entityType, int $entityId, string $role, string $ext): string
{
    $hash = substr(bin2hex(random_bytes(2)), 0, 4);
    if ($entityId > 0) {
        return "{$entityType}-{$entityId}-{$role}-{$hash}.{$ext}";
    }
    // Singleton assets (e.g. logo) omit the id segment
    return "{$entityType}-{$role}-{$hash}.{$ext}";
}

/**
 * Rename an already-uploaded file from its temporary random name to a
 * standardized name.  Used after INSERT when the entity id is first known.
 *
 * @return string|null The new filename on success, null on failure.
 */
function renameUploadedImage(string $oldFilename, string $entityType, int $entityId, string $role): ?string
{
    $oldPath = UPLOAD_DIR . $oldFilename;
    if (!file_exists($oldPath)) {
        return null;
    }
    $ext = strtolower(pathinfo($oldFilename, PATHINFO_EXTENSION));
    $newFilename = generateStandardFilename($entityType, $entityId, $role, $ext);
    $newPath = UPLOAD_DIR . $newFilename;

    if (rename($oldPath, $newPath)) {
        if (function_exists('mediaGenerateVariants')) {
            mediaGenerateVariants(UPLOAD_DIR, $newFilename, MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
        }
        return $newFilename;
    }
    return null;
}

/**
 * Validate and safely store an uploaded product/gift-item image.
 * Shared by app/controllers/admin/product_edit.php and gift_item_edit.php.
 *
 * When $entityType and $entityId are provided the file receives a
 * standardized, human-readable name (e.g. product-5-main-a3f4.jpg).
 * Without them a temporary random name is generated; the caller should
 * call renameUploadedImage() once the entity id is known.
 *
 * @param string $entityType  Optional, e.g. 'product', 'giftitem'
 * @param int    $entityId    Optional, the entity's primary key
 * @param string $role        Optional, e.g. 'main', 'g1'
 */
function handleProductImageUpload(array $file, string $entityType = '', int $entityId = 0, string $role = 'main'): array
{
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return ['ok' => false, 'error' => 'حجم تصویر نباید بیشتر از ۲ مگابایت باشد.'];
    }

    $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'فقط تصاویر JPG، PNG یا WEBP مجاز هستند.'];
    }

    // Integrity check: verify that the file is actually a readable, valid image
    $imgSize = @getimagesize($file['tmp_name']);
    if ($imgSize === false) {
        return ['ok' => false, 'error' => 'فایل انتخابی یک تصویر معتبر نیست.'];
    }

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    if ($entityType !== '' && $entityId > 0) {
        $filename = generateStandardFilename($entityType, $entityId, $role, $allowedMimes[$mime]);
    } else {
        // Temporary random name — caller must rename after obtaining the id
        $filename = bin2hex(random_bytes(12)) . '.' . $allowedMimes[$mime];
    }
    $destination = UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'error' => 'خطا در ذخیره فایل روی سرور.'];
    }
    @chmod($destination, 0644);

    // Defense-in-depth: if JPEG file still contains EXIF/GPS metadata, re-save to strip it
    if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
        $exif = @exif_read_data($destination);
        if ($exif && (!empty($exif['GPS']) || !empty($exif['Make']) || !empty($exif['Model']))) {
            $gd = @imagecreatefromjpeg($destination);
            if ($gd) {
                imagejpeg($gd, $destination, 90);
                imagedestroy($gd);
            }
        }
    }

    // Generate responsive WebP variants once the final standard filename is known
    if ($entityType !== '' && $entityId > 0 && function_exists('mediaGenerateVariants')) {
        mediaGenerateVariants(UPLOAD_DIR, $filename, MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
    }

    return ['ok' => true, 'filename' => $filename];
}


// ---------- Product tags ----------

// All tags on the site (across all products, active or not) — for the admin form's checkboxes
function getAllTags(): array
{
    return db()->query("SELECT id, name, slug FROM tags ORDER BY name ASC")->fetchAll();
}

// Tags belonging to a specific product
function getProductTags(int $productId): array
{
    $stmt = db()->prepare("SELECT t.id, t.name, t.slug FROM tags t
                            JOIN product_tags pt ON pt.tag_id = t.id
                            WHERE pt.product_id = ? ORDER BY t.name ASC");
    $stmt->execute([$productId]);
    return $stmt->fetchAll();
}

/**
 * Sync a product's tags with a new list (checked existing tags + any new
 * tags the admin typed in as free text). New tags are created if missing.
 * @param int[] $existingTagIds Ids of the existing tags that were checked
 * @param string $newTagsRaw Comma-separated string of new tags, e.g. "نخی, پاییزه"
 */
function syncProductTags(int $productId, array $existingTagIds, string $newTagsRaw): void
{
    $tagIds = array_map('intval', $existingTagIds);

    foreach (explode(',', $newTagsRaw) as $rawName) {
        $name = trim($rawName);
        if ($name === '') continue;

        $slug = slugify($name);
        $stmt = db()->prepare("SELECT id FROM tags WHERE name = ? OR slug = ?");
        $stmt->execute([$name, $slug]);
        $existing = $stmt->fetch();

        if ($existing) {
            $tagIds[] = (int) $existing['id'];
        } else {
            $ins = db()->prepare("INSERT INTO tags (name, slug) VALUES (?, ?)");
            $ins->execute([$name, $slug]);
            $tagIds[] = (int) db()->lastInsertId();
        }
    }

    $tagIds = array_unique(array_filter($tagIds));

    db()->prepare("DELETE FROM product_tags WHERE product_id = ?")->execute([$productId]);
    if ($tagIds) {
        $stmt = db()->prepare("INSERT IGNORE INTO product_tags (product_id, tag_id) VALUES (?, ?)");
        foreach ($tagIds as $tagId) {
            $stmt->execute([$productId, $tagId]);
        }
    }
}

// ---------- Storefront theme system ----------

/**
 * Canonical set of color tokens a theme must define, with a human label and
 * a safe fallback value. Used both to render the theme editor (so every
 * field always appears, even for a theme missing a token) and as the last
 * line of defense if a token is somehow absent from the database.
 */
function defaultThemeColorTokens(): array
{
    return [
        'bg'            => ['label' => 'پس‌زمینه صفحه', 'default' => '#F9E9DA'],
        'surface'       => ['label' => 'کارت‌ها و بخش‌ها', 'default' => '#F5E5D6'],
        'text'          => ['label' => 'متن اصلی', 'default' => '#7D5141'],
        'muted'         => ['label' => 'متن کم‌رنگ', 'default' => '#875F4F'],
        'border'        => ['label' => 'خط دور کادرها', 'default' => '#E7D2BF'],
        'primary'       => ['label' => 'دکمه‌ها / CTA', 'default' => '#582B1C'],
        'primary-dark'  => ['label' => 'هاور دکمه / جزئیات تیره', 'default' => '#3E1D12'],
        'primary-light' => ['label' => 'بج و هاورِ روشن', 'default' => '#EAD6C7'],
        'accent'        => ['label' => 'جزئیات ثانویه', 'default' => '#B89180'],
    ];
}

/**
 * The currently active theme, or null if the theme tables don't exist yet
 * (migration not run) or no theme is marked active.
 */
function getActiveTheme(): ?array
{
    try {
        $stmt = db()->query("SELECT * FROM themes WHERE is_active = 1 LIMIT 1");
        $theme = $stmt->fetch();
        return $theme ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * A theme's tokens as a flat [token_key => token_value] map.
 */
function getThemeTokens(int $themeId, string $group = 'color'): array
{
    $stmt = db()->prepare("SELECT token_key, token_value FROM theme_tokens WHERE theme_id = ? AND token_group = ?");
    $stmt->execute([$themeId, $group]);
    $tokens = [];
    foreach ($stmt->fetchAll() as $row) {
        $tokens[$row['token_key']] = $row['token_value'];
    }
    return $tokens;
}

/**
 * A `:root{...}` CSS block overriding the default palette in
 * assets/css/style.css with the active theme's tokens, for injection into
 * <head> right after the main stylesheet. Returns an empty string (never
 * throws) if the theme system isn't set up yet, so the page always falls
 * back cleanly to the hardcoded defaults already in style.css.
 */
function activeThemeCssVars(): string
{
    $theme = getActiveTheme();
    if (!$theme) {
        return '';
    }

    $tokens = getThemeTokens((int) $theme['id']);
    if (!$tokens) {
        return '';
    }

    $css = ':root{';
    foreach ($tokens as $key => $value) {
        $css .= '--color-' . preg_replace('/[^a-z0-9\-]/', '', $key) . ':' . preg_replace('/[^#a-zA-Z0-9(),.%\s]/', '', $value) . ';';
    }
    $css .= '}';
    return $css;
}

/**
 * Default palette for the animated footer background (exact absocks-footer6.html template colors).
 *
 * @return array<string, string>
 */
function footerBgDefaultColors(): array
{
    return [
        'footer_neon_start'  => '#c98b78',
        'footer_neon_mid'    => '#ea9b84',
        'footer_neon_end'    => '#b87664',
        'footer_neon_glow'   => '#e6957e',
        'footer_neon_core'   => '#fff6f0',
        'footer_neon_stitch' => '#7c493c',
        'footer_grid_node'   => '#b88272',
        'footer_grid_line'   => '#b88272',
    ];
}

/**
 * Default numeric settings for the animated footer background.
 *
 * @return array<string, int|float>
 */
function footerBgDefaultSettings(): array
{
    return [
        'footer_neon_opacity_desktop' => 55,
        'footer_neon_opacity_tablet'  => 48,
        'footer_neon_opacity_mobile'  => 48,
        'footer_card_opacity_desktop' => 42,
        'footer_card_opacity_tablet'  => 38,
        'footer_card_opacity_mobile'  => 38,
        'footer_grid_node_scale'      => 100,
        'footer_grid_step'            => 128,
        'footer_grid_fade_base'       => 6.5,
    ];
}

/**
 * Clamp and return active numeric footer background settings.
 *
 * @return array<string, int|float>
 */
function activeFooterBgConfig(): array
{
    $defaults = footerBgDefaultSettings();

    $clampInt = static function (string $key, int $min, int $max) use ($defaults): int {
        $val = (int) getSetting($key, (string) $defaults[$key]);
        return max($min, min($max, $val));
    };

    $fadeRaw = (float) getSetting('footer_grid_fade_base', (string) $defaults['footer_grid_fade_base']);
    $fadeBase = round(max(1.5, min(20.0, $fadeRaw)), 2);

    return [
        'footer_neon_opacity_desktop' => $clampInt('footer_neon_opacity_desktop', 10, 100),
        'footer_neon_opacity_tablet'  => $clampInt('footer_neon_opacity_tablet', 10, 100),
        'footer_neon_opacity_mobile'  => $clampInt('footer_neon_opacity_mobile', 10, 100),
        'footer_card_opacity_desktop' => $clampInt('footer_card_opacity_desktop', 0, 100),
        'footer_card_opacity_tablet'  => $clampInt('footer_card_opacity_tablet', 0, 100),
        'footer_card_opacity_mobile'  => $clampInt('footer_card_opacity_mobile', 0, 100),
        'footer_grid_node_scale'      => $clampInt('footer_grid_node_scale', 50, 250),
        'footer_grid_step'            => $clampInt('footer_grid_step', 48, 256),
        'footer_grid_fade_base'       => $fadeBase,
    ];
}

/**
 * Build a `:root{...}` CSS block for footer background custom properties,
 * independent of the active storefront theme.
 */
function activeFooterBgCssVars(): string
{
    $defaults = footerBgDefaultColors();
    $colors = [];
    foreach ($defaults as $key => $defaultHex) {
        $val = trim((string) getSetting($key, $defaultHex));
        $colors[$key] = preg_match('/^#[0-9a-fA-F]{6}$/', $val) ? $val : $defaultHex;
    }

    $cfg = activeFooterBgConfig();
    $opDesktop = number_format($cfg['footer_neon_opacity_desktop'] / 100, 2, '.', '');
    $opTablet  = number_format($cfg['footer_neon_opacity_tablet'] / 100, 2, '.', '');
    $opMobile  = number_format($cfg['footer_neon_opacity_mobile'] / 100, 2, '.', '');

    return ':root{'
        . '--footer-neon-start:' . $colors['footer_neon_start'] . ';'
        . '--footer-neon-mid:' . $colors['footer_neon_mid'] . ';'
        . '--footer-neon-end:' . $colors['footer_neon_end'] . ';'
        . '--footer-neon-glow:color-mix(in srgb,' . $colors['footer_neon_glow'] . ' 50%,transparent);'
        . '--footer-neon-glow-soft:color-mix(in srgb,' . $colors['footer_neon_glow'] . ' 25%,transparent);'
        . '--footer-neon-core:' . $colors['footer_neon_core'] . ';'
        . '--footer-neon-stitch:' . $colors['footer_neon_stitch'] . ';'
        . '--footer-grid-node:' . $colors['footer_grid_node'] . ';'
        . '--footer-ornament-fill:color-mix(in srgb,' . $colors['footer_grid_node'] . ' 50%,transparent);'
        . '--footer-grid-line:color-mix(in srgb,' . $colors['footer_grid_line'] . ' 10%,transparent);'
        . '--footer-neon-opacity-desktop:' . $opDesktop . ';'
        . '--footer-neon-opacity-tablet:' . $opTablet . ';'
        . '--footer-neon-opacity-mobile:' . $opMobile . ';'
        . '--footer-card-opacity-desktop:' . (int) $cfg['footer_card_opacity_desktop'] . '%;'
        . '--footer-card-opacity-tablet:' . (int) $cfg['footer_card_opacity_tablet'] . '%;'
        . '--footer-card-opacity-mobile:' . (int) $cfg['footer_card_opacity_mobile'] . '%;'
        . '}';
}

/**
 * Atomically make one theme the active one (clears every other theme's
 * is_active flag inside the same transaction, so exactly one row is ever
 * active even if two admins act at the same time).
 */
function setActiveTheme(int $themeId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec("UPDATE themes SET is_active = 0");
        $stmt = $pdo->prepare("UPDATE themes SET is_active = 1 WHERE id = ?");
        $stmt->execute([$themeId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Convert Gregorian date to Jalali (Solar Hijri / Shamsi)
 * Pure PHP algorithm, zero dependencies, shared-hosting safe.
 *
 * @param int $gy Gregorian year (e.g. 2026)
 * @param int $gm Gregorian month (1-12)
 * @param int $gd Gregorian day (1-31)
 * @return array{0: int, 1: int, 2: int} [jy, jm, jd]
 */
function gregorianToJalali(int $gy, int $gm, int $gd): array
{
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    if ($gy > 1600) {
        $jy = 979;
        $gy -= 1600;
    } else {
        $jy = 0;
        $gy -= 621;
    }
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + ((int)(($gy2 + 3) / 4)) - ((int)(($gy2 + 99) / 100))
        + ((int)(($gy2 + 399) / 400)) - 80 + $gd + $g_d_m[$gm - 1];
    $jy += 33 * ((int)($days / 12053));
    $days %= 12053;
    $jy += 4 * ((int)($days / 1461));
    $days %= 1461;
    if ($days > 365) {
        $jy += (int)(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    $jm = ($days < 186) ? 1 + (int)($days / 31) : 7 + (int)(($days - 186) / 30);
    $jd = 1 + (($days < 186) ? ($days % 31) : (($days - 186) % 30));
    return [$jy, $jm, $jd];
}

/**
 * Convert Jalali (Solar Hijri / Shamsi) date to Gregorian
 * Pure PHP algorithm, zero dependencies, shared-hosting safe.
 *
 * @param int $jy Jalali year (e.g. 1405)
 * @param int $jm Jalali month (1-12)
 * @param int $jd Jalali day (1-31)
 * @return array{0: int, 1: int, 2: int} [gy, gm, gd]
 */
function jalaliToGregorian(int $jy, int $jm, int $jd): array
{
    if ($jy > 979) {
        $gy = 1600;
        $jy -= 979;
    } else {
        $gy = 621;
    }

    $days = (365 * $jy) + (((int)($jy / 33)) * 8) + ((int)((($jy % 33) + 3) / 4))
        + 78 + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);

    $gy += 400 * ((int)($days / 146097));
    $days %= 146097;

    if ($days > 36524) {
        $gy += 100 * ((int)(--$days / 36524));
        $days %= 36524;
        if ($days >= 365) {
            $days++;
        }
    }

    $gy += 4 * ((int)($days / 1461));
    $days %= 1461;

    if ($days > 365) {
        $gy += (int)(($days - 1) / 365);
        $days = ($days - 1) % 365;
    }

    $gd = $days + 1;
    $sal_a = [0, 31, (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    for ($gm = 0; $gm < 13 && $gd > $sal_a[$gm]; $gm++) {
        $gd -= $sal_a[$gm];
    }

    return [$gy, $gm, $gd];
}

/**
 * Universal project date/time formatter.
 * Handles Gregorian (میلادی), Jalali (شمسی), and precise time.
 * Can return formatted strings or a structured array.
 *
 * @param string|int|DateTimeInterface|null $dateTime Timestamp, date string (e.g. 'Y-m-d H:i:s'), or null for now
 * @param string $format 'shamsi'|'shamsi_text'|'gregorian'|'time'|'time_full'|'full_shamsi'|'full_gregorian'|'array'
 * @return string|array
 */
function appDateTime($dateTime = null, string $format = 'shamsi_text')
{
    if ($dateTime === null) {
        $ts = time();
    } elseif (is_numeric($dateTime)) {
        $ts = (int) $dateTime;
    } elseif ($dateTime instanceof DateTimeInterface) {
        $ts = $dateTime->getTimestamp();
    } else {
        $parsed = strtotime((string) $dateTime);
        $ts = ($parsed !== false) ? $parsed : time();
    }

    $gy = (int) date('Y', $ts);
    $gm = (int) date('n', $ts);
    $gd = (int) date('j', $ts);
    $hour = date('H', $ts);
    $min = date('i', $ts);
    $sec = date('s', $ts);
    $wDay = (int) date('w', $ts); // 0=Sun, 6=Sat

    [$jy, $jm, $jd] = gregorianToJalali($gy, $gm, $gd);

    $shamsiMonths = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد',
        4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
        7 => 'مهر', 8 => 'آبان', 9 => 'آذر',
        10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
    ];

    $persianWeekdays = [
        6 => 'شنبه',
        0 => 'یکشنبه',
        1 => 'دوشنبه',
        2 => 'سه‌شنبه',
        3 => 'چهارشنبه',
        4 => 'پنجشنبه',
        5 => 'جمعه',
    ];

    $monthName = $shamsiMonths[$jm] ?? '';
    $weekdayName = $persianWeekdays[$wDay] ?? '';

    $padJm = str_pad((string)$jm, 2, '0', STR_PAD_LEFT);
    $padJd = str_pad((string)$jd, 2, '0', STR_PAD_LEFT);
    $padGm = str_pad((string)$gm, 2, '0', STR_PAD_LEFT);
    $padGd = str_pad((string)$gd, 2, '0', STR_PAD_LEFT);

    $shamsiDigits = toPersianDigits("{$jy}/{$padJm}/{$padJd}");
    $shamsiText = "{$weekdayName} " . toPersianDigits((string)$jd) . " {$monthName} " . toPersianDigits((string)$jy);
    $timeFormatted = toPersianDigits("{$hour}:{$min}");
    $timeFull = toPersianDigits("{$hour}:{$min}:{$sec}");
    $gregorianFormatted = "{$gy}-{$padGm}-{$padGd}";

    switch ($format) {
        case 'shamsi':
            return $shamsiDigits;
        case 'shamsi_text':
            return $shamsiText;
        case 'gregorian':
            return $gregorianFormatted;
        case 'time':
            return $timeFormatted;
        case 'time_full':
            return $timeFull;
        case 'full_shamsi':
            return "{$shamsiText}، ساعت {$timeFormatted}";
        case 'full_gregorian':
            return "{$gregorianFormatted} {$hour}:{$min}:{$sec}";
        case 'array':
            return [
                'timestamp' => $ts,
                'jalali' => [
                    'year' => $jy,
                    'month' => $jm,
                    'day' => $jd,
                    'month_name' => $monthName,
                    'weekday_name' => $weekdayName,
                    'formatted' => $shamsiDigits,
                    'formatted_text' => $shamsiText,
                ],
                'gregorian' => [
                    'year' => $gy,
                    'month' => $gm,
                    'day' => $gd,
                    'formatted' => $gregorianFormatted,
                    'formatted_full' => "{$gregorianFormatted} {$hour}:{$min}:{$sec}",
                ],
                'time' => [
                    'hour' => $hour,
                    'minute' => $min,
                    'second' => $sec,
                    'formatted' => $timeFormatted,
                    'formatted_full' => $timeFull,
                ],
            ];
        default:
            return $shamsiText;
    }
}

/**
 * Emits a JSON response with proper HTTP status code and headers, then terminates.
 *
 * @param array $data
 * @param int $statusCode
 * @return never
 */
function jsonResponse(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Renders an isolated presentation component from views/admin/components/.
 *
 * @param string $name Component name without .php extension
 * @param array $props Explicit associative parameters passed to the component
 */
function component(string $_componentName, array $_componentProps = []): void
{
    $_componentFile = APP_ROOT . '/views/admin/components/' . $_componentName . '.php';
    if (file_exists($_componentFile)) {
        extract($_componentProps, EXTR_OVERWRITE);
        require $_componentFile;
    }
}

/**
 * Renders an admin presentation component and captures its HTML output as a string.
 *
 * @param string $_componentName Component name in views/admin/components/
 * @param array $_componentProps Component property values
 * @return string Rendered HTML
 */
function render_component(string $_componentName, array $_componentProps = []): string
{
    ob_start();
    component($_componentName, $_componentProps);
    return (string) ob_get_clean();
}

/**
 * Renders an isolated storefront presentation component from views/site/components/.
 * Strictly separate from admin component() to enforce client/admin boundary isolation.
 *
 * @param string $_componentName Component name without .php extension
 * @param array  $_componentProps Explicit associative parameters passed to the component
 */
function site_component(string $_componentName, array $_componentProps = []): void
{
    $safeName = ltrim(str_replace(['..', '\\'], ['', '/'], $_componentName), '/');
    if ($safeName === '' || !preg_match('/^[a-z0-9_\/-]+$/i', $safeName)) {
        return;
    }
    $_componentFile = APP_ROOT . '/views/site/components/' . $safeName . '.php';
    if (file_exists($_componentFile)) {
        (static function (string $__file, array $__props): void {
            extract($__props, EXTR_SKIP);
            require $__file;
        })($_componentFile, $_componentProps);
    }
}

/**
 * Renders a storefront presentation component and captures its HTML output as a string.
 *
 * @param string $_componentName Component name in views/site/components/
 * @param array  $_componentProps Component property values
 * @return string Rendered HTML
 */
function render_site_component(string $_componentName, array $_componentProps = []): string
{
    ob_start();
    site_component($_componentName, $_componentProps);
    return (string) ob_get_clean();
}

/**
 * Generates an asset URL with automated cache-busting based on file modification time.
 *
 * @param string $path Relative path from web root (e.g. '/assets/css/admin.css' or 'assets/js/ab-kit.js')
 * @return string Asset URL with ?v=... cache buster
 */
function asset(string $path): string
{
    $cleanPath = '/' . ltrim($path, '/');
    $localFile = APP_ROOT . $cleanPath;

    $mtime = @filemtime($localFile);
    $version = APP_VERSION . '.' . ($mtime !== false ? $mtime : 1);

    return $cleanPath . '?v=' . $version;
}

/**
 * Safely parse and validate pagination parameters from $_GET (SSoT).
 *
 * @param array $allowedPerPage Allowed page sizes (e.g. [20, 50, 100])
 * @param int   $defaultPerPage Fallback page size
 * @return array{page: int, per_page: int, offset: int}
 */
function getPaginationParams(array $allowedPerPage = [20, 50, 100], int $defaultPerPage = 20): array
{
    $page = max(1, (int)($_GET['page'] ?? 1));
    $rawPerPage = (int)($_GET['per_page'] ?? $defaultPerPage);
    $perPage = in_array($rawPerPage, $allowedPerPage, true) ? $rawPerPage : $defaultPerPage;
    $offset = ($page - 1) * $perPage;

    return [
        'page'     => $page,
        'per_page' => $perPage,
        'offset'   => $offset,
    ];
}


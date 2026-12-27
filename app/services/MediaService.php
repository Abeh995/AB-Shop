<?php
/**
 * Media Processing & Responsive Image Service
 *
 * Generates deterministic WebP responsive variants ({base}-w{width}.webp) at
 * upload/backfill time using PHP GD and resolves srcset/sizes/dimensions
 * for storefront views without requiring database schema changes.
 */

if (!defined('MEDIA_PRODUCT_WIDTHS')) {
    define('MEDIA_PRODUCT_WIDTHS', [320, 480, 640, 960, 1280]);
}
if (!defined('MEDIA_LOGO_WIDTHS')) {
    define('MEDIA_LOGO_WIDTHS', [96, 192]);
}
if (!defined('MEDIA_PRODUCT_QUALITY')) {
    define('MEDIA_PRODUCT_QUALITY', 76);
}
if (!defined('MEDIA_LOGO_QUALITY')) {
    define('MEDIA_LOGO_QUALITY', 80);
}
if (!defined('MEDIA_STATIC_THUMB_WIDTH')) {
    define('MEDIA_STATIC_THUMB_WIDTH', 320);
}
if (!defined('MEDIA_STATIC_THUMB_QUALITY')) {
    define('MEDIA_STATIC_THUMB_QUALITY', 76);
}

/**
 * Sanitize a relative media subpath (supports flat filenames and nested folders
 * like "nike/air-crew/nike-black-crew-air-01.webp") while blocking traversal.
 */
function mediaSanitizeRelativeSubpath(string $filename): string
{
    $clean = ltrim(str_replace('\\', '/', trim($filename)), '/');
    if ($clean === '' || strpos($clean, "\0") !== false || strpos($clean, '..') !== false) {
        return '';
    }

    $segments = array_values(array_filter(explode('/', $clean), static fn($s) => $s !== ''));
    if (empty($segments)) {
        return '';
    }
    foreach ($segments as $seg) {
        if ($seg === '.' || $seg === '..' || $seg[0] === '.') {
            return '';
        }
    }

    return implode('/', $segments);
}

/**
 * Derive the deterministic WebP variant filename for a given width.
 * Example: product-12-main-b270.webp + 480 -> product-12-main-b270-w480.webp
 * Nested:  nike/air/item-01.webp + 480 -> nike/air/item-01-w480.webp
 */
function mediaVariantFilename(string $filename, int $width): string
{
    $safe = mediaSanitizeRelativeSubpath($filename);
    if ($safe === '') {
        $safe = basename($filename);
    }
    $slashPos = strrpos($safe, '/');
    $prefix = $slashPos !== false ? substr($safe, 0, $slashPos + 1) : '';
    $base = pathinfo($safe, PATHINFO_FILENAME);
    return $prefix . $base . '-w' . $width . '.webp';
}

/**
 * Derive the deterministic static JPEG micro-thumbnail filename for a given width.
 * Served directly by Nginx/Apache without invoking PHP-FPM (/img.php).
 * Example: product-12-main-b270.webp + 320 -> product-12-main-b270-w320.jpg
 */
function mediaStaticThumbFilename(string $filename, int $width = MEDIA_STATIC_THUMB_WIDTH): string
{
    $safe = mediaSanitizeRelativeSubpath($filename);
    if ($safe === '') {
        $safe = basename($filename);
    }
    $slashPos = strrpos($safe, '/');
    $prefix = $slashPos !== false ? substr($safe, 0, $slashPos + 1) : '';
    $base = pathinfo($safe, PATHINFO_FILENAME);
    return $prefix . $base . '-w' . $width . '.jpg';
}

/**
 * Read intrinsic image width and height with per-request static caching.
 *
 * @return array{width: int, height: int, mime: string}|null
 */
function mediaGetImageDimensions(string $absPath): ?array
{
    static $cache = [];
    if (array_key_exists($absPath, $cache)) {
        return $cache[$absPath];
    }
    if (!is_file($absPath)) {
        $cache[$absPath] = null;
        return null;
    }

    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        $cache[$absPath] = null;
        return null;
    }

    $info = @getimagesize($absPath);
    if (!$info || empty($info[0]) || empty($info[1])) {
        $cache[$absPath] = null;
        return null;
    }

    $cache[$absPath] = [
        'width'  => (int) $info[0],
        'height' => (int) $info[1],
        'mime'   => (string) ($info['mime'] ?? ''),
    ];
    return $cache[$absPath];
}

/**
 * Load a raster image into a GD resource, normalizing JPEG EXIF orientation if needed.
 *
 * @return GdImage|resource|false
 */
function mediaLoadGdImage(string $absPath, string $mime = '')
{
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    $im = false;

    if (($mime === 'image/webp' || $ext === 'webp') && function_exists('imagecreatefromwebp')) {
        $im = @imagecreatefromwebp($absPath);
    } elseif (($mime === 'image/jpeg' || $ext === 'jpg' || $ext === 'jpeg') && function_exists('imagecreatefromjpeg')) {
        $im = @imagecreatefromjpeg($absPath);
        if ($im && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data($absPath);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            if ($orientation === 3) {
                $im = imagerotate($im, 180, 0);
            } elseif ($orientation === 6) {
                $im = imagerotate($im, -90, 0);
            } elseif ($orientation === 8) {
                $im = imagerotate($im, 90, 0);
            }
        }
    } elseif (($mime === 'image/png' || $ext === 'png') && function_exists('imagecreatefrompng')) {
        $im = @imagecreatefrompng($absPath);
    } elseif (($mime === 'image/gif' || $ext === 'gif') && function_exists('imagecreatefromgif')) {
        $im = @imagecreatefromgif($absPath);
    }

    if (!$im && function_exists('imagecreatefromstring')) {
        $raw = @file_get_contents($absPath);
        if ($raw !== false) {
            $im = @imagecreatefromstring($raw);
            unset($raw);
        }
    }

    return $im;
}

/**
 * Generate missing WebP responsive variants for an image without upscaling
 * and without modifying the original file.
 *
 * @param int[] $widths
 * @return array{ok: bool, created: string[], skipped: string[], errors: string[]}
 */
function mediaGenerateVariants(
    string $dir,
    string $filename,
    array $widths = MEDIA_PRODUCT_WIDTHS,
    int $quality = MEDIA_PRODUCT_QUALITY,
    bool $force = false
): array {
    $dir = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
    $safeRel = mediaSanitizeRelativeSubpath($filename);
    $sourcePath = $safeRel !== '' ? $dir . str_replace('/', DIRECTORY_SEPARATOR, $safeRel) : '';
    $created = [];
    $skipped = [];
    $errors = [];

    if ($safeRel === '' || !is_file($sourcePath)) {
        return ['ok' => false, 'created' => [], 'skipped' => [], 'errors' => ['Source file not found.']];
    }

    $ext = strtolower(pathinfo($safeRel, PATHINFO_EXTENSION));
    if ($ext === 'svg' || $ext === 'ico') {
        return ['ok' => true, 'created' => [], 'skipped' => ['vector-or-ico'], 'errors' => []];
    }

    if (!function_exists('imagewebp') || !function_exists('imagecopyresampled')) {
        return ['ok' => false, 'created' => [], 'skipped' => [], 'errors' => ['GD WebP support unavailable.']];
    }

    $dims = mediaGetImageDimensions($sourcePath);
    if (!$dims) {
        return ['ok' => false, 'created' => [], 'skipped' => [], 'errors' => ['Invalid image dimensions.']];
    }

    $origW = $dims['width'];
    $origH = $dims['height'];

    $neededWidths = [];
    foreach ($widths as $w) {
        $w = (int) $w;
        if ($w <= 0 || $w >= $origW) {
            $skipped[] = "w{$w}(>=orig)";
            continue;
        }
        $variantName = mediaVariantFilename($safeRel, $w);
        $variantPath = $dir . str_replace('/', DIRECTORY_SEPARATOR, $variantName);
        if (!$force && is_file($variantPath) && filesize($variantPath) > 0) {
            $skipped[] = $variantName;
            continue;
        }
        $neededWidths[] = $w;
    }

    // Check if static JPEG micro-thumbnail (-w320.jpg) is also needed
    $needStaticJpg = false;
    $staticThumbW = MEDIA_STATIC_THUMB_WIDTH;
    if (function_exists('imagejpeg') && $origW > $staticThumbW) {
        $jpgName = mediaStaticThumbFilename($safeRel, $staticThumbW);
        $jpgPath = $dir . str_replace('/', DIRECTORY_SEPARATOR, $jpgName);
        if ($force || !is_file($jpgPath) || filesize($jpgPath) === 0) {
            $needStaticJpg = true;
        }
    }

    if (empty($neededWidths) && !$needStaticJpg) {
        return ['ok' => true, 'created' => [], 'skipped' => $skipped, 'errors' => []];
    }

    $srcIm = mediaLoadGdImage($sourcePath, $dims['mime']);
    if (!$srcIm) {
        return ['ok' => false, 'created' => [], 'skipped' => $skipped, 'errors' => ['Failed to decode source image in GD.']];
    }

    // Use actual decoded dimensions in case EXIF rotation swapped width/height
    $srcW = imagesx($srcIm);
    $srcH = imagesy($srcIm);
    $quality = max(1, min(100, $quality));

    foreach ($neededWidths as $targetW) {
        if ($targetW >= $srcW) {
            $skipped[] = "w{$targetW}(>=src)";
            continue;
        }
        $targetH = max(1, (int) round(($srcH * $targetW) / $srcW));
        $dstIm = imagecreatetruecolor($targetW, $targetH);
        if (!$dstIm) {
            $errors[] = "Failed to allocate canvas for w{$targetW}";
            continue;
        }

        imagealphablending($dstIm, false);
        imagesavealpha($dstIm, true);
        $transparent = imagecolorallocatealpha($dstIm, 0, 0, 0, 127);
        imagefilledrectangle($dstIm, 0, 0, $targetW, $targetH, $transparent);

        imagecopyresampled($dstIm, $srcIm, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

        $variantName = mediaVariantFilename($safeRel, $targetW);
        $variantPath = $dir . str_replace('/', DIRECTORY_SEPARATOR, $variantName);
        $variantDir = dirname($variantPath);
        if (!is_dir($variantDir)) {
            @mkdir($variantDir, 0755, true);
        }
        $tmpPath = $variantDir . DIRECTORY_SEPARATOR . '.tmp_' . bin2hex(random_bytes(4)) . '_' . basename($variantName);

        $saved = @imagewebp($dstIm, $tmpPath, $quality);
        imagedestroy($dstIm);

        if ($saved && is_file($tmpPath) && filesize($tmpPath) > 0 && @rename($tmpPath, $variantPath)) {
            @chmod($variantPath, 0644);
            $created[] = $variantName;
        } else {
            @unlink($tmpPath);
            $errors[] = "Failed writing {$variantName}";
        }
    }

    // Generate static JPEG micro-thumbnail (-w320.jpg) so Nginx/Apache serves it with zero PHP-FPM
    if ($needStaticJpg && $staticThumbW < $srcW) {
        $targetH = max(1, (int) round(($srcH * $staticThumbW) / $srcW));
        $dstIm = imagecreatetruecolor($staticThumbW, $targetH);
        if ($dstIm) {
            $white = imagecolorallocate($dstIm, 255, 255, 255);
            imagefilledrectangle($dstIm, 0, 0, $staticThumbW, $targetH, $white);
            imagealphablending($dstIm, true);
            imagecopyresampled($dstIm, $srcIm, 0, 0, 0, 0, $staticThumbW, $targetH, $srcW, $srcH);

            $jpgName = mediaStaticThumbFilename($safeRel, $staticThumbW);
            $jpgPath = $dir . str_replace('/', DIRECTORY_SEPARATOR, $jpgName);
            $jpgDir = dirname($jpgPath);
            if (!is_dir($jpgDir)) {
                @mkdir($jpgDir, 0755, true);
            }
            $tmpJpg = $jpgDir . DIRECTORY_SEPARATOR . '.tmp_' . bin2hex(random_bytes(4)) . '_' . basename($jpgName);

            $savedJpg = @imagejpeg($dstIm, $tmpJpg, MEDIA_STATIC_THUMB_QUALITY);
            imagedestroy($dstIm);

            if ($savedJpg && is_file($tmpJpg) && filesize($tmpJpg) > 0 && @rename($tmpJpg, $jpgPath)) {
                @chmod($jpgPath, 0644);
                $created[] = $jpgName;
            } else {
                @unlink($tmpJpg);
                $errors[] = "Failed writing {$jpgName}";
            }
        }
    }

    imagedestroy($srcIm);
    if (function_exists('gc_collect_cycles')) {
        gc_collect_cycles();
    }

    return [
        'ok'      => empty($errors),
        'created' => $created,
        'skipped' => $skipped,
        'errors'  => $errors,
    ];
}

/**
 * Delete an uploaded image along with all its generated -w{width}.webp variants.
 */
function mediaDeleteWithVariants(string $dir, ?string $filename): void
{
    if ($filename === null || $filename === '') {
        return;
    }

    $dir = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
    $safeRel = mediaSanitizeRelativeSubpath($filename);
    if ($safeRel === '') {
        return;
    }
    $mainPath = $dir . str_replace('/', DIRECTORY_SEPARATOR, $safeRel);

    if (is_file($mainPath)) {
        @unlink($mainPath);
    }

    $base = pathinfo($safeRel, PATHINFO_FILENAME);
    if ($base === '') {
        return;
    }

    $targetDir = dirname($mainPath) . DIRECTORY_SEPARATOR;
    $variants = glob($targetDir . $base . '-w*.webp');
    if ($variants) {
        foreach ($variants as $vPath) {
            if (is_file($vPath) && preg_match('/-w\d+\.webp$/i', $vPath)) {
                @unlink($vPath);
            }
        }
    }
    $jpgVariants = glob($targetDir . $base . '-w*.jpg');
    if ($jpgVariants) {
        foreach ($jpgVariants as $vPath) {
            if (is_file($vPath) && preg_match('/-w\d+\.jpg$/i', $vPath)) {
                @unlink($vPath);
            }
        }
    }
}

/**
 * Build responsive img attributes (src, srcset, sizes, width, height) for a stored asset.
 * Safely falls back to the original file URL when variants do not yet exist on disk.
 *
 * @param array{
 *   widths?: int[],
 *   sizes?: string,
 *   fallbackUrl?: string,
 *   preferredWidth?: ?int,
 *   maxSrcsetWidth?: ?int,
 *   targetWidth?: ?int,
 *   targetHeight?: ?int
 * } $options
 * @return array{
 *   src: string,
 *   srcset: string,
 *   sizes: string,
 *   width: ?int,
 *   height: ?int,
 *   orig_width: ?int,
 *   orig_height: ?int,
 *   type: string,
 *   has_variants: bool
 * }
 */
function mediaBuildResponsiveAttrs(
    string $dir,
    string $urlPrefix,
    ?string $filename,
    array $options = []
): array {
    $fallbackUrl = $options['fallbackUrl'] ?? '/assets/img/placeholder-sock.svg';
    $widths = $options['widths'] ?? MEDIA_PRODUCT_WIDTHS;
    $sizes = (string) ($options['sizes'] ?? '');
    $preferredWidth = isset($options['preferredWidth']) ? (int) $options['preferredWidth'] : null;
    $maxSrcsetWidth = isset($options['maxSrcsetWidth']) ? (int) $options['maxSrcsetWidth'] : null;
    $targetWidth = isset($options['targetWidth']) ? (int) $options['targetWidth'] : null;
    $targetHeight = isset($options['targetHeight']) ? (int) $options['targetHeight'] : null;

    if ($filename === null || $filename === '') {
        return [
            'src'          => $fallbackUrl,
            'srcset'       => '',
            'sizes'        => '',
            'width'        => $targetWidth,
            'height'       => $targetHeight,
            'orig_width'   => null,
            'orig_height'  => null,
            'type'         => 'image/svg+xml',
            'has_variants' => false,
        ];
    }

    $dir = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
    $urlPrefix = rtrim($urlPrefix, '/') . '/';
    $safeRel = mediaSanitizeRelativeSubpath($filename);
    $absPath = $safeRel !== '' ? $dir . str_replace('/', DIRECTORY_SEPARATOR, $safeRel) : '';

    if ($safeRel === '' || !is_file($absPath)) {
        return [
            'src'          => $fallbackUrl,
            'srcset'       => '',
            'sizes'        => '',
            'width'        => $targetWidth,
            'height'       => $targetHeight,
            'orig_width'   => null,
            'orig_height'  => null,
            'type'         => 'image/svg+xml',
            'has_variants' => false,
        ];
    }

    $origUrl = $urlPrefix . $safeRel;
    $ext = strtolower(pathinfo($safeRel, PATHINFO_EXTENSION));
    $mimeMap = [
        'webp' => 'image/webp',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
    ];
    $mimeType = $mimeMap[$ext] ?? 'image/webp';

    if ($ext === 'svg') {
        return [
            'src'          => $origUrl,
            'srcset'       => '',
            'sizes'        => '',
            'width'        => $targetWidth,
            'height'       => $targetHeight,
            'orig_width'   => null,
            'orig_height'  => null,
            'type'         => 'image/svg+xml',
            'has_variants' => false,
        ];
    }

    $dims = mediaGetImageDimensions($absPath);
    $origW = $dims['width'] ?? null;
    $origH = $dims['height'] ?? null;

    // Compute proportional width/height attributes matching actual aspect ratio
    $outW = $targetWidth;
    $outH = $targetHeight;
    if ($origW && $origH) {
        if ($targetHeight !== null && $targetWidth === null) {
            $outH = $targetHeight;
            $outW = max(1, (int) round(($targetHeight * $origW) / $origH));
        } elseif ($targetWidth !== null && $targetHeight === null) {
            $outW = $targetWidth;
            $outH = max(1, (int) round(($targetWidth * $origH) / $origW));
        } elseif ($targetWidth === null && $targetHeight === null) {
            $outW = $origW;
            $outH = $origH;
        }
    }

    sort($widths, SORT_NUMERIC);
    $availableVariants = [];
    foreach ($widths as $w) {
        $w = (int) $w;
        if ($w <= 0) {
            continue;
        }
        $vName = mediaVariantFilename($safeRel, $w);
        if (is_file($dir . str_replace('/', DIRECTORY_SEPARATOR, $vName))) {
            $availableVariants[$w] = $urlPrefix . $vName;
        }
    }

    $srcsetParts = [];
    $largestAddedW = 0;
    foreach ($availableVariants as $w => $vUrl) {
        if ($maxSrcsetWidth !== null && $w > $maxSrcsetWidth) {
            continue;
        }
        $srcsetParts[] = $vUrl . ' ' . $w . 'w';
        $largestAddedW = $w;
    }

    // Include original file in srcset only if within maxSrcsetWidth (or if no smaller variants exist)
    if (!empty($srcsetParts) && $origW && $origW > $largestAddedW) {
        if ($maxSrcsetWidth === null || $origW <= $maxSrcsetWidth) {
            $srcsetParts[] = $origUrl . ' ' . $origW . 'w';
        }
    }

    $hasVariants = !empty($srcsetParts);
    $srcUrl = $origUrl;
    if ($hasVariants && $preferredWidth !== null) {
        $chosen = null;
        foreach ($availableVariants as $w => $vUrl) {
            if ($maxSrcsetWidth !== null && $w > $maxSrcsetWidth) {
                continue;
            }
            $chosen = $vUrl;
            if ($w >= $preferredWidth) {
                break;
            }
        }
        if ($chosen !== null) {
            $srcUrl = $chosen;
        }
    }

    return [
        'src'          => $srcUrl,
        'srcset'       => $hasVariants ? implode(', ', $srcsetParts) : '',
        'sizes'        => $hasVariants ? $sizes : '',
        'width'        => $outW,
        'height'       => $outH,
        'orig_width'   => $origW,
        'orig_height'  => $origH,
        'type'         => $hasVariants ? 'image/webp' : $mimeType,
        'has_variants' => $hasVariants,
    ];
}

/**
 * Resolve a single best-fit variant URL (with safe fallback to the original URL),
 * intended for JSON endpoints, admin list thumbnails, or single-URL consumers.
 */
function mediaResolveVariantUrl(
    string $dir,
    string $urlPrefix,
    ?string $filename,
    int $preferredWidth = 320,
    ?string $fallbackUrl = '/assets/img/placeholder-sock.svg'
): string {
    $attrs = mediaBuildResponsiveAttrs($dir, $urlPrefix, $filename, [
        'preferredWidth' => $preferredWidth,
        'fallbackUrl'    => $fallbackUrl ?? '',
    ]);
    return $attrs['src'];
}

/**
 * Resolve a lightweight static thumbnail URL (-w320.jpg first so Nginx/Apache serves it
 * directly without PHP-FPM /img.php overhead), falling back to -w{preferred}.webp, then original.
 *
 * @return array{url: string, batch_key: string, is_static: bool}
 */
function mediaResolveStaticThumb(
    string $dir,
    string $urlPrefix,
    ?string $filename,
    int $preferredWidth = MEDIA_STATIC_THUMB_WIDTH,
    string $fallbackUrl = '/assets/img/placeholder-sock.svg'
): array {
    if ($filename === null || $filename === '') {
        return ['url' => $fallbackUrl, 'batch_key' => '', 'is_static' => true];
    }

    $dir = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
    $urlPrefix = rtrim($urlPrefix, '/') . '/';
    $safeRel = mediaSanitizeRelativeSubpath($filename);
    if ($safeRel === '' || !is_file($dir . str_replace('/', DIRECTORY_SEPARATOR, $safeRel))) {
        return ['url' => $fallbackUrl, 'batch_key' => '', 'is_static' => true];
    }

    // 1. Prefer static JPEG micro-thumbnail (zero PHP-FPM)
    $jpgName = mediaStaticThumbFilename($safeRel, MEDIA_STATIC_THUMB_WIDTH);
    $jpgAbs = $dir . str_replace('/', DIRECTORY_SEPARATOR, $jpgName);
    if (is_file($jpgAbs) && filesize($jpgAbs) > 0) {
        return [
            'url'       => $urlPrefix . $jpgName,
            'batch_key' => '',
            'is_static' => true,
        ];
    }

    // 2. Fallback to small WebP variant (eligible for /img-batch.php)
    $webpName = mediaVariantFilename($safeRel, $preferredWidth);
    $webpAbs = $dir . str_replace('/', DIRECTORY_SEPARATOR, $webpName);
    if (is_file($webpAbs) && filesize($webpAbs) > 0) {
        return [
            'url'       => $urlPrefix . $webpName,
            'batch_key' => $webpName,
            'is_static' => false,
        ];
    }

    // 3. Fallback to w320 WebP if preferred width wasn't available
    if ($preferredWidth !== MEDIA_STATIC_THUMB_WIDTH) {
        $w320Name = mediaVariantFilename($safeRel, MEDIA_STATIC_THUMB_WIDTH);
        $w320Abs = $dir . str_replace('/', DIRECTORY_SEPARATOR, $w320Name);
        if (is_file($w320Abs) && filesize($w320Abs) > 0) {
            return [
                'url'       => $urlPrefix . $w320Name,
                'batch_key' => $w320Name,
                'is_static' => false,
            ];
        }
    }

    // 4. Last resort: original file (skip batching because originals can be >100KB)
    $ext = strtolower(pathinfo($safeRel, PATHINFO_EXTENSION));
    return [
        'url'       => $urlPrefix . $safeRel,
        'batch_key' => '',
        'is_static' => ($ext !== 'webp'),
    ];
}

/**
 * Convenience wrapper returning only the thumbnail URL string.
 */
function mediaResolveStaticThumbUrl(
    string $dir,
    string $urlPrefix,
    ?string $filename,
    int $preferredWidth = MEDIA_STATIC_THUMB_WIDTH,
    string $fallbackUrl = '/assets/img/placeholder-sock.svg'
): string {
    return mediaResolveStaticThumb($dir, $urlPrefix, $filename, $preferredWidth, $fallbackUrl)['url'];
}

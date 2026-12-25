<?php
declare(strict_types=1);

/**
 * Central Media Library & AI Image Studio Service
 *
 * Manages the `media_assets` index, disk synchronization (products & branding),
 * dominant color & alpha transparency analysis, cross-entity usage tracking,
 * safe deletion, in-place media replacement, and bulk ZIP export.
 */

/**
 * Return allowed public media folders and their filesystem/URL roots.
 * Private receipt folders (expenses, card_to_card) are intentionally excluded.
 *
 * @return array<string, array{label: string, dir: string, url: string}>
 */
function mediaLibraryFolders(): array
{
    return [
        'products' => [
            'label' => 'تصاویر محصولات',
            'dir'   => rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR,
            'url'   => rtrim(UPLOAD_URL, '/') . '/',
        ],
        'branding' => [
            'label' => 'برندینگ، لوگو و بنرها',
            'dir'   => rtrim(BRANDING_UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR,
            'url'   => rtrim(BRANDING_UPLOAD_URL, '/') . '/',
        ],
    ];
}

/**
 * Resolve absolute filesystem path and public URL for a relative path (e.g. products/foo.webp).
 *
 * @return array{folder: string, filename: string, abs_path: string, url: string}|null
 */
function mediaResolveRelativePath(string $relativePath): ?array
{
    $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
    if ($clean === '' || strpos($clean, '..') !== false) {
        return null;
    }
    $parts = explode('/', $clean, 2);
    if (count($parts) !== 2) {
        return null;
    }
    [$folder, $filename] = $parts;
    $filename = basename($filename);
    $folders = mediaLibraryFolders();
    if (!isset($folders[$folder]) || $filename === '' || $filename[0] === '.') {
        return null;
    }

    return [
        'folder'   => $folder,
        'filename' => $filename,
        'abs_path' => $folders[$folder]['dir'] . $filename,
        'url'      => $folders[$folder]['url'] . $filename,
    ];
}

/**
 * Map an RGB color to a human-filterable color family.
 */
function mediaClassifyColorFamily(int $r, int $g, int $b): string
{
    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    $delta = $max - $min;
    $v = $max / 255.0;
    $s = ($max > 0) ? ($delta / $max) : 0.0;

    if ($v < 0.20) {
        return 'black';
    }
    if ($v > 0.88 && $s < 0.14) {
        return 'white';
    }
    if ($s < 0.18) {
        return 'neutral';
    }

    if ($delta === 0) {
        return 'neutral';
    }
    if ($max === $r) {
        $h = 60 * fmod((($g - $b) / $delta), 6);
    } elseif ($max === $g) {
        $h = 60 * ((($b - $r) / $delta) + 2);
    } else {
        $h = 60 * ((($r - $g) / $delta) + 4);
    }
    if ($h < 0) {
        $h += 360;
    }

    if ($h < 18 || $h >= 342) {
        return 'red';
    }
    if ($h < 45) {
        return 'orange';
    }
    if ($h < 72) {
        return 'yellow';
    }
    if ($h < 165) {
        return 'green';
    }
    if ($h < 255) {
        return 'blue';
    }
    if ($h < 305) {
        return 'purple';
    }
    return 'pink';
}

/**
 * Analyze an image file for dimensions, alpha transparency, and dominant color.
 *
 * @return array{width: int, height: int, file_size: int, mime_type: string, has_alpha: int, dominant_color: ?string, color_family: ?string}
 */
function mediaAnalyzeImageFile(string $absPath): array
{
    $size = is_file($absPath) ? (int) @filesize($absPath) : 0;
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        return [
            'width' => 0, 'height' => 0, 'file_size' => $size,
            'mime_type' => 'image/svg+xml', 'has_alpha' => 1,
            'dominant_color' => null, 'color_family' => 'neutral',
        ];
    }

    $dims = mediaGetImageDimensions($absPath);
    $width = (int) ($dims['width'] ?? 0);
    $height = (int) ($dims['height'] ?? 0);
    $mime = (string) ($dims['mime'] ?? 'image/webp');
    $hasAlpha = 0;
    $dominantHex = null;
    $colorFamily = null;

    $im = mediaLoadGdImage($absPath, $mime);
    if ($im) {
        $w = max(1, imagesx($im));
        $h = max(1, imagesy($im));
        $stepX = max(1, (int) floor($w / 16));
        $stepY = max(1, (int) floor($h / 16));

        $sumR = 0;
        $sumG = 0;
        $sumB = 0;
        $opaqueCount = 0;

        for ($y = 0; $y < $h; $y += $stepY) {
            for ($x = 0; $x < $w; $x += $stepX) {
                $rgba = imagecolorat($im, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha > 5) {
                    $hasAlpha = 1;
                }
                if ($alpha < 100) {
                    $r = ($rgba >> 16) & 0xFF;
                    $g = ($rgba >> 8) & 0xFF;
                    $b = $rgba & 0xFF;
                    // Skip near-pure white background pixels when computing dominant sock color
                    if (!($r > 246 && $g > 246 && $b > 246)) {
                        $sumR += $r;
                        $sumG += $g;
                        $sumB += $b;
                        $opaqueCount++;
                    }
                }
            }
        }
        imagedestroy($im);

        if ($opaqueCount > 0) {
            $avgR = (int) round($sumR / $opaqueCount);
            $avgG = (int) round($sumG / $opaqueCount);
            $avgB = (int) round($sumB / $opaqueCount);
            $dominantHex = sprintf('#%02x%02x%02x', $avgR, $avgG, $avgB);
            $colorFamily = mediaClassifyColorFamily($avgR, $avgG, $avgB);
        } else {
            $dominantHex = '#ffffff';
            $colorFamily = 'white';
        }
    }

    return [
        'width'          => $width,
        'height'         => $height,
        'file_size'      => $size,
        'mime_type'      => $mime ?: 'image/webp',
        'has_alpha'      => $hasAlpha,
        'dominant_color' => $dominantHex,
        'color_family'   => $colorFamily,
    ];
}

/**
 * Synchronize disk files in uploads/products and uploads/branding with `media_assets`.
 * Ignores responsive `-w{width}.webp` variants and removes stale DB records missing on disk.
 *
 * @return array{ok: bool, added: int, removed: int, total: int}
 */
function syncDiskMediaToLibrary(): array
{
    $pdo = db();
    $folders = mediaLibraryFolders();
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];

    $existingStmt = $pdo->query("SELECT id, relative_path FROM media_assets");
    $existingMap = [];
    foreach ($existingStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $existingMap[(string) $row['relative_path']] = (int) $row['id'];
    }

    $seenOnDisk = [];
    $added = 0;

    $insertStmt = $pdo->prepare(
        "INSERT IGNORE INTO media_assets
            (folder, filename, relative_path, mime_type, file_size, width, height, has_alpha, dominant_color, color_family, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    foreach ($folders as $folderKey => $meta) {
        $dir = $meta['dir'];
        if (!is_dir($dir)) {
            continue;
        }
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            continue;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            $absPath = $dir . $entry;
            if (!is_file($absPath)) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                continue;
            }
            // Skip generated responsive WebP variants (-w320.webp, -w480.webp, etc.)
            if (preg_match('/-w\d+\.webp$/i', $entry)) {
                continue;
            }

            $relPath = $folderKey . '/' . $entry;
            $seenOnDisk[$relPath] = true;

            if (isset($existingMap[$relPath])) {
                continue;
            }

            $info = mediaAnalyzeImageFile($absPath);
            $mtime = @filemtime($absPath);
            $createdAt = $mtime ? date('Y-m-d H:i:s', $mtime) : date('Y-m-d H:i:s');

            $insertStmt->execute([
                $folderKey,
                $entry,
                $relPath,
                $info['mime_type'],
                $info['file_size'],
                $info['width'],
                $info['height'],
                $info['has_alpha'],
                $info['dominant_color'],
                $info['color_family'],
                $createdAt,
            ]);
            if ($insertStmt->rowCount() > 0) {
                $added++;
            }
        }
    }

    $removed = 0;
    $deleteStmt = $pdo->prepare("DELETE FROM media_assets WHERE id = ?");
    foreach ($existingMap as $relPath => $id) {
        if (!isset($seenOnDisk[$relPath])) {
            $deleteStmt->execute([$id]);
            $removed++;
        }
    }

    $total = (int) $pdo->query("SELECT COUNT(*) FROM media_assets")->fetchColumn();
    return ['ok' => true, 'added' => $added, 'removed' => $removed, 'total' => $total];
}

/**
 * Build a usage map for given relative paths across products, gallery, categories, gifts, backgrounds, and settings.
 *
 * @param string[] $relativePaths
 * @return array<string, array<int, array{entity: string, id: int, label: string, url: string}>>
 */
function getMediaUsageMap(array $relativePaths = []): array
{
    $pdo = db();
    $usage = [];

    $addUsage = static function (string $rawPath, string $entity, int $id, string $label, string $adminUrl) use (&$usage): void {
        $norm = ltrim(str_replace(['\\', '/uploads/'], ['/', ''], trim($rawPath)), '/');
        if ($norm === '') {
            return;
        }
        // Normalize bare filenames from legacy tables (e.g. products.image stores filename without products/ prefix)
        if (strpos($norm, '/') === false) {
            $norm = ($entity === 'settings') ? ('branding/' . $norm) : ('products/' . $norm);
        }
        $usage[$norm][] = [
            'entity' => $entity,
            'id'     => $id,
            'label'  => $label,
            'url'    => $adminUrl,
        ];
    };

    // 1. Products main image
    $stmt = $pdo->query("SELECT id, name, image FROM products WHERE image IS NOT NULL AND image != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image'], 'product', (int) $r['id'], 'محصول: ' . $r['name'], 'product_edit.php?id=' . (int) $r['id']);
    }

    // 2. Product gallery images
    $stmt = $pdo->query("SELECT pi.product_id, pi.image_path, p.name FROM product_images pi JOIN products p ON p.id = pi.product_id");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image_path'], 'product_gallery', (int) $r['product_id'], 'گالری محصول: ' . $r['name'], 'product_edit.php?id=' . (int) $r['product_id']);
    }

    // 3. Categories
    $stmt = $pdo->query("SELECT id, name, image FROM categories WHERE image IS NOT NULL AND image != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image'], 'category', (int) $r['id'], 'دسته‌بندی: ' . $r['name'], 'categories.php');
    }

    // 4. Gift items
    $stmt = $pdo->query("SELECT id, name, image FROM gift_items WHERE image IS NOT NULL AND image != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image'], 'gift', (int) $r['id'], 'هدیه: ' . $r['name'], 'gift_items.php');
    }

    // 5. Product backgrounds
    $stmt = $pdo->query("SELECT id, name, image_path FROM product_backgrounds WHERE image_path IS NOT NULL AND image_path != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image_path'], 'background', (int) $r['id'], 'پس‌زمینه: ' . $r['name'], 'product_backgrounds.php');
    }

    // 6. Branding & Hero settings
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('site_logo', 'site_favicon', 'hero_banner_image', 'hero_banner_mobile_image') AND setting_value IS NOT NULL AND setting_value != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['setting_value'], 'settings', 0, 'ظاهر ویترین (' . $r['setting_key'] . ')', 'appearance.php');
    }

    if (!empty($relativePaths)) {
        $filtered = [];
        foreach ($relativePaths as $rp) {
            $filtered[$rp] = $usage[$rp] ?? [];
        }
        return $filtered;
    }

    return $usage;
}

/**
 * Fetch paginated media library items, KPIs, and available filters.
 */
function getMediaLibraryData(array $filters = [], int $page = 1, int $perPage = 36): array
{
    $pdo = db();

    // Auto-sync on first load if table is empty
    $existingCount = (int) $pdo->query("SELECT COUNT(*) FROM media_assets")->fetchColumn();
    if ($existingCount === 0) {
        syncDiskMediaToLibrary();
    }

    $usageMap = getMediaUsageMap();
    $allRows = $pdo->query("SELECT * FROM media_assets ORDER BY created_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);

    $kpis = [
        'total_count'       => count($allRows),
        'total_bytes'       => 0,
        'orphan_count'      => 0,
        'missing_alt_count' => 0,
        'alpha_count'       => 0,
    ];

    $folderFilter = trim((string) ($filters['folder'] ?? 'all'));
    $colorFilter  = trim((string) ($filters['color'] ?? 'all'));
    $usageFilter  = trim((string) ($filters['usage'] ?? 'all'));
    $alphaFilter  = trim((string) ($filters['alpha'] ?? 'all'));
    $search       = mb_strtolower(trim((string) ($filters['search'] ?? '')), 'UTF-8');
    $sort         = trim((string) ($filters['sort'] ?? 'newest'));

    $folders = mediaLibraryFolders();
    $filtered = [];

    foreach ($allRows as $row) {
        $rel = (string) $row['relative_path'];
        $usages = $usageMap[$rel] ?? [];
        $usageCount = count($usages);

        $kpis['total_bytes'] += (int) $row['file_size'];
        if ($usageCount === 0) {
            $kpis['orphan_count']++;
        }
        if (trim((string) ($row['alt_text'] ?? '')) === '') {
            $kpis['missing_alt_count']++;
        }
        if ((int) $row['has_alpha'] === 1) {
            $kpis['alpha_count']++;
        }

        if ($folderFilter !== 'all' && $row['folder'] !== $folderFilter) {
            continue;
        }
        if ($colorFilter !== 'all' && $row['color_family'] !== $colorFilter) {
            continue;
        }
        if ($usageFilter === 'used' && $usageCount === 0) {
            continue;
        }
        if ($usageFilter === 'orphan' && $usageCount > 0) {
            continue;
        }
        if ($alphaFilter === '1' && (int) $row['has_alpha'] !== 1) {
            continue;
        }
        if ($search !== '') {
            $haystack = mb_strtolower(
                implode(' ', [
                    (string) $row['filename'],
                    (string) ($row['title'] ?? ''),
                    (string) ($row['alt_text'] ?? ''),
                    (string) ($row['tags'] ?? ''),
                ]),
                'UTF-8'
            );
            if (mb_strpos($haystack, $search) === false) {
                continue;
            }
        }

        $folderUrl = $folders[$row['folder']]['url'] ?? '/uploads/products/';
        $row['url'] = $folderUrl . $row['filename'];
        $row['usages'] = $usages;
        $row['usage_count'] = $usageCount;
        $filtered[] = $row;
    }

    if ($sort === 'oldest') {
        usort($filtered, static fn($a, $b) => strcmp((string) $a['created_at'], (string) $b['created_at']));
    } elseif ($sort === 'largest') {
        usort($filtered, static fn($a, $b) => (int) $b['file_size'] <=> (int) $a['file_size']);
    } elseif ($sort === 'smallest') {
        usort($filtered, static fn($a, $b) => (int) $a['file_size'] <=> (int) $b['file_size']);
    }

    $totalFiltered = count($filtered);
    $totalPages = max(1, (int) ceil($totalFiltered / max(1, $perPage)));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;
    $pagedItems = array_slice($filtered, $offset, $perPage);

    return [
        'items'      => $pagedItems,
        'kpis'       => $kpis,
        'pagination' => [
            'page'        => $page,
            'per_page'    => $perPage,
            'total_items' => $totalFiltered,
            'total_pages' => $totalPages,
        ],
    ];
}

/**
 * Save a base64 Data URL (from Image Studio Editor) as a WebP (preserving alpha) or PNG,
 * generate responsive variants, and either create a new asset or replace an existing one.
 *
 * @return array{ok: bool, asset?: array, error: string}
 */
function saveMediaAssetFromDataUrl(
    string $dataUrl,
    string $folder = 'products',
    ?int $replaceAssetId = null,
    ?int $sourceAssetId = null,
    ?int $adminId = null,
    string $title = '',
    string $altText = ''
): array {
    $folders = mediaLibraryFolders();
    if (!isset($folders[$folder])) {
        $folder = 'products';
    }

    if (!preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.*)$/s', trim($dataUrl), $m)) {
        return ['ok' => false, 'error' => 'فرمت داده تصویر نامعتبر است.'];
    }
    $binary = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
    if ($binary === false || strlen($binary) < 64) {
        return ['ok' => false, 'error' => 'داده تصویر قابل رمزگشایی نیست.'];
    }

    $pdo = db();
    $targetDir = $folders[$folder]['dir'];
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    $existingRow = null;
    if ($replaceAssetId !== null && $replaceAssetId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ?");
        $stmt->execute([$replaceAssetId]);
        $existingRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$existingRow) {
            return ['ok' => false, 'error' => 'تصویر مبدا برای جایگزینی یافت نشد.'];
        }
        $folder = (string) $existingRow['folder'];
        $targetDir = $folders[$folder]['dir'];
        $filename = (string) $existingRow['filename'];
    } else {
        $filename = 'studio-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.webp';
    }

    $absPath = $targetDir . $filename;

    // Decode via GD and save as WebP preserving full RGBA alpha channel
    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $im = @imagecreatefromstring($binary);
        if (!$im) {
            return ['ok' => false, 'error' => 'تصویر در سرور قابل پردازش نیست.'];
        }
        imagealphablending($im, false);
        imagesavealpha($im, true);

        // If replacing a non-webp file, preserve extension or write WebP if filename ends with .webp
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $tmpPath = $targetDir . '.tmp_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if ($ext === 'png') {
            $saved = @imagepng($im, $tmpPath, 6);
        } elseif ($ext === 'jpg' || $ext === 'jpeg') {
            $saved = @imagejpeg($im, $tmpPath, 88);
        } else {
            $saved = @imagewebp($im, $tmpPath, 86);
        }
        imagedestroy($im);

        if (!$saved || !is_file($tmpPath) || filesize($tmpPath) === 0) {
            @unlink($tmpPath);
            return ['ok' => false, 'error' => 'ذخیره‌سازی فایل تصویری با خطا مواجه شد.'];
        }

        // Remove old responsive variants before replacing main file
        if ($existingRow) {
            $base = pathinfo($filename, PATHINFO_FILENAME);
            foreach (glob($targetDir . $base . '-w*.webp') ?: [] as $oldVariant) {
                @unlink($oldVariant);
            }
        }
        if (!@rename($tmpPath, $absPath)) {
            @unlink($tmpPath);
            return ['ok' => false, 'error' => 'انتقال فایل نهایی روی دیسک ناموفق بود.'];
        }
        @chmod($absPath, 0644);
    } else {
        if (@file_put_contents($absPath, $binary) === false) {
            return ['ok' => false, 'error' => 'خطا در نوشتن فایل روی دیسک.'];
        }
        @chmod($absPath, 0644);
    }

    // Generate responsive WebP variants
    $widths = ($folder === 'branding') ? MEDIA_LOGO_WIDTHS : MEDIA_PRODUCT_WIDTHS;
    mediaGenerateVariants($targetDir, $filename, $widths, MEDIA_PRODUCT_QUALITY, true);

    $info = mediaAnalyzeImageFile($absPath);
    $relPath = $folder . '/' . $filename;

    if ($existingRow) {
        $upd = $pdo->prepare(
            "UPDATE media_assets SET mime_type = ?, file_size = ?, width = ?, height = ?, has_alpha = ?, dominant_color = ?, color_family = ? WHERE id = ?"
        );
        $upd->execute([
            $info['mime_type'], $info['file_size'], $info['width'], $info['height'],
            $info['has_alpha'], $info['dominant_color'], $info['color_family'], (int) $existingRow['id']
        ]);
        $assetId = (int) $existingRow['id'];
    } else {
        $ins = $pdo->prepare(
            "INSERT INTO media_assets (folder, filename, relative_path, mime_type, file_size, width, height, has_alpha, dominant_color, color_family, title, alt_text, source_asset_id, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([
            $folder, $filename, $relPath, $info['mime_type'], $info['file_size'],
            $info['width'], $info['height'], $info['has_alpha'], $info['dominant_color'],
            $info['color_family'], $title ?: null, $altText ?: null, $sourceAssetId, $adminId
        ]);
        $assetId = (int) $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ?");
    $stmt->execute([$assetId]);
    $asset = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($asset) {
        $asset['url'] = $folders[$folder]['url'] . $filename;
        $asset['usages'] = getMediaUsageMap([$relPath])[$relPath] ?? [];
        $asset['usage_count'] = count($asset['usages']);
    }

    return ['ok' => true, 'asset' => $asset ?: [], 'error' => ''];
}

/**
 * Handle standard multipart file upload into the Media Library.
 *
 * @return array{ok: bool, asset?: array, error: string}
 */
function saveMediaAssetFromUpload(array $file, string $folder = 'products', ?int $adminId = null): array
{
    $folders = mediaLibraryFolders();
    if (!isset($folders[$folder])) {
        $folder = 'products';
    }
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'خطا در آپلود فایل.'];
    }

    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'فرمت فایل مجاز نیست.'];
    }

    $targetDir = $folders[$folder]['dir'];
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    $rawBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo((string) $file['name'], PATHINFO_FILENAME)) ?? 'media';
    $rawBase = trim(mb_substr($rawBase, 0, 40, 'UTF-8'), '-_') ?: 'media';
    $filename = $rawBase . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    $absPath = $targetDir . $filename;

    if (!@move_uploaded_file($file['tmp_name'], $absPath)) {
        return ['ok' => false, 'error' => 'انتقال فایل آپلودی ناموفق بود.'];
    }
    @chmod($absPath, 0644);

    if ($ext !== 'svg') {
        $widths = ($folder === 'branding') ? MEDIA_LOGO_WIDTHS : MEDIA_PRODUCT_WIDTHS;
        mediaGenerateVariants($targetDir, $filename, $widths, MEDIA_PRODUCT_QUALITY, false);
    }

    $info = mediaAnalyzeImageFile($absPath);
    $relPath = $folder . '/' . $filename;

    $pdo = db();
    $ins = $pdo->prepare(
        "INSERT INTO media_assets (folder, filename, relative_path, mime_type, file_size, width, height, has_alpha, dominant_color, color_family, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $ins->execute([
        $folder, $filename, $relPath, $info['mime_type'], $info['file_size'],
        $info['width'], $info['height'], $info['has_alpha'], $info['dominant_color'],
        $info['color_family'], $adminId
    ]);
    $id = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ?");
    $stmt->execute([$id]);
    $asset = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    if ($asset) {
        $asset['url'] = $folders[$folder]['url'] . $filename;
        $asset['usages'] = [];
        $asset['usage_count'] = 0;
    }

    return ['ok' => true, 'asset' => $asset, 'error' => ''];
}

/**
 * Update title, alt_text, and tags for a media asset.
 */
function updateMediaAssetMeta(int $id, array $data): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT id FROM media_assets WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'رسانه یافت نشد.'];
    }

    $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 190, 'UTF-8');
    $alt   = mb_substr(trim((string) ($data['alt_text'] ?? '')), 0, 250, 'UTF-8');
    $tags  = mb_substr(trim((string) ($data['tags'] ?? '')), 0, 250, 'UTF-8');

    $upd = $pdo->prepare("UPDATE media_assets SET title = ?, alt_text = ?, tags = ? WHERE id = ?");
    $upd->execute([$title !== '' ? $title : null, $alt !== '' ? $alt : null, $tags !== '' ? $tags : null, $id]);

    return ['ok' => true, 'error' => ''];
}

/**
 * Delete a media asset and its responsive variants, blocking deletion if in use unless $force = true.
 */
function deleteMediaAssetSafely(int $id, bool $force = false): array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'error' => 'فایل مورد نظر یافت نشد.'];
    }

    $rel = (string) $row['relative_path'];
    $usages = getMediaUsageMap([$rel])[$rel] ?? [];
    if (!empty($usages) && !$force) {
        return [
            'ok'     => false,
            'in_use' => true,
            'usages' => $usages,
            'error'  => 'این تصویر در ' . count($usages) . ' بخش فعال سایت استفاده شده است.',
        ];
    }

    $folders = mediaLibraryFolders();
    $dir = $folders[$row['folder']]['dir'] ?? UPLOAD_DIR;
    mediaDeleteWithVariants($dir, (string) $row['filename']);

    $del = $pdo->prepare("DELETE FROM media_assets WHERE id = ?");
    $del->execute([$id]);

    return ['ok' => true, 'error' => ''];
}

/**
 * Create a temporary ZIP archive of selected media assets for bulk download.
 *
 * @param int[] $ids
 * @return array{ok: bool, zip_path?: string, count?: int, error: string}
 */
function createMediaBulkZip(array $ids): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'افزونه ZipArchive روی سرور فعال نیست.'];
    }

    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
    if (empty($cleanIds)) {
        return ['ok' => false, 'error' => 'هیچ تصویری انتخاب نشده است.'];
    }

    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
    $stmt = db()->prepare("SELECT folder, filename FROM media_assets WHERE id IN ($placeholders)");
    $stmt->execute($cleanIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        return ['ok' => false, 'error' => 'فایل‌های انتخاب‌شده یافت نشدند.'];
    }

    $zipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'absocks-media-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['ok' => false, 'error' => 'امکان ساخت فایل ZIP وجود ندارد.'];
    }

    $folders = mediaLibraryFolders();
    $added = 0;
    foreach ($rows as $r) {
        $dir = $folders[$r['folder']]['dir'] ?? '';
        $abs = $dir . $r['filename'];
        if ($dir !== '' && is_file($abs)) {
            $zip->addFile($abs, $r['folder'] . '/' . $r['filename']);
            $added++;
        }
    }
    $zip->close();

    if ($added === 0) {
        @unlink($zipPath);
        return ['ok' => false, 'error' => 'هیچ فایل فیزیکی معتبری برای فشرده‌سازی یافت نشد.'];
    }

    return ['ok' => true, 'zip_path' => $zipPath, 'count' => $added, 'error' => ''];
}

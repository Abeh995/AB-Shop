<?php
declare(strict_types=1);

/**
 * Central Media Library & AI Image Studio Service
 *
 * Manages the `media_assets` index, hierarchical folder structure,
 * recursive disk synchronization (products, branding, brands),
 * dominant color & alpha transparency analysis, cross-entity usage tracking,
 * 30-day soft-delete trash bin, safe rename/reorganization with 301 redirects,
 * in-place media replacement, and bulk ZIP export.
 */

const MEDIA_TRASH_RETENTION_DAYS = 30;

/**
 * Return allowed public media folders and their filesystem/URL roots.
 * Private receipt folders (expenses, card_to_card) and .trash are excluded.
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
        'brands' => [
            'label' => 'برندها و لیبل‌ها (Brands)',
            'dir'   => rtrim(BRANDS_UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR,
            'url'   => rtrim(BRANDS_UPLOAD_URL, '/') . '/',
        ],
    ];
}

/**
 * Return the absolute filesystem root directory for soft-deleted media files.
 */
function mediaTrashRootDir(): string
{
    return rtrim(dirname(rtrim(UPLOAD_DIR, '/\\')), '/\\') . DIRECTORY_SEPARATOR . '.trash' . DIRECTORY_SEPARATOR;
}

/**
 * Ensure the trash root directory exists with a minimal Deny .htaccess guard.
 */
function mediaEnsureTrashDir(string $subDir = ''): string
{
    $root = mediaTrashRootDir();
    if (!is_dir($root)) {
        @mkdir($root, 0755, true);
    }
    $htaccess = $root . '.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Options -Indexes\nRequire all denied\n");
    }

    $cleanSub = trim(str_replace(['\\', '..'], ['/', ''], $subDir), '/');
    if ($cleanSub === '') {
        return $root;
    }

    $target = $root . str_replace('/', DIRECTORY_SEPARATOR, $cleanSub) . DIRECTORY_SEPARATOR;
    if (!is_dir($target)) {
        @mkdir($target, 0755, true);
    }
    return $target;
}

/**
 * Sanitize an arbitrary string into a safe lowercase ASCII slug segment.
 */
function mediaSanitizeSlugSegment(string $raw, string $fallback = 'general', int $maxLen = 60): string
{
    $clean = strtolower(trim($raw));
    $clean = preg_replace('/[^a-z0-9]+/', '-', $clean) ?? '';
    $clean = trim($clean, '-');
    if ($clean === '') {
        return $fallback;
    }
    if (strlen($clean) > $maxLen) {
        $clean = rtrim(substr($clean, 0, $maxLen), '-');
    }
    return $clean !== '' ? $clean : $fallback;
}

/**
 * Build the physical relative product upload directory:
 * uploads/products/{brand-slug}/{product-slug}/
 */
function mediaBuildProductUploadDir(string $brandSlug, string $productSlug): string
{
    $brand = mediaSanitizeSlugSegment($brandSlug, 'absocks', 60);
    $product = mediaSanitizeSlugSegment($productSlug, 'general', 100);
    return 'uploads/products/' . $brand . '/' . $product . '/';
}

/**
 * Build a collision-free SEO-friendly filename:
 * {brand}-{color}-{type}-{2-word-desc}-{index}.{ext}
 */
function mediaBuildSmartFilename(
    string $brandSlug,
    string $colorSlug,
    string $typeSlug,
    string $descSlug,
    string $dir,
    string $ext = 'webp'
): string {
    $brand = mediaSanitizeSlugSegment($brandSlug, 'absocks', 30);
    $color = mediaSanitizeSlugSegment($colorSlug, 'multi', 20);
    $type  = mediaSanitizeSlugSegment($typeSlug, 'sock', 20);

    $rawDesc = mediaSanitizeSlugSegment($descSlug, 'item', 48);
    $descParts = array_values(array_filter(explode('-', $rawDesc), static fn($p) => $p !== ''));
    $twoWordDesc = implode('-', array_slice($descParts, 0, 2)) ?: 'item';

    $cleanExt = strtolower(preg_replace('/[^a-z0-9]/', '', $ext) ?? 'webp') ?: 'webp';
    $dirPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;

    $prefix = $brand . '-' . $color . '-' . $type . '-' . $twoWordDesc;
    $index = 1;
    do {
        $candidate = sprintf('%s-%02d.%s', $prefix, $index, $cleanExt);
        $index++;
        if ($index > 9999) {
            $candidate = $prefix . '-' . bin2hex(random_bytes(3)) . '.' . $cleanExt;
            break;
        }
    } while (is_file($dirPath . $candidate));

    return $candidate;
}

/**
 * Resolve absolute filesystem path and public URL for a relative path.
 * Supports flat paths (products/foo.webp) and nested product paths (products/nike/air/foo.webp).
 *
 * @return array{folder: string, subpath: string, filename: string, dir: string, abs_path: string, url: string}|null
 */
function mediaResolveRelativePath(string $relativePath): ?array
{
    $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
    if (stripos($clean, 'uploads/') === 0) {
        $clean = substr($clean, 8);
    }
    if ($clean === '' || strpos($clean, '..') !== false || strpos($clean, "\0") !== false) {
        return null;
    }

    $parts = explode('/', $clean, 2);
    if (count($parts) !== 2) {
        return null;
    }
    [$folder, $rest] = $parts;
    $folders = mediaLibraryFolders();
    if (!isset($folders[$folder])) {
        return null;
    }

    $restSegments = array_values(array_filter(explode('/', $rest), static fn($s) => $s !== ''));
    if (empty($restSegments)) {
        return null;
    }
    foreach ($restSegments as $seg) {
        if ($seg === '.' || $seg === '..' || $seg[0] === '.') {
            return null;
        }
    }

    $subpath = implode('/', $restSegments);
    $filename = end($restSegments);
    $dirRel = count($restSegments) > 1 ? implode('/', array_slice($restSegments, 0, -1)) . '/' : '';
    $absDir = $folders[$folder]['dir'] . str_replace('/', DIRECTORY_SEPARATOR, $dirRel);

    return [
        'folder'   => $folder,
        'subpath'  => $subpath,
        'filename' => $filename,
        'dir'      => $absDir,
        'abs_path' => $absDir . $filename,
        'url'      => $folders[$folder]['url'] . $subpath,
    ];
}

/**
 * Resolve lightweight thumbnail URL (-w320.webp / -w160.webp / -w480.webp) for a media asset.
/**
 * Resolve a lightweight thumbnail URL for admin grids.
 * Prefers static JPEG micro-thumbnail (-w320.jpg, zero PHP-FPM), then WebP variant (-w320/-w160/-w480,
 * marked with batch_key for /img-batch.php). Images already <= 320px wide or SVG are lightweight.
 *
 * @return array{thumb_url: string, has_thumb: bool, batch_key: string, is_static: bool}
 */
function mediaResolveThumbInfo(string $relativePath, string $fallbackUrl, int $origWidth = 0): array
{
    $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
    if ($ext === 'svg' || $ext === 'ico') {
        return ['thumb_url' => $fallbackUrl, 'has_thumb' => true, 'batch_key' => '', 'is_static' => true];
    }

    $resolved = mediaResolveRelativePath($relativePath);
    if (!$resolved) {
        return ['thumb_url' => $fallbackUrl, 'has_thumb' => false, 'batch_key' => '', 'is_static' => false];
    }

    $folders = mediaLibraryFolders();
    $folderUrl = $folders[$resolved['folder']]['url'] ?? '/uploads/' . $resolved['folder'] . '/';
    $subDirRel = '';
    $slashPos = strrpos($resolved['subpath'], '/');
    if ($slashPos !== false) {
        $subDirRel = substr($resolved['subpath'], 0, $slashPos + 1);
    }

    // 1. Prefer static JPEG micro-thumbnail (-w320.jpg) served directly by Nginx/Apache
    $staticJpgName = mediaStaticThumbFilename($resolved['filename'], MEDIA_STATIC_THUMB_WIDTH);
    $staticJpgAbs = $resolved['dir'] . $staticJpgName;
    if (is_file($staticJpgAbs) && (int) @filesize($staticJpgAbs) > 0) {
        return [
            'thumb_url' => $folderUrl . $subDirRel . $staticJpgName,
            'has_thumb' => true,
            'batch_key' => '',
            'is_static' => true,
        ];
    }

    // 2. Fallback to WebP variant (eligible for /img-batch.php)
    foreach ([320, 160, 480] as $w) {
        $variantName = mediaVariantFilename($resolved['filename'], $w);
        $variantAbs = $resolved['dir'] . $variantName;
        if (is_file($variantAbs) && (int) @filesize($variantAbs) > 0) {
            return [
                'thumb_url' => $folderUrl . $subDirRel . $variantName,
                'has_thumb' => true,
                'batch_key' => ltrim($resolved['folder'] . '/' . $subDirRel . $variantName, '/'),
                'is_static' => false,
            ];
        }
    }

    if ($origWidth > 0 && $origWidth <= 320) {
        return ['thumb_url' => $fallbackUrl, 'has_thumb' => true, 'batch_key' => '', 'is_static' => ($ext !== 'webp')];
    }

    return ['thumb_url' => $fallbackUrl, 'has_thumb' => false, 'batch_key' => '', 'is_static' => ($ext !== 'webp')];
}

/**
 * Look up a media asset's relative_path by ID (avoids raw SQL in AJAX controllers).
 */
function getMediaAssetRelativePath(int $id): ?string
{
    if ($id <= 0) {
        return null;
    }
    try {
        $stmt = db()->prepare("SELECT relative_path FROM media_assets WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$id]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== '') ? (string) $val : null;
    } catch (Throwable $e) {
        error_log('MediaLibraryService::getMediaAssetRelativePath error: ' . $e->getMessage());
        return null;
    }
}

/**
 * Normalize a raw DB image reference to match `media_assets.relative_path`.
 * Bare filenames from legacy tables resolve strictly inside their owning folder.
 */
function mediaNormalizeDbRef(string $rawPath, string $defaultFolder = 'products'): string
{
    $norm = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
    if ($norm === '') {
        return '';
    }
    if (stripos($norm, 'uploads/') === 0) {
        $norm = substr($norm, 8);
    }
    $firstSeg = strtok($norm, '/');
    $knownRoots = array_keys(mediaLibraryFolders());
    if ($firstSeg === false || !in_array(strtolower($firstSeg), $knownRoots, true)) {
        return $defaultFolder . '/' . $norm;
    }
    return $norm;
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
    if ($s < 0.18 || $delta === 0) {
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
 * Recursively scan a directory for valid media files, skipping hidden/.trash dirs and -w*.webp variants.
 *
 * @return string[] Relative paths inside $rootDir using forward slashes.
 */
function mediaScanDirRecursive(string $rootDir, array $allowedExt, string $prefix = ''): array
{
    $found = [];
    if (!is_dir($rootDir)) {
        return $found;
    }
    $entries = @scandir($rootDir);
    if (!is_array($entries)) {
        return $found;
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || $entry[0] === '.' || $entry === '.trash') {
            continue;
        }
        $absPath = rtrim($rootDir, '/\\') . DIRECTORY_SEPARATOR . $entry;
        $rel = $prefix !== '' ? ($prefix . '/' . $entry) : $entry;
        if (is_dir($absPath)) {
            $nested = mediaScanDirRecursive($absPath, $allowedExt, $rel);
            foreach ($nested as $n) {
                $found[] = $n;
            }
            continue;
        }
        if (!is_file($absPath)) {
            continue;
        }
        $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            continue;
        }
        if (preg_match('/-w\d+\.webp$/i', $entry)) {
            continue;
        }
        $found[] = $rel;
    }
    return $found;
}

/**
 * Synchronize disk files recursively across products, branding, and brands with `media_assets`.
 * Extracts brand_slug and product_slug from nested paths `products/{brand}/{slug}/...`.
 * Preserves soft-deleted rows (`deleted_at IS NOT NULL`).
 *
 * @return array{ok: bool, added: int, removed: int, total: int}
 */
function syncDiskMediaToLibrary(): array
{
    try {
        $pdo = db();
        $folders = mediaLibraryFolders();
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];

        $existingStmt = $pdo->query("SELECT id, relative_path, deleted_at, brand_slug, product_slug FROM media_assets");
        $existingMap = [];
        $trashedPaths = [];
        foreach ($existingStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rp = (string) $row['relative_path'];
            if (!empty($row['deleted_at'])) {
                $trashedPaths[$rp] = true;
                continue;
            }
            $existingMap[$rp] = $row;
        }

        $seenOnDisk = [];
        $added = 0;

        $insertStmt = $pdo->prepare(
            "INSERT IGNORE INTO media_assets
                (folder, brand_slug, product_slug, filename, relative_path, mime_type, file_size, width, height, has_alpha, dominant_color, color_family, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $updateSlugStmt = $pdo->prepare(
            "UPDATE media_assets SET brand_slug = ?, product_slug = ? WHERE id = ?"
        );

        foreach ($folders as $folderKey => $meta) {
            $dir = $meta['dir'];
            if (!is_dir($dir)) {
                continue;
            }
            $files = mediaScanDirRecursive($dir, $allowedExt);

            foreach ($files as $subRel) {
                $relPath = $folderKey . '/' . $subRel;
                if (isset($trashedPaths[$relPath])) {
                    continue;
                }
                $seenOnDisk[$relPath] = true;

                $segments = explode('/', $subRel);
                $filename = end($segments);
                $brandSlug = null;
                $productSlug = null;
                if ($folderKey === 'products' && count($segments) >= 3) {
                    $brandSlug = mediaSanitizeSlugSegment($segments[0], 'absocks', 80);
                    $productSlug = mediaSanitizeSlugSegment($segments[1], 'general', 140);
                } elseif ($folderKey === 'products' && count($segments) === 2) {
                    $brandSlug = mediaSanitizeSlugSegment($segments[0], 'absocks', 80);
                }

                if (isset($existingMap[$relPath])) {
                    $ex = $existingMap[$relPath];
                    if (($ex['brand_slug'] !== $brandSlug || $ex['product_slug'] !== $productSlug) && ($brandSlug !== null || $productSlug !== null)) {
                        $updateSlugStmt->execute([$brandSlug, $productSlug, (int) $ex['id']]);
                    }
                    continue;
                }

                $absPath = $dir . str_replace('/', DIRECTORY_SEPARATOR, $subRel);
                $info = mediaAnalyzeImageFile($absPath);
                $mtime = @filemtime($absPath);
                $createdAt = $mtime ? date('Y-m-d H:i:s', $mtime) : date('Y-m-d H:i:s');

                $insertStmt->execute([
                    $folderKey,
                    $brandSlug,
                    $productSlug,
                    $filename,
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
        $deleteStmt = $pdo->prepare("DELETE FROM media_assets WHERE id = ? AND deleted_at IS NULL");
        foreach ($existingMap as $relPath => $ex) {
            if (!isset($seenOnDisk[$relPath])) {
                $deleteStmt->execute([(int) $ex['id']]);
                $removed++;
            }
        }

        $total = (int) $pdo->query("SELECT COUNT(*) FROM media_assets WHERE deleted_at IS NULL")->fetchColumn();
        return ['ok' => true, 'added' => $added, 'removed' => $removed, 'total' => $total];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::syncDiskMediaToLibrary error: ' . $e->getMessage());
        return ['ok' => false, 'added' => 0, 'removed' => 0, 'total' => 0];
    }
}

/**
 * Return folder tree counts across active assets grouped by folder, brand_slug, and product_slug.
 *
 * @return array{ok: bool, total_active: int, trash_count: int, orphan_count: int, no_brand_count: int, folders: array}
 */
function mediaGetFolderTree(): array
{
    try {
        $pdo = db();
        $usageMap = getMediaUsageMap();
        $rows = $pdo->query(
            "SELECT folder, brand_slug, product_slug, relative_path, file_size
             FROM media_assets
             WHERE deleted_at IS NULL"
        )->fetchAll(PDO::FETCH_ASSOC);

        $trashCount = (int) $pdo->query(
            "SELECT COUNT(*) FROM media_assets WHERE deleted_at IS NOT NULL"
        )->fetchColumn();

        $foldersMeta = mediaLibraryFolders();
        $folderStats = [];
        foreach ($foldersMeta as $key => $meta) {
            $folderStats[$key] = [
                'key'    => $key,
                'label'  => $meta['label'],
                'count'  => 0,
                'bytes'  => 0,
                'brands' => [],
            ];
        }

        $orphanCount = 0;
        $noBrandCount = 0;

        foreach ($rows as $r) {
            $folder = (string) $r['folder'];
            $size = (int) $r['file_size'];
            $rel = (string) $r['relative_path'];
            $brand = trim((string) ($r['brand_slug'] ?? ''));
            $prodSlug = trim((string) ($r['product_slug'] ?? ''));

            if (empty($usageMap[$rel])) {
                $orphanCount++;
            }
            if ($folder === 'products' && $brand === '') {
                $noBrandCount++;
            }

            if (!isset($folderStats[$folder])) {
                $folderStats[$folder] = [
                    'key'    => $folder,
                    'label'  => $folder,
                    'count'  => 0,
                    'bytes'  => 0,
                    'brands' => [],
                ];
            }
            $folderStats[$folder]['count']++;
            $folderStats[$folder]['bytes'] += $size;

            if ($folder === 'products' && $brand !== '') {
                if (!isset($folderStats[$folder]['brands'][$brand])) {
                    $folderStats[$folder]['brands'][$brand] = [
                        'slug'     => $brand,
                        'count'    => 0,
                        'bytes'    => 0,
                        'products' => [],
                    ];
                }
                $folderStats[$folder]['brands'][$brand]['count']++;
                $folderStats[$folder]['brands'][$brand]['bytes'] += $size;

                if ($prodSlug !== '') {
                    if (!isset($folderStats[$folder]['brands'][$brand]['products'][$prodSlug])) {
                        $folderStats[$folder]['brands'][$brand]['products'][$prodSlug] = [
                            'slug'  => $prodSlug,
                            'count' => 0,
                            'bytes' => 0,
                        ];
                    }
                    $folderStats[$folder]['brands'][$brand]['products'][$prodSlug]['count']++;
                    $folderStats[$folder]['brands'][$brand]['products'][$prodSlug]['bytes'] += $size;
                }
            }
        }

        // Convert associative brand/product maps to sorted arrays for clean JSON
        foreach ($folderStats as &$fs) {
            ksort($fs['brands']);
            $brandList = [];
            foreach ($fs['brands'] as $b) {
                ksort($b['products']);
                $b['products'] = array_values($b['products']);
                $brandList[] = $b;
            }
            $fs['brands'] = $brandList;
        }
        unset($fs);

        return [
            'ok'             => true,
            'total_active'   => count($rows),
            'trash_count'    => $trashCount,
            'orphan_count'   => $orphanCount,
            'no_brand_count' => $noBrandCount,
            'folders'        => array_values($folderStats),
        ];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::mediaGetFolderTree error: ' . $e->getMessage());
        return [
            'ok'             => false,
            'total_active'   => 0,
            'trash_count'    => 0,
            'orphan_count'   => 0,
            'no_brand_count' => 0,
            'folders'        => [],
        ];
    }
}

/**
 * Build a usage map for given relative paths across products, gallery, categories, gifts, backgrounds, and settings.
 * Matches full relative paths (e.g. products/nike/air/foo.webp) and legacy bare filenames safely without cross-folder collisions.
 *
 * @param string[] $relativePaths
 * @return array<string, array<int, array{entity: string, id: int, label: string, url: string}>>
 */
function getMediaUsageMap(array $relativePaths = []): array
{
    $pdo = db();
    $usage = [];

    $addUsage = static function (string $rawPath, string $entity, int $id, string $label, string $adminUrl, string $defaultFolder = 'products') use (&$usage): void {
        $norm = mediaNormalizeDbRef($rawPath, $defaultFolder);
        if ($norm === '') {
            return;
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
        $addUsage((string) $r['image'], 'product', (int) $r['id'], 'محصول: ' . $r['name'], 'product_edit.php?id=' . (int) $r['id'], 'products');
    }

    // 2. Product gallery images
    $stmt = $pdo->query("SELECT pi.product_id, pi.image_path, p.name FROM product_images pi JOIN products p ON p.id = pi.product_id");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image_path'], 'product_gallery', (int) $r['product_id'], 'گالری محصول: ' . $r['name'], 'product_edit.php?id=' . (int) $r['product_id'], 'products');
    }

    // 3. Categories
    $stmt = $pdo->query("SELECT id, name, image FROM categories WHERE image IS NOT NULL AND image != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image'], 'category', (int) $r['id'], 'دسته‌بندی: ' . $r['name'], 'categories.php', 'products');
    }

    // 4. Gift items
    $stmt = $pdo->query("SELECT id, name, image FROM gift_items WHERE image IS NOT NULL AND image != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['image'], 'gift', (int) $r['id'], 'هدیه: ' . $r['name'], 'gift_items.php', 'products');
    }

    // 5. Product backgrounds
    try {
        $stmt = $pdo->query("SELECT id, name, image_path FROM product_backgrounds WHERE image_path IS NOT NULL AND image_path != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $addUsage((string) $r['image_path'], 'background', (int) $r['id'], 'پس‌زمینه: ' . $r['name'], 'product_backgrounds.php', 'products');
        }
    } catch (Throwable $e) {
        error_log('MediaLibraryService::getMediaUsageMap product_backgrounds error: ' . $e->getMessage());
    }

    // 6. Branding & Hero settings
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('site_logo', 'site_favicon', 'hero_banner_image', 'hero_banner_mobile_image') AND setting_value IS NOT NULL AND setting_value != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $addUsage((string) $r['setting_value'], 'settings', 0, 'ظاهر ویترین (' . $r['setting_key'] . ')', 'appearance.php', 'branding');
    }

    if (!empty($relativePaths)) {
        $filtered = [];
        foreach ($relativePaths as $rp) {
            $normKey = mediaNormalizeDbRef((string) $rp, 'products');
            $filtered[$rp] = $usage[$normKey] ?? [];
        }
        return $filtered;
    }

    return $usage;
}

/**
 * Compute all DB match candidates for a given asset relative path.
 * Legacy bare filename is ONLY matched for flat single-level paths (e.g. products/foo.webp).
 *
 * @return string[]
 */
function mediaDbMatchCandidates(string $relPath, ?string $forDefaultFolder = null): array
{
    $norm = ltrim(str_replace('\\', '/', trim($relPath)), '/');
    if (stripos($norm, 'uploads/') === 0) {
        $norm = substr($norm, 8);
    }
    $candidates = [$norm, 'uploads/' . $norm, '/uploads/' . $norm];

    $parts = explode('/', $norm);
    // Only include bare filename for flat paths whose owning folder matches the target table's default folder
    if (count($parts) === 2 && ($forDefaultFolder === null || $parts[0] === $forDefaultFolder)) {
        $candidates[] = $parts[1];
    }
    return array_values(array_unique($candidates));
}

/**
 * Detach all active DB references pointing to a relative path (sets nullable columns to NULL or deletes gallery rows).
 */
function mediaDetachDbReferences(PDO $pdo, string $relPath): void
{
    $productCandidates = mediaDbMatchCandidates($relPath, 'products');
    if (!empty($productCandidates)) {
        $ph = implode(',', array_fill(0, count($productCandidates), '?'));
        $pdo->prepare("UPDATE products SET image = NULL WHERE image IN ($ph)")->execute($productCandidates);
        $pdo->prepare("DELETE FROM product_images WHERE image_path IN ($ph)")->execute($productCandidates);
        $pdo->prepare("UPDATE categories SET image = NULL WHERE image IN ($ph)")->execute($productCandidates);
        $pdo->prepare("UPDATE gift_items SET image = NULL WHERE image IN ($ph)")->execute($productCandidates);
        try {
            $pdo->prepare("UPDATE product_backgrounds SET image_path = NULL WHERE image_path IN ($ph)")->execute($productCandidates);
        } catch (Throwable $e) {
            // Optional table on older schemas
        }
    }

    $brandingCandidates = mediaDbMatchCandidates($relPath, 'branding');
    if (!empty($brandingCandidates)) {
        $phB = implode(',', array_fill(0, count($brandingCandidates), '?'));
        $pdo->prepare(
            "UPDATE settings SET setting_value = ''
             WHERE setting_key IN ('site_logo', 'site_favicon', 'hero_banner_image', 'hero_banner_mobile_image')
               AND setting_value IN ($phB)"
        )->execute($brandingCandidates);
    }
}

/**
 * Replace all DB references pointing from $oldRelPath to $newRelPath.
 * Preserves legacy bare format for flat product/branding images strictly within their owning tables.
 */
function mediaUpdateDbReferences(PDO $pdo, string $oldRelPath, string $newRelPath): void
{
    $newNorm = ltrim(str_replace('\\', '/', $newRelPath), '/');
    if (stripos($newNorm, 'uploads/') === 0) {
        $newNorm = substr($newNorm, 8);
    }
    $newParts = explode('/', $newNorm, 2);
    $newSub = $newParts[1] ?? $newNorm;

    $productCandidates = mediaDbMatchCandidates($oldRelPath, 'products');
    if (!empty($productCandidates)) {
        $ph = implode(',', array_fill(0, count($productCandidates), '?'));
        $paramsProducts = array_merge([$newSub], $productCandidates);
        $pdo->prepare("UPDATE products SET image = ? WHERE image IN ($ph)")->execute($paramsProducts);
        $pdo->prepare("UPDATE product_images SET image_path = ? WHERE image_path IN ($ph)")->execute($paramsProducts);
        $pdo->prepare("UPDATE categories SET image = ? WHERE image IN ($ph)")->execute($paramsProducts);
        $pdo->prepare("UPDATE gift_items SET image = ? WHERE image IN ($ph)")->execute($paramsProducts);
        try {
            $pdo->prepare("UPDATE product_backgrounds SET image_path = ? WHERE image_path IN ($ph)")->execute($paramsProducts);
        } catch (Throwable $e) {
            // Optional table on older schemas
        }
    }

    $brandingCandidates = mediaDbMatchCandidates($oldRelPath, 'branding');
    if (!empty($brandingCandidates)) {
        $phB = implode(',', array_fill(0, count($brandingCandidates), '?'));
        $paramsSettings = array_merge([$newSub], $brandingCandidates);
        $pdo->prepare(
            "UPDATE settings SET setting_value = ?
             WHERE setting_key IN ('site_logo', 'site_favicon', 'hero_banner_image', 'hero_banner_mobile_image')
               AND setting_value IN ($phB)"
        )->execute($paramsSettings);
    }
}

/**
 * Move an image file and its responsive -w*.webp variants from $srcDir to $destDir.
 * Returns both destination list and src/dest pairs so callers can roll back on DB failure.
 *
 * @return array{ok: bool, moved: string[], pairs: array<int, array{src: string, dest: string}>}
 */
function mediaMoveFileWithVariants(string $srcDir, string $srcFilename, string $destDir, string $destFilename): array
{
    $srcDir = rtrim($srcDir, '/\\') . DIRECTORY_SEPARATOR;
    $destDir = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR;
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0755, true);
    }

    $moved = [];
    $pairs = [];
    $srcMain = $srcDir . $srcFilename;
    $destMain = $destDir . $destFilename;
    if (is_file($srcMain)) {
        if (!@rename($srcMain, $destMain)) {
            return ['ok' => false, 'moved' => [], 'pairs' => []];
        }
        $moved[] = $destMain;
        $pairs[] = ['src' => $srcMain, 'dest' => $destMain];
    }

    $srcBase = pathinfo($srcFilename, PATHINFO_FILENAME);
    $destBase = pathinfo($destFilename, PATHINFO_FILENAME);
    if ($srcBase !== '') {
        foreach (glob($srcDir . $srcBase . '-w*.webp') ?: [] as $vPath) {
            if (!is_file($vPath)) {
                continue;
            }
            $vName = basename($vPath);
            if (preg_match('/(-w\d+\.webp)$/i', $vName, $vm)) {
                $targetV = $destDir . $destBase . $vm[1];
                if (@rename($vPath, $targetV)) {
                    $moved[] = $targetV;
                    $pairs[] = ['src' => $vPath, 'dest' => $targetV];
                }
            }
        }
    }

    return ['ok' => true, 'moved' => $moved, 'pairs' => $pairs];
}

/**
 * Best-effort filesystem rollback for files moved by mediaMoveFileWithVariants().
 *
 * @param array<int, array{src: string, dest: string}> $pairs
 */
function mediaRollbackMovedFiles(array $pairs): void
{
    foreach (array_reverse($pairs) as $pair) {
        if (!empty($pair['dest']) && !empty($pair['src']) && is_file($pair['dest']) && !is_file($pair['src'])) {
            @rename($pair['dest'], $pair['src']);
        }
    }
}

/**
 * Move a media asset to the 30-day Trash Bin (soft delete).
 *
 * @return array{ok: bool, code?: string, status?: int, in_use?: bool, usages?: array, error: string}
 */
function moveMediaAssetToTrash(int $id, bool $detachInUse = false): array
{
    $pdo = db();
    $movedPairs = [];
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'not_found', 'status' => 404, 'error' => 'فایل مورد نظر یافت نشد.'];
        }
        if (!empty($row['deleted_at'])) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'already_trashed', 'status' => 409, 'error' => 'این فایل هم‌اکنون در سطل زباله است.'];
        }

        $rel = (string) $row['relative_path'];
        $usages = getMediaUsageMap([$rel])[$rel] ?? [];
        if (!empty($usages) && !$detachInUse) {
            $pdo->rollBack();
            return [
                'ok'     => false,
                'code'   => 'in_use',
                'status' => 409,
                'in_use' => true,
                'usages' => $usages,
                'error'  => 'این تصویر در ' . count($usages) . ' بخش فعال سایت استفاده شده است.',
            ];
        }

        if (!empty($usages) && $detachInUse) {
            mediaDetachDbReferences($pdo, $rel);
        }

        $resolved = mediaResolveRelativePath($rel);
        $ym = date('Y-m');
        $trashDir = mediaEnsureTrashDir($ym);
        $trashFilename = $id . '_' . bin2hex(random_bytes(3)) . '_' . basename((string) $row['filename']);
        $trashRelPath = $ym . '/' . $trashFilename;

        if ($resolved && is_file($resolved['abs_path'])) {
            $move = mediaMoveFileWithVariants($resolved['dir'], $resolved['filename'], $trashDir, $trashFilename);
            if (!$move['ok']) {
                $pdo->rollBack();
                return ['ok' => false, 'code' => 'fs_error', 'status' => 500, 'error' => 'انتقال فایل به سطل زباله ناموفق بود.'];
            }
            $movedPairs = $move['pairs'] ?? [];
        }

        $upd = $pdo->prepare(
            "UPDATE media_assets
             SET deleted_at = NOW(), trash_path = ?, original_relative_path = ?
             WHERE id = ?"
        );
        $upd->execute([$trashRelPath, $rel, $id]);

        $pdo->commit();
        return ['ok' => true, 'error' => ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!empty($movedPairs)) {
            mediaRollbackMovedFiles($movedPairs);
        }
        error_log('MediaLibraryService::moveMediaAssetToTrash error: ' . $e->getMessage());
        return ['ok' => false, 'code' => 'server_error', 'status' => 500, 'error' => 'خطا در انتقال رسانه به سطل زباله.'];
    }
}

/**
 * Bulk move multiple media assets to the 30-day Trash Bin.
 *
 * @param int[] $ids
 * @return array{ok: bool, trashed: int[], skipped_in_use: array, errors: string[]}
 */
function bulkMoveMediaToTrash(array $ids, bool $detachInUse = false): array
{
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
    $trashed = [];
    $skippedInUse = [];
    $errors = [];

    foreach ($cleanIds as $id) {
        $res = moveMediaAssetToTrash($id, $detachInUse);
        if ($res['ok']) {
            $trashed[] = $id;
        } elseif (($res['code'] ?? '') === 'in_use') {
            $skippedInUse[] = [
                'id'     => $id,
                'usages' => $res['usages'] ?? [],
                'error'  => $res['error'],
            ];
        } else {
            $errors[] = '#' . $id . ': ' . $res['error'];
        }
    }

    return [
        'ok'             => !empty($trashed) || (empty($errors) && empty($skippedInUse)),
        'trashed'        => $trashed,
        'skipped_in_use' => $skippedInUse,
        'errors'         => $errors,
    ];
}

/**
 * Restore a soft-deleted media asset from the Trash Bin back to its original location.
 *
 * @return array{ok: bool, asset?: array, error: string}
 */
function restoreMediaAssetFromTrash(int $id): array
{
    $pdo = db();
    $movedPairs = [];
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['deleted_at'])) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'فایل مورد نظر در سطل زباله یافت نشد.'];
        }

        $origRel = (string) ($row['original_relative_path'] ?: $row['relative_path']);
        $resolved = mediaResolveRelativePath($origRel);
        if (!$resolved) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'مسیر اصلی فایل نامعتبر است.'];
        }

        $destDir = $resolved['dir'];
        $destFilename = $resolved['filename'];
        $newRel = $origRel;

        // Avoid overwriting a newer file at the original path
        if (is_file($destDir . $destFilename)) {
            $base = pathinfo($destFilename, PATHINFO_FILENAME);
            $ext = pathinfo($destFilename, PATHINFO_EXTENSION);
            $destFilename = $base . '-restored-' . bin2hex(random_bytes(2)) . ($ext !== '' ? '.' . $ext : '');
            $parts = explode('/', $origRel);
            array_pop($parts);
            $parts[] = $destFilename;
            $newRel = implode('/', $parts);
        }

        $trashRel = trim((string) ($row['trash_path'] ?? ''), '/');
        if ($trashRel !== '' && strpos($trashRel, '..') === false) {
            $trashAbs = mediaTrashRootDir() . str_replace('/', DIRECTORY_SEPARATOR, $trashRel);
            if (is_file($trashAbs)) {
                $move = mediaMoveFileWithVariants(dirname($trashAbs), basename($trashAbs), $destDir, $destFilename);
                if (!$move['ok']) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'بازگردانی فایل روی دیسک ناموفق بود.'];
                }
                $movedPairs = $move['pairs'] ?? [];
            }
        }

        $upd = $pdo->prepare(
            "UPDATE media_assets
             SET filename = ?, relative_path = ?, deleted_at = NULL, trash_path = NULL, original_relative_path = NULL
             WHERE id = ?"
        );
        $upd->execute([$destFilename, $newRel, $id]);

        $pdo->commit();

        $fetch = $pdo->prepare("SELECT * FROM media_assets WHERE id = ?");
        $fetch->execute([$id]);
        $asset = $fetch->fetch(PDO::FETCH_ASSOC) ?: [];
        if ($asset) {
            $r2 = mediaResolveRelativePath($newRel);
            $asset['url'] = $r2 ? $r2['url'] : '';
        }

        return ['ok' => true, 'asset' => $asset, 'error' => ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!empty($movedPairs)) {
            mediaRollbackMovedFiles($movedPairs);
        }
        error_log('MediaLibraryService::restoreMediaAssetFromTrash error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در بازگردانی رسانه.'];
    }
}

/**
 * Permanently delete a trashed media asset (ONLY allowed when deleted_at IS NOT NULL).
 *
 * @return array{ok: bool, error: string}
 */
function permanentlyDeleteMediaAsset(int $id): array
{
    $pdo = db();
    try {
        $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ['ok' => false, 'error' => 'فایل مورد نظر یافت نشد.'];
        }
        if (empty($row['deleted_at'])) {
            return ['ok' => false, 'error' => 'حذف دائمی فقط برای فایل‌های داخل سطل زباله مجاز است.'];
        }

        $trashRel = trim((string) ($row['trash_path'] ?? ''), '/');
        if ($trashRel !== '' && strpos($trashRel, '..') === false) {
            $trashAbs = mediaTrashRootDir() . str_replace('/', DIRECTORY_SEPARATOR, $trashRel);
            if (is_file($trashAbs)) {
                mediaDeleteWithVariants(dirname($trashAbs), basename($trashAbs));
            }
        }

        $del = $pdo->prepare("DELETE FROM media_assets WHERE id = ? AND deleted_at IS NOT NULL");
        $del->execute([$id]);

        return ['ok' => true, 'error' => ''];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::permanentlyDeleteMediaAsset error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در حذف دائمی رسانه.'];
    }
}

/**
 * Empty the Trash Bin. When $expiredOnly = true, purges only items older than MEDIA_TRASH_RETENTION_DAYS.
 *
 * @return array{ok: bool, purged: int, error: string}
 */
function emptyMediaTrash(bool $expiredOnly = false): array
{
    try {
        $pdo = db();
        $sql = $expiredOnly
            ? "SELECT id FROM media_assets WHERE deleted_at IS NOT NULL AND deleted_at < DATE_SUB(NOW(), INTERVAL " . MEDIA_TRASH_RETENTION_DAYS . " DAY)"
            : "SELECT id FROM media_assets WHERE deleted_at IS NOT NULL";

        $ids = $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
        $purged = 0;
        foreach ($ids as $id) {
            $r = permanentlyDeleteMediaAsset((int) $id);
            if ($r['ok']) {
                $purged++;
            }
        }
        return ['ok' => true, 'purged' => $purged, 'error' => ''];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::emptyMediaTrash error: ' . $e->getMessage());
        return ['ok' => false, 'purged' => 0, 'error' => 'خطا در تخلیه سطل زباله.'];
    }
}

/**
 * Legacy wrapper — delegates to moveMediaAssetToTrash() for backwards compatibility.
 */
function deleteMediaAssetSafely(int $id, bool $force = false): array
{
    return moveMediaAssetToTrash($id, $force);
}

/**
 * Fetch paginated media library items, KPIs, and available filters.
 * Supports active view (default) and trash=1 mode with days_remaining calculation.
 */
function getMediaLibraryData(array $filters = [], int $page = 1, int $perPage = 36): array
{
    $kpis = [
        'total_count'          => 0,
        'total_bytes'          => 0,
        'trash_count'          => 0,
        'orphan_count'         => 0,
        'no_alt_count'         => 0,
        'missing_alt_count'    => 0,
        'alpha_count'          => 0,
        'missing_thumbs_count' => 0,
    ];

    try {
        $pdo = db();

        $totalAny = (int) $pdo->query("SELECT COUNT(*) FROM media_assets")->fetchColumn();
        if ($totalAny === 0) {
            syncDiskMediaToLibrary();
        }

        $isTrashMode = !empty($filters['trash']) && $filters['trash'] !== '0';

        $kpis['trash_count'] = (int) $pdo->query("SELECT COUNT(*) FROM media_assets WHERE deleted_at IS NOT NULL")->fetchColumn();

        $usageMap = getMediaUsageMap();
        $activeRows = $pdo->query("SELECT * FROM media_assets WHERE deleted_at IS NULL ORDER BY created_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);

        $kpis['total_count'] = count($activeRows);
        $thumbCache = [];
        foreach ($activeRows as $row) {
            $rel = (string) $row['relative_path'];
            $kpis['total_bytes'] += (int) $row['file_size'];
            if (empty($usageMap[$rel])) {
                $kpis['orphan_count']++;
            }
            if (trim((string) ($row['alt_text'] ?? '')) === '') {
                $kpis['no_alt_count']++;
                $kpis['missing_alt_count']++;
            }
            if ((int) $row['has_alpha'] === 1) {
                $kpis['alpha_count']++;
            }
            $resolvedRow = mediaResolveRelativePath($rel);
            $fullUrl = $resolvedRow ? $resolvedRow['url'] : '/uploads/' . $rel;
            $thumbInfo = mediaResolveThumbInfo($rel, $fullUrl, (int) ($row['width'] ?? 0));
            $thumbCache[$rel] = [
                'url'       => $fullUrl,
                'thumb_url' => $thumbInfo['thumb_url'],
                'has_thumb' => $thumbInfo['has_thumb'],
                'batch_key' => $thumbInfo['batch_key'],
            ];
            if (!$thumbInfo['has_thumb']) {
                $kpis['missing_thumbs_count']++;
            }
        }

        $sourceRows = $isTrashMode
            ? $pdo->query("SELECT * FROM media_assets WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC)
            : $activeRows;

        $folderFilter      = trim((string) ($filters['folder'] ?? 'all'));
        $brandFilter       = trim((string) ($filters['brand'] ?? 'all'));
        $productIdFilter   = (int) ($filters['product_id'] ?? 0);
        $productSlugFilter = trim((string) ($filters['product_slug'] ?? ''));
        $colorFilter       = trim((string) ($filters['color'] ?? 'all'));
        $usageFilter       = trim((string) ($filters['usage'] ?? 'all'));
        $orphanOnly        = !empty($filters['orphan']) && $filters['orphan'] !== '0';
        $alphaFilter       = trim((string) ($filters['alpha'] ?? 'all'));
        $search            = mb_strtolower(trim((string) ($filters['search'] ?? '')), 'UTF-8');
        $sort              = trim((string) ($filters['sort'] ?? 'newest'));

        $filtered = [];
        $nowTs = time();

        foreach ($sourceRows as $row) {
            $rel = (string) $row['relative_path'];
            $usages = $isTrashMode ? [] : ($usageMap[$rel] ?? []);
            $usageCount = count($usages);

            if (!$isTrashMode) {
                if ($folderFilter !== 'all' && $row['folder'] !== $folderFilter) {
                    continue;
                }
                if ($brandFilter !== 'all' && $brandFilter !== '') {
                    if ($brandFilter === '__none__') {
                        if (trim((string) ($row['brand_slug'] ?? '')) !== '') {
                            continue;
                        }
                    } elseif ((string) ($row['brand_slug'] ?? '') !== $brandFilter) {
                        continue;
                    }
                }
                if ($productIdFilter > 0 && (int) ($row['product_id'] ?? 0) !== $productIdFilter) {
                    continue;
                }
                if ($productSlugFilter !== '' && (string) ($row['product_slug'] ?? '') !== $productSlugFilter) {
                    continue;
                }
                if ($usageFilter === 'used' && $usageCount === 0) {
                    continue;
                }
                if (($usageFilter === 'orphan' || $orphanOnly) && $usageCount > 0) {
                    continue;
                }
            }

            if ($colorFilter !== 'all' && $row['color_family'] !== $colorFilter) {
                continue;
            }
            if ($alphaFilter === '1' && (int) $row['has_alpha'] !== 1) {
                continue;
            }
            if ($search !== '') {
                $haystack = mb_strtolower(
                    implode(' ', [
                        (string) $row['filename'],
                        (string) ($row['brand_slug'] ?? ''),
                        (string) ($row['product_slug'] ?? ''),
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

            if ($isTrashMode) {
                $row['url'] = '/ajax/admin_media.php?action=trash_preview&id=' . (int) $row['id'];
                $row['thumb_url'] = $row['url'];
                $row['has_thumb'] = true;
                $deletedTs = !empty($row['deleted_at']) ? strtotime((string) $row['deleted_at']) : $nowTs;
                $elapsedDays = max(0, (int) floor(($nowTs - ($deletedTs ?: $nowTs)) / 86400));
                $row['days_remaining'] = max(0, MEDIA_TRASH_RETENTION_DAYS - $elapsedDays);
            } else {
                if (isset($thumbCache[$rel])) {
                    $row['url'] = $thumbCache[$rel]['url'];
                    $row['thumb_url'] = $thumbCache[$rel]['thumb_url'];
                    $row['has_thumb'] = $thumbCache[$rel]['has_thumb'];
                    $row['batch_key'] = $thumbCache[$rel]['batch_key'];
                } else {
                    $resolved = mediaResolveRelativePath($rel);
                    $fullUrl = $resolved ? $resolved['url'] : '/uploads/' . $rel;
                    $thumbInfo = mediaResolveThumbInfo($rel, $fullUrl, (int) ($row['width'] ?? 0));
                    $row['url'] = $fullUrl;
                    $row['thumb_url'] = $thumbInfo['thumb_url'];
                    $row['has_thumb'] = $thumbInfo['has_thumb'];
                    $row['batch_key'] = $thumbInfo['batch_key'];
                }
            }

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
            'trash_mode' => $isTrashMode,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total_items' => $totalFiltered,
                'total_pages' => $totalPages,
            ],
        ];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::getMediaLibraryData error: ' . $e->getMessage());
        return [
            'items'      => [],
            'kpis'       => $kpis,
            'trash_mode' => false,
            'pagination' => [
                'page'        => max(1, $page),
                'per_page'    => $perPage,
                'total_items' => 0,
                'total_pages' => 1,
            ],
        ];
    }
}

/**
 * Save a base64 Data URL (from Image Studio Editor) as a WebP (preserving alpha) or matching format.
 * When imagewebp() is unavailable, the file extension matches the actual encoded bytes (.png/.jpg).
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
    $sourceMime = strtolower(trim($m[1]));
    if (!in_array($sourceMime, ['image/png', 'image/jpeg', 'image/jpg', 'image/webp', 'image/gif'], true)) {
        return ['ok' => false, 'error' => 'نوع تصویر پشتیبانی نمی‌شود.'];
    }

    $binary = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
    if ($binary === false || strlen($binary) < 64) {
        return ['ok' => false, 'error' => 'داده تصویر قابل رمزگشایی نیست.'];
    }
    if (defined('MAX_UPLOAD_SIZE') && strlen($binary) > (MAX_UPLOAD_SIZE * 4)) {
        return ['ok' => false, 'error' => 'حجم تصویر استودیو بیش از حد مجاز است.'];
    }

    $pdo = db();
    $targetDir = $folders[$folder]['dir'];
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    $existingRow = null;
    $subPrefix = '';
    if ($replaceAssetId !== null && $replaceAssetId > 0) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ? AND deleted_at IS NULL");
            $stmt->execute([$replaceAssetId]);
            $existingRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            error_log('MediaLibraryService::saveMediaAssetFromDataUrl lookup error: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'خطا در دسترسی به جدول رسانه.'];
        }
        if (!$existingRow) {
            return ['ok' => false, 'error' => 'تصویر مبدا برای جایگزینی یافت نشد.'];
        }
        $resolved = mediaResolveRelativePath((string) $existingRow['relative_path']);
        if (!$resolved) {
            return ['ok' => false, 'error' => 'مسیر فایل مبدا نامعتبر است.'];
        }
        $folder = $resolved['folder'];
        $targetDir = $resolved['dir'];
        $filename = $resolved['filename'];
        $relPath = (string) $existingRow['relative_path'];
    } else {
        $canWebp = function_exists('imagecreatefromstring') && function_exists('imagewebp');
        if ($canWebp) {
            $ext = 'webp';
        } elseif ($sourceMime === 'image/jpeg' || $sourceMime === 'image/jpg') {
            $ext = 'jpg';
        } elseif ($sourceMime === 'image/gif') {
            $ext = 'gif';
        } else {
            $ext = 'png';
        }
        $filename = 'studio-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        $relPath = $folder . '/' . $subPrefix . $filename;
    }

    $absPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (function_exists('imagecreatefromstring')) {
        $im = @imagecreatefromstring($binary);
        if (!$im) {
            return ['ok' => false, 'error' => 'تصویر در سرور قابل پردازش نیست.'];
        }
        imagealphablending($im, false);
        imagesavealpha($im, true);

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $tmpPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . '.tmp_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if ($ext === 'png') {
            $saved = @imagepng($im, $tmpPath, 6);
        } elseif ($ext === 'jpg' || $ext === 'jpeg') {
            $saved = @imagejpeg($im, $tmpPath, 88);
        } elseif ($ext === 'webp' && function_exists('imagewebp')) {
            $saved = @imagewebp($im, $tmpPath, 86);
        } else {
            $saved = (@file_put_contents($tmpPath, $binary) !== false);
        }
        imagedestroy($im);

        if (!$saved || !is_file($tmpPath) || filesize($tmpPath) === 0) {
            @unlink($tmpPath);
            return ['ok' => false, 'error' => 'ذخیره‌سازی فایل تصویری با خطا مواجه شد.'];
        }

        if ($existingRow) {
            $base = pathinfo($filename, PATHINFO_FILENAME);
            foreach (glob(rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $base . '-w*.webp') ?: [] as $oldVariant) {
                @unlink($oldVariant);
            }
        }
        if (!@rename($tmpPath, $absPath)) {
            @unlink($tmpPath);
            return ['ok' => false, 'error' => 'انتقال فایل نهایی روی دیسک ناموفق بود.'];
        }
        @chmod($absPath, 0644);
    } else {
        // Fallback without GD: verify image bytes match an allowed raster MIME before writing
        $imgInfo = function_exists('getimagesizefromstring') ? @getimagesizefromstring($binary) : false;
        $realMime = is_array($imgInfo) ? strtolower((string) ($imgInfo['mime'] ?? '')) : '';
        if (!in_array($realMime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            return ['ok' => false, 'error' => 'محتوای واقعی تصویر معتبر نیست.'];
        }
        if (@file_put_contents($absPath, $binary) === false) {
            return ['ok' => false, 'error' => 'خطا در نوشتن فایل روی دیسک.'];
        }
        @chmod($absPath, 0644);
    }

    $widths = ($folder === 'branding') ? [192, 320, 640] : MEDIA_PRODUCT_WIDTHS;
    if (function_exists('imagewebp')) {
        mediaGenerateVariants($targetDir, $filename, $widths, MEDIA_PRODUCT_QUALITY, true);
    }

    $info = mediaAnalyzeImageFile($absPath);

    try {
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
            $resolvedOut = mediaResolveRelativePath($relPath);
            $asset['url'] = $resolvedOut ? $resolvedOut['url'] : '';
            $thumbInfo = mediaResolveThumbInfo($relPath, $asset['url'], (int) ($asset['width'] ?? 0));
            $asset['thumb_url'] = $thumbInfo['thumb_url'];
            $asset['has_thumb'] = $thumbInfo['has_thumb'];
            $asset['usages'] = getMediaUsageMap([$relPath])[$relPath] ?? [];
            $asset['usage_count'] = count($asset['usages']);
        }

        return ['ok' => true, 'asset' => $asset ?: [], 'error' => ''];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::saveMediaAssetFromDataUrl DB error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در ثبت اطلاعات رسانه در پایگاه داده.'];
    }
}

/**
 * Handle standard multipart file upload into the Media Library.
 * Enforces MAX_UPLOAD_SIZE, real MIME check via finfo_file(), blocks raw SVG (XSS prevention),
 * and sanitizes filenames.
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

    $maxSize = defined('MAX_UPLOAD_SIZE') ? (int) MAX_UPLOAD_SIZE : (2 * 1024 * 1024);
    $fileSize = (int) ($file['size'] ?? @filesize($file['tmp_name']));
    if ($fileSize <= 0 || $fileSize > $maxSize) {
        $mb = round($maxSize / (1024 * 1024), 1);
        return ['ok' => false, 'error' => 'حجم فایل نباید بیشتر از ' . $mb . ' مگابایت باشد.'];
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        return ['ok' => false, 'error' => 'آپلود مستقیم فایل SVG به دلایل امنیتی مسدود است. لطفاً PNG یا WebP آپلود کنید.'];
    }
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'فرمت فایل مجاز نیست (فقط JPG، PNG، WebP و GIF).'];
    }

    // Verify real MIME type from file bytes
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $realMime = '';
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $realMime = strtolower(trim((string) @finfo_file($finfo, $file['tmp_name'])));
            @finfo_close($finfo);
        }
    }
    if ($realMime === '') {
        $imgInfo = @getimagesize($file['tmp_name']);
        $realMime = is_array($imgInfo) ? strtolower((string) ($imgInfo['mime'] ?? '')) : '';
    }
    if (!in_array($realMime, $allowedMimes, true)) {
        return ['ok' => false, 'error' => 'محتوای واقعی فایل تصویر معتبر نیست یا مجاز نمی‌باشد.'];
    }

    $targetDir = $folders[$folder]['dir'];
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    $rawBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo((string) $file['name'], PATHINFO_FILENAME)) ?? 'media';
    $rawBase = strtolower(trim(mb_substr($rawBase, 0, 40, 'UTF-8'), '-_')) ?: 'media';
    $filename = $rawBase . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    $absPath = $targetDir . $filename;

    if (!@move_uploaded_file($file['tmp_name'], $absPath)) {
        return ['ok' => false, 'error' => 'انتقال فایل آپلودی ناموفق بود.'];
    }
    @chmod($absPath, 0644);

    $widths = ($folder === 'branding') ? [192, 320, 640] : MEDIA_PRODUCT_WIDTHS;
    if (function_exists('imagewebp')) {
        mediaGenerateVariants($targetDir, $filename, $widths, MEDIA_PRODUCT_QUALITY, false);
    }

    $info = mediaAnalyzeImageFile($absPath);
    $relPath = $folder . '/' . $filename;

    try {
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
            $thumbInfo = mediaResolveThumbInfo($relPath, $asset['url'], (int) ($asset['width'] ?? 0));
            $asset['thumb_url'] = $thumbInfo['thumb_url'];
            $asset['has_thumb'] = $thumbInfo['has_thumb'];
            $asset['usages'] = [];
            $asset['usage_count'] = 0;
        }

        return ['ok' => true, 'asset' => $asset, 'error' => ''];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::saveMediaAssetFromUpload DB error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در ثبت اطلاعات رسانه در پایگاه داده.'];
    }
}

/**
 * Update title, alt_text, and tags for a media asset.
 */
function updateMediaAssetMeta(int $id, array $data): array
{
    try {
        $pdo = db();
        $stmt = $pdo->prepare("SELECT id FROM media_assets WHERE id = ? AND deleted_at IS NULL");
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
    } catch (Throwable $e) {
        error_log('MediaLibraryService::updateMediaAssetMeta error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در به‌روزرسانی اطلاعات رسانه.'];
    }
}

/**
 * Safely rename a media asset file and its -w*.webp variants, updating all DB references
 * inside a transaction and registering a 301 redirect if seoRegisterRedirect() is available.
 *
 * @return array{ok: bool, asset?: array, old_path?: string, new_path?: string, error: string}
 */
function renameMediaAssetSafely(int $id, string $newBaseName): array
{
    $pdo = db();
    $movedPairs = [];
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM media_assets WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'رسانه یافت نشد.'];
        }

        $oldRel = (string) $row['relative_path'];
        $resolved = mediaResolveRelativePath($oldRel);
        if (!$resolved || !is_file($resolved['abs_path'])) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'فایل فیزیکی روی دیسک یافت نشد.'];
        }

        $cleanBase = mediaSanitizeSlugSegment($newBaseName, '', 80);
        if ($cleanBase === '') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'نام جدید نامعتبر است.'];
        }

        $ext = strtolower(pathinfo($resolved['filename'], PATHINFO_EXTENSION));
        $newFilename = $cleanBase . ($ext !== '' ? '.' . $ext : '');

        if ($newFilename === $resolved['filename']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'نام جدید با نام فعلی یکسان است.'];
        }
        if (is_file($resolved['dir'] . $newFilename)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'فایلی با این نام در همین پوشه وجود دارد.'];
        }

        $parts = explode('/', $oldRel);
        array_pop($parts);
        $parts[] = $newFilename;
        $newRel = implode('/', $parts);

        $move = mediaMoveFileWithVariants($resolved['dir'], $resolved['filename'], $resolved['dir'], $newFilename);
        if (!$move['ok']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'تغییر نام فایل روی دیسک ناموفق بود.'];
        }
        $movedPairs = $move['pairs'] ?? [];

        mediaUpdateDbReferences($pdo, $oldRel, $newRel);

        $upd = $pdo->prepare("UPDATE media_assets SET filename = ?, relative_path = ? WHERE id = ?");
        $upd->execute([$newFilename, $newRel, $id]);

        $pdo->commit();

        if (function_exists('seoRegisterRedirect')) {
            seoRegisterRedirect('/uploads/' . $oldRel, '/uploads/' . $newRel, 301);
        }

        $fetch = $pdo->prepare("SELECT * FROM media_assets WHERE id = ?");
        $fetch->execute([$id]);
        $asset = $fetch->fetch(PDO::FETCH_ASSOC) ?: [];
        if ($asset) {
            $newRes = mediaResolveRelativePath($newRel);
            $asset['url'] = $newRes ? $newRes['url'] : '';
        }

        return [
            'ok'       => true,
            'asset'    => $asset,
            'old_path' => $oldRel,
            'new_path' => $newRel,
            'error'    => '',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!empty($movedPairs)) {
            mediaRollbackMovedFiles($movedPairs);
        }
        error_log('MediaLibraryService::renameMediaAssetSafely error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در تغییر نام رسانه.'];
    }
}

/**
 * Compute target path for organizing a flat product asset into `products/{brand}/{slug}/{smart-name}`.
 *
 * @return array{brand_slug: string, product_id: ?int, product_slug: string, target_rel: string, target_dir: string, target_filename: string}|null
 */
function mediaComputeReorgTarget(array $row, array $productLookup, array &$reservedPaths = []): ?array
{
    if (($row['folder'] ?? '') !== 'products') {
        return null;
    }
    $rel = (string) ($row['relative_path'] ?? '');
    $segments = explode('/', $rel);
    // Already organized inside products/{brand}/{slug}/{file}
    if (count($segments) >= 4) {
        return null;
    }

    $matchedProduct = $productLookup[$rel] ?? null;
    $brandSlug = 'absocks';
    $productId = null;
    $productSlug = 'general';
    $descSource = pathinfo((string) $row['filename'], PATHINFO_FILENAME);

    if ($matchedProduct) {
        $brandSlug = mediaSanitizeSlugSegment((string) ($matchedProduct['brand_name'] ?? ''), 'absocks', 40);
        $productId = (int) $matchedProduct['id'];
        $productSlug = mediaSanitizeSlugSegment((string) ($matchedProduct['slug'] ?? ''), 'product-' . $productId, 100);
        $descSource = (string) ($matchedProduct['slug'] ?: $descSource);
    }

    $colorSlug = mediaSanitizeSlugSegment((string) ($row['color_family'] ?? ''), 'multi', 20);
    $typeSlug = 'sock';
    $ext = strtolower(pathinfo((string) $row['filename'], PATHINFO_EXTENSION)) ?: 'webp';

    $relDir = 'products/' . $brandSlug . '/' . $productSlug . '/';
    $absDir = rtrim(dirname(rtrim(UPLOAD_DIR, '/\\')), '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relDir);

    $newFilename = mediaBuildSmartFilename($brandSlug, $colorSlug, $typeSlug, $descSource, $absDir, $ext);
    $candidateRel = $relDir . $newFilename;
    if (isset($reservedPaths[$candidateRel])) {
        $basePrefix = preg_replace('/-\d+\.' . preg_quote($ext, '/') . '$/i', '', $newFilename);
        $idx = 2;
        do {
            $newFilename = sprintf('%s-%02d.%s', $basePrefix, $idx, $ext);
            $candidateRel = $relDir . $newFilename;
            $idx++;
        } while (isset($reservedPaths[$candidateRel]) || is_file($absDir . $newFilename));
    }
    $reservedPaths[$candidateRel] = true;

    return [
        'brand_slug'      => $brandSlug,
        'product_id'      => $productId,
        'product_slug'    => $productSlug,
        'target_rel'      => $candidateRel,
        'target_dir'      => $absDir,
        'target_filename' => $newFilename,
    ];
}

/**
 * Build lookup map of normalized relative image path -> owning product row.
 */
function mediaBuildProductLookup(PDO $pdo): array
{
    $lookup = [];
    $stmt = $pdo->query("SELECT id, slug, brand_name, image FROM products WHERE image IS NOT NULL AND image != ''");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $key = mediaNormalizeDbRef((string) $p['image'], 'products');
        if ($key !== '' && !isset($lookup[$key])) {
            $lookup[$key] = $p;
        }
    }
    $stmt = $pdo->query("SELECT pi.image_path, p.id, p.slug, p.brand_name FROM product_images pi JOIN products p ON p.id = pi.product_id");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $key = mediaNormalizeDbRef((string) $p['image_path'], 'products');
        if ($key !== '' && !isset($lookup[$key])) {
            $lookup[$key] = $p;
        }
    }
    return $lookup;
}

/**
 * Dry-run preview of pending media reorganization under `uploads/products/{brand}/{slug}/`.
 *
 * @return array{ok: bool, total_candidates: int, items: array}
 */
function previewMediaReorganization(int $limit = 200): array
{
    try {
        $pdo = db();
        $safeLimit = max(1, min(500, $limit));
        $lookup = mediaBuildProductLookup($pdo);
        $rows = $pdo->query(
            "SELECT * FROM media_assets WHERE deleted_at IS NULL AND folder = 'products' ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        $reservedPaths = [];
        $totalCandidates = 0;
        foreach ($rows as $row) {
            $target = mediaComputeReorgTarget($row, $lookup, $reservedPaths);
            if ($target === null) {
                continue;
            }
            $totalCandidates++;
            if (count($items) < $safeLimit) {
                $items[] = [
                    'id'           => (int) $row['id'],
                    'old_path'     => (string) $row['relative_path'],
                    'new_path'     => $target['target_rel'],
                    'brand_slug'   => $target['brand_slug'],
                    'product_id'   => $target['product_id'],
                    'product_slug' => $target['product_slug'],
                ];
            }
        }

        return [
            'ok'               => true,
            'total_candidates' => $totalCandidates,
            'items'            => $items,
        ];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::previewMediaReorganization error: ' . $e->getMessage());
        return ['ok' => false, 'total_candidates' => 0, 'items' => []];
    }
}

/**
 * Idempotent batch migration moving flat product assets into `uploads/products/{brand}/{slug}/`
 * with smart filenames, updating DB references, and registering 301 redirects.
 *
 * @return array{ok: bool, moved: int, remaining: int, results: array, errors: string[]}
 */
function runMediaReorganizationBatch(int $batchSize = 10): array
{
    $pdo = db();
    $safeBatch = max(1, min(50, $batchSize));
    $lookup = mediaBuildProductLookup($pdo);
    $moved = 0;
    $results = [];
    $errors = [];

    try {
        $rows = $pdo->query(
            "SELECT * FROM media_assets WHERE deleted_at IS NULL AND folder = 'products' ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $candidates = [];
        foreach ($rows as $row) {
            $rel = (string) $row['relative_path'];
            if (count(explode('/', $rel)) < 4) {
                $candidates[] = $row;
            }
        }

        $slice = array_slice($candidates, 0, $safeBatch);
        foreach ($slice as $row) {
            $id = (int) $row['id'];
            $oldRel = (string) $row['relative_path'];
            $target = mediaComputeReorgTarget($row, $lookup);
            if ($target === null) {
                continue;
            }
            $resolved = mediaResolveRelativePath($oldRel);
            if (!$resolved || !is_file($resolved['abs_path'])) {
                $errors[] = '#' . $id . ': فایل فیزیکی یافت نشد (' . $oldRel . ')';
                continue;
            }

            $movedPairs = [];
            try {
                $pdo->beginTransaction();

                $move = mediaMoveFileWithVariants(
                    $resolved['dir'],
                    $resolved['filename'],
                    $target['target_dir'],
                    $target['target_filename']
                );
                if (!$move['ok']) {
                    $pdo->rollBack();
                    $errors[] = '#' . $id . ': خطا در انتقال فایل (' . $oldRel . ')';
                    continue;
                }
                $movedPairs = $move['pairs'] ?? [];

                mediaUpdateDbReferences($pdo, $oldRel, $target['target_rel']);

                $upd = $pdo->prepare(
                    "UPDATE media_assets
                     SET brand_slug = ?, product_id = ?, product_slug = ?, filename = ?, relative_path = ?
                     WHERE id = ?"
                );
                $upd->execute([
                    $target['brand_slug'],
                    $target['product_id'],
                    $target['product_slug'],
                    $target['target_filename'],
                    $target['target_rel'],
                    $id,
                ]);

                $pdo->commit();

                if (function_exists('seoRegisterRedirect')) {
                    seoRegisterRedirect('/uploads/' . $oldRel, '/uploads/' . $target['target_rel'], 301);
                }

                $moved++;
                $results[] = [
                    'id'       => $id,
                    'old_path' => $oldRel,
                    'new_path' => $target['target_rel'],
                ];
            } catch (Throwable $inner) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (!empty($movedPairs)) {
                    mediaRollbackMovedFiles($movedPairs);
                }
                $errors[] = '#' . $id . ': ' . $inner->getMessage();
            }
        }

        $remaining = max(0, count($candidates) - $moved);
        return [
            'ok'        => true,
            'moved'     => $moved,
            'remaining' => $remaining,
            'results'   => $results,
            'errors'    => $errors,
        ];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::runMediaReorganizationBatch error: ' . $e->getMessage());
        return ['ok' => false, 'moved' => 0, 'remaining' => 0, 'results' => [], 'errors' => [$e->getMessage()]];
    }
}

/**
 * Create a temporary ZIP archive of selected active media assets for bulk download.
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

    try {
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = db()->prepare("SELECT relative_path FROM media_assets WHERE id IN ($placeholders) AND deleted_at IS NULL");
        $stmt->execute($cleanIds);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('MediaLibraryService::createMediaBulkZip error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در دریافت لیست فایل‌ها.'];
    }

    if (empty($rows)) {
        return ['ok' => false, 'error' => 'فایل‌های انتخاب‌شده یافت نشدند.'];
    }

    $zipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'absocks-media-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['ok' => false, 'error' => 'امکان ساخت فایل ZIP وجود ندارد.'];
    }

    $added = 0;
    foreach ($rows as $r) {
        $resolved = mediaResolveRelativePath((string) $r['relative_path']);
        if ($resolved && is_file($resolved['abs_path'])) {
            $zip->addFile($resolved['abs_path'], (string) $r['relative_path']);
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

/**
 * Look up a trashed asset's verified absolute path inside uploads/.trash/ for safe admin preview streaming.
 *
 * @return array{ok: bool, abs_path?: string, mime_type?: string, error: string}
 */
function mediaResolveTrashPreviewFile(int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'شناسه نامعتبر است.'];
    }
    try {
        $stmt = db()->prepare("SELECT trash_path, mime_type, deleted_at FROM media_assets WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['deleted_at']) || empty($row['trash_path'])) {
            return ['ok' => false, 'error' => 'فایل در سطل زباله یافت نشد.'];
        }

        $trashRoot = realpath(mediaTrashRootDir());
        if ($trashRoot === false) {
            return ['ok' => false, 'error' => 'پوشه سطل زباله یافت نشد.'];
        }
        $trashRootPrefix = rtrim($trashRoot, '/\\') . DIRECTORY_SEPARATOR;
        $candidate = realpath($trashRootPrefix . str_replace('/', DIRECTORY_SEPARATOR, ltrim((string) $row['trash_path'], '/\\')));
        if ($candidate === false || strpos($candidate, $trashRootPrefix) !== 0 || !is_file($candidate)) {
            return ['ok' => false, 'error' => 'دسترسی به فایل مجاز نیست.'];
        }

        $mime = strtolower(trim((string) ($row['mime_type'] ?? '')));
        if (!in_array($mime, ['image/webp', 'image/jpeg', 'image/png', 'image/gif'], true)) {
            $mime = 'application/octet-stream';
        }

        return ['ok' => true, 'abs_path' => $candidate, 'mime_type' => $mime, 'error' => ''];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::mediaResolveTrashPreviewFile error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در بازیابی پیش‌نمایش.'];
    }
}

/**
 * Generate missing -w320.webp / -w640.webp thumbnails for legacy raster media assets in safe batches.
 * Skips SVGs, images already <= 320px wide, and files that already have a thumbnail variant.
 *
 * @return array{ok: bool, generated: int, remaining: int, errors: string[]}
 */
function generateMissingMediaThumbsBatch(int $batchSize = 10): array
{
    $safeBatch = max(1, min(20, $batchSize));
    if (!function_exists('imagewebp') || !function_exists('imagecopyresampled')) {
        return [
            'ok'        => false,
            'generated' => 0,
            'remaining' => 0,
            'errors'    => ['پشتیبانی GD WebP روی سرور فعال نیست.'],
        ];
    }

    try {
        $pdo = db();
        $rows = $pdo->query(
            "SELECT id, relative_path, width FROM media_assets WHERE deleted_at IS NULL ORDER BY id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $candidates = [];
        foreach ($rows as $row) {
            $rel = (string) ($row['relative_path'] ?? '');
            $resolved = mediaResolveRelativePath($rel);
            if (!$resolved || !is_file($resolved['abs_path'])) {
                continue;
            }
            $thumbInfo = mediaResolveThumbInfo($rel, $resolved['url'], (int) ($row['width'] ?? 0));
            if (!$thumbInfo['has_thumb']) {
                $candidates[] = [
                    'id'       => (int) $row['id'],
                    'rel'      => $rel,
                    'resolved' => $resolved,
                ];
            }
        }

        $slice = array_slice($candidates, 0, $safeBatch);
        $generated = 0;
        $errors = [];

        foreach ($slice as $item) {
            $res = mediaGenerateVariants(
                $item['resolved']['dir'],
                $item['resolved']['filename'],
                [320, 640],
                MEDIA_PRODUCT_QUALITY,
                false
            );
            if (!empty($res['created'])) {
                $generated++;
            } elseif (!$res['ok'] && !empty($res['errors'])) {
                $errors[] = '#' . $item['id'] . ' (' . $item['rel'] . '): ' . implode(', ', $res['errors']);
            }
        }

        $remaining = max(0, count($candidates) - count($slice));
        return [
            'ok'        => true,
            'generated' => $generated,
            'remaining' => $remaining,
            'errors'    => $errors,
        ];
    } catch (Throwable $e) {
        error_log('MediaLibraryService::generateMissingMediaThumbsBatch error: ' . $e->getMessage());
        return [
            'ok'        => false,
            'generated' => 0,
            'remaining' => 0,
            'errors'    => [$e->getMessage()],
        ];
    }
}

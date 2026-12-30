<?php
/**
 * Product & Category Service
 *
 * Core service layer handling the products catalog, CRUD operations,
 * inventory valuation, variant upserts, category hierarchy, and safe deletions.
 *
 * Architectural Invariants:
 * - Pricing & cost updates MUST route through PricingService (Rule 1).
 * - All SQL queries & mutations for products and categories are encapsulated here (Rule 7).
 * - Controllers only parse input, call these service methods, and pass data to views.
 */

// ==========================================
// 1. Catalog & Statistics
// ==========================================

/**
 * Fetch high-level Bento KPIs for the products catalog.
 * Returns total products, active products, low stock count, out-of-stock count, and total inventory value.
 */
function getProductCatalogStats(): array
{
    $pdo = db();

    $statsQuery = $pdo->query("
        SELECT 
            COUNT(*) AS total_products,
            COUNT(CASE WHEN p.is_active = 1 THEN 1 END) AS active_products,
            COUNT(CASE WHEN p.is_featured = 1 THEN 1 END) AS featured_products,
            COUNT(CASE WHEN p.discount_price IS NOT NULL AND p.discount_price > 0 AND p.discount_price < p.price THEN 1 END) AS discounted_products
        FROM products p
    ")->fetch();

    // Query low-stock and out-of-stock considering variant stocks or parent stock
    $stockBreakdown = $pdo->query("
        SELECT 
            p.id,
            COALESCE((SELECT SUM(v.stock) FROM product_variants v WHERE v.product_id = p.id), p.stock) AS effective_stock,
            COALESCE(p.cost_price, p.price) AS valuation_unit_price
        FROM products p
    ")->fetchAll();

    $lowStockCount = 0;
    $outOfStockCount = 0;
    $totalInventoryValue = 0;

    $lowStockThreshold = max(1, (int) getSetting('low_stock_threshold', '3'));
    foreach ($stockBreakdown as $row) {
        $effStock = (int) $row['effective_stock'];
        $valPrice = (int) $row['valuation_unit_price'];

        if ($effStock === 0) {
            $outOfStockCount++;
        } elseif ($effStock <= $lowStockThreshold) {
            $lowStockCount++;
        }

        if ($effStock > 0) {
            $totalInventoryValue += ($effStock * $valPrice);
        }
    }

    return [
        'total_products' => (int) ($statsQuery['total_products'] ?? 0),
        'active_products' => (int) ($statsQuery['active_products'] ?? 0),
        'featured_products' => (int) ($statsQuery['featured_products'] ?? 0),
        'discounted_products' => (int) ($statsQuery['discounted_products'] ?? 0),
        'low_stock_count' => $lowStockCount,
        'out_of_stock_count' => $outOfStockCount,
        'inventory_valuation' => $totalInventoryValue,
    ];
}

/**
 * Return distinct non-empty product brand names sorted alphabetically.
 *
 * @return string[]
 */
function getDistinctProductBrands(bool $onlyActive = false): array
{
    $where = "brand_name IS NOT NULL AND TRIM(brand_name) != ''";
    if ($onlyActive) {
        $where .= " AND is_active = 1";
    }
    return db()->query("SELECT DISTINCT TRIM(brand_name) AS brand FROM products WHERE {$where} ORDER BY brand ASC")
        ->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

/**
 * Fetch paginated and filtered product catalog list for admin panel.
 *
 * @param array $filters ['q' => string, 'category_id' => int, 'status' => string, 'sort' => string]
 * @param int $page
 * @param int $perPage
 * @return array{items: array, total_count: int, total_pages: int, current_page: int, per_page: int}
 */
function getProductsCatalog(array $filters = [], int $page = 1, int $perPage = 20): array
{
    $pdo = db();
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['1=1'];
    $params = [];

    // Search query: name, sku, or connected product tags
    $search = trim($filters['q'] ?? '');
    if ($search !== '') {
        $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR EXISTS (
            SELECT 1 FROM product_tags pt_s 
            JOIN tags t_s ON t_s.id = pt_s.tag_id 
            WHERE pt_s.product_id = p.id AND (t_s.name LIKE ? OR t_s.slug LIKE ?)
        ))';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }

    // Tag filter
    $tagId = (int) ($filters['tag_id'] ?? 0);
    if ($tagId > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM product_tags pt_f WHERE pt_f.product_id = p.id AND pt_f.tag_id = ?)';
        $params[] = $tagId;
    }

    // Category filter
    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $childIds = getCategoryAndChildIds($categoryId);
        $placeholders = implode(',', array_fill(0, count($childIds), '?'));
        $where[] = "p.category_id IN ($placeholders)";
        $params = array_merge($params, $childIds);
    }

    // Brand filter
    $brand = trim((string) ($filters['brand'] ?? ''));
    if ($brand !== '') {
        $where[] = 'TRIM(p.brand_name) = ?';
        $params[] = $brand;
    }

    // Status filter
    $status = $filters['status'] ?? 'all';
    if ($status === 'active') {
        $where[] = 'p.is_active = 1';
    } elseif ($status === 'inactive') {
        $where[] = 'p.is_active = 0';
    } elseif ($status === 'featured') {
        $where[] = 'p.is_featured = 1';
    } elseif ($status === 'discounted') {
        $where[] = 'p.discount_price IS NOT NULL AND p.discount_price > 0 AND p.discount_price < p.price';
    } elseif ($status === 'out_of_stock') {
        $where[] = 'COALESCE((SELECT SUM(v.stock) FROM product_variants v WHERE v.product_id = p.id), p.stock) = 0';
    } elseif ($status === 'low_stock') {
        $where[] = 'COALESCE((SELECT SUM(v.stock) FROM product_variants v WHERE v.product_id = p.id), p.stock) BETWEEN 1 AND 3';
    }

    $whereSql = implode(' AND ', $where);

    // Sorting
    $sort = $filters['sort'] ?? 'newest';
    $orderSql = match ($sort) {
        'oldest' => 'p.id ASC',
        'price_asc' => 'effective_price ASC, p.id DESC',
        'price_desc' => 'effective_price DESC, p.id DESC',
        'stock_asc' => 'effective_stock ASC, p.id DESC',
        'stock_desc' => 'effective_stock DESC, p.id DESC',
        'name_asc' => 'p.name ASC',
        default => 'p.id DESC',
    };

    // Count query
    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM products p
        WHERE $whereSql
    ");
    $countStmt->execute($params);
    $totalCount = (int) $countStmt->fetchColumn();
    $totalPages = (int) ceil($totalCount / $perPage);

    // Main listing query
    $listSql = "
        SELECT 
            p.*,
            c.name AS category_name,
            COALESCE(p.discount_price, p.price) AS effective_price,
            COALESCE((SELECT SUM(v.stock) FROM product_variants v WHERE v.product_id = p.id), p.stock) AS effective_stock,
            (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id) AS variant_count,
            (SELECT GROUP_CONCAT(
                CONCAT(TRIM(CONCAT(COALESCE(v.size,''), ' ', COALESCE(v.color,''))), ': ', v.stock)
                SEPARATOR ' | ')
             FROM product_variants v WHERE v.product_id = p.id) AS variant_stock_summary
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE $whereSql
        ORDER BY $orderSql
        LIMIT $perPage OFFSET $offset
    ";

    $stmt = $pdo->prepare($listSql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    if (!empty($items)) {
        $productIds = array_column($items, 'id');
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));

        // 1. Fetch structured variants for each item on page
        $vStmt = $pdo->prepare("
            SELECT id, product_id, size, color, stock, price_override, cost_price, is_default
            FROM product_variants
            WHERE product_id IN ($placeholders)
            ORDER BY id ASC
        ");
        $vStmt->execute($productIds);
        $variantsByProd = [];
        foreach ($vStmt->fetchAll() as $v) {
            $variantsByProd[(int)$v['product_id']][] = [
                'id' => (int)$v['id'],
                'size' => $v['size'],
                'color' => $v['color'],
                'stock' => (int)$v['stock'],
                'price_override' => $v['price_override'] !== null ? (int)$v['price_override'] : null,
                'cost_price' => $v['cost_price'] !== null ? (int)$v['cost_price'] : null,
                'is_default' => (bool)$v['is_default'],
            ];
        }

        // 2. Fetch gallery images for quick preview
        $imgStmt = $pdo->prepare("
            SELECT product_id, image_path, sort_order
            FROM product_images
            WHERE product_id IN ($placeholders)
            ORDER BY sort_order ASC, id ASC
        ");
        $imgStmt->execute($productIds);
        $galleryByProd = [];
        foreach ($imgStmt->fetchAll() as $img) {
            $galleryByProd[(int)$img['product_id']][] = $img['image_path'];
        }

        foreach ($items as &$it) {
            $pid = (int)$it['id'];
            $it['variants'] = $variantsByProd[$pid] ?? [];
            $it['gallery_images'] = $galleryByProd[$pid] ?? [];
        }
        unset($it);
    }

    return [
        'items' => $items,
        'total_count' => $totalCount,
        'total_pages' => $totalPages,
        'current_page' => $page,
        'per_page' => $perPage,
    ];
}

// ==========================================
// 2. Product Detail & Mutation
// ==========================================

/**
 * Fetch all data required for the product editor workstation.
 */
function getProductForEdit(int $id): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product) {
        return null;
    }

    $vstmt = $pdo->prepare("SELECT * FROM product_variants WHERE product_id = ? ORDER BY id ASC");
    $vstmt->execute([$id]);
    $variants = $vstmt->fetchAll();

    $galleryStmt = $pdo->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
    $galleryStmt->execute([$id]);
    $galleryImages = $galleryStmt->fetchAll();

    $productTagIds = array_column(getProductTags($id), 'id');
    $priceHistory = getProductPriceHistory($id);

    return [
        'product' => $product,
        'variants' => $variants,
        'gallery_images' => $galleryImages,
        'product_tag_ids' => $productTagIds,
        'price_history' => $priceHistory,
    ];
}

/**
 * Validate a media library relative path for product/gallery assignment.
 * Strictly requires the file to exist inside the public `products` upload root
 * with zero path traversal. Returns the subpath relative to UPLOAD_DIR.
 */
function resolveValidatedProductImageRef(string $rawRef): ?string
{
    $clean = ltrim(str_replace('\\', '/', trim($rawRef)), '/');
    if ($clean === '' || strpos($clean, '..') !== false || strpos($clean, "\0") !== false) {
        return null;
    }

    if (stripos($clean, 'uploads/') === 0) {
        $clean = substr($clean, 8);
    }
    if (stripos($clean, 'products/') !== 0) {
        // Reject explicit non-products folders (e.g. branding/, brands/, expenses/, card_to_card/)
        $firstSeg = strtok($clean, '/');
        if ($firstSeg !== false && in_array($firstSeg, ['branding', 'brands', 'expenses', 'card_to_card', '.trash'], true)) {
            return null;
        }
        $clean = 'products/' . $clean;
    }

    if (function_exists('mediaResolveRelativePath')) {
        $resolved = mediaResolveRelativePath($clean);
        if (!$resolved || $resolved['folder'] !== 'products' || !is_file($resolved['abs_path'])) {
            return null;
        }
        return $resolved['subpath'];
    }

    return null;
}

/**
 * Check whether an image subpath (relative to UPLOAD_DIR) is still referenced
 * by any product, gallery item, category, or gift item.
 */
function isProductImageRefShared(PDO $pdo, string $imageSubpath): bool
{
    $clean = ltrim(str_replace('\\', '/', trim($imageSubpath)), '/');
    $clean = ltrim(preg_replace('#^(uploads/)?products/#i', '', $clean) ?? '', '/');
    if ($clean === '') {
        return false;
    }

    $candidates = [$clean, 'products/' . $clean, 'uploads/products/' . $clean];
    $ph = implode(',', array_fill(0, count($candidates), '?'));

    $checks = [
        "SELECT 1 FROM products WHERE image IN ($ph) LIMIT 1",
        "SELECT 1 FROM product_images WHERE image_path IN ($ph) LIMIT 1",
        "SELECT 1 FROM categories WHERE image IN ($ph) LIMIT 1",
        "SELECT 1 FROM gift_items WHERE image IN ($ph) LIMIT 1",
    ];
    foreach ($checks as $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($candidates);
        if ($stmt->fetchColumn() !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Validate and store a newly uploaded product/gallery image inside the
 * structured directory `uploads/products/{brand-slug}/{product-slug}/`
 * with a smart SEO-friendly filename `{brand}-{color}-{type}-{2-word-desc}-{index}.{ext}`.
 *
 * Returns `['ok' => true, 'filename' => '{brand}/{slug}/{file}.{ext}']` (relative to UPLOAD_DIR).
 */
function handleStructuredProductImageUpload(
    array $file,
    string $brandSlug,
    string $productSlug,
    string $colorSlug,
    string $typeSlug,
    string $descSlug
): array {
    if (($file['size'] ?? 0) > MAX_UPLOAD_SIZE) {
        return ['ok' => false, 'error' => 'حجم تصویر نباید بیشتر از ۲ مگابایت باشد.'];
    }

    $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'فقط تصاویر JPG، PNG یا WEBP مجاز هستند.'];
    }

    $imgSize = @getimagesize($file['tmp_name']);
    if ($imgSize === false) {
        return ['ok' => false, 'error' => 'فایل انتخابی یک تصویر معتبر نیست.'];
    }

    if (!function_exists('mediaBuildProductUploadDir') || !function_exists('mediaBuildSmartFilename')) {
        return handleProductImageUpload($file);
    }

    $relDirFromRoot = mediaBuildProductUploadDir($brandSlug, $productSlug);
    $subDir = ltrim(preg_replace('#^uploads/products/#i', '', $relDirFromRoot) ?? '', '/');
    $absDir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subDir);

    if (!is_dir($absDir) && !@mkdir($absDir, 0755, true) && !is_dir($absDir)) {
        return ['ok' => false, 'error' => 'خطا در ایجاد پوشه ذخیره‌سازی تصویر.'];
    }

    $ext = $allowedMimes[$mime];
    $smartName = mediaBuildSmartFilename($brandSlug, $colorSlug, $typeSlug, $descSlug, $absDir, $ext);
    $destination = rtrim($absDir, '/\\') . DIRECTORY_SEPARATOR . $smartName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'error' => 'خطا در ذخیره فایل روی سرور.'];
    }
    @chmod($destination, 0644);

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

    $subPath = rtrim($subDir, '/') . '/' . $smartName;
    if (function_exists('mediaGenerateVariants')) {
        mediaGenerateVariants(UPLOAD_DIR, $subPath, MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
    }

    return ['ok' => true, 'filename' => $subPath];
}

/**
 * Save (insert or update) a product and all related entities transactionally.
 * Honors Rule 1 (PricingService for price & cost changes) and Rule 3 (safe updates).
 *
 * @param array $data Form payload
 * @param array $files Uploaded files ($_FILES)
 * @param int $adminId Current admin id
 * @return array{ok: bool, product_id?: int, errors?: array}
 */
function saveProduct(array $data, array $files, int $adminId): array
{
    $pdo = db();
    $id = (int) ($data['id'] ?? 0);
    $name = trim($data['name'] ?? '');
    $categoryId = (int) ($data['category_id'] ?? 0);
    $description = trim($data['description'] ?? '');
    $price = (int) preg_replace('/\D/', '', $data['price'] ?? '0');
    $discountPriceRaw = trim($data['discount_price'] ?? '');
    $discountPrice = $discountPriceRaw === '' ? null : (int) preg_replace('/\D/', '', $discountPriceRaw);
    $costPriceRaw = trim($data['cost_price'] ?? '');
    $costPrice = $costPriceRaw === '' ? null : (int) preg_replace('/\D/', '', $costPriceRaw);
    $sku = trim($data['sku'] ?? '');
    $isActive = isset($data['is_active']) ? 1 : 0;
    $isFeatured = isset($data['is_featured']) ? 1 : 0;
    $hasVariants = isset($data['has_variants']);
    $stock = $hasVariants ? 0 : max(0, (int) ($data['stock'] ?? 0));

    $errors = [];
    if ($name === '') $errors[] = 'نام محصول الزامی است.';
    if ($categoryId < 1) $errors[] = 'دسته‌بندی را انتخاب کنید.';
    if ($price < 1) $errors[] = 'قیمت معتبر وارد کنید.';
    if ($discountPrice !== null && $discountPrice >= $price) {
        $errors[] = 'قیمت با تخفیف باید کمتر از قیمت اصلی باشد.';
    }

    // SKU verification / generation
    if ($sku === '') {
        $sku = generateUniqueSku();
    } else {
        $skuCheck = $pdo->prepare("SELECT id FROM products WHERE sku = ? AND id != ?");
        $skuCheck->execute([$sku, $id]);
        if ($skuCheck->fetch()) {
            $errors[] = 'این کد محصول (SKU) قبلاً برای محصول دیگری استفاده شده است.';
        }
    }

    // Fetch existing product if updating
    $existingProduct = null;
    if ($id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $existingProduct = $stmt->fetch();
        if (!$existingProduct) {
            return ['ok' => false, 'errors' => ['محصول مورد نظر یافت نشد.']];
        }
    }

    // Derive structured upload folder & smart filename segments once
    $slugRaw = trim($data['slug'] ?? '');
    $brandNameForSlug = trim((string) ($data['brand_name'] ?? ($existingProduct['brand_name'] ?? '')));
    $brandSlugForUpload = function_exists('mediaSanitizeSlugSegment')
        ? mediaSanitizeSlugSegment($brandNameForSlug !== '' ? $brandNameForSlug : 'absocks', 'absocks', 60)
        : 'absocks';
    $productSlugForUpload = sanitizeEnglishSlug(
        $slugRaw !== '' ? $slugRaw : (string) ($existingProduct['slug'] ?? ''),
        $name !== '' ? $name : 'product'
    );
    $typeSlugForUpload = function_exists('mediaSanitizeSlugSegment')
        ? mediaSanitizeSlugSegment((string) ($data['cuff_height'] ?? ($existingProduct['cuff_height'] ?? 'crew')), 'sock', 20)
        : 'sock';
    $rawFirstColor = is_array($data['variant_color'] ?? null) ? (string) ($data['variant_color'][0] ?? '') : '';
    $colorSlugForUpload = (trim($rawFirstColor) !== '' && preg_match('/[a-zA-Z0-9]/', $rawFirstColor) && function_exists('mediaSanitizeSlugSegment'))
        ? mediaSanitizeSlugSegment($rawFirstColor, 'multi', 20)
        : 'multi';

    // Handle primary image: new file upload takes priority over picked direct reference
    $newImageName = $existingProduct['image'] ?? null;
    $oldImageToDelete = null;
    $uploadedNewMainFile = false;
    $existingImageRefInput = trim((string) ($data['existing_image_path'] ?? ''));

    if (!empty($files['image']['name']) && ($files['image']['error'] ?? 1) === UPLOAD_ERR_OK) {
        $uploadResult = handleStructuredProductImageUpload(
            $files['image'],
            $brandSlugForUpload,
            $productSlugForUpload,
            $colorSlugForUpload,
            $typeSlugForUpload,
            $productSlugForUpload
        );
        if ($uploadResult['ok']) {
            if ($newImageName && $newImageName !== $uploadResult['filename']) {
                $oldImageToDelete = $newImageName;
            }
            $newImageName = $uploadResult['filename'];
            $uploadedNewMainFile = true;
        } else {
            $errors[] = $uploadResult['error'];
        }
    } elseif ($existingImageRefInput !== '') {
        $validatedRef = resolveValidatedProductImageRef($existingImageRefInput);
        if ($validatedRef === null) {
            $errors[] = 'مسیر تصویر انتخاب‌شده از گالری رسانه نامعتبر است یا فایل آن وجود ندارد.';
        } else {
            if ($newImageName && $newImageName !== $validatedRef) {
                $oldImageToDelete = $newImageName;
            }
            $newImageName = $validatedRef;
        }
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    try {
        // Generate or sanitize unique English kebab-case slug
        $slugRaw = trim($data['slug'] ?? '');
        $slug = sanitizeEnglishSlug($slugRaw, $name);
        $slugCheck = $pdo->prepare("SELECT id FROM products WHERE slug = ? AND id != ?");
        $slugCheck->execute([$slug, $id]);
        if ($slugCheck->fetch()) {
            return [
                'ok' => false,
                'errors' => ['نامک (URL Slug) «' . $slug . '» تکراری است و قبلاً برای محصول دیگری ثبت شده است. لطفاً یک نامک یکتا وارد کنید.']
            ];
        }

        $productId = $id;
        $useGlobalVariantStrategy = isset($data['use_global_variant_strategy']) ? 1 : 0;

        // SEO & Generative Engine Optimization Metadata
        $seoTitle = trim($data['seo_title'] ?? '') ?: null;
        $seoDescription = trim($data['seo_description'] ?? '') ?: null;
        $canonicalUrl = trim($data['canonical_url'] ?? '') ?: null;

        // Google Merchant Center & Structured Physical Entity Specifications
        $barcode = trim($data['barcode'] ?? '') ?: null;
        $mpn = trim($data['mpn'] ?? '') ?: null;
        $brandName = trim($data['brand_name'] ?? '') ?: null;
        $gender = in_array($data['gender'] ?? '', ['unisex', 'men', 'women', 'kids'], true) ? $data['gender'] : 'unisex';
        $pattern = in_array($data['pattern'] ?? '', ['solid', 'striped', 'graphic', 'novelty', 'geometric', 'floral', 'plaid'], true) ? $data['pattern'] : 'solid';
        $cuffHeight = in_array($data['cuff_height'] ?? '', ['crew', 'ankle', 'no-show', 'knee-high', 'quarter', 'tights'], true) ? $data['cuff_height'] : 'crew';

        $materialSpecs = null;
        if (isset($data['material_specs'])) {
            if (is_array($data['material_specs'])) {
                $filtered = array_filter($data['material_specs'], fn($v) => $v !== '' && $v !== null);
                $materialSpecs = !empty($filtered) ? json_encode($filtered, JSON_UNESCAPED_UNICODE) : null;
            } elseif (is_string($data['material_specs']) && trim($data['material_specs']) !== '') {
                $materialSpecs = trim($data['material_specs']);
            }
        }

        if ($existingProduct) {
            // Automatic 301 redirect if slug was modified
            if (!empty($existingProduct['slug']) && $existingProduct['slug'] !== $slug) {
                seoRegisterRedirect('/product/' . $existingProduct['slug'], '/product/' . $slug, 301);
            }

            // Update product metadata (price & cost are recorded via PricingService below)
            $stmt = $pdo->prepare("
                UPDATE products 
                SET category_id=?, name=?, seo_title=?, slug=?, description=?, seo_description=?, canonical_url=?, discount_price=?, sku=?, barcode=?, mpn=?, brand_name=?, gender=?, pattern=?, cuff_height=?, material_specs=?, stock=?, use_global_variant_strategy=?, image=?, is_active=?, is_featured=? 
                WHERE id=?
            ");
            $stmt->execute([
                $categoryId, $name, $seoTitle, $slug, $description, $seoDescription, $canonicalUrl,
                $discountPrice, $sku, $barcode, $mpn, $brandName, $gender, $pattern, $cuffHeight,
                $materialSpecs, $stock, $useGlobalVariantStrategy, $newImageName, $isActive, $isFeatured, $id
            ]);

            // Audit price changes if changed
            $oldPrice = (int) $existingProduct['price'];
            if ($price !== $oldPrice) {
                recordPriceChange($productId, null, 'sale_price', 'direct_value', (float) $price, $adminId);
            }

            $oldCostPrice = $existingProduct['cost_price'] !== null ? (int) $existingProduct['cost_price'] : null;
            if ($costPrice !== $oldCostPrice) {
                if ($costPrice === null) {
                    $pdo->prepare("UPDATE products SET cost_price = NULL WHERE id = ?")->execute([$productId]);
                } else {
                    recordPriceChange($productId, null, 'cost_price', 'direct_value', (float) $costPrice, $adminId);
                }
            }
        } else {
            // Insert new product
            $stmt = $pdo->prepare("
                INSERT INTO products (category_id, name, seo_title, slug, description, seo_description, canonical_url, price, discount_price, cost_price, sku, barcode, mpn, brand_name, gender, pattern, cuff_height, material_specs, stock, use_global_variant_strategy, image, is_active, is_featured) 
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $stmt->execute([
                $categoryId, $name, $seoTitle, $slug, $description, $seoDescription, $canonicalUrl,
                $price, $discountPrice, $costPrice, $sku, $barcode, $mpn, $brandName, $gender, $pattern, $cuffHeight,
                $materialSpecs, $stock, $useGlobalVariantStrategy, $newImageName, $isActive, $isFeatured
            ]);
            $productId = (int) $pdo->lastInsertId();

            // Rename legacy temporary uploaded image only if it is a flat filename (not structured or picked ref)
            if ($newImageName && $uploadedNewMainFile && strpos($newImageName, '/') === false) {
                $renamed = renameUploadedImage($newImageName, 'product', $productId, 'main');
                if ($renamed) {
                    $newImageName = $renamed;
                    $pdo->prepare("UPDATE products SET image = ? WHERE id = ?")->execute([$renamed, $productId]);
                }
            }

            // Record initial price creation in price_history
            recordPriceChange($productId, null, 'sale_price', 'direct_value', (float) $price, $adminId, 'قیمت‌گذاری اولیه محصول');
            if ($costPrice !== null) {
                recordPriceChange($productId, null, 'cost_price', 'direct_value', (float) $costPrice, $adminId, 'ثبت اولیه قیمت تمام‌شده');
            }
        }

        // Sync product group membership & lead flags
        $groupSync = syncProductGroupFromForm($productId, $data);
        if (!$groupSync['ok']) {
            return ['ok' => false, 'errors' => [$groupSync['error']]];
        }

        // ------------------------------------------
        // Variants: Transactional upsert in place (Rule 2 & Rule 3 invariants)
        // Price/cost audits run after commit because PricingService manages its own transaction.
        // ------------------------------------------
        $pendingVariantCostChanges = [];
        $restoredVariantIds = [];
        $simpleProductRestored = false;
        if ($existingProduct && !$hasVariants && (int) ($existingProduct['stock'] ?? 0) <= 0 && $stock > 0) {
            $simpleProductRestored = true;
        }
        $pdo->beginTransaction();
        try {
            $existingVariantsStmt = $pdo->prepare("SELECT * FROM product_variants WHERE product_id = ? FOR UPDATE");
            $existingVariantsStmt->execute([$productId]);
            $oldVariantsById = [];
            foreach ($existingVariantsStmt->fetchAll() as $v) {
                $oldVariantsById[(int) $v['id']] = $v;
            }

            $submittedVariantIds = [];
            if ($hasVariants) {
                $variantIdsIn = $data['variant_id'] ?? [];
                $sizes = $data['variant_size'] ?? [];
                $colors = $data['variant_color'] ?? [];
                $vstocks = $data['variant_stock'] ?? [];
                $vcostPrices = $data['variant_cost_price'] ?? [];
                $defaultVariantIdx = isset($data['default_variant_index']) ? (int) $data['default_variant_index'] : 0;

                for ($i = 0; $i < count($sizes); $i++) {
                    $sz = trim($sizes[$i] ?? '');
                    $cl = trim($colors[$i] ?? '');
                    $st = max(0, (int) ($vstocks[$i] ?? 0));
                    $vcpRaw = trim($vcostPrices[$i] ?? '');
                    $vcp = $vcpRaw === '' ? null : (int) preg_replace('/\D/', '', $vcpRaw);
                    $existingId = (int) ($variantIdsIn[$i] ?? 0);
                    $isDefault = ($defaultVariantIdx === $i) ? 1 : 0;

                    if ($sz === '' && $cl === '') continue;

                    if ($existingId && isset($oldVariantsById[$existingId])) {
                        $oldVarStock = (int) ($oldVariantsById[$existingId]['stock'] ?? 0);
                        $pdo->prepare("UPDATE product_variants SET size=?, color=?, stock=?, is_default=? WHERE id=? AND product_id=?")
                            ->execute([$sz ?: null, $cl ?: null, $st, $isDefault, $existingId, $productId]);
                        if ($oldVarStock <= 0 && $st > 0) {
                            $restoredVariantIds[] = $existingId;
                        }

                        $oldVariant = $oldVariantsById[$existingId];
                        $oldVcp = $oldVariant['cost_price'] !== null ? (int) $oldVariant['cost_price'] : null;
                        if ($vcp !== $oldVcp) {
                            if ($vcp === null) {
                                $pdo->prepare("UPDATE product_variants SET cost_price = NULL WHERE id = ?")->execute([$existingId]);
                            } else {
                                $pendingVariantCostChanges[] = [$existingId, (float) $vcp, null];
                            }
                        }
                        $submittedVariantIds[] = $existingId;
                    } else {
                        $vstmt = $pdo->prepare("INSERT INTO product_variants (product_id, size, color, stock, cost_price, is_default) VALUES (?,?,?,?,NULL,?)");
                        $vstmt->execute([$productId, $sz ?: null, $cl ?: null, $st, $isDefault]);
                        $newVId = (int) $pdo->lastInsertId();
                        if ($st > 0) {
                            $restoredVariantIds[] = $newVId;
                        }
                        if ($vcp !== null) {
                            $pendingVariantCostChanges[] = [$newVId, (float) $vcp, 'ثبت اولیه قیمت تمام‌شده واریانت'];
                        }
                        $submittedVariantIds[] = $newVId;
                    }
                }
            }

            // Delete removed variants and clean up cart rows referencing them
            $idsToDelete = array_values(array_diff(array_keys($oldVariantsById), $submittedVariantIds));
            if ($idsToDelete) {
                $placeholders = implode(',', array_fill(0, count($idsToDelete), '?'));
                $pdo->prepare("DELETE FROM cart_items WHERE product_id = ? AND variant_id IN ($placeholders)")
                    ->execute([$productId, ...$idsToDelete]);
                $pdo->prepare("DELETE FROM product_variants WHERE id IN ($placeholders) AND product_id = ?")
                    ->execute([...$idsToDelete, $productId]);
            }

            $pdo->commit();
        } catch (Throwable $vt) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $vt;
        }

        foreach ($pendingVariantCostChanges as [$vId, $vCost, $reason]) {
            recordPriceChange($productId, $vId, 'cost_price', 'direct_value', $vCost, $adminId, $reason);
        }

        if ($existingProduct && class_exists('StockNotificationService')) {
            if ($hasVariants && !empty($restoredVariantIds)) {
                StockNotificationService::handleStockRestored($productId, $restoredVariantIds, false);
            } elseif (!$hasVariants && $simpleProductRestored) {
                StockNotificationService::handleStockRestored($productId, [], false);
            }
        }

        // ------------------------------------------
        // Tags Synchronization
        // ------------------------------------------
        $selectedTagIds = array_map('intval', $data['tag_ids'] ?? []);
        $newTagsRaw = trim($data['new_tags'] ?? '');
        syncProductTags($productId, $selectedTagIds, $newTagsRaw);

        // ------------------------------------------
        // Gallery Images Deletion & Additions
        // ------------------------------------------
        $deleteImageIds = array_map('intval', $data['delete_image_ids'] ?? []);
        if ($deleteImageIds) {
            $placeholders = implode(',', array_fill(0, count($deleteImageIds), '?'));
            $imgStmt = $pdo->prepare("SELECT id, image_path FROM product_images WHERE id IN ($placeholders) AND product_id = ?");
            $imgStmt->execute([...$deleteImageIds, $productId]);
            $deletedGalleryPaths = array_filter(array_column($imgStmt->fetchAll(), 'image_path'));
            $pdo->prepare("DELETE FROM product_images WHERE id IN ($placeholders) AND product_id = ?")
                ->execute([...$deleteImageIds, $productId]);
            foreach ($deletedGalleryPaths as $delPath) {
                if (!isProductImageRefShared($pdo, (string) $delPath)) {
                    mediaDeleteWithVariants(UPLOAD_DIR, (string) $delPath);
                }
            }
        }

        // Compute current max sort order and already-attached paths to prevent duplicates
        $maxSortStmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) FROM product_images WHERE product_id = ?");
        $maxSortStmt->execute([$productId]);
        $maxSort = (int) $maxSortStmt->fetchColumn();

        $existingGalleryStmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
        $existingGalleryStmt->execute([$productId]);
        $attachedGalleryMap = [];
        foreach ($existingGalleryStmt->fetchAll(PDO::FETCH_COLUMN) as $egp) {
            $normEgp = ltrim(preg_replace('#^(uploads/)?products/#i', '', ltrim(str_replace('\\', '/', (string) $egp), '/')) ?? '', '/');
            if ($normEgp !== '') {
                $attachedGalleryMap[$normEgp] = true;
            }
        }

        // Attach direct references selected from the Media Library (no re-upload/duplication)
        $pickedGalleryPaths = $data['existing_gallery_paths'] ?? [];
        if (is_string($pickedGalleryPaths) && $pickedGalleryPaths !== '') {
            $decodedPaths = json_decode($pickedGalleryPaths, true);
            $pickedGalleryPaths = is_array($decodedPaths) ? $decodedPaths : [$pickedGalleryPaths];
        }
        if (is_array($pickedGalleryPaths) && !empty($pickedGalleryPaths)) {
            $insertGalleryStmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");
            foreach ($pickedGalleryPaths as $rawGalleryRef) {
                $validatedGalleryRef = resolveValidatedProductImageRef((string) $rawGalleryRef);
                if ($validatedGalleryRef === null || isset($attachedGalleryMap[$validatedGalleryRef])) {
                    continue;
                }
                $maxSort++;
                $insertGalleryStmt->execute([$productId, $validatedGalleryRef, $maxSort]);
                $attachedGalleryMap[$validatedGalleryRef] = true;
            }
        }

        if (!empty($files['gallery_images']['name'][0])) {
            $galleryFiles = $files['gallery_images'];
            $fileCount = count($galleryFiles['name']);
            $insertGalleryStmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");

            for ($i = 0; $i < $fileCount; $i++) {
                if (($galleryFiles['error'][$i] ?? 1) !== UPLOAD_ERR_OK) continue;

                $singleFile = [
                    'name' => $galleryFiles['name'][$i],
                    'type' => $galleryFiles['type'][$i],
                    'tmp_name' => $galleryFiles['tmp_name'][$i],
                    'error' => $galleryFiles['error'][$i],
                    'size' => $galleryFiles['size'][$i],
                ];

                $uploadResult = handleStructuredProductImageUpload(
                    $singleFile,
                    $brandSlugForUpload,
                    $productSlugForUpload,
                    $colorSlugForUpload,
                    $typeSlugForUpload,
                    $productSlugForUpload
                );
                if ($uploadResult['ok']) {
                    $maxSort++;
                    $insertGalleryStmt->execute([$productId, $uploadResult['filename'], $maxSort]);
                    $attachedGalleryMap[$uploadResult['filename']] = true;
                }
            }
        }

        if ($oldImageToDelete && !isProductImageRefShared($pdo, $oldImageToDelete)) {
            mediaDeleteWithVariants(UPLOAD_DIR, $oldImageToDelete);
        }

        return ['ok' => true, 'product_id' => $productId];
    } catch (Throwable $e) {
        error_log('Failed to save product: ' . $e->getMessage());
        return ['ok' => false, 'errors' => ['خطای ذخیره‌سازی در پایگاه داده: ' . $e->getMessage()]];
    }
}

/**
 * Safely delete a product and associated files from the catalog.
 */
function deleteProduct(int $id): array
{
    $pdo = db();

    // Collect image filenames first, delete DB row, then remove files from disk
    $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $img = $stmt->fetchColumn();

    $galleryStmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
    $galleryStmt->execute([$id]);
    $galleryPaths = $galleryStmt->fetchAll(PDO::FETCH_COLUMN);

    // Deletion cascades product_variants, product_images, product_tags
    $del = $pdo->prepare("DELETE FROM products WHERE id = ?");
    $del->execute([$id]);

    if ($img && !isProductImageRefShared($pdo, (string) $img)) {
        mediaDeleteWithVariants(UPLOAD_DIR, $img);
    }
    foreach ($galleryPaths as $gPath) {
        if (!empty($gPath) && !isProductImageRefShared($pdo, (string) $gPath)) {
            mediaDeleteWithVariants(UPLOAD_DIR, $gPath);
        }
    }

    return ['ok' => true];
}

/**
 * Fast boolean toggle for is_active or is_featured.
 */
function quickToggleProductField(int $id, string $field): array
{
    if (!in_array($field, ['is_active', 'is_featured'], true)) {
        return ['ok' => false, 'error' => 'فیلد نامعتبر است.'];
    }

    $pdo = db();
    $stmt = $pdo->prepare("SELECT $field FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetchColumn();

    if ($current === false) {
        return ['ok' => false, 'error' => 'محصول یافت نشد.'];
    }

    $newVal = $current ? 0 : 1;
    $pdo->prepare("UPDATE products SET $field = ?, updated_at = NOW() WHERE id = ?")->execute([$newVal, $id]);

    return ['ok' => true, 'new_value' => $newVal];
}

/**
 * Fast transactional inventory adjustment for product and/or its variants.
 * Respects Rule 3 (concurrency locking).
 */
function quickUpdateProductStock(int $productId, array $variantStocks = [], ?int $parentStock = null): array
{
    if ($productId <= 0) {
        return ['ok' => false, 'error' => 'شناسه محصول نامعتبر است.'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id, stock FROM products WHERE id = ? FOR UPDATE");
        $stmt->execute([$productId]);
        $prod = $stmt->fetch();
        if (!$prod) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'محصول یافت نشد.'];
        }

        $vStmt = $pdo->prepare("SELECT id, stock FROM product_variants WHERE product_id = ? FOR UPDATE");
        $vStmt->execute([$productId]);
        $existingVariants = $vStmt->fetchAll();

        $totalEffectiveStock = 0;
        $restoredVariantIds = [];
        $simpleProductRestored = false;
        if (!empty($existingVariants)) {
            $updateVStmt = $pdo->prepare("UPDATE product_variants SET stock = ? WHERE id = ? AND product_id = ?");
            foreach ($existingVariants as $ev) {
                $vid = (int)$ev['id'];
                $oldVarStock = (int)$ev['stock'];
                if (isset($variantStocks[$vid])) {
                    $newStock = max(0, (int)$variantStocks[$vid]);
                    $updateVStmt->execute([$newStock, $vid, $productId]);
                    $totalEffectiveStock += $newStock;
                    if ($oldVarStock <= 0 && $newStock > 0) {
                        $restoredVariantIds[] = $vid;
                    }
                } else {
                    $totalEffectiveStock += $oldVarStock;
                }
            }
            $pdo->prepare("UPDATE products SET stock = 0, updated_at = NOW() WHERE id = ?")->execute([$productId]);
        } else {
            $oldParentStock = (int)($prod['stock'] ?? 0);
            $newStock = max(0, (int)($parentStock ?? 0));
            $pdo->prepare("UPDATE products SET stock = ?, updated_at = NOW() WHERE id = ?")->execute([$newStock, $productId]);
            $totalEffectiveStock = $newStock;
            if ($oldParentStock <= 0 && $newStock > 0) {
                $simpleProductRestored = true;
            }
        }

        $pdo->commit();

        if (class_exists('StockNotificationService')) {
            if (!empty($existingVariants) && !empty($restoredVariantIds)) {
                StockNotificationService::handleStockRestored($productId, $restoredVariantIds, false);
            } elseif (empty($existingVariants) && $simpleProductRestored) {
                StockNotificationService::handleStockRestored($productId, [], false);
            }
        }

        return [
            'ok' => true,
            'effective_stock' => $totalEffectiveStock,
        ];
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Quick stock update error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطا در به‌روزرسانی موجودی انبار.'];
    }
}

/**
 * Bulk toggle active or featured status for multiple products.
 */
function bulkUpdateProductsStatus(array $ids, string $field, int $value): array
{
    if (!in_array($field, ['is_active', 'is_featured'], true)) {
        return ['ok' => false, 'error' => 'فیلد نامعتبر است.'];
    }
    $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
    if (empty($ids)) {
        return ['ok' => false, 'error' => 'هیچ محصولی انتخاب نشده است.'];
    }

    $val = $value ? 1 : 0;
    $pdo = db();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $params = array_merge([$val], $ids);
    $stmt = $pdo->prepare("UPDATE products SET $field = ?, updated_at = NOW() WHERE id IN ($placeholders)");
    $stmt->execute($params);

    return ['ok' => true, 'affected' => count($ids)];
}

/**
 * Bulk category reassignment for multiple products.
 */
function bulkUpdateProductsCategory(array $ids, int $categoryId): array
{
    $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
    if (empty($ids)) {
        return ['ok' => false, 'error' => 'هیچ محصولی انتخاب نشده است.'];
    }
    if ($categoryId <= 0) {
        return ['ok' => false, 'error' => 'دسته‌بندی نامعتبر است.'];
    }

    $pdo = db();
    $cStmt = $pdo->prepare("SELECT id FROM categories WHERE id = ?");
    $cStmt->execute([$categoryId]);
    if (!$cStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'دسته‌بندی مورد نظر یافت نشد.'];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $params = array_merge([$categoryId], $ids);
    $stmt = $pdo->prepare("UPDATE products SET category_id = ?, updated_at = NOW() WHERE id IN ($placeholders)");
    $stmt->execute($params);

    return ['ok' => true, 'affected' => count($ids)];
}

/**
 * Bulk brand_name reassignment/normalization for multiple products.
 */
function bulkUpdateProductsBrand(array $ids, string $brandName): array
{
    $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
    if (empty($ids)) {
        return ['ok' => false, 'error' => 'هیچ محصولی انتخاب نشده است.'];
    }

    $brandName = trim($brandName);
    if ($brandName === '') {
        return ['ok' => false, 'error' => 'نام برند را وارد کنید.'];
    }
    if (mb_strlen($brandName) > 120) {
        return ['ok' => false, 'error' => 'نام برند نباید بیشتر از ۱۲۰ کاراکتر باشد.'];
    }

    $pdo = db();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $params = array_merge([$brandName], $ids);
    $stmt = $pdo->prepare("UPDATE products SET brand_name = ?, updated_at = NOW() WHERE id IN ($placeholders)");
    $stmt->execute($params);

    return ['ok' => true, 'affected' => count($ids)];
}

/**
 * Bulk safe deletion of products.
 */
function bulkDeleteProducts(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
    if (empty($ids)) {
        return ['ok' => false, 'error' => 'هیچ محصولی انتخاب نشده است.'];
    }

    $successCount = 0;
    $errors = [];
    foreach ($ids as $id) {
        $res = deleteProduct($id);
        if ($res['ok']) {
            $successCount++;
        } else {
            $errors[] = "محصول #$id: " . ($res['error'] ?? 'خطا در حذف');
        }
    }

    return [
        'ok' => $successCount > 0,
        'affected' => $successCount,
        'errors' => $errors,
    ];
}

// ==========================================
// 3. Category Management
// ==========================================

/**
 * Fetch all categories with hierarchical depth and product count.
 */
function getAllCategoriesWithHierarchy(): array
{
    $categoriesFlat = db()->query("
        SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
        FROM categories c 
        ORDER BY c.sort_order ASC, c.id ASC
    ")->fetchAll();

    $byParent = [];
    foreach ($categoriesFlat as $cat) {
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
 * Create or update a category record.
 */
function saveCategory(array $data, ?array $imageFile = null): array
{
    $pdo = db();
    $id = (int) ($data['id'] ?? 0);
    $name = trim($data['name'] ?? '');
    $slugRaw = trim($data['slug'] ?? '');
    $description = trim($data['description'] ?? '');
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $isActive = !empty($data['is_active']) ? 1 : 0;
    $parentId = (int) ($data['parent_id'] ?? 0);
    $parentId = $parentId > 0 ? $parentId : null;
    $removeImage = !empty($data['remove_image']);

    if ($name === '') {
        return ['ok' => false, 'error' => 'نام دسته‌بندی الزامی است.'];
    }

    if ($parentId !== null && $parentId === $id) {
        $parentId = null;
    }

    // Slug: use provided English slug or derive from name
    $slug = sanitizeEnglishSlug($slugRaw, $name);
    $check = $pdo->prepare("SELECT id FROM categories WHERE slug = ? AND id != ?");
    $check->execute([$slug, $id]);
    if ($check->fetch()) {
        return ['ok' => false, 'error' => 'نامک «' . $slug . '» تکراری است و قبلاً برای دسته‌بندی دیگری ثبت شده است. لطفاً یک نامک یکتا وارد کنید.'];
    }

    // Existing category lookup for slug change redirect and image cleanup
    $existingCategory = null;
    $existingImage = null;
    if ($id > 0) {
        $catStmt = $pdo->prepare("SELECT slug, image FROM categories WHERE id = ?");
        $catStmt->execute([$id]);
        $existingCategory = $catStmt->fetch(PDO::FETCH_ASSOC);
        $existingImage = $existingCategory['image'] ?? null;
    }

    $image = $existingImage;

    // Handle image removal if requested
    if ($removeImage && $existingImage) {
        mediaDeleteWithVariants(UPLOAD_DIR, $existingImage);
        $image = null;
    }

    // Handle new image upload
    $newImageUploaded = false;
    if ($imageFile && !empty($imageFile['name']) && $imageFile['error'] === UPLOAD_ERR_OK) {
        $uploadRes = handleProductImageUpload($imageFile, 'category', $id > 0 ? $id : 0, 'icon');
        if (!$uploadRes['ok']) {
            return ['ok' => false, 'error' => $uploadRes['error']];
        }

        // Clean up previous image if exists
        if ($existingImage) {
            mediaDeleteWithVariants(UPLOAD_DIR, $existingImage);
        }

        $image = $uploadRes['filename'];
        $newImageUploaded = true;
    }

    // SEO, Rich Content & FAQ Metadata
    $seoTitle = trim($data['seo_title'] ?? '') ?: null;
    $seoDescription = trim($data['seo_description'] ?? '') ?: null;
    $seoIntro = trim($data['seo_intro'] ?? '') ?: null;
    $seoGuide = trim($data['seo_guide'] ?? '') ?: null;

    $seoFaq = null;
    if (isset($data['seo_faq'])) {
        if (is_array($data['seo_faq'])) {
            $cleanFaq = [];
            foreach ($data['seo_faq'] as $item) {
                $q = trim($item['q'] ?? '');
                $a = trim($item['a'] ?? '');
                if ($q !== '' && $a !== '') {
                    $cleanFaq[] = ['q' => $q, 'a' => $a];
                }
            }
            $seoFaq = !empty($cleanFaq) ? json_encode($cleanFaq, JSON_UNESCAPED_UNICODE) : null;
        } elseif (is_string($data['seo_faq']) && trim($data['seo_faq']) !== '') {
            $seoFaq = trim($data['seo_faq']);
        }
    }

    try {
        if ($id > 0) {
            // Auto-register 301 redirect if slug was updated
            if ($existingCategory && !empty($existingCategory['slug']) && $existingCategory['slug'] !== $slug) {
                seoRegisterRedirect('/category/' . $existingCategory['slug'], '/category/' . $slug, 301);
            }

            $stmt = $pdo->prepare("
                UPDATE categories 
                SET parent_id=?, name=?, seo_title=?, slug=?, description=?, seo_description=?, seo_intro=?, seo_guide=?, seo_faq=?, image=?, sort_order=?, is_active=? 
                WHERE id=?
            ");
            $stmt->execute([
                $parentId, $name, $seoTitle, $slug, $description, $seoDescription, $seoIntro, $seoGuide, $seoFaq,
                $image, $sortOrder, $isActive, $id
            ]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO categories (parent_id, name, seo_title, slug, description, seo_description, seo_intro, seo_guide, seo_faq, image, sort_order, is_active) 
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $stmt->execute([
                $parentId, $name, $seoTitle, $slug, $description, $seoDescription, $seoIntro, $seoGuide, $seoFaq,
                $image, $sortOrder, $isActive
            ]);
            $id = (int) $pdo->lastInsertId();

            // If new category with temporary upload, rename to standard name
            if ($newImageUploaded && $image) {
                $renamed = renameUploadedImage($image, 'category', $id, 'icon');
                if ($renamed) {
                    $image = $renamed;
                    $pdo->prepare("UPDATE categories SET image = ? WHERE id = ?")->execute([$image, $id]);
                }
            }
        }

        return ['ok' => true, 'id' => $id, 'image' => $image];
    } catch (Throwable $e) {
        error_log('Failed to save category: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'خطای پایگاه داده: ' . $e->getMessage()];
    }
}

/**
 * Safely delete a category if it has no products and no subcategories.
 */
function deleteCategory(int $id): array
{
    $pdo = db();

    $hasProducts = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
    $hasProducts->execute([$id]);
    if ($hasProducts->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'این دسته‌بندی دارای محصول است و قابل حذف نیست. ابتدا محصولات را جابه‌جا کنید.'];
    }

    $hasChildren = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE parent_id = ?");
    $hasChildren->execute([$id]);
    if ($hasChildren->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'این دسته‌بندی دارای زیردسته است و قابل حذف نیست. ابتدا زیردسته‌ها را حذف یا جابه‌جا کنید.'];
    }

    // Clean up category image file if exists
    $imgStmt = $pdo->prepare("SELECT image FROM categories WHERE id = ?");
    $imgStmt->execute([$id]);
    $catImg = $imgStmt->fetchColumn();
    if ($catImg) {
        mediaDeleteWithVariants(UPLOAD_DIR, $catImg);
    }

    $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
    return ['ok' => true];
}

/**
 * Compute high-level Bento KPIs for categories catalog.
 */
function getCategoryCatalogStats(): array
{
    $pdo = db();
    $rows = $pdo->query("
        SELECT 
            c.id,
            c.name,
            c.parent_id,
            c.is_active,
            (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
        FROM categories c
    ")->fetchAll();

    $total = count($rows);
    $rootCount = 0;
    $subCount = 0;
    $activeCount = 0;
    $emptyCount = 0;
    $totalAssignedProducts = 0;
    $topCategory = null;
    $maxProducts = -1;

    foreach ($rows as $r) {
        $pCount = (int)$r['product_count'];
        $totalAssignedProducts += $pCount;

        if ($r['parent_id'] === null) {
            $rootCount++;
        } else {
            $subCount++;
        }

        if (!empty($r['is_active'])) {
            $activeCount++;
        }

        if ($pCount === 0) {
            $emptyCount++;
        }

        if ($pCount > $maxProducts && $pCount > 0) {
            $maxProducts = $pCount;
            $topCategory = [
                'name' => $r['name'],
                'count' => $pCount,
            ];
        }
    }

    return [
        'total' => $total,
        'root_count' => $rootCount,
        'sub_count' => $subCount,
        'active_count' => $activeCount,
        'empty_count' => $emptyCount,
        'total_products' => $totalAssignedProducts,
        'top_category' => $topCategory ?? ['name' => '—', 'count' => 0],
    ];
}

/**
 * Fast boolean toggle for category is_active status.
 */
function quickToggleCategoryActive(int $id): array
{
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'شناسه دسته‌بندی نامعتبر است.'];
    }
    $pdo = db();
    $stmt = $pdo->prepare("SELECT is_active FROM categories WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetchColumn();
    if ($current === false) {
        return ['ok' => false, 'error' => 'دسته‌بندی یافت نشد.'];
    }

    $newVal = $current ? 0 : 1;
    $pdo->prepare("UPDATE categories SET is_active = ? WHERE id = ?")->execute([$newVal, $id]);
    return ['ok' => true, 'new_value' => $newVal];
}

/**
 * Fast inline update for category sort_order.
 */
function quickUpdateCategorySortOrder(int $id, int $sortOrder): array
{
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'شناسه دسته‌بندی نامعتبر است.'];
    }
    $pdo = db();
    $stmt = $pdo->prepare("SELECT id FROM categories WHERE id = ?");
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'دسته‌بندی یافت نشد.'];
    }

    $pdo->prepare("UPDATE categories SET sort_order = ? WHERE id = ?")->execute([$sortOrder, $id]);
    return ['ok' => true, 'sort_order' => $sortOrder];
}

/**
 * Resolve the default product variant to display based on product and global store strategy.
 *
 * Invariants:
 * - If product follows global strategy, pick variant based on store strategy setting (default: 'highest_stock').
 * - If product uses manual override, pick the variant with is_default = 1.
 * - Always prioritize variants in-stock (stock > 0). If the preferred variant is out of stock,
 *   fall back gracefully to an in-stock variant.
 * - If all variants are out of stock, fall back to the preferred or first variant.
 */
function resolveDefaultProductVariant(array $variants, bool $useGlobalStrategy = true, ?string $strategy = null): ?array
{
    if (empty($variants)) {
        return null;
    }

    $inStock = array_values(array_filter($variants, fn($v) => (int)($v['stock'] ?? 0) > 0));

    if (!$useGlobalStrategy) {
        // Manual override per product
        $defaultCandidates = array_values(array_filter($variants, fn($v) => !empty($v['is_default'])));
        $manualDefault = $defaultCandidates[0] ?? null;

        if ($manualDefault && (int)($manualDefault['stock'] ?? 0) > 0) {
            return $manualDefault;
        }

        // If manual choice is out of stock, fall back to highest in-stock variant
        if (!empty($inStock)) {
            usort($inStock, fn($a, $b) => ((int)$b['stock'] <=> (int)$a['stock']) ?: ((int)$a['id'] <=> (int)$b['id']));
            return $inStock[0];
        }

        return $manualDefault ?: $variants[0];
    }

    // Global Store Strategy
    if ($strategy === null) {
        try {
            $strategy = getSetting('default_variant_strategy', 'highest_stock');
        } catch (Throwable $e) {
            $strategy = 'highest_stock';
        }
    }

    if (!empty($inStock)) {
        if ($strategy === 'highest_stock') {
            usort($inStock, fn($a, $b) => ((int)$b['stock'] <=> (int)$a['stock']) ?: ((int)$a['id'] <=> (int)$b['id']));
            return $inStock[0];
        }
        if ($strategy === 'lowest_stock') {
            usort($inStock, fn($a, $b) => ((int)$a['stock'] <=> (int)$b['stock']) ?: ((int)$a['id'] <=> (int)$b['id']));
            return $inStock[0];
        }
        // 'first_created' or default
        return $inStock[0];
    }

    // All out of stock
    return $variants[0];
}

/**
 * Retrieves technical product specification presets (taxonomy dictionary).
 * Uses static in-memory caching and safe fallback defaults if unmigrated.
 *
 * @param string|null $specKey Optional filter by category (e.g. 'ارتفاع ساق')
 * @return array Grouped by spec_key if $specKey is null, or list of presets for that key
 */
function getProductSpecPresets(?string $specKey = null): array {
    static $cache = null;

    if ($cache === null) {
        $cache = [];
        try {
            $stmt = db()->query("
                SELECT id, spec_key, spec_value, label, sort_order, is_active
                FROM product_spec_presets
                WHERE is_active = 1
                ORDER BY sort_order ASC, id ASC
            ");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                $cache[$row['spec_key']][] = [
                    'id'         => (int) $row['id'],
                    'spec_value' => $row['spec_value'],
                    'label'      => $row['label'] ?: $row['spec_value'],
                ];
            }
        } catch (Throwable $e) {
            // Safe fallback if table does not exist yet
            $cache = [];
        }

        // Fallback default dictionary if database table has 0 rows
        if (empty($cache)) {
            $cache = [
                'ارتفاع ساق' => [
                    ['spec_value' => 'ساق‌دار (Crew)', 'label' => 'ساق‌دار'],
                    ['spec_value' => 'نیم‌ساق (Quarter)', 'label' => 'نیم‌ساق'],
                    ['spec_value' => 'مچی (Ankle)', 'label' => 'مچی'],
                    ['spec_value' => 'کالج (No-show)', 'label' => 'کالج'],
                    ['spec_value' => 'بالای زانو (Over-Knee)', 'label' => 'بالای زانو'],
                    ['spec_value' => 'ساق‌بلند ورزشی (Compression)', 'label' => 'ساق‌بلند ورزشی'],
                    ['spec_value' => 'پاپوش روفرشی (Slipper)', 'label' => 'پاپوش روفرشی'],
                ],
                'درصد پنبه' => [
                    ['spec_value' => '۱۰۰٪ نخ‌پنبه سوپر شانه شده', 'label' => '۱۰۰٪ پنبه سوپر'],
                    ['spec_value' => '۸۵٪ پنبه، ۱۲٪ پلی‌آمید، ۳٪ الاستین', 'label' => '۸۵٪ پنبه ترکیبی'],
                    ['spec_value' => '۸۰٪ پشم مرینوس، ۲۰٪ پلی‌آمید', 'label' => '۸۰٪ پشم مرینوس'],
                    ['spec_value' => '۷۵٪ الیاف بامبو طبیعی، ۲۰٪ پلی‌آمید، ۵٪ اسپندکس', 'label' => '۷۵٪ الیاف بامبو'],
                    ['spec_value' => '۹۵٪ پنبه، ۵٪ کش اسپندکس', 'label' => '۹۵٪ پنبه، ۵٪ کش'],
                ],
                'فصل و ضخامت' => [
                    ['spec_value' => 'چهارفصل', 'label' => 'چهارفصل'],
                    ['spec_value' => 'تابستانه و خنک (نازک)', 'label' => 'تابستانه (خنک)'],
                    ['spec_value' => 'زمستانه و گرم (حوله‌ای/ضخیم)', 'label' => 'زمستانه (گرم/حوله‌ای)'],
                    ['spec_value' => 'پاییزه و بهاره (متوسط)', 'label' => 'پاییزه و بهاره'],
                ],
                'کاربرد' => [
                    ['spec_value' => 'روزمره و رسمی', 'label' => 'روزمره و رسمی'],
                    ['spec_value' => 'اسپرت و ورزشی', 'label' => 'اسپرت و ورزشی'],
                    ['spec_value' => 'فانتزی و مهمانی', 'label' => 'فانتزی و مهمانی'],
                    ['spec_value' => 'راحتی و خانگی', 'label' => 'راحتی و خانگی'],
                    ['spec_value' => 'رسمی و اداری', 'label' => 'رسمی و اداری'],
                ],
                'نوع دوخت پنجه' => [
                    ['spec_value' => 'پنجه‌گیری بدون درز (Seamless / روسو)', 'label' => 'بدون درز (Seamless)'],
                    ['spec_value' => 'دوخت تخت و بدون برجستگی', 'label' => 'دوخت تخت و راحت'],
                    ['spec_value' => 'دوخت استاندارد کارگاهی', 'label' => 'دوخت استاندارد'],
                ],
                'دستور شستشو' => [
                    ['spec_value' => 'شستشو با آب سرد ۳۰ درجه، بدون سفیدکننده، اتوکشی نشود', 'label' => 'آب سرد ۳۰ درجه'],
                    ['spec_value' => 'شستشوی ملایم ماشینی با مایع لباسشویی، بدون خشک‌کن چرخشی', 'label' => 'شستشوی ملایم ماشینی'],
                    ['spec_value' => 'شستشوی دستی با شوینده ملایم، خشک کردن روی سطح افقی', 'label' => 'شستشوی دستی'],
                ],
            ];
        }
    }

    if ($specKey !== null) {
        return $cache[$specKey] ?? [];
    }

    return $cache;
}


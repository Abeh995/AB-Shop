<?php
/**
 * Storefront presentation data service.
 *
 * Keeps site controllers thin (Rule 7): storefront queries live here so
 * controllers only assemble view data and templates remain pure presentation.
 */

/**
 * Active top-level categories for storefront home grid and category strip.
 *
 * @return array<int, array<string, mixed>>
 */
function getHomeCategories(): array
{
    return db()->query(
        'SELECT id, name, slug, image
           FROM categories
          WHERE is_active = 1 AND parent_id IS NULL
          ORDER BY sort_order ASC'
    )->fetchAll();
}

/**
 * Active featured products with effective stock for the homepage carousel.
 *
 * @return array<int, array<string, mixed>>
 */
function getHomeFeaturedProducts(int $limit = 6): array
{
    $limit = max(2, min(24, $limit));
    $stockSql = effectiveStockSqlFragment('products');

    $stmt = db()->prepare(
        "SELECT *, $stockSql AS effective_stock
           FROM products
          WHERE is_active = 1 AND is_featured = 1
          ORDER BY ($stockSql > 0) DESC, created_at DESC
          LIMIT ?"
    );
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Active newest products with effective stock for the homepage carousel.
 * Deduplicates product groups using is_group_lead (with automatic fallback),
 * slices a configurable recent pool, and optionally randomizes from that pool.
 *
 * @param array<string, mixed>|null $options
 * @return array<int, array<string, mixed>>
 */
function getHomeNewestProducts(int $limit = 6, ?array $options = null): array
{
    $limit = max(2, min(24, $limit));
    $poolSize = (int) ($options['pool_size'] ?? getSetting('home_newest_pool_size', '15'));
    $poolSize = max($limit, min(48, $poolSize));

    $orderMode = (string) ($options['order_mode'] ?? getSetting('home_newest_order_mode', 'random_pool'));
    if (!in_array($orderMode, ['random_pool', 'ordered'], true)) {
        $orderMode = 'random_pool';
    }

    $stockMode = (string) ($options['stock_mode'] ?? getSetting('home_newest_stock_mode', 'prioritize'));
    if (!in_array($stockMode, ['prioritize', 'in_stock_only', 'all'], true)) {
        $stockMode = 'prioritize';
    }

    $stockSql = effectiveStockSqlFragment('products');
    $whereStock = $stockMode === 'in_stock_only' ? "AND ($stockSql) > 0" : '';
    $orderStock = $stockMode === 'prioritize' ? "($stockSql > 0) DESC," : '';

    $stmt = db()->prepare(
        "SELECT *, ($stockSql) AS effective_stock
           FROM products
          WHERE is_active = 1
          {$whereStock}
          ORDER BY {$orderStock} created_at DESC, id DESC
          LIMIT 250"
    );
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $eligible = [];
    $grouped = [];
    foreach ($rows as $row) {
        $gid = (int) ($row['group_id'] ?? 0);
        if ($gid <= 0) {
            $eligible[] = $row;
        } else {
            $grouped[$gid][] = $row;
        }
    }

    foreach ($grouped as $members) {
        $leads = array_values(array_filter($members, fn($m) => (int) ($m['is_group_lead'] ?? 0) === 1));
        if (!empty($leads)) {
            if ($stockMode === 'prioritize') {
                $inStockLeads = array_values(array_filter($leads, fn($m) => (int) ($m['effective_stock'] ?? 0) > 0));
                if (!empty($inStockLeads)) {
                    foreach ($inStockLeads as $l) {
                        $eligible[] = $l;
                    }
                    continue;
                }
                // All explicit leads are out of stock; fall back to best in-stock sibling if available
                $inStockMembers = array_values(array_filter($members, fn($m) => (int) ($m['effective_stock'] ?? 0) > 0));
                if (!empty($inStockMembers)) {
                    $eligible[] = $inStockMembers[0];
                    continue;
                }
            }
            foreach ($leads as $l) {
                $eligible[] = $l;
            }
        } else {
            // No explicit lead set in this group; pick the top member (already sorted by stock/created_at)
            $eligible[] = $members[0];
        }
    }

    usort($eligible, function (array $a, array $b) use ($stockMode): int {
        if ($stockMode === 'prioritize') {
            $aIn = (int) ($a['effective_stock'] ?? 0) > 0 ? 1 : 0;
            $bIn = (int) ($b['effective_stock'] ?? 0) > 0 ? 1 : 0;
            if ($aIn !== $bIn) {
                return $bIn <=> $aIn;
            }
        }
        $cmp = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        return $cmp !== 0 ? $cmp : ((int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0));
    });

    $pool = array_slice($eligible, 0, $poolSize);
    if ($orderMode === 'random_pool' && count($pool) > 1) {
        shuffle($pool);
    }

    return array_slice($pool, 0, $limit);
}

/**
 * Assemble deduplicated real catalog slides for the landing-page hero deck.
 * Prioritizes in-stock featured items, then in-stock newest items, using files on disk only.
 *
 * @param array<int, array<string, mixed>> $featured
 * @param array<int, array<string, mixed>> $newest
 * @return array<int, array<string, mixed>>
 */
function getHomeHeroDeckProducts(array $featured, array $newest, int $limit = 5): array
{
    $limit = max(1, min(6, $limit));
    $candidates = [];
    $seenIds = [];

    foreach (['featured' => $featured, 'newest' => $newest] as $source => $list) {
        foreach ($list as $product) {
            $id = (int) ($product['id'] ?? 0);
            $image = (string) ($product['image'] ?? '');
            if ($id <= 0 || isset($seenIds[$id]) || $image === '') {
                continue;
            }
            if (!is_file(UPLOAD_DIR . $image)) {
                continue;
            }
            $seenIds[$id] = true;
            $product['_hero_source'] = $source;
            $candidates[] = $product;
        }
    }

    // Prioritize in-stock items while preserving featured-before-newest order.
    $inStock = [];
    $outOfStock = [];
    foreach ($candidates as $product) {
        if ((int) ($product['effective_stock'] ?? 0) > 0) {
            $inStock[] = $product;
        } else {
            $outOfStock[] = $product;
        }
    }
    $ordered = array_slice(array_merge($inStock, $outOfStock), 0, $limit);

    $slides = [];
    foreach ($ordered as $product) {
        $media = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, (string) $product['image'], [
            'widths'         => MEDIA_PRODUCT_WIDTHS,
            'sizes'          => '(max-width: 639px) 82vw, (max-width: 1179px) 38vw, 390px',
            'preferredWidth' => 640,
            'maxSrcsetWidth' => 1280,
        ]);
        $price = (float) ($product['price'] ?? 0);
        $finalPrice = effectivePrice($product);
        $discount = $price > 0 ? discountPercent($product) : 0;

        $slides[] = [
            'id'          => (int) $product['id'],
            'name'        => (string) ($product['name'] ?? SITE_NAME),
            'slug'        => (string) ($product['slug'] ?? ''),
            'price'       => $price,
            'final_price' => $finalPrice,
            'discount'    => $discount,
            'is_featured' => ($product['_hero_source'] ?? '') === 'featured',
            'in_stock'    => (int) ($product['effective_stock'] ?? 0) > 0,
            'media'       => $media,
            'alt'         => (string) ($product['name'] ?? SITE_NAME),
        ];
    }

    return $slides;
}

/**
 * Active sibling products belonging to the same product group (other colors/patterns).
 *
 * @return array<int, array<string, mixed>>
 */
function getProductGroupSiblings(int $productId, ?int $groupId, int $limit = 12): array
{
    if ($groupId === null || $groupId <= 0) {
        return [];
    }

    $limit = max(1, min(24, $limit));
    $stockSql = effectiveStockSqlFragment('products');

    $stmt = db()->prepare(
        "SELECT *, ($stockSql) AS effective_stock
           FROM products
          WHERE is_active = 1
            AND group_id = ?
            AND id <> ?
          ORDER BY ($stockSql > 0) DESC, is_group_lead DESC, created_at DESC, id DESC
          LIMIT ?"
    );
    $stmt->bindValue(1, $groupId, PDO::PARAM_INT);
    $stmt->bindValue(2, $productId, PDO::PARAM_INT);
    $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Active related products prioritizing in-stock items, matching category/brand/cuff_height,
 * and optionally excluding same-group siblings while deduplicating other groups.
 *
 * @param array<string, mixed>|null $contextProduct
 * @return array<int, array<string, mixed>>
 */
function getRelatedProducts(int $productId, int $categoryId, int $limit = 6, ?array $contextProduct = null): array
{
    $limit = max(1, min(12, $limit));
    $stockSql = effectiveStockSqlFragment('products');

    if ($contextProduct === null) {
        $ctxStmt = db()->prepare("SELECT group_id, brand_name, cuff_height FROM products WHERE id = ? LIMIT 1");
        $ctxStmt->execute([$productId]);
        $contextProduct = $ctxStmt->fetch() ?: [];
    }

    $groupId = (int) ($contextProduct['group_id'] ?? 0);
    $brandName = trim((string) ($contextProduct['brand_name'] ?? ''));
    $cuffHeight = trim((string) ($contextProduct['cuff_height'] ?? ''));
    $excludeGroup = getSetting('pdp_related_exclude_group', '1') === '1';

    $whereParts = ['is_active = 1', 'id <> ?'];
    $params = [$productId];

    if ($excludeGroup && $groupId > 0) {
        $whereParts[] = '(group_id IS NULL OR group_id <> ?)';
        $params[] = $groupId;
    }

    $orderParts = ["($stockSql > 0) DESC", '(category_id = ?) DESC'];
    $paramsOrder = [$categoryId];

    if ($brandName !== '') {
        $orderParts[] = '(brand_name IS NOT NULL AND TRIM(brand_name) = ?) DESC';
        $paramsOrder[] = $brandName;
    }
    if ($cuffHeight !== '') {
        $orderParts[] = '(cuff_height = ?) DESC';
        $paramsOrder[] = $cuffHeight;
    }
    $orderParts[] = 'is_featured DESC';
    $orderParts[] = 'created_at DESC';

    $whereSql = implode(' AND ', $whereParts);
    $orderSql = implode(', ', $orderParts);

    $stmt = db()->prepare(
        "SELECT *, ($stockSql) AS effective_stock
           FROM products
          WHERE {$whereSql}
          ORDER BY {$orderSql}
          LIMIT 48"
    );

    $bindIdx = 1;
    foreach ($params as $p) {
        $stmt->bindValue($bindIdx++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    foreach ($paramsOrder as $p) {
        $stmt->bindValue($bindIdx++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $candidates = $stmt->fetchAll();

    // Deduplicate by group_id so related products show distinct models
    $result = [];
    $seenGroups = [];
    foreach ($candidates as $row) {
        $gid = (int) ($row['group_id'] ?? 0);
        if ($gid > 0) {
            if (isset($seenGroups[$gid])) {
                continue;
            }
            $seenGroups[$gid] = true;
        }
        $result[] = $row;
        if (count($result) >= $limit) {
            break;
        }
    }

    return $result;
}

/**
 * Shared storefront cart workspace payload used by both SSR /cart and HTML-over-the-Wire AJAX endpoints.
 *
 * Re-validates the active coupon and post-order gift selection against live store state.
 *
 * @return array<string, mixed>
 */
function getStorefrontCartWorkspaceData(): array
{
    $cart = cartDetails();
    $appliedCoupon = $_SESSION['coupon'] ?? null;

    $discount = 0;
    if ($appliedCoupon) {
        $cust = currentCustomer();
        $phone = $cust['phone'] ?? null;
        $check = CouponService::validate($appliedCoupon['code'], $cart['subtotal'], $phone, null, $cart['items'] ?? []);
        if ($check['ok']) {
            $discount = $check['discount'];
        } else {
            unset($_SESSION['coupon']);
            $appliedCoupon = null;
        }
    }

    $cartSubtotal = (int) ($cart['subtotal'] ?? 0);
    $postOrderResult = validatePostOrderSelection($_SESSION['post_order_selection'] ?? [], $cartSubtotal);
    $selectedPostOrderIds = array_column($postOrderResult['lines'], 'gift_item_id');
    $availablePostOrderItems = array_values(array_filter(
        getAvailablePostOrderItems($cartSubtotal),
        static fn($item) => !in_array((int) $item['id'], $selectedPostOrderIds, true)
    ));

    return [
        'cart' => $cart,
        'appliedCoupon' => $appliedCoupon,
        'discount' => $discount,
        'postOrderResult' => $postOrderResult,
        'availablePostOrderItems' => $availablePostOrderItems,
        'storeOrderStatus' => getSetting('store_order_status', 'active'),
        'storePausedMessage' => getSetting('store_paused_message', 'ثبت سفارش موقتاً به دلیل انبارگردانی یا تعطیلات متوقف شده است.'),
        'minOrderAmount' => (int) getSetting('min_order_amount', '0'),
    ];
}

/**
 * Detect whether the current storefront request expects an async JSON/HTML-fragment response.
 */
function isStorefrontAjaxRequest(): bool
{
    return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || !empty($_POST['ajax']);
}

/**
 * Unified progressive-enhancement responder for cart, coupon, and post-order mutations.
 * Returns fresh workspace HTML fragment on XHR without setting session flash; falls back to redirect otherwise.
 */
function respondCartMutation(bool $ok, string $message = '', bool $flashOnRedirect = true, array $extra = []): void
{
    if (isStorefrontAjaxRequest()) {
        $workspace = getStorefrontCartWorkspaceData();
        $lineCount = count($workspace['cart']['items'] ?? []) + count($workspace['cart']['boxes'] ?? []);
        jsonResponse(array_merge([
            'ok' => $ok,
            'message' => $message,
            'cartCount' => cartCount(),
            'cartLineCount' => $lineCount,
            'freeShipping' => getFreeShippingProgress($workspace['cart']),
            'html' => render_site_component('cart_workspace', $workspace),
        ], $extra));
    }

    if ($flashOnRedirect && $message !== '') {
        setFlash($ok ? 'success' : 'error', $message);
    }
    redirect('/cart');
}

/**
 * Normalize Persian/Arabic characters, digits, and whitespace for consistent storefront search matching.
 */
function normalizeSearchText(string $text): string
{
    $normalized = str_replace(
        ['ي', 'ى', 'ك', 'ة', 'أ', 'إ', 'ٱ', 'ؤ', 'ۀ', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
        ['ی', 'ی', 'ک', 'ه', 'ا', 'ا', 'ا', 'و', 'ه', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
        trim(strip_tags($text))
    );
    $normalized = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $normalized) ?? $normalized;
    $normalized = str_replace("\u{200C}", ' ', $normalized);
    $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
    return mb_strtolower(trim($normalized));
}

/**
 * SQL expression normalizing Arabic yeh/kaf to Persian yeh/kaf on a text column.
 */
function buildNormalizedSqlExpr(string $column): string
{
    return "REPLACE(REPLACE(REPLACE(LOWER(COALESCE($column, '')), 'ي', 'ی'), 'ى', 'ی'), 'ك', 'ک')";
}

/**
 * Build shared SQL WHERE clauses, parameters, and relevance ordering for storefront search queries.
 *
 * @return array{whereSql: string, params: array<int, string>, relevanceOrderSql: string, relevanceParams: array<int, string>}
 */
function buildStorefrontSearchQueryClause(
    string $normalizedQuery,
    bool $scopeName = true,
    bool $scopeDesc = true,
    bool $includeCategory = true,
    bool $includeTags = true
): array {
    if ($normalizedQuery === '') {
        return [
            'whereSql' => '1=1',
            'params' => [],
            'relevanceOrderSql' => 'p.is_featured DESC, p.created_at DESC',
            'relevanceParams' => [],
        ];
    }

    if (!$scopeName && !$scopeDesc) {
        $scopeName = true;
    }

    $tokens = array_values(array_filter(explode(' ', $normalizedQuery), static fn($t) => mb_strlen($t) >= 1));
    $tokens = array_slice($tokens, 0, 5);
    $nameExpr = buildNormalizedSqlExpr('p.name');
    $descExpr = buildNormalizedSqlExpr('p.description');
    $catExpr = buildNormalizedSqlExpr('c_match.name');
    $tagExpr = buildNormalizedSqlExpr('t_match.name');

    $tokenGroups = [];
    $params = [];
    foreach ($tokens as $token) {
        $escapedToken = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token);
        $like = '%' . $escapedToken . '%';
        $orParts = [];
        if ($scopeName) {
            $orParts[] = "$nameExpr LIKE ?";
            $params[] = $like;
        }
        if ($scopeDesc) {
            $orParts[] = "$descExpr LIKE ?";
            $params[] = $like;
        }
        if ($includeCategory) {
            $orParts[] = "EXISTS (SELECT 1 FROM categories c_match WHERE c_match.id = p.category_id AND c_match.is_active = 1 AND $catExpr LIKE ?)";
            $params[] = $like;
        }
        if ($includeTags) {
            $orParts[] = "EXISTS (SELECT 1 FROM product_tags pt_match JOIN tags t_match ON t_match.id = pt_match.tag_id WHERE pt_match.product_id = p.id AND $tagExpr LIKE ?)";
            $params[] = $like;
        }
        $tokenGroups[] = '(' . implode(' OR ', $orParts) . ')';
    }

    $escapedPhrase = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $normalizedQuery);
    $phraseLike = '%' . $escapedPhrase . '%';
    $prefixLike = $escapedPhrase . '%';
    $relevanceOrderSql = "($nameExpr LIKE ?) DESC, ($nameExpr LIKE ?) DESC, p.is_featured DESC, p.created_at DESC";
    $relevanceParams = [$prefixLike, $phraseLike];

    return [
        'whereSql' => '(' . implode(' AND ', $tokenGroups) . ')',
        'params' => $params,
        'relevanceOrderSql' => $relevanceOrderSql,
        'relevanceParams' => $relevanceParams,
    ];
}

/**
 * Discovery data for the Search Hub zero-query state (categories, popular tags, featured & discounted items).
 *
 * @return array<string, mixed>
 */
function getSearchHubDiscoveryData(): array
{
    $pdo = db();
    $categories = $pdo->query(
        'SELECT c.id, c.name, c.slug, c.image, COUNT(p.id) AS product_count
           FROM categories c
           LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1
          WHERE c.is_active = 1 AND c.parent_id IS NULL
          GROUP BY c.id, c.name, c.slug, c.image
          ORDER BY (COUNT(p.id) > 0) DESC, c.sort_order ASC, c.name ASC'
    )->fetchAll();

    $tags = $pdo->query(
        'SELECT t.id, t.name, t.slug, COUNT(p.id) AS product_count
           FROM tags t
           JOIN product_tags pt ON pt.tag_id = t.id
           JOIN products p ON p.id = pt.product_id AND p.is_active = 1
          GROUP BY t.id, t.name, t.slug
          ORDER BY product_count DESC, t.name ASC
          LIMIT 12'
    )->fetchAll();

    $stockSql = effectiveStockSqlFragment('p');
    $discountedProducts = $pdo->query(
        "SELECT p.*, $stockSql AS effective_stock
           FROM products p
          WHERE p.is_active = 1
            AND p.discount_price IS NOT NULL
            AND p.discount_price > 0
            AND p.discount_price < p.price
          ORDER BY ($stockSql > 0) DESC, p.is_featured DESC, p.created_at DESC
          LIMIT 6"
    )->fetchAll();

    $featuredProducts = getHomeFeaturedProducts(6);
    $showcaseProducts = !empty($discountedProducts) ? $discountedProducts : $featuredProducts;
    $fillPools = [$featuredProducts, getHomeNewestProducts(6)];
    foreach ($fillPools as $pool) {
        if (count($showcaseProducts) >= 4 || empty($pool)) {
            continue;
        }
        $seenIds = array_column($showcaseProducts, 'id');
        foreach ($pool as $fp) {
            if (!in_array($fp['id'], $seenIds, true)) {
                $showcaseProducts[] = $fp;
                $seenIds[] = $fp['id'];
            }
            if (count($showcaseProducts) >= 6) {
                break;
            }
        }
    }

    $boundsRow = $pdo->query(
        'SELECT MIN(COALESCE(NULLIF(discount_price, 0), price)) AS min_price,
                MAX(COALESCE(NULLIF(discount_price, 0), price)) AS max_price
           FROM products
          WHERE is_active = 1'
    )->fetch();

    return [
        'categories' => $categories,
        'tags' => $tags,
        'showcaseProducts' => $showcaseProducts,
        'showcaseTitle' => !empty($discountedProducts) ? 'پیشنهادهای تخفیف‌دار و ویژه' : 'محصولات ویژه فروشگاه',
        'priceBounds' => [
            'min' => (int) ($boundsRow['min_price'] ?? 0),
            'max' => (int) ($boundsRow['max_price'] ?? 0),
        ],
    ];
}

/**
 * Parse price filter input safely from Persian or English digits.
 */
function parseSearchPriceInput(mixed $raw): ?int
{
    if ($raw === null || $raw === '') {
        return null;
    }
    $clean = preg_replace('/[^0-9]/', '', normalizeSearchText((string) $raw));
    if ($clean === '' || $clean === null) {
        return null;
    }
    return max(0, (int) $clean);
}

/**
 * Execute storefront catalog search with faceted filters, sorting, pagination, and zero-result recovery.
 *
 * @param array<string, mixed> $rawParams
 * @return array<string, mixed>
 */
function searchStorefrontCatalog(array $rawParams, int $perPage = 12): array
{
    $query = mb_substr(strip_tags(trim((string) ($rawParams['q'] ?? ''))), 0, 80);
    $normalizedQuery = normalizeSearchText($query);

    $catParam = trim((string) ($rawParams['category'] ?? ''));
    $selectedCategory = null;
    $categoryIds = [];
    if ($catParam !== '') {
        if (ctype_digit($catParam)) {
            $catStmt = db()->prepare('SELECT id, name, slug FROM categories WHERE id = ? AND is_active = 1 LIMIT 1');
            $catStmt->execute([(int) $catParam]);
        } else {
            $catStmt = db()->prepare('SELECT id, name, slug FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1');
            $catStmt->execute([$catParam]);
        }
        $selectedCategory = $catStmt->fetch() ?: null;
        if ($selectedCategory) {
            $categoryIds = getCategoryAndChildIds((int) $selectedCategory['id']);
        }
    }

    $tagParam = trim((string) ($rawParams['tag'] ?? ''));
    $selectedTag = null;
    if ($tagParam !== '') {
        $tagStmt = db()->prepare('SELECT id, name, slug FROM tags WHERE slug = ? LIMIT 1');
        $tagStmt->execute([$tagParam]);
        $selectedTag = $tagStmt->fetch() ?: null;
    }

    $selectedBrand = mb_substr(strip_tags(trim((string) ($rawParams['brand'] ?? ''))), 0, 120);

    $onlyAvailable = !empty($rawParams['available']);
    $onlyDiscount = !empty($rawParams['discount']);
    $minPrice = parseSearchPriceInput($rawParams['min_price'] ?? null);
    $maxPrice = parseSearchPriceInput($rawParams['max_price'] ?? null);
    if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
        [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
    }

    $allowedSorts = ['relevance', 'newest', 'price_asc', 'price_desc'];
    $rawSort = trim((string) ($rawParams['sort'] ?? ''));
    $defaultSort = $normalizedQuery !== '' ? 'relevance' : 'newest';
    $sort = in_array($rawSort, $allowedSorts, true) ? $rawSort : $defaultSort;
    $page = max(1, (int) ($rawParams['page'] ?? 1));

    $hasSearchCriteria = ($normalizedQuery !== '')
        || ($selectedCategory !== null)
        || ($selectedTag !== null)
        || ($selectedBrand !== '')
        || $onlyAvailable
        || $onlyDiscount
        || ($minPrice !== null)
        || ($maxPrice !== null)
        || ($rawSort !== '');

    $filterParams = [];
    if ($query !== '') {
        $filterParams['q'] = $query;
    }
    if ($selectedCategory) {
        $filterParams['category'] = $selectedCategory['slug'];
    }
    if ($selectedTag) {
        $filterParams['tag'] = $selectedTag['slug'];
    }
    if ($selectedBrand !== '') {
        $filterParams['brand'] = $selectedBrand;
    }
    if ($onlyAvailable) {
        $filterParams['available'] = '1';
    }
    if ($onlyDiscount) {
        $filterParams['discount'] = '1';
    }
    if ($minPrice !== null) {
        $filterParams['min_price'] = (string) $minPrice;
    }
    if ($maxPrice !== null) {
        $filterParams['max_price'] = (string) $maxPrice;
    }
    if ($rawSort !== '' && in_array($rawSort, $allowedSorts, true)) {
        $filterParams['sort'] = $sort;
    }

    $products = [];
    $total = 0;
    $totalPages = 1;
    $recoveryProducts = [];

    if ($hasSearchCriteria) {
        $stockSql = effectiveStockSqlFragment('p');
        $effectivePriceSql = 'COALESCE(NULLIF(p.discount_price, 0), p.price)';
        $scopeName = getSetting('search_scope_name', '1') === '1';
        $scopeDesc = getSetting('search_scope_description', '1') === '1';

        $clauseData = buildStorefrontSearchQueryClause($normalizedQuery, $scopeName, $scopeDesc, true, true);
        $whereParts = ['p.is_active = 1'];
        $params = [];

        if ($normalizedQuery !== '') {
            $whereParts[] = $clauseData['whereSql'];
            $params = array_merge($params, $clauseData['params']);
        }
        if (!empty($categoryIds)) {
            $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
            $whereParts[] = "p.category_id IN ($placeholders)";
            foreach ($categoryIds as $cid) {
                $params[] = (int) $cid;
            }
        }
        if ($selectedTag) {
            $whereParts[] = 'EXISTS (SELECT 1 FROM product_tags pt_f WHERE pt_f.product_id = p.id AND pt_f.tag_id = ?)';
            $params[] = (int) $selectedTag['id'];
        }
        if ($selectedBrand !== '') {
            $whereParts[] = 'TRIM(p.brand_name) = ?';
            $params[] = $selectedBrand;
        }
        if ($onlyAvailable) {
            $whereParts[] = "$stockSql > 0";
        }
        if ($onlyDiscount) {
            $whereParts[] = 'p.discount_price IS NOT NULL AND p.discount_price > 0 AND p.discount_price < p.price';
        }
        if ($minPrice !== null) {
            $whereParts[] = "$effectivePriceSql >= ?";
            $params[] = $minPrice;
        }
        if ($maxPrice !== null) {
            $whereParts[] = "$effectivePriceSql <= ?";
            $params[] = $maxPrice;
        }

        $whereSql = implode(' AND ', $whereParts);
        $countStmt = db()->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $orderSql = match ($sort) {
            'price_asc' => "$effectivePriceSql ASC, ($stockSql > 0) DESC, p.created_at DESC",
            'price_desc' => "$effectivePriceSql DESC, ($stockSql > 0) DESC, p.created_at DESC",
            'newest' => "($stockSql > 0) DESC, p.created_at DESC",
            default => "($stockSql > 0) DESC, " . $clauseData['relevanceOrderSql'],
        };
        $selectParams = $sort === 'relevance'
            ? array_merge($params, $clauseData['relevanceParams'])
            : $params;

        $offset = ($page - 1) * $perPage;
        $stmt = db()->prepare(
            "SELECT p.*, $stockSql AS effective_stock
               FROM products p
              WHERE $whereSql
              ORDER BY $orderSql
              LIMIT $perPage OFFSET $offset"
        );
        $stmt->execute($selectParams);
        $products = $stmt->fetchAll();

        if ($total === 0) {
            $recoveryProducts = getHomeFeaturedProducts(4);
            if (count($recoveryProducts) < 4) {
                $newestFallback = getHomeNewestProducts(4);
                $seenRecoveryIds = array_column($recoveryProducts, 'id');
                foreach ($newestFallback as $nf) {
                    if (!in_array($nf['id'], $seenRecoveryIds, true)) {
                        $recoveryProducts[] = $nf;
                        $seenRecoveryIds[] = $nf['id'];
                    }
                    if (count($recoveryProducts) >= 4) {
                        break;
                    }
                }
            }
        }
    }

    return [
        'query' => $query,
        'normalizedQuery' => $normalizedQuery,
        'selectedCategory' => $selectedCategory,
        'selectedTag' => $selectedTag,
        'selectedBrand' => $selectedBrand,
        'onlyAvailable' => $onlyAvailable,
        'onlyDiscount' => $onlyDiscount,
        'minPrice' => $minPrice,
        'maxPrice' => $maxPrice,
        'sort' => $sort,
        'page' => $page,
        'totalPages' => $totalPages,
        'total' => $total,
        'products' => $products,
        'recoveryProducts' => $recoveryProducts,
        'hasSearchCriteria' => $hasSearchCriteria,
        'filterParams' => $filterParams,
    ];
}

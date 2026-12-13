<?php
/**
 * Shopping cart logic — has two modes:
 *
 * 1) Guest (not logged in): stored in $_SESSION['cart'], exactly as before.
 *    Price is always read live from the database; there is no price
 *    guarantee (a guest cart has no multi-day persistent identity).
 *
 * 2) Logged-in customer: stored in the `cart_items` database table and
 *    persists across devices/sessions. Each item has a `locked_unit_price`:
 *    the price recorded at the moment it was added to the cart. For up to
 *    `price_guarantee_days` days (default 7, configurable in the admin
 *    panel) from the oldest item currently in the cart, that locked price
 *    is used; after that window, the live price takes over. If the cart
 *    becomes completely empty and a new item is added later, this
 *    guarantee's clock restarts (since MIN(added_at) is recomputed).
 *
 * The cartAdd/cartUpdateQty/cartRemove/cartClear/cartCount/cartDetails
 * functions present the same interface in both modes; controllers and views
 * don't need to know whether the customer is a guest or logged in.
 */

function cartKey(int $productId, ?int $variantId): string
{
    return $productId . '-' . ($variantId ?? 0);
}

function cartGetItemQty(int $productId, ?int $variantId): int
{
    $variantIdNorm = $variantId ?? 0;
    if (isCustomerLoggedIn()) {
        $stmt = db()->prepare("SELECT quantity FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?");
        $stmt->execute([(int) $_SESSION['customer_id'], $productId, $variantIdNorm]);
        return max(0, (int) $stmt->fetchColumn());
    }

    $key = cartKey($productId, $variantId);
    return max(0, (int) ($_SESSION['cart'][$key]['qty'] ?? 0));
}

function cartAdd(int $productId, ?int $variantId, int $qty): void
{
    if ($qty < 1) $qty = 1;
    $variantIdNorm = $variantId ?? 0;

    if (isCustomerLoggedIn()) {
        $customerId = (int) $_SESSION['customer_id'];
        $unitPrice = getLiveUnitPrice($productId, $variantId ?: null);

        $stmt = db()->prepare("SELECT id, quantity FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?");
        $stmt->execute([$customerId, $productId, $variantIdNorm]);
        $existing = $stmt->fetch();

        if ($existing) {
            db()->prepare("UPDATE cart_items SET quantity = quantity + ? WHERE id = ?")
                ->execute([$qty, $existing['id']]);
        } else {
            db()->prepare("INSERT INTO cart_items (customer_id, product_id, variant_id, quantity, locked_unit_price) VALUES (?,?,?,?,?)")
                ->execute([$customerId, $productId, $variantIdNorm, $qty, $unitPrice]);
        }
        return;
    }

    // ---------- Guest: session ----------
    $key = cartKey($productId, $variantId);
    if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

    if (isset($_SESSION['cart'][$key])) {
        $_SESSION['cart'][$key]['qty'] += $qty;
    } else {
        $_SESSION['cart'][$key] = [
            'product_id' => $productId,
            'variant_id' => $variantId,
            'qty' => $qty,
        ];
    }
}

function cartUpdateQty(string $key, int $qty): void
{
    [$productId, $variantId] = array_pad(array_map('intval', explode('-', $key)), 2, 0);

    if (isCustomerLoggedIn()) {
        $customerId = (int) $_SESSION['customer_id'];
        if ($qty < 1) {
            db()->prepare("DELETE FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?")
                ->execute([$customerId, $productId, $variantId]);
        } else {
            db()->prepare("UPDATE cart_items SET quantity = ? WHERE customer_id = ? AND product_id = ? AND variant_id = ?")
                ->execute([$qty, $customerId, $productId, $variantId]);
        }
        return;
    }

    if (!isset($_SESSION['cart'][$key])) return;
    if ($qty < 1) {
        unset($_SESSION['cart'][$key]);
    } else {
        $_SESSION['cart'][$key]['qty'] = $qty;
    }
}

function cartRemove(string $key): void
{
    if (isCustomerLoggedIn()) {
        [$productId, $variantId] = array_map('intval', explode('-', $key));
        db()->prepare("DELETE FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?")
            ->execute([(int) $_SESSION['customer_id'], $productId, $variantId]);
        return;
    }

    unset($_SESSION['cart'][$key]);
}

function cartClear(): void
{
    if (isCustomerLoggedIn()) {
        db()->prepare("DELETE FROM cart_items WHERE customer_id = ?")->execute([(int) $_SESSION['customer_id']]);
    }
    $_SESSION['cart'] = [];
    unset($_SESSION['post_order_selection']);
}

function cartCount(): int
{
    $baseCount = 0;
    if (isCustomerLoggedIn()) {
        $stmt = db()->prepare("SELECT COALESCE(SUM(quantity),0) FROM cart_items WHERE customer_id = ?");
        $stmt->execute([(int) $_SESSION['customer_id']]);
        $baseCount = (int) $stmt->fetchColumn();
    } else {
        foreach ($_SESSION['cart'] ?? [] as $item) {
            $baseCount += (int) ($item['qty'] ?? 0);
        }
    }

    if ($baseCount <= 0) {
        unset($_SESSION['post_order_selection']);
        return 0;
    }

    $postOrderCount = 0;
    if (!empty($_SESSION['post_order_selection']) && is_array($_SESSION['post_order_selection'])) {
        foreach ($_SESSION['post_order_selection'] as $qty) {
            $q = (int) $qty;
            if ($q > 0) {
                $postOrderCount += $q;
            }
        }
    }

    return $baseCount + $postOrderCount;
}

/**
 * A product/variant's current live price, read straight from the database
 * (no caching or price lock).
 */
function getLiveUnitPrice(int $productId, ?int $variantId): float
{
    $stmt = db()->prepare("SELECT price, discount_price FROM products WHERE id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product) return 0;

    $price = effectivePrice($product);

    if ($variantId) {
        $vstmt = db()->prepare("SELECT price_override FROM product_variants WHERE id = ? AND product_id = ?");
        $vstmt->execute([$variantId, $productId]);
        $variant = $vstmt->fetch();
        if ($variant && $variant['price_override'] !== null) {
            $price = (float) $variant['price_override'];
        }
    }

    return $price;
}

/**
 * Read the cart together with complete, up-to-date details.
 * Stock is always read live from the DB. For a logged-in customer, price
 * may be "locked" (within the price-guarantee window); for a guest it is
 * always live.
 *
 * Extra output key 'price_guarantee': price-guarantee status info to show
 * the customer (only meaningful for a logged-in customer; always null for
 * a guest).
 */
function cartDetails(): array
{
    if (isCustomerLoggedIn()) {
        return cartDetailsForCustomer((int) $_SESSION['customer_id']);
    }
    return cartDetailsForGuest();
}

function cartGetLiveStock(int $productId, ?int $variantId): ?int
{
    $stmt = db()->prepare("SELECT stock, is_active FROM products WHERE id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product || !$product['is_active']) {
        return null;
    }

    if ($variantId !== null && $variantId > 0) {
        $vstmt = db()->prepare("SELECT stock FROM product_variants WHERE id = ? AND product_id = ?");
        $vstmt->execute([$variantId, $productId]);
        $variantStock = $vstmt->fetchColumn();
        if ($variantStock === false) {
            return null;
        }
        return max(0, (int) $variantStock);
    }

    return max(0, (int) $product['stock']);
}

function cartDetailsForGuest(): array
{
    $items = [];
    $subtotal = 0;

    foreach ($_SESSION['cart'] ?? [] as $key => $entry) {
        $stmt = db()->prepare("SELECT id, category_id, name, slug, price, discount_price, cost_price, stock, image, is_active FROM products WHERE id = ?");
        $stmt->execute([$entry['product_id']]);
        $product = $stmt->fetch();
        if (!$product || !$product['is_active']) continue;

        $variant = null;
        $availableStock = (int) $product['stock'];
        $unitPrice = effectivePrice($product);
        $stockIssue = null;

        if (!empty($entry['variant_id'])) {
            $vstmt = db()->prepare("SELECT id, size, color, stock, price_override, cost_price FROM product_variants WHERE id = ? AND product_id = ?");
            $vstmt->execute([$entry['variant_id'], $product['id']]);
            $variant = $vstmt->fetch() ?: null;
            if (!$variant) {
                $availableStock = 0;
                $stockIssue = 'unavailable_variant';
            } else {
                $availableStock = (int) $variant['stock'];
                if ($variant['price_override'] !== null) {
                    $unitPrice = (float) $variant['price_override'];
                }
            }
        }

        $requestedQty = max(0, (int) ($entry['qty'] ?? 0));
        if ($requestedQty < 1) continue;

        if ($stockIssue === null) {
            if ($availableStock <= 0) {
                $stockIssue = 'out_of_stock';
            } elseif ($requestedQty > $availableStock) {
                $stockIssue = 'insufficient_stock';
            }
        }

        $qty = $requestedQty;
        $lineTotal = $unitPrice * $qty;
        $subtotal += $lineTotal;

        $items[] = [
            'key' => $key, 'product' => $product, 'variant' => $variant,
            'qty' => $qty, 'requested_qty' => $requestedQty,
            'unit_price' => $unitPrice, 'line_total' => $lineTotal,
            'stock' => max(0, $availableStock), 'available_stock' => max(0, $availableStock),
            'stock_issue' => $stockIssue, 'price_locked' => false,
        ];
    }

    return ['items' => $items, 'subtotal' => $subtotal, 'price_guarantee' => null];
}

function cartDetailsForCustomer(int $customerId): array
{
    $rows = db()->prepare("SELECT * FROM cart_items WHERE customer_id = ? ORDER BY added_at ASC");
    $rows->execute([$customerId]);
    $rows = $rows->fetchAll();

    $items = [];
    $subtotal = 0;

    if (empty($rows)) {
        return ['items' => [], 'subtotal' => 0, 'price_guarantee' => null];
    }

    // ---------- Compute the price-guarantee status based on the oldest item currently in the cart ----------
    $guaranteeEnabled = getSetting('price_guarantee_enabled', '1') === '1';
    $guaranteeDays = max(0, (int) getSetting('price_guarantee_days', '7'));
    $cartStartedAt = $rows[0]['added_at']; // Since ORDER BY added_at ASC, the first row is the oldest
    $ageInSeconds = time() - strtotime($cartStartedAt);
    $ageInDays = $ageInSeconds / 86400;
    $withinGuarantee = $guaranteeEnabled && $guaranteeDays > 0 && $ageInDays < $guaranteeDays;
    $expiresAt = date('Y-m-d H:i:s', strtotime($cartStartedAt) + $guaranteeDays * 86400);

    foreach ($rows as $row) {
        $stmt = db()->prepare("SELECT id, category_id, name, slug, price, discount_price, cost_price, stock, image, is_active FROM products WHERE id = ?");
        $stmt->execute([$row['product_id']]);
        $product = $stmt->fetch();
        if (!$product || !$product['is_active']) continue;

        $variant = null;
        $availableStock = (int) $product['stock'];
        $liveUnitPrice = effectivePrice($product);
        $stockIssue = null;

        if ((int) $row['variant_id'] > 0) {
            $vstmt = db()->prepare("SELECT id, size, color, stock, price_override, cost_price FROM product_variants WHERE id = ? AND product_id = ?");
            $vstmt->execute([$row['variant_id'], $product['id']]);
            $variant = $vstmt->fetch() ?: null;
            if (!$variant) {
                $availableStock = 0;
                $stockIssue = 'unavailable_variant';
            } else {
                $availableStock = (int) $variant['stock'];
                if ($variant['price_override'] !== null) {
                    $liveUnitPrice = (float) $variant['price_override'];
                }
            }
        }

        $requestedQty = max(0, (int) $row['quantity']);
        if ($requestedQty < 1) continue;

        if ($stockIssue === null) {
            if ($availableStock <= 0) {
                $stockIssue = 'out_of_stock';
            } elseif ($requestedQty > $availableStock) {
                $stockIssue = 'insufficient_stock';
            }
        }

        $qty = $requestedQty;
        $unitPrice = $withinGuarantee ? (float) $row['locked_unit_price'] : $liveUnitPrice;
        $lineTotal = $unitPrice * $qty;
        $subtotal += $lineTotal;

        $items[] = [
            'key' => cartKey($row['product_id'], $row['variant_id'] ?: null),
            'product' => $product, 'variant' => $variant,
            'qty' => $qty, 'requested_qty' => $requestedQty,
            'unit_price' => $unitPrice, 'line_total' => $lineTotal,
            'stock' => max(0, $availableStock), 'available_stock' => max(0, $availableStock),
            'stock_issue' => $stockIssue,
            'price_locked' => $withinGuarantee,
            'live_unit_price' => $liveUnitPrice,
        ];
    }

    return [
        'items' => $items,
        'subtotal' => $subtotal,
        'price_guarantee' => [
            'active' => $withinGuarantee,
            'enabled' => $guaranteeEnabled,
            'started_at' => $cartStartedAt,
            'expires_at' => $expiresAt,
            'days' => $guaranteeDays,
        ],
    ];
}

/**
 * After a successful login/signup, moves any item the customer added to
 * their session cart before logging in (as a guest) into their permanent
 * account cart, so nothing is lost. These items' price is locked at the
 * moment of the transfer (since they're just entering the permanent cart).
 */
function mergeGuestCartIntoCustomerCart(int $customerId): void
{
    if (empty($_SESSION['cart'])) return;

    foreach ($_SESSION['cart'] as $entry) {
        $productId = (int) ($entry['product_id'] ?? 0);
        $variantId = !empty($entry['variant_id']) ? (int) $entry['variant_id'] : null;
        $variantIdNorm = $variantId ?? 0;
        $guestQty = max(1, (int) ($entry['qty'] ?? 1));

        $liveStock = cartGetLiveStock($productId, $variantId);
        if ($liveStock === null || $liveStock < 1) {
            continue;
        }

        $unitPrice = getLiveUnitPrice($productId, $variantId);

        $stmt = db()->prepare("SELECT id, quantity FROM cart_items WHERE customer_id = ? AND product_id = ? AND variant_id = ?");
        $stmt->execute([$customerId, $productId, $variantIdNorm]);
        $existing = $stmt->fetch();

        if ($existing) {
            $mergedQty = min($liveStock, (int) $existing['quantity'] + $guestQty);
            db()->prepare("UPDATE cart_items SET quantity = ? WHERE id = ?")
                ->execute([$mergedQty, $existing['id']]);
        } else {
            $clampedQty = min($liveStock, $guestQty);
            db()->prepare("INSERT INTO cart_items (customer_id, product_id, variant_id, quantity, locked_unit_price) VALUES (?,?,?,?,?)")
                ->execute([$customerId, $productId, $variantIdNorm, $clampedQty, $unitPrice]);
        }
    }

    $_SESSION['cart'] = [];
}

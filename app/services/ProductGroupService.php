<?php
/**
 * Product Group Service
 * Manages internal product family/colorway groups (product_groups) and lead flags.
 *
 * Groups allow separate product rows (e.g. different colors or patterns of the same
 * sock model) to be linked in the admin panel so storefront carousels and related
 * product blocks can deduplicate or display sibling variants cleanly.
 */

/**
 * List all product groups with member counts and a preview image.
 *
 * @return array<int, array<string, mixed>>
 */
function getAllProductGroups(string $search = ''): array
{
    $stockSql = effectiveStockSqlFragment('p');
    $whereSql = '';
    $params = [];

    $trimmed = trim($search);
    if ($trimmed !== '') {
        $whereSql = 'WHERE g.name LIKE ?';
        $params[] = '%' . $trimmed . '%';
    }

    $sql = "
        SELECT g.*,
               COUNT(p.id) AS member_count,
               SUM(CASE WHEN p.is_group_lead = 1 THEN 1 ELSE 0 END) AS lead_count,
               SUM(CASE WHEN p.is_active = 1 THEN 1 ELSE 0 END) AS active_count,
               SUM(CASE WHEN p.is_active = 1 AND ($stockSql) > 0 THEN 1 ELSE 0 END) AS in_stock_count,
               (
                   SELECT p2.image
                     FROM products p2
                    WHERE p2.group_id = g.id
                      AND p2.image IS NOT NULL
                      AND p2.image != ''
                    ORDER BY p2.is_group_lead DESC, p2.is_active DESC, p2.created_at DESC
                    LIMIT 1
               ) AS preview_image
          FROM product_groups g
          LEFT JOIN products p ON p.group_id = g.id
          {$whereSql}
         GROUP BY g.id
         ORDER BY g.updated_at DESC, g.id DESC
    ";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Fetch all members of a given product group with effective stock.
 *
 * @return array<int, array<string, mixed>>
 */
function getProductGroupMembers(int $groupId): array
{
    if ($groupId <= 0) {
        return [];
    }

    $stockSql = effectiveStockSqlFragment('p');
    $stmt = db()->prepare("
        SELECT p.id, p.name, p.slug, p.sku, p.image, p.price, p.discount_price,
               p.is_active, p.is_group_lead, p.group_id, p.created_at,
               c.name AS category_name,
               ($stockSql) AS effective_stock
          FROM products p
          LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.group_id = ?
         ORDER BY p.is_group_lead DESC, (effective_stock > 0) DESC, p.created_at DESC, p.id DESC
    ");
    $stmt->execute([$groupId]);
    return $stmt->fetchAll();
}

/**
 * Fetch a single product group and its members.
 *
 * @return array<string, mixed>|null
 */
function getProductGroupById(int $groupId): ?array
{
    if ($groupId <= 0) {
        return null;
    }

    $stmt = db()->prepare("SELECT * FROM product_groups WHERE id = ?");
    $stmt->execute([$groupId]);
    $group = $stmt->fetch();
    if (!$group) {
        return null;
    }

    $group['members'] = getProductGroupMembers($groupId);
    return $group;
}

/**
 * Create a new product group (or return existing id if exact name matches).
 *
 * @return array{ok: bool, group_id: int, error: string}
 */
function createProductGroup(string $name): array
{
    $clean = trim($name);
    if ($clean === '') {
        return ['ok' => false, 'group_id' => 0, 'error' => 'نام گروه محصول نمی‌تواند خالی باشد.'];
    }
    if (mb_strlen($clean) > 180) {
        $clean = mb_substr($clean, 0, 180);
    }

    $pdo = db();
    $existing = $pdo->prepare("SELECT id FROM product_groups WHERE name = ? LIMIT 1");
    $existing->execute([$clean]);
    $existingId = (int) $existing->fetchColumn();
    if ($existingId > 0) {
        return ['ok' => true, 'group_id' => $existingId, 'error' => ''];
    }

    $stmt = $pdo->prepare("INSERT INTO product_groups (name) VALUES (?)");
    $stmt->execute([$clean]);

    return ['ok' => true, 'group_id' => (int) $pdo->lastInsertId(), 'error' => ''];
}

/**
 * Rename an existing product group.
 *
 * @return array{ok: bool, error: string}
 */
function renameProductGroup(int $groupId, string $name): array
{
    $clean = trim($name);
    if ($groupId <= 0) {
        return ['ok' => false, 'error' => 'شناسه گروه معتبر نیست.'];
    }
    if ($clean === '') {
        return ['ok' => false, 'error' => 'نام گروه نمی‌تواند خالی باشد.'];
    }
    if (mb_strlen($clean) > 180) {
        $clean = mb_substr($clean, 0, 180);
    }

    $stmt = db()->prepare("UPDATE product_groups SET name = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$clean, $groupId]);

    return ['ok' => true, 'error' => ''];
}

/**
 * Delete a product group and detach all member products safely.
 *
 * @return array{ok: bool, error: string}
 */
function deleteProductGroup(int $groupId): array
{
    if ($groupId <= 0) {
        return ['ok' => false, 'error' => 'شناسه گروه معتبر نیست.'];
    }

    $pdo = db();
    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare("UPDATE products SET group_id = NULL, is_group_lead = 0 WHERE group_id = ?")
            ->execute([$groupId]);
        $pdo->prepare("DELETE FROM product_groups WHERE id = ?")
            ->execute([$groupId]);

        if ($startedTx) {
            $pdo->commit();
        }
        return ['ok' => true, 'error' => ''];
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'خطا در حذف گروه محصول.'];
    }
}

/**
 * Assign or unassign a product to a group.
 *
 * @return array{ok: bool, error: string}
 */
function assignProductToGroup(int $productId, ?int $groupId, ?bool $isLead = null): array
{
    if ($productId <= 0) {
        return ['ok' => false, 'error' => 'شناسه محصول معتبر نیست.'];
    }

    $pdo = db();
    if ($groupId === null || $groupId <= 0) {
        $pdo->prepare("UPDATE products SET group_id = NULL, is_group_lead = 0 WHERE id = ?")
            ->execute([$productId]);
        return ['ok' => true, 'error' => ''];
    }

    $chk = $pdo->prepare("SELECT id FROM product_groups WHERE id = ?");
    $chk->execute([$groupId]);
    if (!$chk->fetchColumn()) {
        return ['ok' => false, 'error' => 'گروه انتخاب‌شده یافت نشد.'];
    }

    if ($isLead !== null) {
        $pdo->prepare("UPDATE products SET group_id = ?, is_group_lead = ? WHERE id = ?")
            ->execute([$groupId, $isLead ? 1 : 0, $productId]);
    } else {
        $pdo->prepare("UPDATE products SET group_id = ? WHERE id = ?")
            ->execute([$groupId, $productId]);
    }

    $pdo->prepare("UPDATE product_groups SET updated_at = NOW() WHERE id = ?")->execute([$groupId]);

    return ['ok' => true, 'error' => ''];
}

/**
 * Toggle lead status (is_group_lead) for a product within its group.
 *
 * @return array{ok: bool, error: string}
 */
function setProductGroupLead(int $productId, bool $isLead): array
{
    if ($productId <= 0) {
        return ['ok' => false, 'error' => 'شناسه محصول معتبر نیست.'];
    }

    $pdo = db();
    $stmt = $pdo->prepare("SELECT group_id FROM products WHERE id = ?");
    $stmt->execute([$productId]);
    $groupId = (int) $stmt->fetchColumn();
    if ($groupId <= 0) {
        return ['ok' => false, 'error' => 'این محصول عضو هیچ گروهی نیست.'];
    }

    $pdo->prepare("UPDATE products SET is_group_lead = ? WHERE id = ?")
        ->execute([$isLead ? 1 : 0, $productId]);
    $pdo->prepare("UPDATE product_groups SET updated_at = NOW() WHERE id = ?")
        ->execute([$groupId]);

    return ['ok' => true, 'error' => ''];
}

/**
 * Search products for adding into a group (excluding products already in the target group).
 *
 * @return array<int, array<string, mixed>>
 */
function searchProductsForGroupAssignment(string $query = '', int $excludeGroupId = 0, int $limit = 20): array
{
    $limit = max(1, min(50, $limit));
    $stockSql = effectiveStockSqlFragment('p');
    $where = [];
    $params = [];

    if ($excludeGroupId > 0) {
        $where[] = '(p.group_id IS NULL OR p.group_id <> ?)';
        $params[] = $excludeGroupId;
    }

    $trimmed = trim($query);
    if ($trimmed !== '') {
        $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.brand_name LIKE ?)';
        $like = '%' . $trimmed . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = db()->prepare("
        SELECT p.id, p.name, p.sku, p.image, p.is_active, p.group_id,
               g.name AS group_name,
               ($stockSql) AS effective_stock
          FROM products p
          LEFT JOIN product_groups g ON g.id = p.group_id
          {$whereSql}
         ORDER BY p.created_at DESC, p.id DESC
         LIMIT ?
    ");

    foreach ($params as $idx => $val) {
        $stmt->bindValue($idx + 1, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Sync product group assignment and sibling lead checkboxes from product_edit form submission.
 *
 * @param array<string, mixed> $data
 * @return array{ok: bool, group_id: ?int, error: string}
 */
function syncProductGroupFromForm(int $productId, array $data): array
{
    if ($productId <= 0) {
        return ['ok' => false, 'group_id' => null, 'error' => 'شناسه محصول معتبر نیست.'];
    }

    $pdo = db();
    $newGroupName = trim((string) ($data['new_group_name'] ?? ''));
    $requestedGroupId = (int) ($data['group_id'] ?? 0);
    $isLead = !empty($data['is_group_lead']);

    $targetGroupId = null;
    if ($newGroupName !== '') {
        $created = createProductGroup($newGroupName);
        if (!$created['ok']) {
            return ['ok' => false, 'group_id' => null, 'error' => $created['error']];
        }
        $targetGroupId = $created['group_id'];
    } elseif ($requestedGroupId > 0) {
        $chk = $pdo->prepare("SELECT id FROM product_groups WHERE id = ?");
        $chk->execute([$requestedGroupId]);
        if ($chk->fetchColumn()) {
            $targetGroupId = $requestedGroupId;
        }
    }

    if ($targetGroupId === null) {
        $pdo->prepare("UPDATE products SET group_id = NULL, is_group_lead = 0 WHERE id = ?")
            ->execute([$productId]);
        return ['ok' => true, 'group_id' => null, 'error' => ''];
    }

    $pdo->prepare("UPDATE products SET group_id = ?, is_group_lead = ? WHERE id = ?")
        ->execute([$targetGroupId, $isLead ? 1 : 0, $productId]);

    // If sibling lead checkboxes were submitted from the group table on product_edit, update them too.
    if (!empty($data['group_siblings_submitted'])) {
        $leadIds = array_map('intval', (array) ($data['group_member_leads'] ?? []));
        $leadSet = array_flip(array_filter($leadIds, fn($v) => $v > 0));

        $membersStmt = $pdo->prepare("SELECT id FROM products WHERE group_id = ? AND id <> ?");
        $membersStmt->execute([$targetGroupId, $productId]);
        $siblingIds = $membersStmt->fetchAll(PDO::FETCH_COLUMN);

        $upd = $pdo->prepare("UPDATE products SET is_group_lead = ? WHERE id = ? AND group_id = ?");
        foreach ($siblingIds as $sid) {
            $sidInt = (int) $sid;
            $upd->execute([isset($leadSet[$sidInt]) ? 1 : 0, $sidInt, $targetGroupId]);
        }
    }

    $pdo->prepare("UPDATE product_groups SET updated_at = NOW() WHERE id = ?")
        ->execute([$targetGroupId]);

    return ['ok' => true, 'group_id' => $targetGroupId, 'error' => ''];
}

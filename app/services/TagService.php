<?php
/**
 * Product Tag management and catalog taxonomy service.
 * Manages tags, slugs, product associations, merging, and taxonomy hygiene.
 */

class TagService
{
    /**
     * Fetch all tags with associated products count, optional search query, and sort order.
     */
    public static function getAllWithCounts(?string $search = null, string $sort = 'popular'): array
    {
        $sql = "
            SELECT t.id, t.name, t.slug, t.created_at, COUNT(pt.product_id) AS products_count
            FROM tags t
            LEFT JOIN product_tags pt ON pt.tag_id = t.id
        ";
        $params = [];

        if ($search !== null && trim($search) !== '') {
            $sql .= " WHERE t.name LIKE ? OR t.slug LIKE ?";
            $params[] = '%' . trim($search) . '%';
            $params[] = '%' . trim($search) . '%';
        }

        $orderSql = match ($sort) {
            'name'   => 't.name ASC',
            'newest' => 't.id DESC',
            'unused' => 'products_count ASC, t.name ASC',
            default  => 'products_count DESC, t.name ASC',
        };

        $sql .= " GROUP BY t.id, t.name, t.slug, t.created_at ORDER BY {$orderSql}";

        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Tag metrics for KPI strip.
     */
    public static function getStats(): array
    {
        $pdo = db();
        $totalTags = (int) $pdo->query("SELECT COUNT(*) FROM tags")->fetchColumn();
        $usedTags = (int) $pdo->query("SELECT COUNT(DISTINCT tag_id) FROM product_tags")->fetchColumn();
        $unusedTags = max(0, $totalTags - $usedTags);

        return [
            'total_tags'  => $totalTags,
            'used_tags'   => $usedTags,
            'unused_tags' => $unusedTags,
        ];
    }

    /**
     * Fetch single tag by ID with connected product count.
     */
    public static function getById(int $id): ?array
    {
        $stmt = db()->prepare("
            SELECT t.*, COUNT(pt.product_id) AS products_count
            FROM tags t
            LEFT JOIN product_tags pt ON pt.tag_id = t.id
            WHERE t.id = ?
            GROUP BY t.id
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Fetch connected products preview for a tag (used in Split-View Inspector).
     */
    public static function getConnectedProducts(int $tagId, int $limit = 8): array
    {
        if ($tagId <= 0) {
            return ['items' => [], 'total' => 0];
        }

        $pdo = db();
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM product_tags WHERE tag_id = ?");
        $countStmt->execute([$tagId]);
        $total = (int) $countStmt->fetchColumn();

        $limit = max(1, min(24, $limit));
        $stmt = $pdo->prepare("
            SELECT
                p.id,
                p.name,
                p.slug,
                p.image,
                p.price,
                p.discount_price,
                p.is_active,
                COALESCE((SELECT SUM(v.stock) FROM product_variants v WHERE v.product_id = p.id), p.stock) AS effective_stock
            FROM products p
            INNER JOIN product_tags pt ON pt.product_id = p.id
            WHERE pt.tag_id = ?
            ORDER BY p.is_active DESC, p.id DESC
            LIMIT {$limit}
        ");
        $stmt->execute([$tagId]);
        $rows = $stmt->fetchAll();

        $items = [];
        foreach ($rows as $r) {
            $imgUrl = '';
            if (!empty($r['image']) && function_exists('mediaResolveStaticThumbUrl')) {
                $imgUrl = mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $r['image'], 320);
            }
            $effectivePrice = ($r['discount_price'] !== null && (int)$r['discount_price'] > 0 && (int)$r['discount_price'] < (int)$r['price'])
                ? (int)$r['discount_price']
                : (int)$r['price'];

            $items[] = [
                'id'              => (int)$r['id'],
                'name'            => $r['name'],
                'slug'            => $r['slug'],
                'image_url'       => $imgUrl,
                'effective_price' => $effectivePrice,
                'effective_stock' => (int)$r['effective_stock'],
                'is_active'       => (int)$r['is_active'] === 1,
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Save (insert or update) a tag record.
     */
    public static function save(array $data, ?int $id = null): array
    {
        $name = trim((string)($data['name'] ?? ''));
        $slug = trim((string)($data['slug'] ?? ''));

        if ($name === '') {
            return ['ok' => false, 'error' => 'عنوان برچسب نمی‌تواند خالی باشد.'];
        }

        $slug = $slug === '' ? slugify($name) : slugify($slug);
        if ($slug === '') {
            $slug = 'tag-' . bin2hex(random_bytes(2));
        }

        $pdo = db();

        if ($id && $id > 0) {
            $check = $pdo->prepare("SELECT id FROM tags WHERE (name = ? OR slug = ?) AND id != ?");
            $check->execute([$name, $slug, $id]);
        } else {
            $check = $pdo->prepare("SELECT id FROM tags WHERE name = ? OR slug = ?");
            $check->execute([$name, $slug]);
        }

        if ($check->fetch()) {
            return ['ok' => false, 'error' => 'برچسبی با این عنوان یا نامک قبلاً ثبت شده است.'];
        }

        if ($id && $id > 0) {
            $stmt = $pdo->prepare("UPDATE tags SET name = ?, slug = ? WHERE id = ?");
            $stmt->execute([$name, $slug, $id]);
            $savedId = $id;
        } else {
            $stmt = $pdo->prepare("INSERT INTO tags (name, slug) VALUES (?, ?)");
            $stmt->execute([$name, $slug]);
            $savedId = (int)$pdo->lastInsertId();
        }

        return [
            'ok'    => true,
            'error' => null,
            'id'    => $savedId,
            'tag'   => self::getById($savedId),
        ];
    }

    /**
     * Delete a single tag. Associated product_tags cascade automatically.
     */
    public static function delete(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'شناسه برچسب نامعتبر است.'];
        }
        db()->prepare("DELETE FROM tags WHERE id = ?")->execute([$id]);
        return ['ok' => true, 'error' => null];
    }

    /**
     * Bulk delete selected tags in a transaction.
     */
    public static function bulkDelete(array $ids): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
        if (empty($cleanIds)) {
            return ['ok' => false, 'error' => 'هیچ برچسبی برای حذف انتخاب نشده است.'];
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
            $stmt = $pdo->prepare("DELETE FROM tags WHERE id IN ($placeholders)");
            $stmt->execute($cleanIds);
            $deleted = $stmt->rowCount();
            $pdo->commit();
            return ['ok' => true, 'deleted_count' => $deleted, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'خطا در حذف گروهی برچسب‌ها.'];
        }
    }

    /**
     * Merge multiple source tags into a single surviving target tag inside a transaction.
     */
    public static function mergeTags(array $sourceIds, int $targetId): array
    {
        if ($targetId <= 0) {
            return ['ok' => false, 'error' => 'برچسب مقصد انتخاب نشده است.'];
        }

        $cleanSources = array_values(array_unique(array_filter(
            array_map('intval', $sourceIds),
            fn($v) => $v > 0 && $v !== $targetId
        )));

        if (empty($cleanSources)) {
            return ['ok' => false, 'error' => 'حداقل یک برچسب مبدأ متفاوت از مقصد انتخاب کنید.'];
        }

        $pdo = db();
        $target = self::getById($targetId);
        if (!$target) {
            return ['ok' => false, 'error' => 'برچسب مقصد یافت نشد.'];
        }

        $pdo->beginTransaction();
        try {
            $placeholders = implode(',', array_fill(0, count($cleanSources), '?'));

            // Reassign unique product associations safely
            $insertStmt = $pdo->prepare("
                INSERT IGNORE INTO product_tags (product_id, tag_id)
                SELECT DISTINCT product_id, ? FROM product_tags WHERE tag_id IN ($placeholders)
            ");
            $insertStmt->execute(array_merge([$targetId], $cleanSources));

            // Remove merged source tags (product_tags rows cascade)
            $delStmt = $pdo->prepare("DELETE FROM tags WHERE id IN ($placeholders)");
            $delStmt->execute($cleanSources);
            $mergedCount = $delStmt->rowCount();

            $pdo->commit();
            return [
                'ok'           => true,
                'merged_count' => $mergedCount,
                'target'       => self::getById($targetId),
                'error'        => null,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'خطا در ادغام برچسب‌ها.'];
        }
    }

    /**
     * Delete all unused orphan tags (tags without any linked products).
     */
    public static function cleanupUnused(): array
    {
        $stmt = db()->prepare("
            DELETE FROM tags
            WHERE id NOT IN (SELECT DISTINCT tag_id FROM product_tags)
        ");
        $stmt->execute();
        $deleted = $stmt->rowCount();

        return ['ok' => true, 'deleted_count' => $deleted, 'error' => null];
    }
}

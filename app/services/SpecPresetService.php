<?php
/**
 * Product Technical Spec Presets management service (product_spec_presets).
 * Manages grouped spec keys (e.g., ارتفاع ساق, درصد پنبه) and quick-fill values
 * used in product_edit.php and GeminiService.
 */

class SpecPresetService
{
    /**
     * Fetch all spec presets grouped by spec_key, ordered by sort_order ASC, id ASC.
     */
    public static function getGroupedPresets(): array
    {
        $pdo = db();
        $stmt = $pdo->query("
            SELECT id, spec_key, spec_value, label, sort_order, is_active, created_at
            FROM product_spec_presets
            ORDER BY spec_key ASC, sort_order ASC, id ASC
        ");
        $rows = $stmt ? $stmt->fetchAll() : [];

        $grouped = [];
        foreach ($rows as $row) {
            $key = $row['spec_key'];
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'spec_key'     => $key,
                    'total_count'  => 0,
                    'active_count' => 0,
                    'items'        => [],
                ];
            }
            $isActive = (int)$row['is_active'] === 1;
            $grouped[$key]['total_count']++;
            if ($isActive) {
                $grouped[$key]['active_count']++;
            }
            $grouped[$key]['items'][] = [
                'id'         => (int)$row['id'],
                'spec_key'   => $key,
                'spec_value' => $row['spec_value'],
                'label'      => $row['label'] ?: $row['spec_value'],
                'sort_order' => (int)$row['sort_order'],
                'is_active'  => $isActive,
                'created_at' => $row['created_at'],
            ];
        }

        return array_values($grouped);
    }

    /**
     * Spec preset summary metrics.
     */
    public static function getStats(): array
    {
        $pdo = db();
        $totalPresets = (int) $pdo->query("SELECT COUNT(*) FROM product_spec_presets")->fetchColumn();
        $activePresets = (int) $pdo->query("SELECT COUNT(*) FROM product_spec_presets WHERE is_active = 1")->fetchColumn();
        $totalKeys = (int) $pdo->query("SELECT COUNT(DISTINCT spec_key) FROM product_spec_presets")->fetchColumn();

        return [
            'total_keys'     => $totalKeys,
            'total_presets'  => $totalPresets,
            'active_presets' => $activePresets,
        ];
    }

    /**
     * Fetch a single preset by ID.
     */
    public static function getById(int $id): ?array
    {
        $stmt = db()->prepare("SELECT * FROM product_spec_presets WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Save (insert or update) a spec preset.
     */
    public static function savePreset(array $data, ?int $id = null): array
    {
        $specKey = trim((string)($data['spec_key'] ?? ''));
        $specValue = trim((string)($data['spec_value'] ?? ''));
        $label = trim((string)($data['label'] ?? ''));
        $isActive = isset($data['is_active']) ? ((int)$data['is_active'] === 1 ? 1 : 0) : 1;

        if ($specKey === '') {
            return ['ok' => false, 'error' => 'گروه مشخصه (مانند ارتفاع ساق یا درصد پنبه) الزامی است.'];
        }
        if ($specValue === '') {
            return ['ok' => false, 'error' => 'مقدار کامل مشخصه نمی‌تواند خالی باشد.'];
        }
        if ($label === '') {
            $label = $specValue;
        }

        $pdo = db();

        if ($id && $id > 0) {
            $check = $pdo->prepare("SELECT id FROM product_spec_presets WHERE spec_key = ? AND spec_value = ? AND id != ?");
            $check->execute([$specKey, $specValue, $id]);
        } else {
            $check = $pdo->prepare("SELECT id FROM product_spec_presets WHERE spec_key = ? AND spec_value = ?");
            $check->execute([$specKey, $specValue]);
        }

        if ($check->fetch()) {
            return ['ok' => false, 'error' => 'این مقدار قبلاً در این گروه مشخصه ثبت شده است.'];
        }

        if ($id && $id > 0) {
            $stmt = $pdo->prepare("
                UPDATE product_spec_presets
                SET spec_key = ?, spec_value = ?, label = ?, is_active = ?
                WHERE id = ?
            ");
            $stmt->execute([$specKey, $specValue, $label, $isActive, $id]);
            $savedId = $id;
        } else {
            $maxStmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM product_spec_presets WHERE spec_key = ?");
            $maxStmt->execute([$specKey]);
            $nextSort = ((int)$maxStmt->fetchColumn()) + 10;

            $stmt = $pdo->prepare("
                INSERT INTO product_spec_presets (spec_key, spec_value, label, sort_order, is_active)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$specKey, $specValue, $label, $nextSort, $isActive]);
            $savedId = (int)$pdo->lastInsertId();
        }

        return [
            'ok'     => true,
            'error'  => null,
            'id'     => $savedId,
            'preset' => self::getById($savedId),
        ];
    }

    /**
     * Toggle active state of a spec preset.
     */
    public static function toggleActive(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'شناسه مشخصه نامعتبر است.'];
        }
        $pdo = db();
        $stmt = $pdo->prepare("UPDATE product_spec_presets SET is_active = 1 - is_active WHERE id = ?");
        $stmt->execute([$id]);
        $row = self::getById($id);
        if (!$row) {
            return ['ok' => false, 'error' => 'مشخصه مورد نظر یافت نشد.'];
        }
        return ['ok' => true, 'is_active' => (int)$row['is_active'] === 1, 'error' => null];
    }

    /**
     * Reorder presets within a spec_key group.
     */
    public static function reorderPresets(string $specKey, array $orderedIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $orderedIds), fn($v) => $v > 0)));
        if ($specKey === '' || empty($cleanIds)) {
            return ['ok' => false, 'error' => 'اطلاعات مرتب‌سازی نامعتبر است.'];
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE product_spec_presets SET sort_order = ? WHERE id = ? AND spec_key = ?");
            $order = 10;
            foreach ($cleanIds as $id) {
                $stmt->execute([$order, $id, $specKey]);
                $order += 10;
            }
            $pdo->commit();
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'خطا در ذخیره ترتیب مشخصات.'];
        }
    }

    /**
     * Delete a spec preset.
     */
    public static function deletePreset(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'error' => 'شناسه مشخصه نامعتبر است.'];
        }
        db()->prepare("DELETE FROM product_spec_presets WHERE id = ?")->execute([$id]);
        return ['ok' => true, 'error' => null];
    }
}

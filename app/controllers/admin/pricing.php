<?php
/**
 * Bulk Price Operations Controller (ABKit v2)
 * Handles bulk pricing apply (with per-item overrides), operation rollback (undo),
 * and loads candidate data for the dual-viewport workstation.
 */

$pageTitle = 'تغییر قیمت گروهی';
$adminId = (int) ($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'undo') {
        $opId = (int) ($_POST['bulk_operation_id'] ?? 0);
        $undoReason = trim((string) ($_POST['undo_reason'] ?? '')) ?: null;
        $res = $opId > 0 ? undoBulkPriceOperation($opId, $adminId, $undoReason) : ['ok' => false, 'error' => 'شناسه عملیات نامعتبر است.'];
        setFlash($res['ok'] ? 'success' : 'error', $res['ok']
            ? toPersianDigits((string) $res['restored']) . ' محصول به قیمت قبلی بازگردانی شد.'
            : ($res['error'] ?? 'خطا در بازگردانی عملیات.'));
        redirect('pricing.php?tab=history');
    }

    $productIds = array_values(array_unique(array_map('intval', $_POST['product_ids'] ?? [])));
    $field = in_array($_POST['field'] ?? '', ['cost_price', 'sale_price', 'discount_price'], true)
        ? $_POST['field'] : 'sale_price';
    $method = in_array($_POST['method'] ?? '', ['fixed_amount', 'percentage', 'direct_value', 'clear_discount'], true)
        ? $_POST['method'] : 'fixed_amount';
    $value = (float) str_replace(',', '', (string) ($_POST['value'] ?? '0'));
    $roundingStep = max(0, (int) str_replace(',', '', (string) ($_POST['rounding_step'] ?? '0')));
    $applyToVariants = !empty($_POST['apply_to_variants']);
    $allowNegativeMargin = !empty($_POST['allow_negative_margin']);
    $reason = trim((string) ($_POST['reason'] ?? '')) ?: null;

    $rawOverrides = json_decode((string) ($_POST['overrides_json'] ?? '{}'), true);
    $overrides = is_array($rawOverrides) ? $rawOverrides : [];

    if ($action === 'apply' && !empty($productIds)) {
        $result = applyBulkPriceChange(
            $productIds,
            $field,
            $method,
            $value,
            $adminId,
            $reason,
            $roundingStep,
            $applyToVariants,
            $allowNegativeMargin,
            $overrides
        );

        if (!$result['ok']) {
            setFlash('error', $result['error'] ?? 'خطا در ثبت تغییرات قیمت.');
        } else {
            $msg = toPersianDigits((string) $result['succeeded']) . ' محصول با موفقیت به‌روزرسانی شد.';
            if (!empty($result['skipped'])) {
                $msg .= ' ' . toPersianDigits((string) count($result['skipped'])) . ' مورد رد شد.';
            }
            setFlash('success', $msg);
        }
    }
    redirect('pricing.php');
}

$activeTab = ($_GET['tab'] ?? '') === 'history' ? 'history' : 'workstation';
$products = getBulkPricingCandidates([]);
$categories = getAllCategoriesWithHierarchy();
$brands = getDistinctProductBrands(true);
$metrics = getCatalogPricingMetrics();
$recentOps = getRecentBulkPriceOperations(20);

renderView('admin/pricing', compact(
    'pageTitle', 'activeTab', 'products', 'categories', 'brands', 'metrics', 'recentOps'
));

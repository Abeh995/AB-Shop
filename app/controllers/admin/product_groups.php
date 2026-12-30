<?php
/**
 * Admin Product Groups Controller
 * Thin controller for managing product family/colorway groups and group leads.
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $redirectGroupId = (int) ($_POST['group_id'] ?? 0);

    switch ($action) {
        case 'create_group':
            $res = createProductGroup((string) ($_POST['name'] ?? ''));
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'گروه جدید ایجاد شد.' : $res['error']);
            if ($res['ok']) {
                $redirectGroupId = (int) $res['group_id'];
            }
            break;

        case 'rename_group':
            $res = renameProductGroup($redirectGroupId, (string) ($_POST['name'] ?? ''));
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'نام گروه به‌روزرسانی شد.' : $res['error']);
            break;

        case 'delete_group':
            $res = deleteProductGroup($redirectGroupId);
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'گروه حذف شد و محصولات از گروه جدا شدند.' : $res['error']);
            $redirectGroupId = 0;
            break;

        case 'add_member':
            $pid = (int) ($_POST['product_id'] ?? 0);
            $isLead = !empty($_POST['is_group_lead']);
            $res = assignProductToGroup($pid, $redirectGroupId, $isLead);
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'محصول به گروه اضافه شد.' : $res['error']);
            break;

        case 'remove_member':
            $pid = (int) ($_POST['product_id'] ?? 0);
            $res = assignProductToGroup($pid, null);
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'محصول از گروه جدا شد.' : $res['error']);
            break;

        case 'toggle_lead':
            $pid = (int) ($_POST['product_id'] ?? 0);
            $isLead = !empty($_POST['is_group_lead']);
            $res = setProductGroupLead($pid, $isLead);
            setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'وضعیت سرگروه به‌روزرسانی شد.' : $res['error']);
            break;
    }

    $targetUrl = 'product_groups.php' . ($redirectGroupId > 0 ? ('?group_id=' . $redirectGroupId) : '');
    redirect($targetUrl);
}

$pageTitle = 'گروه‌های محصول (مدل و رنگ‌بندی)';
$groups = getAllProductGroups();
$selectedGroupId = (int) ($_GET['group_id'] ?? 0);
if ($selectedGroupId <= 0 && !empty($groups)) {
    $selectedGroupId = (int) $groups[0]['id'];
}

$activeGroup = $selectedGroupId > 0 ? getProductGroupById($selectedGroupId) : null;
$memberSearch = trim((string) ($_GET['member_q'] ?? ''));
$candidateProducts = $activeGroup ? searchProductsForGroupAssignment($memberSearch, $selectedGroupId, 18) : [];

renderView('admin/product_groups', compact(
    'pageTitle',
    'groups',
    'selectedGroupId',
    'activeGroup',
    'memberSearch',
    'candidateProducts'
));

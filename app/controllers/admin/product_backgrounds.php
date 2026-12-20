<?php
/**
 * Admin Product Background Studio Controller
 *
 * Manages transparent-product studio backgrounds (solid, gradient, WebP image)
 * and rule-based targeting across categories, brands, sock attributes, and products.
 * Delegates all DB & media logic to ProductBackgroundService (Rule 7).
 */

$pageTitle = 'استودیوی بک‌گراند محصولات';
$pageScripts = ['/assets/js/admin-product-backgrounds.js'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save_bg') {
        $res = saveProductBackground($id > 0 ? $id : null, $_POST, $_FILES['bg_image'] ?? null);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'بک‌گراند با موفقیت ذخیره شد.' : $res['error']);
    } elseif ($action === 'set_default_bg' && $id > 0) {
        $res = setDefaultProductBackground($id);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'بک‌گراند پیش‌فرض کل سایت تغییر کرد.' : $res['error']);
    } elseif ($action === 'delete_bg' && $id > 0) {
        $res = deleteProductBackground($id);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'بک‌گراند حذف شد.' : $res['error']);
    } elseif ($action === 'sync_theme_bg') {
        $res = syncDefaultBackgroundWithActiveTheme();
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'بک‌گراند پیش‌فرض با پالت تم فعال همگام شد.' : $res['error']);
    } elseif ($action === 'save_rule') {
        $res = saveBackgroundRule($id > 0 ? $id : null, $_POST);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'قانون تخصیص با موفقیت ذخیره شد.' : $res['error']);
    } elseif ($action === 'delete_rule' && $id > 0) {
        $res = deleteBackgroundRule($id);
        setFlash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'قانون حذف شد.' : $res['error']);
    }

    redirect('product_backgrounds.php');
}

$backgrounds = getProductBackgroundsList();
$rules = getProductBackgroundRules();
$scopeLabels = productBackgroundScopeLabels();
$targetOptions = productBackgroundTargetOptions();

$editBgId = (int) ($_GET['edit_bg'] ?? 0);
$editingBg = $editBgId > 0 ? getProductBackgroundById($editBgId) : null;

renderView('admin/product_backgrounds', compact(
    'pageTitle',
    'backgrounds',
    'rules',
    'scopeLabels',
    'targetOptions',
    'editingBg'
));

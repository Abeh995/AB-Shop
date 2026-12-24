<?php
/**
 * Admin Product Tags & Spec Presets Controller.
 * Thin controller managing catalog tags, spec presets, and cleanup (Rule 7).
 */

$pageTitle = 'برچسب‌ها و مشخصات محصولات';
$error = null;
$activeTab = ($_GET['tab'] ?? 'tags') === 'specs' ? 'specs' : 'tags';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? 'save');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'save') {
        $res = TagService::save($_POST, $id > 0 ? $id : null);
        if ($res['ok']) {
            redirect('/admin/tags.php?tab=tags&saved=1&selected=' . (int)$res['id']);
        }
        $error = $res['error'];
    } elseif ($action === 'delete' && $id > 0) {
        $res = TagService::delete($id);
        redirect('/admin/tags.php?tab=tags' . ($res['ok'] ? '&deleted=1' : ''));
    } elseif ($action === 'cleanup') {
        $res = TagService::cleanupUnused();
        redirect('/admin/tags.php?tab=tags&cleaned=' . (int)$res['deleted_count']);
    } elseif ($action === 'save_spec') {
        $res = SpecPresetService::savePreset($_POST, $id > 0 ? $id : null);
        if ($res['ok']) {
            redirect('/admin/tags.php?tab=specs&saved=1');
        }
        $activeTab = 'specs';
        $error = $res['error'];
    } elseif ($action === 'delete_spec' && $id > 0) {
        SpecPresetService::deletePreset($id);
        redirect('/admin/tags.php?tab=specs&deleted=1');
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'popular');
if (!in_array($sort, ['popular', 'name', 'newest', 'unused'], true)) {
    $sort = 'popular';
}

$tags = TagService::getAllWithCounts($search, $sort);
$stats = TagService::getStats();
$specGroups = SpecPresetService::getGroupedPresets();
$specStats = SpecPresetService::getStats();

$selectedId = (int)($_GET['selected'] ?? 0);
if ($selectedId <= 0 && !empty($tags)) {
    $selectedId = (int)$tags[0]['id'];
}
$selectedTag = $selectedId > 0 ? TagService::getById($selectedId) : null;
$selectedProducts = $selectedTag ? TagService::getConnectedProducts($selectedId, 8) : ['items' => [], 'total' => 0];

renderView('admin/tags', compact(
    'pageTitle',
    'activeTab',
    'tags',
    'stats',
    'specGroups',
    'specStats',
    'selectedTag',
    'selectedProducts',
    'search',
    'sort',
    'error'
));

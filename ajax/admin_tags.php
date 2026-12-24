<?php
/**
 * Admin Tags & Spec Presets AJAX Dispatcher (ajax/admin_tags.php)
 * Enforces admin authentication + CSRF and delegates to TagService / SpecPresetService.
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (!isAdminLoggedIn()) {
    jsonResponse(['ok' => false, 'error' => 'دسترسی غیرمجاز.'], 403);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = (string)($_GET['action'] ?? '');
    if ($action === 'connected_products') {
        $tagId = (int)($_GET['tag_id'] ?? 0);
        $limit = (int)($_GET['limit'] ?? 8);
        $data = TagService::getConnectedProducts($tagId, $limit);
        jsonResponse(['ok' => true, 'items' => $data['items'], 'total' => $data['total']]);
    }
    jsonResponse(['ok' => false, 'error' => 'عملیات نامعتبر است.'], 400);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'روش درخواست نامعتبر است.'], 405);
}

$contentType = (string)($_SERVER['CONTENT_TYPE'] ?? '');
if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string)$raw, true);
    if (is_array($decoded)) {
        $_POST = array_merge($_POST, $decoded);
    }
}

verifyCsrf(true);

$action = (string)($_POST['action'] ?? '');

switch ($action) {
    case 'save_tag':
        $id = (int)($_POST['id'] ?? 0);
        $res = TagService::save($_POST, $id > 0 ? $id : null);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        $stats = TagService::getStats();
        jsonResponse([
            'ok'    => true,
            'tag'   => $res['tag'],
            'stats' => $stats,
        ]);
        break;

    case 'delete_tag':
        $id = (int)($_POST['id'] ?? 0);
        $res = TagService::delete($id);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse(['ok' => true, 'stats' => TagService::getStats()]);
        break;

    case 'bulk_delete':
        $ids = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [];
        $res = TagService::bulkDelete($ids);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse([
            'ok'            => true,
            'deleted_count' => $res['deleted_count'],
            'stats'         => TagService::getStats(),
        ]);
        break;

    case 'merge_tags':
        $sourceIds = is_array($_POST['source_ids'] ?? null) ? $_POST['source_ids'] : [];
        $targetId = (int)($_POST['target_id'] ?? 0);
        $res = TagService::mergeTags($sourceIds, $targetId);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse([
            'ok'           => true,
            'merged_count' => $res['merged_count'],
            'target'       => $res['target'],
            'stats'        => TagService::getStats(),
        ]);
        break;

    case 'save_spec':
        $id = (int)($_POST['id'] ?? 0);
        $res = SpecPresetService::savePreset($_POST, $id > 0 ? $id : null);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse([
            'ok'     => true,
            'preset' => $res['preset'],
            'stats'  => SpecPresetService::getStats(),
        ]);
        break;

    case 'toggle_spec':
        $id = (int)($_POST['id'] ?? 0);
        $res = SpecPresetService::toggleActive($id);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse([
            'ok'        => true,
            'is_active' => $res['is_active'],
            'stats'     => SpecPresetService::getStats(),
        ]);
        break;

    case 'reorder_specs':
        $specKey = trim((string)($_POST['spec_key'] ?? ''));
        $orderedIds = is_array($_POST['ordered_ids'] ?? null) ? $_POST['ordered_ids'] : [];
        $res = SpecPresetService::reorderPresets($specKey, $orderedIds);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse(['ok' => true]);
        break;

    case 'delete_spec':
        $id = (int)($_POST['id'] ?? 0);
        $res = SpecPresetService::deletePreset($id);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse(['ok' => true, 'stats' => SpecPresetService::getStats()]);
        break;

    default:
        jsonResponse(['ok' => false, 'error' => 'عملیات ناشناخته است.'], 400);
}

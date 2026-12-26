<?php
/**
 * Admin Central Media Library & AI Studio AJAX Dispatcher (ajax/admin_media.php)
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (!isAdminLoggedIn()) {
    jsonResponse(['ok' => false, 'error' => 'دسترسی غیرمجاز.'], 403);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = (string) ($_GET['action'] ?? 'list');

    if ($action === 'list') {
        $filters = [
            'folder'       => trim((string) ($_GET['folder'] ?? 'all')),
            'brand'        => trim((string) ($_GET['brand'] ?? 'all')),
            'product_id'   => (int) ($_GET['product_id'] ?? 0),
            'product_slug' => trim((string) ($_GET['product_slug'] ?? '')),
            'color'        => trim((string) ($_GET['color'] ?? 'all')),
            'usage'        => trim((string) ($_GET['usage'] ?? 'all')),
            'orphan'       => trim((string) ($_GET['orphan'] ?? '0')),
            'alpha'        => trim((string) ($_GET['alpha'] ?? 'all')),
            'trash'        => trim((string) ($_GET['trash'] ?? '0')),
            'search'       => trim((string) ($_GET['q'] ?? '')),
            'sort'         => trim((string) ($_GET['sort'] ?? 'newest')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(12, min(60, (int) ($_GET['per_page'] ?? 36)));
        $data = getMediaLibraryData($filters, $page, $perPage);
        jsonResponse(array_merge(['ok' => true], $data));
    }

    if ($action === 'folder_tree') {
        jsonResponse(mediaGetFolderTree());
    }

    if ($action === 'trash_list') {
        // Lightweight lazy purge of expired (>30 days) trashed assets; never breaks listing
        try {
            emptyMediaTrash(true);
        } catch (Throwable $e) {
            error_log('ajax/admin_media lazy purge error: ' . $e->getMessage());
        }

        $filters = [
            'trash'  => '1',
            'color'  => trim((string) ($_GET['color'] ?? 'all')),
            'alpha'  => trim((string) ($_GET['alpha'] ?? 'all')),
            'search' => trim((string) ($_GET['q'] ?? '')),
            'sort'   => trim((string) ($_GET['sort'] ?? 'newest')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(12, min(60, (int) ($_GET['per_page'] ?? 36)));
        $data = getMediaLibraryData($filters, $page, $perPage);
        jsonResponse(array_merge(['ok' => true], $data));
    }

    if ($action === 'trash_preview') {
        $id = (int) ($_GET['id'] ?? 0);
        $res = mediaResolveTrashPreviewFile($id);
        if (!$res['ok']) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . $res['mime_type']);
        header('Content-Length: ' . (string) filesize($res['abs_path']));
        header('Cache-Control: private, max-age=300');
        header('X-Content-Type-Options: nosniff');
        readfile($res['abs_path']);
        exit;
    }

    if ($action === 'reorganize_preview') {
        $limit = max(1, min(500, (int) ($_GET['limit'] ?? 200)));
        jsonResponse(previewMediaReorganization($limit));
    }

    if ($action === 'zip_download') {
        $rawIds = (string) ($_GET['ids'] ?? '');
        $ids = array_map('intval', array_filter(explode(',', $rawIds)));
        $res = createMediaBulkZip($ids);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        $zipPath = $res['zip_path'];
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="absocks-media-' . date('Ymd-His') . '.zip"');
        header('Content-Length: ' . (string) filesize($zipPath));
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    jsonResponse(['ok' => false, 'error' => 'عملیات GET نامعتبر است.'], 400);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'روش درخواست نامعتبر است.'], 405);
}

$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string) $raw, true);
    if (is_array($decoded)) {
        $_POST = array_merge($_POST, $decoded);
    }
}

verifyCsrf(true);

$action = (string) ($_POST['action'] ?? '');
$adminId = (int) ($_SESSION['admin_id'] ?? 0) ?: null;

switch ($action) {
    case 'sync':
        $res = syncDiskMediaToLibrary();
        jsonResponse($res);
        break;

    case 'upload':
        $folder = trim((string) ($_POST['folder'] ?? 'products'));
        $uploaded = [];
        $errors = [];

        if (!empty($_FILES['files']) && is_array($_FILES['files']['name'])) {
            $count = count($_FILES['files']['name']);
            for ($i = 0; $i < $count; $i++) {
                $single = [
                    'name'     => $_FILES['files']['name'][$i] ?? '',
                    'type'     => $_FILES['files']['type'][$i] ?? '',
                    'tmp_name' => $_FILES['files']['tmp_name'][$i] ?? '',
                    'error'    => $_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $_FILES['files']['size'][$i] ?? 0,
                ];
                $r = saveMediaAssetFromUpload($single, $folder, $adminId);
                if ($r['ok']) {
                    $uploaded[] = $r['asset'];
                } else {
                    $errors[] = ($single['name'] ?: 'فایل') . ': ' . $r['error'];
                }
            }
        } elseif (!empty($_FILES['file'])) {
            $r = saveMediaAssetFromUpload($_FILES['file'], $folder, $adminId);
            if ($r['ok']) {
                $uploaded[] = $r['asset'];
            } else {
                $errors[] = $r['error'];
            }
        } else {
            jsonResponse(['ok' => false, 'error' => 'فایلی برای آپلود ارسال نشده است.'], 422);
        }

        jsonResponse([
            'ok'       => !empty($uploaded),
            'uploaded' => $uploaded,
            'errors'   => $errors,
            'error'    => !empty($errors) ? implode(' | ', $errors) : '',
        ], !empty($uploaded) ? 200 : 422);
        break;

    case 'save_studio':
        $dataUrl = (string) ($_POST['image_data_url'] ?? '');
        $folder = trim((string) ($_POST['folder'] ?? 'products'));
        $saveMode = trim((string) ($_POST['save_mode'] ?? 'new'));
        $sourceId = (int) ($_POST['source_asset_id'] ?? 0) ?: null;
        $replaceId = ($saveMode === 'replace' && $sourceId) ? $sourceId : null;
        $title = trim((string) ($_POST['title'] ?? ''));
        $altText = trim((string) ($_POST['alt_text'] ?? ''));

        $res = saveMediaAssetFromDataUrl($dataUrl, $folder, $replaceId, $sourceId, $adminId, $title, $altText);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse(['ok' => true, 'asset' => $res['asset']]);
        break;

    case 'update_meta':
        $id = (int) ($_POST['id'] ?? 0);
        $res = updateMediaAssetMeta($id, $_POST);
        if (!$res['ok']) {
            jsonResponse(['ok' => false, 'error' => $res['error']], 422);
        }
        jsonResponse(['ok' => true]);
        break;

    case 'delete':
        $id = (int) ($_POST['id'] ?? 0);
        $detach = !empty($_POST['force']) || !empty($_POST['detach_in_use']);
        $res = moveMediaAssetToTrash($id, $detach);
        if (!$res['ok']) {
            $status = (int) ($res['status'] ?? (!empty($res['in_use']) ? 409 : 422));
            jsonResponse($res, $status);
        }
        jsonResponse(['ok' => true]);
        break;

    case 'bulk_trash':
        $rawIds = $_POST['ids'] ?? [];
        if (is_string($rawIds)) {
            $rawIds = array_filter(explode(',', $rawIds));
        }
        $ids = is_array($rawIds) ? array_map('intval', $rawIds) : [];
        $detach = !empty($_POST['force']) || !empty($_POST['detach_in_use']);
        $res = bulkMoveMediaToTrash($ids, $detach);
        jsonResponse($res, $res['ok'] ? 200 : 422);
        break;

    case 'restore':
        $id = (int) ($_POST['id'] ?? 0);
        $res = restoreMediaAssetFromTrash($id);
        if (!$res['ok']) {
            jsonResponse($res, 422);
        }
        jsonResponse($res);
        break;

    case 'permanent_delete':
        $id = (int) ($_POST['id'] ?? 0);
        $res = permanentlyDeleteMediaAsset($id);
        if (!$res['ok']) {
            jsonResponse($res, 422);
        }
        jsonResponse(['ok' => true]);
        break;

    case 'empty_trash':
        $expiredOnly = !empty($_POST['expired_only']);
        $res = emptyMediaTrash($expiredOnly);
        if (!$res['ok']) {
            jsonResponse($res, 500);
        }
        jsonResponse($res);
        break;

    case 'rename':
        $id = (int) ($_POST['id'] ?? 0);
        $newName = trim((string) ($_POST['new_name'] ?? ''));
        $res = renameMediaAssetSafely($id, $newName);
        if (!$res['ok']) {
            jsonResponse($res, 422);
        }
        jsonResponse($res);
        break;

    case 'reorganize_batch':
        $batchSize = max(1, min(50, (int) ($_POST['batch_size'] ?? 10)));
        $res = runMediaReorganizationBatch($batchSize);
        jsonResponse($res, $res['ok'] ? 200 : 500);
        break;

    case 'generate_thumbs_batch':
        $batchSize = max(1, min(20, (int) ($_POST['batch_size'] ?? 10)));
        $res = generateMissingMediaThumbsBatch($batchSize);
        jsonResponse($res, $res['ok'] ? 200 : 500);
        break;

    case 'ai_edit':
        $imageData = (string) ($_POST['image_data_url'] ?? '');
        $mimeType  = (string) ($_POST['mime_type'] ?? 'image/png');
        $prompt    = trim((string) ($_POST['prompt'] ?? ''));
        $mode      = trim((string) ($_POST['mode'] ?? 'remove_bg'));

        $res = geminiEditMediaImage($imageData, $mimeType, $prompt, $mode);
        if (!$res['ok']) {
            jsonResponse($res, 422);
        }
        jsonResponse($res);
        break;

    case 'ai_alt':
        $id = (int) ($_POST['id'] ?? 0);
        $rel = getMediaAssetRelativePath($id);
        $resolved = $rel !== null ? mediaResolveRelativePath($rel) : null;
        if (!$resolved || !is_file($resolved['abs_path'])) {
            jsonResponse(['ok' => false, 'error' => 'فایل تصویر یافت نشد.'], 404);
        }
        $ai = geminiGenerateMediaAltText($resolved['abs_path']);
        if (!$ai['ok']) {
            jsonResponse(['ok' => false, 'error' => $ai['error']], 422);
        }
        updateMediaAssetMeta($id, ['title' => $ai['title'], 'alt_text' => $ai['alt_text']]);
        jsonResponse(['ok' => true, 'title' => $ai['title'], 'alt_text' => $ai['alt_text']]);
        break;

    default:
        jsonResponse(['ok' => false, 'error' => 'عملیات نامعتبر است.'], 400);
}

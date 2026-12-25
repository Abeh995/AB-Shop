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
            'folder' => trim((string) ($_GET['folder'] ?? 'all')),
            'color'  => trim((string) ($_GET['color'] ?? 'all')),
            'usage'  => trim((string) ($_GET['usage'] ?? 'all')),
            'alpha'  => trim((string) ($_GET['alpha'] ?? 'all')),
            'search' => trim((string) ($_GET['q'] ?? '')),
            'sort'   => trim((string) ($_GET['sort'] ?? 'newest')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(12, min(60, (int) ($_GET['per_page'] ?? 36)));
        $data = getMediaLibraryData($filters, $page, $perPage);
        jsonResponse(array_merge(['ok' => true], $data));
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
        $saveMode = trim((string) ($_POST['save_mode'] ?? 'new')); // 'new' or 'replace'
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
        $force = !empty($_POST['force']);
        $res = deleteMediaAssetSafely($id, $force);
        if (!$res['ok']) {
            jsonResponse($res, !empty($res['in_use']) ? 409 : 422);
        }
        jsonResponse(['ok' => true]);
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
        $stmt = db()->prepare("SELECT relative_path FROM media_assets WHERE id = ?");
        $stmt->execute([$id]);
        $rel = (string) $stmt->fetchColumn();
        $resolved = $rel !== '' ? mediaResolveRelativePath($rel) : null;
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

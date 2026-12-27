<?php
/**
 * Lightweight batched thumbnail proxy for shared-hosting environments.
 *
 * Reduces 12-24 simultaneous /img.php PHP-FPM requests into a single cached
 * JSON response returning base64 data URIs for small product thumbnails.
 *
 * Security guarantees:
 * - Zero DB bootstrap, zero session lock.
 * - Strict /uploads/ realpath containment (blocks traversal & symlink escapes).
 * - Allow-listed raster extensions only (no SVG/scripts).
 * - Only small files (<= 85 KB per image, max 24 files, <= 1.2 MB total raw).
 * - ETag + conditional GET (304) with long-lived immutable Cache-Control.
 */

$mimeMap = [
    'webp' => 'image/webp',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
];

$maxItems = 24;
$maxSingleBytes = 87040; // 85 KB per thumbnail
$maxTotalBytes = 1258291; // 1.2 MB total raw bytes per batch

$rawList = $_GET['f'] ?? '';
if (!is_string($rawList) || trim($rawList) === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Missing f parameter'], JSON_UNESCAPED_SLASHES);
    exit;
}

$uploadsRoot = realpath(__DIR__ . '/uploads');
if (!$uploadsRoot) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Uploads root unavailable'], JSON_UNESCAPED_SLASHES);
    exit;
}
$uploadsPrefix = rtrim($uploadsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

$parts = explode(',', $rawList);
$cleanKeys = [];
foreach ($parts as $part) {
    $key = ltrim(str_replace('\\', '/', trim($part)), '/');
    if (strncmp($key, 'uploads/', 8) === 0) {
        $key = substr($key, 8);
    }
    if ($key === '' || strpos($key, "\0") !== false || strpos($key, '..') !== false) {
        continue;
    }
    // Reject hidden segments
    $segments = array_values(array_filter(explode('/', $key), static fn($s) => $s !== ''));
    $valid = !empty($segments);
    foreach ($segments as $seg) {
        if ($seg === '.' || $seg === '..' || $seg[0] === '.') {
            $valid = false;
            break;
        }
    }
    if (!$valid) {
        continue;
    }
    $norm = implode('/', $segments);
    $cleanKeys[$norm] = $norm;
    if (count($cleanKeys) >= $maxItems) {
        break;
    }
}

if (empty($cleanKeys)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'No valid image keys'], JSON_UNESCAPED_SLASHES);
    exit;
}

ksort($cleanKeys, SORT_STRING);

$resolvedFiles = [];
$etagParts = [];
$totalBytes = 0;

foreach ($cleanKeys as $key) {
    $ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));
    $mime = $mimeMap[$ext] ?? null;
    if (!$mime) {
        continue;
    }
    $absPath = realpath($uploadsRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key));
    if (!$absPath || strncmp($absPath, $uploadsPrefix, strlen($uploadsPrefix)) !== 0 || !is_file($absPath)) {
        continue;
    }
    $size = filesize($absPath);
    if ($size === false || $size <= 0 || $size > $maxSingleBytes) {
        continue;
    }
    if ($totalBytes + $size > $maxTotalBytes) {
        break;
    }
    $mtime = filemtime($absPath);
    $totalBytes += $size;
    $resolvedFiles[$key] = [
        'path' => $absPath,
        'mime' => $mime,
    ];
    $etagParts[] = $key . ':' . $mtime . ':' . $size;
}

$etag = '"' . md5(implode('|', $etagParts)) . '"';
$ifNoneMatch = trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
if ($ifNoneMatch !== '' && $ifNoneMatch === $etag) {
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=86400, immutable');
    http_response_code(304);
    exit;
}

$images = [];
foreach ($resolvedFiles as $key => $meta) {
    $raw = @file_get_contents($meta['path']);
    if ($raw === false) {
        continue;
    }
    $images[$key] = 'data:' . $meta['mime'] . ';base64,' . base64_encode($raw);
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('ETag: ' . $etag);
header('Cache-Control: public, max-age=86400, immutable');
echo json_encode([
    'ok'     => true,
    'images' => $images,
], JSON_UNESCAPED_SLASHES);

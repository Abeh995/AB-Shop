<?php
declare(strict_types=1);

requireAdmin();

$pageTitle = 'گالری رسانه و استودیو تصویر';
$activeNav = 'products';
$pageTone  = 'purple';

$filters = [
    'folder' => trim((string) ($_GET['folder'] ?? 'all')),
    'color'  => trim((string) ($_GET['color'] ?? 'all')),
    'usage'  => trim((string) ($_GET['usage'] ?? 'all')),
    'alpha'  => trim((string) ($_GET['alpha'] ?? 'all')),
    'search' => trim((string) ($_GET['q'] ?? '')),
    'sort'   => trim((string) ($_GET['sort'] ?? 'newest')),
];
$page = max(1, (int) ($_GET['page'] ?? 1));

$data = getMediaLibraryData($filters, $page, 36);
$backgrounds = function_exists('getProductBackgroundsList') ? getProductBackgroundsList() : [];
$geminiStatus = function_exists('getGeminiConfigurationStatus') ? getGeminiConfigurationStatus() : ['configured' => false];

renderView('admin/media', [
    'pageTitle'    => $pageTitle,
    'activeNav'    => $activeNav,
    'pageTone'     => $pageTone,
    'filters'      => $filters,
    'items'        => $data['items'],
    'kpis'         => $data['kpis'],
    'pagination'   => $data['pagination'],
    'backgrounds'  => $backgrounds,
    'geminiReady'  => (bool) ($geminiStatus['configured'] ?? false),
    'folders'      => mediaLibraryFolders(),
]);

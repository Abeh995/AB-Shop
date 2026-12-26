<?php
/**
 * Media Library Folder Tree Sidebar (Desktop) & Horizontal Chip Rail (Mobile)
 * Pure presentation: populated dynamically by admin-media.js via action=folder_tree.
 */
$activeFolder = (string) ($filters['folder'] ?? 'all');
$activeTrash = !empty($filters['trash']) && $filters['trash'] !== '0';
$totalCount = (int) ($kpis['total_count'] ?? 0);
$orphanCount = (int) ($kpis['orphan_count'] ?? 0);
$trashCount = (int) ($kpis['trash_count'] ?? 0);
?>
<!-- Mobile Horizontal Scrollable Chips (< 1024px) -->
<nav class="ab-media-folder-chips" id="abMediaFolderChips" aria-label="پوشه‌های رسانه">
    <button type="button" class="ab-media-chip<?= (!$activeTrash && $activeFolder === 'all') ? ' is-active' : '' ?>"
            data-nav-mode="folder" data-nav-folder="all" data-nav-brand="all">
        <span>همه</span>
        <span class="ab-media-chip__count" data-chip-count="all"><?= e(toPersianDigits((string) $totalCount)) ?></span>
    </button>
    <button type="button" class="ab-media-chip<?= (!$activeTrash && $activeFolder === 'products') ? ' is-active' : '' ?>"
            data-nav-mode="folder" data-nav-folder="products" data-nav-brand="all">
        <span>محصولات</span>
        <span class="ab-media-chip__count" data-chip-count="products">-</span>
    </button>
    <span class="ab-media-folder-chips__brands" id="abMediaMobileBrands"></span>
    <button type="button" class="ab-media-chip" data-nav-mode="no_brand" data-nav-folder="products" data-nav-brand="__none__">
        <span>بدون برند</span>
        <span class="ab-media-chip__count" data-chip-count="no_brand">-</span>
    </button>
    <button type="button" class="ab-media-chip" data-nav-mode="orphan" data-nav-folder="all" data-nav-brand="all">
        <span>یتیم</span>
        <span class="ab-media-chip__count" data-chip-count="orphan"><?= e(toPersianDigits((string) $orphanCount)) ?></span>
    </button>
    <button type="button" class="ab-media-chip<?= (!$activeTrash && $activeFolder === 'branding') ? ' is-active' : '' ?>"
            data-nav-mode="folder" data-nav-folder="branding" data-nav-brand="all">
        <span>برندینگ</span>
        <span class="ab-media-chip__count" data-chip-count="branding">-</span>
    </button>
    <button type="button" class="ab-media-chip<?= (!$activeTrash && $activeFolder === 'brands') ? ' is-active' : '' ?>"
            data-nav-mode="folder" data-nav-folder="brands" data-nav-brand="all">
        <span>لیبل برندها</span>
        <span class="ab-media-chip__count" data-chip-count="brands">-</span>
    </button>
    <button type="button" class="ab-media-chip ab-media-chip--trash<?= $activeTrash ? ' is-active' : '' ?>"
            data-nav-mode="trash" data-nav-folder="trash" data-nav-brand="all">
        <span>سطل زباله</span>
        <span class="ab-media-chip__count ab-media-chip__count--danger" data-chip-count="trash"><?= e(toPersianDigits((string) $trashCount)) ?></span>
    </button>
</nav>

<!-- Desktop 3-Column Right Sidebar (in RTL) -->
<aside class="ab-media-sidebar" id="abMediaSidebar" aria-label="درخت پوشه‌های رسانه">
    <div class="ab-media-sidebar__head">
        <span class="ab-media-sidebar__title">پوشه‌ها</span>
    </div>

    <ul class="ab-media-tree" id="abMediaFolderTree">
        <li>
            <button type="button" class="ab-media-tree__item<?= (!$activeTrash && $activeFolder === 'all') ? ' is-active' : '' ?>"
                    data-nav-mode="folder" data-nav-folder="all" data-nav-brand="all">
                <span class="ab-media-tree__label">همه تصاویر</span>
                <span class="ab-media-tree__badge" data-tree-count="all"><?= e(toPersianDigits((string) $totalCount)) ?></span>
            </button>
        </li>

        <li class="ab-media-tree__group is-expanded" id="abMediaProductsGroup">
            <div class="ab-media-tree__row">
                <button type="button" class="ab-media-tree__toggle" id="abMediaProductsToggle" aria-expanded="true" aria-label="باز و بسته کردن برندها">▾</button>
                <button type="button" class="ab-media-tree__item<?= (!$activeTrash && $activeFolder === 'products') ? ' is-active' : '' ?>"
                        data-nav-mode="folder" data-nav-folder="products" data-nav-brand="all">
                    <span class="ab-media-tree__label">محصولات</span>
                    <span class="ab-media-tree__badge" data-tree-count="products">-</span>
                </button>
            </div>
            <ul class="ab-media-tree__children" id="abMediaBrandTree">
                <li class="ab-media-tree__hint">در حال بارگذاری...</li>
            </ul>
        </li>

        <li>
            <button type="button" class="ab-media-tree__item"
                    data-nav-mode="no_brand" data-nav-folder="products" data-nav-brand="__none__">
                <span class="ab-media-tree__label">بدون برند</span>
                <span class="ab-media-tree__badge" data-tree-count="no_brand">-</span>
            </button>
        </li>

        <li>
            <button type="button" class="ab-media-tree__item"
                    data-nav-mode="orphan" data-nav-folder="all" data-nav-brand="all">
                <span class="ab-media-tree__label">بلااستفاده / یتیم</span>
                <span class="ab-media-tree__badge ab-media-tree__badge--warn" data-tree-count="orphan"><?= e(toPersianDigits((string) $orphanCount)) ?></span>
            </button>
        </li>

        <li class="ab-media-tree__divider" aria-hidden="true"></li>

        <li>
            <button type="button" class="ab-media-tree__item<?= (!$activeTrash && $activeFolder === 'branding') ? ' is-active' : '' ?>"
                    data-nav-mode="folder" data-nav-folder="branding" data-nav-brand="all">
                <span class="ab-media-tree__label">برندینگ و بنرها</span>
                <span class="ab-media-tree__badge" data-tree-count="branding">-</span>
            </button>
        </li>

        <li>
            <button type="button" class="ab-media-tree__item<?= (!$activeTrash && $activeFolder === 'brands') ? ' is-active' : '' ?>"
                    data-nav-mode="folder" data-nav-folder="brands" data-nav-brand="all">
                <span class="ab-media-tree__label">لیبل برندها</span>
                <span class="ab-media-tree__badge" data-tree-count="brands">-</span>
            </button>
        </li>

        <li class="ab-media-tree__divider" aria-hidden="true"></li>

        <li>
            <button type="button" class="ab-media-tree__item ab-media-tree__item--trash<?= $activeTrash ? ' is-active' : '' ?>"
                    data-nav-mode="trash" data-nav-folder="trash" data-nav-brand="all">
                <span class="ab-media-tree__label">سطل زباله</span>
                <span class="ab-media-tree__badge ab-media-tree__badge--danger" data-tree-count="trash"><?= e(toPersianDigits((string) $trashCount)) ?></span>
            </button>
        </li>
    </ul>
</aside>

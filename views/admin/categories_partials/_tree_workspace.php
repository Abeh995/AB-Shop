<?php
/**
 * Categories Interactive Tree Workspace Partial (views/admin/categories_partials/_tree_workspace.php)
 * Renders unified toolbar + Desktop hierarchical table + Mobile touch cards.
 * Pure presentation: 0 SQL, 0 $_POST.
 */

$hasChildrenMap = [];
$nameByIdMap = [];
foreach ($categories as $catItem) {
    $cid = (int) $catItem['id'];
    $nameByIdMap[$cid] = $catItem['name'];
    if ($catItem['parent_id'] !== null) {
        $hasChildrenMap[(int) $catItem['parent_id']] = true;
    }
}
$hasAnyHierarchy = !empty($hasChildrenMap);
?>

<section class="ab-card cat-tree-card">
    <header class="ab-toolbar cat-tree-toolbar">
        <div class="ab-toolbar__lead">
            <div class="ab-toolbar__search cat-search-wrap">
                <input type="search"
                       id="catSearchInput"
                       class="ab-input ab-input--search"
                       placeholder="جستجوی سریع دسته یا اسلاگ..."
                       autocomplete="off"
                       aria-label="جستجوی سریع دسته یا اسلاگ">
            </div>

            <div class="cat-tree-filters" role="group" aria-label="فیلتر دسته‌بندی‌ها">
                <button type="button" class="cat-chip active" data-filter="all">همه (<?= toPersianDigits((string) count($categories)) ?>)</button>
                <button type="button" class="cat-chip" data-filter="root">اصلی (<?= toPersianDigits((string) $stats['root_count']) ?>)</button>
                <button type="button" class="cat-chip" data-filter="active">فعال (<?= toPersianDigits((string) $stats['active_count']) ?>)</button>
                <button type="button" class="cat-chip" data-filter="empty">فاقد کالا (<?= toPersianDigits((string) $stats['empty_count']) ?>)</button>
            </div>
        </div>

        <?php if ($hasAnyHierarchy): ?>
            <div class="ab-toolbar__actions">
                <button type="button" class="ab-btn ab-btn--ghost ab-btn--sm" id="catToggleAllTree" data-expanded="true">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                    <span>بستن همه شاخه‌ها</span>
                </button>
            </div>
        <?php endif; ?>
    </header>

    <?php if (empty($categories)): ?>
        <?php component('empty_state', [
            'title'       => 'هنوز دسته‌بندی‌ای تعریف نشده است',
            'description' => 'با زدن دکمه «+ دسته‌بندی جدید» اولین دسته فروشگاه را ایجاد کنید.',
            'icon'        => '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
        ]); ?>
    <?php else: ?>
        <!-- Desktop Full-Width Tree Table -->
        <div class="cat-desktop-table-wrap">
            <table class="cat-tree-table" id="catTreeTable">
                <thead class="cat-thead">
                    <tr>
                        <th class="cat-th">ساختار درختی و عنوان دسته</th>
                        <th class="cat-th cat-col-parent">دسته والد</th>
                        <th class="cat-th cat-th-center cat-col-count">کالاهای متصل</th>
                        <th class="cat-th cat-th-center cat-col-sort">ترتیب نمایش</th>
                        <th class="cat-th cat-th-center cat-col-status">وضعیت</th>
                        <th class="cat-th cat-th-center cat-col-actions">عملیات</th>
                    </tr>
                </thead>
                <tbody id="catTableBody">
                <?php foreach ($categories as $c):
                    $cid = (int) $c['id'];
                    $depth = (int) $c['depth'];
                    $parentId = $c['parent_id'] !== null ? (int) $c['parent_id'] : 0;
                    $isRoot = $depth === 0;
                    $pCount = (int) $c['product_count'];
                    $slug = $c['slug'] ?? '';
                    $hasChildren = !empty($hasChildrenMap[$cid]);
                    $parentName = $parentId > 0 ? ($nameByIdMap[$parentId] ?? 'والد') : '';
                    $isActive = !empty($c['is_active']);
                ?>
                    <tr class="cat-row cat-depth-<?= $depth ?>"
                        id="cat-row-<?= $cid ?>"
                        data-id="<?= $cid ?>"
                        data-parent-id="<?= $parentId ?>"
                        data-depth="<?= $depth ?>"
                        data-name="<?= e($c['name']) ?>"
                        data-slug="<?= e($slug) ?>"
                        data-count="<?= $pCount ?>"
                        data-active="<?= $isActive ? '1' : '0' ?>"
                        data-has-children="<?= $hasChildren ? '1' : '0' ?>">

                        <td class="cat-td">
                            <div class="cat-name-cell">
                                <?php if ($depth > 0): ?>
                                    <span class="cat-tree-branch" aria-hidden="true"></span>
                                <?php endif; ?>

                                <?php if ($hasChildren): ?>
                                    <button type="button" class="cat-tree-toggle" data-id="<?= $cid ?>" aria-expanded="true" title="باز یا بسته کردن زیردسته‌ها">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                                    </button>
                                <?php elseif ($hasAnyHierarchy && $isRoot): ?>
                                    <span class="cat-tree-spacer" aria-hidden="true"></span>
                                <?php endif; ?>

                                <?php if (!empty($c['image'])): ?>
                                    <div class="cat-thumb-box">
                                        <img src="<?= e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $c['image'], 320)) ?>" class="cat-thumb-img" alt="<?= e($c['name']) ?>" loading="lazy" decoding="async">
                                    </div>
                                <?php else: ?>
                                    <div class="cat-node-icon <?= !$isRoot ? 'is-sub' : '' ?>" aria-hidden="true">
                                        <?php if ($isRoot): ?>
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                                        <?php else: ?>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="cat-name-group">
                                    <button type="button" class="cat-title-text btn-cat-edit" data-id="<?= $cid ?>" title="کلیک جهت ویرایش">
                                        <?= e($c['name']) ?>
                                    </button>
                                    <span class="cat-slug-label" dir="ltr">/category/<?= e($slug) ?></span>
                                </div>
                            </div>
                        </td>

                        <td class="cat-td">
                            <?php if ($isRoot): ?>
                                <span class="ab-badge" data-tone="indigo">دسته اصلی</span>
                            <?php else: ?>
                                <span class="ab-badge" data-tone="slate"><?= e($parentName) ?></span>
                            <?php endif; ?>
                        </td>

                        <td class="cat-td cat-td-center">
                            <a href="products.php?category_id=<?= $cid ?>"
                               class="cat-count-pill <?= $pCount > 0 ? 'has-items' : 'is-empty' ?>"
                               title="مشاهده کالاهای این دسته">
                                <span><?= toPersianDigits((string) $pCount) ?></span>
                                <span class="cat-count-unit">کالا</span>
                            </a>
                        </td>

                        <td class="cat-td cat-td-center">
                            <div class="cat-sort-stepper" data-id="<?= $cid ?>">
                                <button type="button" class="cat-sort-btn" data-delta="-1" aria-label="کاهش ترتیب">−</button>
                                <input type="number" class="cat-sort-input" value="<?= (int) $c['sort_order'] ?>" data-id="<?= $cid ?>" aria-label="ترتیب نمایش <?= e($c['name']) ?>">
                                <button type="button" class="cat-sort-btn" data-delta="1" aria-label="افزایش ترتیب">+</button>
                            </div>
                        </td>

                        <td class="cat-td cat-td-center">
                            <label class="cat-switch" title="تغییر وضعیت انتشار">
                                <input type="checkbox" class="cat-switch-row-input" data-id="<?= $cid ?>" <?= $isActive ? 'checked' : '' ?> aria-label="وضعیت انتشار <?= e($c['name']) ?>">
                                <span class="cat-slider"></span>
                            </label>
                        </td>

                        <td class="cat-td cat-td-center">
                            <div class="cat-actions-group">
                                <?php if ($depth < 2): ?>
                                    <button type="button" class="cat-icon-btn btn-cat-add-child" data-parent-id="<?= $cid ?>" title="افزودن زیردسته به <?= e($c['name']) ?>">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    </button>
                                <?php endif; ?>

                                <button type="button" class="cat-icon-btn btn-cat-edit" data-id="<?= $cid ?>" title="ویرایش دسته‌بندی">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                </button>

                                <a href="/category/<?= rawurlencode($slug) ?>" target="_blank" class="cat-icon-btn" title="مشاهده در فروشگاه">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                </a>

                                <form method="post" action="categories.php" onsubmit="return confirm('آیا از حذف دسته‌بندی «<?= e(addslashes($c['name'])) ?>» اطمینان دارید؟');" class="cat-inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $cid ?>">
                                    <button type="submit" class="cat-icon-btn btn-cat-del" title="حذف دسته">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Mobile Touch-Friendly Tree Cards (<= 768px) -->
        <div class="cat-mobile-list" id="catMobileList">
            <?php foreach ($categories as $c):
                $cid = (int) $c['id'];
                $depth = (int) $c['depth'];
                $parentId = $c['parent_id'] !== null ? (int) $c['parent_id'] : 0;
                $isRoot = $depth === 0;
                $pCount = (int) $c['product_count'];
                $slug = $c['slug'] ?? '';
                $hasChildren = !empty($hasChildrenMap[$cid]);
                $parentName = $parentId > 0 ? ($nameByIdMap[$parentId] ?? 'والد') : '';
                $isActive = !empty($c['is_active']);
            ?>
                <article class="cat-mobile-card cat-depth-<?= $depth ?>"
                         id="cat-card-<?= $cid ?>"
                         data-id="<?= $cid ?>"
                         data-parent-id="<?= $parentId ?>"
                         data-depth="<?= $depth ?>"
                         data-name="<?= e($c['name']) ?>"
                         data-slug="<?= e($slug) ?>"
                         data-count="<?= $pCount ?>"
                         data-active="<?= $isActive ? '1' : '0' ?>"
                         data-has-children="<?= $hasChildren ? '1' : '0' ?>">

                    <div class="cat-mobile-card__head">
                        <div class="cat-mobile-card__identity">
                            <?php if ($hasChildren): ?>
                                <button type="button" class="cat-tree-toggle" data-id="<?= $cid ?>" aria-expanded="true" aria-label="باز یا بسته کردن زیردسته‌ها">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                            <?php endif; ?>

                            <?php if (!empty($c['image'])): ?>
                                <div class="cat-thumb-box cat-thumb-box--lg">
                                    <img src="<?= e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $c['image'], 320)) ?>" class="cat-thumb-img" alt="<?= e($c['name']) ?>" loading="lazy" decoding="async">
                                </div>
                            <?php else: ?>
                                <div class="cat-node-icon cat-node-icon--lg <?= !$isRoot ? 'is-sub' : '' ?>" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                                </div>
                            <?php endif; ?>

                            <div class="cat-name-group">
                                <button type="button" class="cat-title-text btn-cat-edit" data-id="<?= $cid ?>"><?= e($c['name']) ?></button>
                                <span class="cat-slug-label" dir="ltr">/category/<?= e($slug) ?></span>
                            </div>
                        </div>

                        <label class="cat-switch" title="تغییر وضعیت انتشار">
                            <input type="checkbox" class="cat-switch-row-input" data-id="<?= $cid ?>" <?= $isActive ? 'checked' : '' ?> aria-label="وضعیت انتشار <?= e($c['name']) ?>">
                            <span class="cat-slider"></span>
                        </label>
                    </div>

                    <div class="cat-mobile-card__meta">
                        <div class="cat-mobile-card__badges">
                            <?php if ($isRoot): ?>
                                <span class="ab-badge" data-tone="indigo">دسته اصلی</span>
                            <?php else: ?>
                                <span class="ab-badge" data-tone="slate">والد: <?= e($parentName) ?></span>
                            <?php endif; ?>

                            <a href="products.php?category_id=<?= $cid ?>" class="cat-count-pill <?= $pCount > 0 ? 'has-items' : 'is-empty' ?>">
                                <span><?= toPersianDigits((string) $pCount) ?> کالا</span>
                            </a>
                        </div>

                        <div class="cat-sort-stepper" data-id="<?= $cid ?>">
                            <button type="button" class="cat-sort-btn" data-delta="-1" aria-label="کاهش ترتیب">−</button>
                            <input type="number" class="cat-sort-input" value="<?= (int) $c['sort_order'] ?>" data-id="<?= $cid ?>" aria-label="ترتیب نمایش <?= e($c['name']) ?>">
                            <button type="button" class="cat-sort-btn" data-delta="1" aria-label="افزایش ترتیب">+</button>
                        </div>
                    </div>

                    <div class="cat-mobile-card__actions">
                        <button type="button" class="ab-btn ab-btn--secondary ab-btn--sm btn-cat-edit" data-id="<?= $cid ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            <span>ویرایش</span>
                        </button>

                        <?php if ($depth < 2): ?>
                            <button type="button" class="ab-btn ab-btn--ghost ab-btn--sm btn-cat-add-child" data-parent-id="<?= $cid ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                <span>زیردسته</span>
                            </button>
                        <?php endif; ?>

                        <a href="/category/<?= rawurlencode($slug) ?>" target="_blank" class="ab-btn ab-btn--ghost ab-btn--sm" aria-label="مشاهده در فروشگاه">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        </a>

                        <form method="post" action="categories.php" onsubmit="return confirm('آیا از حذف دسته‌بندی «<?= e(addslashes($c['name'])) ?>» اطمینان دارید؟');" class="cat-inline-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $cid ?>">
                            <button type="submit" class="ab-btn ab-btn--ghost ab-btn--sm cat-mobile-del-btn" aria-label="حذف دسته">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            </button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div id="catEmptySearch" class="cat-empty-search" hidden>
            <p>هیچ دسته‌بندی‌ای با این جستجو یا فیلتر پیدا نشد.</p>
        </div>
    <?php endif; ?>
</section>

<?php
/**
 * Tags Split-View & Inspector Tab (views/admin/tags_partials/_tab_tags.php)
 * Features: Inline Quick-Add, Live Search/Sort, Split-View Inspector, Lazy Products Preview, Bulk Delete & Merge.
 */
?>

<!-- Inline Quick-Add Bar -->
<section class="tags-quick-add" aria-label="افزودن سریع برچسب">
    <form class="tags-quick-add__form" id="quickAddTagForm" method="post" action="/admin/tags.php">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="text" name="name" id="quickTagName" class="ab-input" placeholder="عنوان برچسب جدید (مثلاً: جوراب نخی پاییزی)..." required autocomplete="off">
        <input type="text" name="slug" id="quickTagSlug" class="ab-input ab-num" dir="ltr" placeholder="نامک سئو (خودکار یا دستی)" autocomplete="off">
        <button type="submit" class="ab-btn ab-btn--primary" id="quickTagSubmit">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            <span>افزودن سریع</span>
        </button>
    </form>
    <div class="tags-quick-add__preview" id="quickSlugPreviewWrap" hidden>
        <span>پیش‌نمایش لینک سئو:</span>
        <code class="ab-code ab-num" dir="ltr" id="quickSlugPreview">/tag/...</code>
    </div>
</section>

<!-- Split-View Workstation -->
<div class="tags-split" id="tagsSplitRoot" data-split-view="master">

    <!-- Master Pane: Search, Sort & Tags List -->
    <section class="tags-master-card" aria-label="فهرست برچسب‌ها">
        <div class="tags-master-toolbar">
            <div class="tags-master-toolbar__search">
                <input type="search" id="tagsSearchInput" value="<?= e($search) ?>"
                       placeholder="جستجوی زنده برچسب یا اسلاگ..."
                       class="ab-input ab-input--sm" autocomplete="off">
            </div>
            <div class="tags-master-toolbar__controls">
                <select id="tagsSortSelect" class="ab-select ab-select--sm" aria-label="مرتب‌سازی برچسب‌ها">
                    <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>پرمصرف‌ترین</option>
                    <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>الفبایی</option>
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>جدیدترین</option>
                    <option value="unused" <?= $sort === 'unused' ? 'selected' : '' ?>>بدون استفاده</option>
                </select>
                <?php if ($stats['unused_tags'] > 0): ?>
                    <form method="post" action="/admin/tags.php" onsubmit="return confirm('آیا از پاکسازی تمام برچسب‌های بدون استفاده اطمینان دارید؟');" class="ab-inline-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="cleanup">
                        <button type="submit" class="ab-btn ab-btn--outline ab-btn--sm">
                            پاکسازی (<?= toPersianDigits((string)$stats['unused_tags']) ?>)
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="tags-list" id="tagsListContainer">
            <?php if (empty($tags)): ?>
                <div class="ab-empty" id="tagsEmptyState">
                    <p class="ab-empty__title">هیچ برچسبی یافت نشد</p>
                    <p class="ab-empty__desc">از نوار بالا می‌توانید بلافاصله برچسب جدید بسازید.</p>
                </div>
            <?php else: ?>
                <?php foreach ($tags as $t): ?>
                    <?php
                    $tid = (int)$t['id'];
                    $cnt = (int)$t['products_count'];
                    $isSelected = $selectedTag && (int)$selectedTag['id'] === $tid;
                    ?>
                    <div class="tags-row <?= $isSelected ? 'is-active' : '' ?>"
                         data-tag-row
                         data-id="<?= $tid ?>"
                         data-name="<?= e($t['name']) ?>"
                         data-slug="<?= e($t['slug']) ?>"
                         data-count="<?= $cnt ?>"
                         data-created="<?= e(appDateTime($t['created_at'], 'shamsi')) ?>"
                         data-search="<?= e($t['name'] . ' ' . $t['slug']) ?>">
                        <label class="tags-row__check" onclick="event.stopPropagation()">
                            <input type="checkbox" class="ab-checkbox" data-tag-checkbox value="<?= $tid ?>" aria-label="انتخاب <?= e($t['name']) ?>">
                        </label>
                        <div class="tags-row__main">
                            <div class="tags-row__title-line">
                                <span class="tags-row__name"><?= e($t['name']) ?></span>
                            </div>
                            <div class="tags-row__meta">
                                <code class="tags-row__slug" dir="ltr"><?= e($t['slug']) ?></code>
                                <span class="ab-num"><?= e(appDateTime($t['created_at'], 'shamsi')) ?></span>
                            </div>
                        </div>
                        <div class="tags-row__count">
                            <?php if ($cnt > 0): ?>
                                <span class="ab-badge" data-tone="purple"><?= toPersianDigits((string)$cnt) ?> کالا</span>
                            <?php else: ?>
                                <span class="ab-badge" data-tone="neutral">بدون کالا</span>
                            <?php endif; ?>
                        </div>
                        <span class="tags-row__chevron ab-text-muted" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <!-- Detail Pane: Sticky Live Inspector (Desktop) / Slide-in Detail (Mobile) -->
    <aside class="tags-inspector" id="tagsInspector" aria-label="جزئیات و ویرایش برچسب">
        <div class="tags-inspector__header">
            <div class="ab-cluster ab-cluster--sm">
                <button type="button" class="ab-btn ab-btn--outline ab-btn--sm tags-inspector__back" id="inspectorBackBtn">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                    <span>بازگشت</span>
                </button>
                <strong class="ab-text-sm" id="inspectorTitle">
                    <?= $selectedTag ? 'ویرایش: ' . e($selectedTag['name']) : 'یک برچسب را انتخاب کنید' ?>
                </strong>
            </div>
            <?php if ($selectedTag): ?>
                <span class="ab-badge ab-num" data-tone="purple" id="inspectorCountBadge">
                    <?= toPersianDigits((string)$selectedTag['products_count']) ?> کالا
                </span>
            <?php else: ?>
                <span class="ab-badge ab-num" data-tone="neutral" id="inspectorCountBadge" hidden></span>
            <?php endif; ?>
        </div>

        <div class="tags-inspector__body" id="inspectorBody" <?= $selectedTag ? '' : 'hidden' ?>>
            <form method="post" action="/admin/tags.php" id="inspectorEditForm" class="ab-stack ab-stack--sm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="inspectorTagId" value="<?= (int)($selectedTag['id'] ?? 0) ?>">

                <div class="ab-field">
                    <label for="inspectorNameInput" class="ab-field__label">
                        عنوان برچسب (فارسی) <span class="ab-field__required">*</span>
                    </label>
                    <input type="text" name="name" id="inspectorNameInput" class="ab-input" required
                           value="<?= e($selectedTag['name'] ?? '') ?>">
                </div>

                <div class="ab-field">
                    <label for="inspectorSlugInput" class="ab-field__label">نامک در آدرس سئو (Slug)</label>
                    <input type="text" name="slug" id="inspectorSlugInput" class="ab-input ab-num" dir="ltr"
                           value="<?= e($selectedTag['slug'] ?? '') ?>">
                </div>

                <!-- Live Storefront SEO URL Preview + Copy -->
                <div class="tags-seo-box">
                    <span class="ab-text-xs ab-text-muted">آدرس صفحه برچسب در ویترین فروشگاه:</span>
                    <div class="tags-seo-box__url" dir="ltr">
                        <span id="inspectorSeoUrl">/tag/<?= e($selectedTag['slug'] ?? '') ?></span>
                        <button type="button" class="ab-btn ab-btn--outline ab-btn--sm" id="copySeoUrlBtn">کپی لینک</button>
                    </div>
                </div>

                <div class="ab-cluster ab-cluster--sm tags-row-between">
                    <button type="submit" class="ab-btn ab-btn--primary" id="inspectorSaveBtn">ذخیره تغییرات</button>
                    <button type="button" class="ab-btn ab-btn--outline ab-btn--danger" id="inspectorDeleteBtn">حذف برچسب</button>
                </div>
            </form>

            <!-- Connected Products Lazy Preview -->
            <div class="tags-products-box">
                <div class="ab-cluster ab-cluster--sm tags-row-between">
                    <strong class="ab-text-sm">کالاهای متصل</strong>
                    <a href="/admin/products.php?tag_id=<?= (int)($selectedTag['id'] ?? 0) ?>"
                       class="ab-text-xs" id="inspectorAllProductsLink">مشاهده همه در کاتالوگ ↗</a>
                </div>
                <div class="tags-products-list" id="inspectorProductsList">
                    <?php if (empty($selectedProducts['items'])): ?>
                        <p class="ab-text-xs ab-text-muted">هنوز کالایی به این برچسب متصل نشده است.</p>
                    <?php else: ?>
                        <?php foreach ($selectedProducts['items'] as $prod): ?>
                            <a href="/admin/product_edit.php?id=<?= (int)$prod['id'] ?>" class="tags-product-mini">
                                <?php if (!empty($prod['image_url'])): ?>
                                    <img src="<?= e($prod['image_url']) ?>" alt="" class="tags-product-mini__thumb" loading="lazy">
                                <?php else: ?>
                                    <span class="tags-product-mini__thumb"></span>
                                <?php endif; ?>
                                <div class="tags-product-mini__info">
                                    <span class="tags-product-mini__name"><?= e($prod['name']) ?></span>
                                    <span class="tags-product-mini__meta ab-num">
                                        <?= toPersianDigits(number_format($prod['effective_price'])) ?> تومان
                                        · موجودی: <?= toPersianDigits((string)$prod['effective_stock']) ?>
                                    </span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="ab-empty" id="inspectorEmptyState" <?= $selectedTag ? 'hidden' : '' ?>>
            <p class="ab-empty__title">برچسبی انتخاب نشده است</p>
            <p class="ab-empty__desc">روی هر برچسب از لیست کلیک کنید تا ویرایش، لینک سئو و کالاهای متصل نمایش داده شود.</p>
        </div>
    </aside>
</div>

<!-- Floating Bulk Action Bar -->
<div class="tags-bulk-bar" id="tagsBulkBar" hidden>
    <span class="ab-text-sm" id="tagsBulkCount">۰ برچسب انتخاب شده</span>
    <div class="tags-bulk-bar__actions">
        <button type="button" class="ab-btn ab-btn--outline ab-btn--sm" id="bulkMergeBtn" disabled>ادغام برچسب‌ها (Merge)</button>
        <button type="button" class="ab-btn ab-btn--danger ab-btn--sm" id="bulkDeleteBtn">حذف گروهی</button>
    </div>
</div>

<!-- Merge Tags Modal -->
<dialog id="mergeTagsModal" class="ab-modal ab-modal--sm" data-ab-modal>
    <header class="ab-modal__header">
        <h3 class="ab-modal__title">ادغام برچسب‌های انتخاب‌شده</h3>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-modal__close" data-ab-modal-close aria-label="بستن">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
    </header>
    <form id="mergeTagsForm">
        <div class="ab-modal__body ab-stack ab-stack--sm">
            <p class="ab-text-xs ab-text-muted">تمام کالاهای متصل به سایر برچسب‌های انتخاب‌شده به برچسب مقصد منتقل شده و برچسب‌های دیگر حذف می‌شوند.</p>
            <div class="ab-field">
                <label for="mergeTargetSelect" class="ab-field__label">برچسب مقصد (باقی‌مانده) <span class="ab-field__required">*</span></label>
                <select id="mergeTargetSelect" class="ab-select" required></select>
            </div>
        </div>
        <footer class="ab-modal__footer">
            <button type="button" class="ab-btn ab-btn--outline" data-ab-modal-close>انصراف</button>
            <button type="submit" class="ab-btn ab-btn--primary" id="mergeSubmitBtn">تایید و ادغام</button>
        </footer>
    </form>
</dialog>

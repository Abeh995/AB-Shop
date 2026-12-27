<div class="ab-media-grid-wrap" id="abMediaGridWrap">
    <div class="ab-media-drop-overlay">
        <span>فایل‌ها را اینجا رها کنید تا در گالری آپلود شوند</span>
    </div>

    <div class="ab-media-grid-head">
        <nav class="ab-media-breadcrumb" id="abMediaBreadcrumb" aria-label="مسیر فعلی">
            <button type="button" class="ab-media-breadcrumb__item is-current" data-crumb-folder="all">همه تصاویر</button>
        </nav>
        <span class="ab-media-grid-count" id="abMediaResultCount"></span>
    </div>

    <div class="ab-media-grid" id="abMediaGrid">
        <?php if (empty($items)): ?>
            <div class="ab-media-empty">
                <strong class="ab-media-empty__title">هیچ تصویری با فیلترهای فعلی یافت نشد.</strong>
                <span class="ab-media-empty__sub">فیلترها را تغییر دهید یا تصویر جدیدی آپلود کنید.</span>
            </div>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
                <?php
                $id = (int) $item['id'];
                $usageCount = (int) ($item['usage_count'] ?? 0);
                $hasAlpha = ((int) ($item['has_alpha'] ?? 0)) === 1;
                $sizeKb = number_format(((int) ($item['file_size'] ?? 0)) / 1024, 0);
                $dimsText = ((int) $item['width'] > 0) ? ((int) $item['width'] . '×' . (int) $item['height']) : 'SVG';
                $colorFamily = trim((string) ($item['color_family'] ?? ''));
                $displayTitle = trim((string) ($item['title'] ?? '')) !== '' ? (string) $item['title'] : (string) $item['filename'];
                $isTrash = !empty($item['deleted_at']);
                $daysRem = isset($item['days_remaining']) ? (int) $item['days_remaining'] : 30;
                $itemJson = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                ?>
                <article class="ab-media-card<?= $isTrash ? ' is-trashed' : '' ?>" data-asset-id="<?= $id ?>" data-asset='<?= e($itemJson ?: '{}') ?>'>
                    <div class="ab-media-card__thumb ab-checkerboard is-img-loading">
                        <label class="ab-media-card__check" title="انتخاب">
                            <input type="checkbox" class="ab-media-select-cb" value="<?= $id ?>">
                        </label>
                        <?php $batchKey = (string) ($item['batch_key'] ?? ''); ?>
                        <img data-src="<?= e($item['thumb_url'] ?? $item['url']) ?>"<?= $batchKey !== '' ? ' data-batch-key="' . e($batchKey) . '"' : '' ?> alt="" decoding="async">
                        <div class="ab-media-card__img-fallback">
                            <span class="ab-media-card__img-fallback-label">خطا در بارگذاری</span>
                            <button type="button" class="ab-btn ab-btn--sm ab-btn--outline ab-media-img-retry">تلاش مجدد</button>
                        </div>
                        <div class="ab-media-card__badges">
                            <?php if ($isTrash): ?>
                                <span class="ab-media-badge ab-media-badge--danger"><?= e(toPersianDigits((string) $daysRem)) ?> روز باقی‌مانده</span>
                            <?php elseif ($hasAlpha): ?>
                                <span class="ab-media-badge ab-media-badge--alpha">شفاف</span>
                            <?php else: ?>
                                <span></span>
                            <?php endif; ?>
                            <?php if (!$isTrash): ?>
                                <?php if ($usageCount === 0): ?>
                                    <span class="ab-media-badge ab-media-badge--orphan">یتیم</span>
                                <?php else: ?>
                                    <span class="ab-media-badge"><?= e(toPersianDigits((string) $usageCount)) ?> محصول</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="ab-media-card__meta">
                        <div class="ab-media-card__title-row">
                            <?php if ($colorFamily !== '' && $colorFamily !== 'all'): ?>
                                <span class="ab-color-dot ab-color-dot--<?= e($colorFamily) ?>" title="<?= e($colorFamily) ?>"></span>
                            <?php endif; ?>
                            <div class="ab-media-card__name" title="<?= e($item['filename']) ?>"><?= e($displayTitle) ?></div>
                        </div>
                        <div class="ab-media-card__sub">
                            <span><?= e(toPersianDigits($dimsText)) ?></span>
                            <span><?= e(toPersianDigits($sizeKb)) ?> KB</span>
                        </div>
                        <?php if ($isTrash): ?>
                            <div class="ab-media-card__trash-actions">
                                <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" data-trash-restore="<?= $id ?>">بازگردانی</button>
                                <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" data-trash-delete="<?= $id ?>">حذف دائم</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php
    $pgPage = max(1, (int) ($pagination['page'] ?? 1));
    $pgPerPage = max(1, (int) ($pagination['per_page'] ?? 24));
    $pgTotalItems = (int) ($pagination['total_items'] ?? 0);
    $pgTotalPages = max(1, (int) ($pagination['total_pages'] ?? 1));
    $pgRemaining = max(0, $pgTotalItems - count($items));
    ?>
    <div id="abMediaPagination" class="ab-media-pagination"
         data-page="<?= $pgPage ?>"
         data-per-page="<?= $pgPerPage ?>"
         data-total-items="<?= $pgTotalItems ?>"
         data-total-pages="<?= $pgTotalPages ?>">
        <?php if ($pgRemaining > 0 && $pgPage < $pgTotalPages): ?>
            <button type="button" class="ab-btn ab-btn--outline ab-media-load-more" id="abMediaLoadMoreBtn"
                    data-next-page="<?= $pgPage + 1 ?>">
                بارگذاری بیشتر (<?= e(toPersianDigits((string) $pgRemaining)) ?> باقی‌مانده)
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="ab-media-grid-wrap" id="abMediaGridWrap">
    <div class="ab-media-drop-overlay">
        <span>فایل‌ها را اینجا رها کنید تا در گالری آپلود شوند</span>
    </div>

    <div class="ab-media-grid" id="abMediaGrid">
        <?php if (empty($items)): ?>
            <div class="ab-media-empty">
                هیچ تصویری با فیلترهای فعلی یافت نشد.
            </div>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
                <?php
                $id = (int) $item['id'];
                $usageCount = (int) ($item['usage_count'] ?? 0);
                $hasAlpha = ((int) ($item['has_alpha'] ?? 0)) === 1;
                $sizeKb = number_format(((int) ($item['file_size'] ?? 0)) / 1024, 0);
                $dimsText = ((int) $item['width'] > 0) ? ((int) $item['width'] . '×' . (int) $item['height']) : 'SVG';
                $itemJson = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                ?>
                <article class="ab-media-card" data-asset-id="<?= $id ?>" data-asset='<?= e($itemJson ?: '{}') ?>'>
                    <div class="ab-media-card__thumb ab-checkerboard">
                        <label class="ab-media-card__check" title="انتخاب">
                            <input type="checkbox" class="ab-media-select-cb" value="<?= $id ?>">
                        </label>
                        <img src="<?= e($item['url']) ?>" alt="<?= e($item['alt_text'] ?? $item['filename']) ?>" loading="lazy" decoding="async">
                        <div class="ab-media-card__badges">
                            <?php if ($hasAlpha): ?>
                                <span class="ab-media-badge ab-media-badge--alpha">شفاف</span>
                            <?php else: ?>
                                <span></span>
                            <?php endif; ?>
                            <?php if ($usageCount === 0): ?>
                                <span class="ab-media-badge ab-media-badge--orphan">یتیم</span>
                            <?php else: ?>
                                <span class="ab-media-badge"><?= e(toPersianDigits((string) $usageCount)) ?> کاربرد</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="ab-media-card__meta">
                        <div class="ab-media-card__name" title="<?= e($item['filename']) ?>"><?= e($item['filename']) ?></div>
                        <div class="ab-media-card__sub">
                            <span><?= e(toPersianDigits($dimsText)) ?></span>
                            <span><?= e(toPersianDigits($sizeKb)) ?> KB</span>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div id="abMediaPagination" class="ab-media-pagination"></div>
</div>

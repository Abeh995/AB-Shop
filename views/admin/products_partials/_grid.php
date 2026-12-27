<?php
/**
 * Visual Grid View for Products Catalog (views/admin/products_partials/_grid.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */
?>
<div class="prod-grid-container" id="prodGridView" hidden>
    <?php if (empty($catalog['items'])): ?>
        <?php component('empty_state', [
            'title'   => 'هیچ محصولی با معیارهای انتخاب‌شده پیدا نشد',
            'message' => 'می‌توانید فیلترها را ریست کنید یا محصول جدیدی اضافه نمایید.',
        ]); ?>
    <?php else: ?>
        <div class="prod-grid-cards">
            <?php foreach ($catalog['items'] as $p):
                $pid = (int)$p['id'];
                $img = !empty($p['image']) ? e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $p['image'], 320)) : '/assets/img/placeholder-sock.svg';
                $hasDiscount = !empty($p['discount_price']) && $p['discount_price'] < $p['price'];
                $effStock = (int)$p['effective_stock'];
                $stockState = $effStock === 0 ? 'danger' : ($effStock <= 3 ? 'warning' : 'success');
                $stockPct = $effStock === 0 ? 0 : min(100, (int)round(($effStock / 20) * 100));
                $variantCount = (int)($p['variant_count'] ?? 0);
                $costVal = !empty($p['cost_price']) ? (int)$p['cost_price'] : 0;
                $saleVal = $hasDiscount ? (int)$p['discount_price'] : (int)$p['price'];
                $marginPct = ($saleVal > 0 && $costVal > 0) ? (int)round((($saleVal - $costVal) / $saleVal) * 100) : null;
            ?>
            <article class="prod-card" id="prod-card-<?= $pid ?>" data-id="<?= $pid ?>" data-search="<?= e($p['name'] . ' ' . ($p['sku'] ?? '') . ' ' . ($p['category_name'] ?? '')) ?>">
                <div class="prod-card__media">
                    <button type="button" class="prod-card__img-btn btn-inspect" data-id="<?= $pid ?>" aria-label="بررسی سریع <?= e($p['name']) ?>">
                        <img src="<?= $img ?>" alt="<?= e($p['name']) ?>" loading="lazy" decoding="async" width="240" height="240">
                    </button>

                    <label class="prod-card__check" title="انتخاب کالا">
                        <input type="checkbox" class="ab-checkbox prod-grid-check" data-sync-id="<?= $pid ?>" value="<?= $pid ?>" aria-label="انتخاب <?= e($p['name']) ?>">
                    </label>

                    <div class="prod-card__badges">
                        <?php if (!empty($p['is_featured'])): ?>
                            <span class="ab-badge ab-badge--sm" data-tone="amber">ویژه</span>
                        <?php endif; ?>
                        <?php if ($hasDiscount): ?>
                            <span class="ab-badge ab-badge--sm" data-tone="rose">تخفیف</span>
                        <?php endif; ?>
                        <?php if ($variantCount > 0): ?>
                            <span class="ab-badge ab-badge--sm" data-tone="purple"><?= toPersianDigits((string)$variantCount) ?> سایز</span>
                        <?php endif; ?>
                    </div>

                    <div class="prod-card__hover-actions" aria-label="دسترسی سریع">
                        <button type="button" class="ab-icon-btn ab-icon-btn--sm btn-inspect" data-id="<?= $pid ?>" title="بررسی سریع">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                        <a href="product_edit.php?id=<?= $pid ?>" class="ab-icon-btn ab-icon-btn--sm" title="ویرایش کامل">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        </a>
                        <a href="/product/<?= rawurlencode($p['slug']) ?>" target="_blank" rel="noopener" class="ab-icon-btn ab-icon-btn--sm" title="مشاهده در فروشگاه">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        </a>
                    </div>
                </div>

                <div class="prod-card__body">
                    <div class="prod-card__meta">
                        <?php if (!empty($p['category_name'])): ?>
                            <span class="ab-text-xs ab-text-muted"><?= e($p['category_name']) ?></span>
                        <?php else: ?>
                            <span></span>
                        <?php endif; ?>
                        <?php if (!empty($p['sku'])): ?>
                            <code class="ab-code prod-sku-chip ab-num" data-sku="<?= e($p['sku']) ?>" title="کپی SKU" dir="ltr"><?= e($p['sku']) ?></code>
                        <?php endif; ?>
                    </div>

                    <a href="#" class="prod-card__title prod-title-link" data-id="<?= $pid ?>"><?= e($p['name']) ?></a>

                    <div class="prod-card__pricing">
                        <div class="prod-card__price">
                            <?php if ($hasDiscount): ?>
                                <span class="ab-font-bold ab-text-danger ab-num"><?= formatPrice((int)$p['discount_price']) ?></span>
                                <span class="ab-text-xs ab-text-muted ab-line-through ab-num"><?= formatPrice((int)$p['price']) ?></span>
                            <?php else: ?>
                                <span class="ab-font-bold ab-num"><?= formatPrice((int)$p['price']) ?></span>
                            <?php endif; ?>
                            <?php if ($marginPct !== null): ?>
                                <span class="prod-card__margin ab-text-xs ab-num"><?= toPersianDigits((string)$marginPct) ?>٪ حاشیه سود</span>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="ab-badge prod-stock-trigger btn-inspect" data-state="<?= $stockState ?>" data-id="<?= $pid ?>" id="grid-stock-badge-<?= $pid ?>" title="تنظیم موجودی">
                            <?= toPersianDigits((string)$effStock) ?> عدد
                        </button>
                    </div>
                    <progress class="prod-card__stock-progress" data-state="<?= $stockState ?>" max="100" value="<?= $stockPct ?>" aria-hidden="true"></progress>
                </div>

                <footer class="prod-card__footer">
                    <label class="ab-switch prod-grid-switch-wrap" data-tone="emerald" title="سوییچ انتشار محصول">
                        <span class="prod-grid-switch-text">انتشار</span>
                        <input type="checkbox" class="prod-grid-switch" data-id="<?= $pid ?>" data-field="is_active" <?= !empty($p['is_active']) ? 'checked' : '' ?> aria-label="انتشار محصول">
                        <span class="ab-switch__track"><span class="ab-switch__thumb"></span></span>
                    </label>
                    <div class="ab-cluster ab-cluster--xs">
                        <button type="button" class="ab-icon-btn ab-icon-btn--sm btn-inspect" data-id="<?= $pid ?>" title="بررسی سریع">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                        <a href="product_edit.php?id=<?= $pid ?>" class="ab-icon-btn ab-icon-btn--sm" title="ویرایش کامل">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                        </a>
                    </div>
                </footer>
            </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

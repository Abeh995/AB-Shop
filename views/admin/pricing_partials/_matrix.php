<?php
/**
 * Dual-Viewport Product Pricing Matrix Partial
 * Desktop (>= 1024px): Scannable table with Before -> After interactive diff & inline override.
 * Mobile (< 1024px): Touch-friendly cards with zero horizontal overflow.
 */
?>
<div class="ab-card pricing-matrix-card">
    <!-- Desktop Table View -->
    <div class="pricing-table-wrap">
        <table class="pricing-table" id="pricingProductsTable">
            <thead>
                <tr>
                    <th class="pricing-th-check">
                        <input type="checkbox" id="pricingMasterCheckbox" aria-label="انتخاب همه محصولات نمایش‌داده‌شده">
                    </th>
                    <th>محصول و تنوع</th>
                    <th>قیمت فعلی و سود</th>
                    <th>بهای خرید</th>
                    <th>پیشنهاد جدید (کلیک برای ویرایش دستی)</th>
                    <th>تغییر و وضعیت</th>
                </tr>
            </thead>
            <tbody id="pricingTableBody">
            <?php foreach ($products as $p):
                $pid = (int) $p['id'];
                $sale = (int) $p['price'];
                $discount = $p['discount_price'] !== null ? (int) $p['discount_price'] : null;
                $hasDiscount = $discount !== null && $discount > 0 && $discount < $sale;
                $cost = $p['cost_price'] !== null ? (int) $p['cost_price'] : 0;
                $varCount = (int) ($p['variant_count'] ?? 0);
                $stock = (int) ($p['total_stock'] ?? 0);
                $margin = $p['margin_pct'];
                $imgUrl = !empty($p['image']) ? e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $p['image'], 320, '')) : '';
                $searchStr = mb_strtolower(trim($p['name'] . ' ' . ($p['sku'] ?? '') . ' ' . ($p['brand_name'] ?? '') . ' ' . ($p['category_name'] ?? '')));
            ?>
                <tr class="pricing-item-row"
                    data-id="<?= $pid ?>"
                    data-price="<?= $sale ?>"
                    data-discount="<?= $hasDiscount ? $discount : '' ?>"
                    data-cost="<?= $cost ?>"
                    data-category="<?= (int) ($p['category_id'] ?? 0) ?>"
                    data-brand="<?= e((string) ($p['brand_name'] ?? '')) ?>"
                    data-stock="<?= $stock ?>"
                    data-margin="<?= $margin !== null ? e((string) $margin) : '' ?>"
                    data-name="<?= e($p['name']) ?>"
                    data-search="<?= e($searchStr) ?>">
                    <td class="pricing-td-check">
                        <input type="checkbox" class="pricing-row-check" value="<?= $pid ?>" aria-label="انتخاب <?= e($p['name']) ?>">
                    </td>
                    <td>
                        <div class="pricing-prod-cell">
                            <?php if ($imgUrl): ?>
                                <img src="<?= $imgUrl ?>" alt="<?= e($p['name']) ?>" class="pricing-thumb" loading="lazy">
                            <?php else: ?>
                                <div class="pricing-thumb-fallback" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                </div>
                            <?php endif; ?>
                            <div class="pricing-prod-info">
                                <span class="pricing-prod-name" title="<?= e($p['name']) ?>"><?= e($p['name']) ?></span>
                                <div class="pricing-prod-meta">
                                    <span class="pricing-prod-sku"><?= e($p['sku'] ?: 'بدون SKU') ?></span>
                                    <?php if ($varCount > 0): ?>
                                        <span class="pricing-meta-chip"><?= toPersianDigits((string) $varCount) ?> تنوع</span>
                                    <?php endif; ?>
                                    <span class="pricing-meta-chip <?= $stock > 0 ? 'is-instock' : 'is-outstock' ?>">
                                        <?= $stock > 0 ? toPersianDigits((string) $stock) . ' عدد' : 'ناموجود' ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="pricing-cur-col">
                            <span class="pricing-cur-num ab-num"><?= formatPrice($sale) ?></span>
                            <?php if ($hasDiscount): ?>
                                <span class="pricing-cur-discount ab-num">ویژه: <?= formatPrice($discount) ?></span>
                            <?php endif; ?>
                            <?php if ($margin !== null): ?>
                                <span class="pricing-margin-pill <?= $margin > 0 ? 'is-pos' : 'is-neg' ?>">
                                    سود <?= toPersianDigits((string) $margin) ?>٪
                                </span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <?php if ($cost > 0): ?>
                            <span class="pricing-cur-num ab-num"><?= formatPrice($cost) ?></span>
                        <?php else: ?>
                            <span class="pricing-muted-label">ثبت‌نشده</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="pricing-prop-cell" data-override-trigger="<?= $pid ?>">
                            <button type="button" class="pricing-prop-btn" title="کلیک برای تنظیم قیمت دستی استثنا">
                                <span class="pricing-prop-num ab-num"><?= toPersianDigits(number_format($sale)) ?></span>
                                <span class="pricing-unit-sm">تومان</span>
                                <svg class="pricing-edit-ico" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                            </button>
                            <div class="pricing-override-editor" hidden>
                                <input type="text" class="ab-input pricing-override-input" inputmode="numeric" aria-label="قیمت دستی برای <?= e($p['name']) ?>">
                                <button type="button" class="pricing-override-reset" title="بازگشت به فرمول گروهی" aria-label="بازگشت به فرمول">&times;</button>
                            </div>
                            <span class="pricing-override-badge" hidden>دستی</span>
                        </div>
                    </td>
                    <td>
                        <div class="pricing-delta-col">
                            <span class="pricing-delta-tag neutral ab-num">۰</span>
                            <div class="pricing-row-alert"></div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Mobile Touch Cards View (< 1024px) -->
    <div class="pricing-mobile-cards" id="pricingMobileCards">
        <?php foreach ($products as $p):
            $pid = (int) $p['id'];
            $sale = (int) $p['price'];
            $discount = $p['discount_price'] !== null ? (int) $p['discount_price'] : null;
            $hasDiscount = $discount !== null && $discount > 0 && $discount < $sale;
            $cost = $p['cost_price'] !== null ? (int) $p['cost_price'] : 0;
            $varCount = (int) ($p['variant_count'] ?? 0);
            $stock = (int) ($p['total_stock'] ?? 0);
            $margin = $p['margin_pct'];
            $imgUrl = !empty($p['image']) ? e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $p['image'], 320, '')) : '';
            $searchStr = mb_strtolower(trim($p['name'] . ' ' . ($p['sku'] ?? '') . ' ' . ($p['brand_name'] ?? '') . ' ' . ($p['category_name'] ?? '')));
        ?>
            <article class="pricing-m-card"
                     data-id="<?= $pid ?>"
                     data-price="<?= $sale ?>"
                     data-discount="<?= $hasDiscount ? $discount : '' ?>"
                     data-cost="<?= $cost ?>"
                     data-category="<?= (int) ($p['category_id'] ?? 0) ?>"
                     data-brand="<?= e((string) ($p['brand_name'] ?? '')) ?>"
                     data-stock="<?= $stock ?>"
                     data-margin="<?= $margin !== null ? e((string) $margin) : '' ?>"
                     data-name="<?= e($p['name']) ?>"
                     data-search="<?= e($searchStr) ?>">
                <div class="pricing-m-card__top">
                    <label class="pricing-m-card__check">
                        <input type="checkbox" class="pricing-m-check" value="<?= $pid ?>" aria-label="انتخاب <?= e($p['name']) ?>">
                    </label>
                    <?php if ($imgUrl): ?>
                        <img src="<?= $imgUrl ?>" alt="<?= e($p['name']) ?>" class="pricing-thumb" loading="lazy">
                    <?php else: ?>
                        <div class="pricing-thumb-fallback" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/></svg>
                        </div>
                    <?php endif; ?>
                    <div class="pricing-m-card__title-wrap">
                        <h4 class="pricing-m-card__title"><?= e($p['name']) ?></h4>
                        <div class="pricing-prod-meta">
                            <span class="pricing-prod-sku"><?= e($p['sku'] ?: 'بدون SKU') ?></span>
                            <?php if ($varCount > 0): ?>
                                <span class="pricing-meta-chip"><?= toPersianDigits((string) $varCount) ?> تنوع</span>
                            <?php endif; ?>
                            <?php if ($margin !== null): ?>
                                <span class="pricing-margin-pill <?= $margin > 0 ? 'is-pos' : 'is-neg' ?>">
                                    سود <?= toPersianDigits((string) $margin) ?>٪
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="pricing-m-card__prices">
                    <div class="pricing-m-price-diff">
                        <span class="pricing-m-old ab-num"><?= toPersianDigits(number_format($sale)) ?></span>
                        <span class="pricing-m-arrow" aria-hidden="true">←</span>
                        <button type="button" class="pricing-prop-btn pricing-m-prop-btn" data-m-override-trigger="<?= $pid ?>">
                            <span class="pricing-prop-num ab-num"><?= toPersianDigits(number_format($sale)) ?></span>
                            <span class="pricing-unit-sm">تومان</span>
                        </button>
                    </div>
                    <div class="pricing-m-badges">
                        <span class="pricing-override-badge" hidden>دستی</span>
                        <span class="pricing-delta-tag neutral ab-num">۰</span>
                    </div>
                </div>

                <div class="pricing-m-override-row" hidden>
                    <input type="text" class="ab-input pricing-m-override-input" inputmode="numeric" placeholder="قیمت دستی (تومان)" aria-label="قیمت دستی موبایل">
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost pricing-m-override-reset">بازگشت به فرمول</button>
                </div>
                <div class="pricing-row-alert"></div>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="pricing-empty-filter" id="pricingEmptyFilter" hidden>
        <?php component('empty_state', [
            'title' => 'محصولی یافت نشد',
            'body'  => 'فیلترها یا عبارت جست‌وجو را تغییر دهید تا کالاها نمایش داده شوند.',
        ]); ?>
    </div>
</div>

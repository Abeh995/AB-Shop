<?php
/**
 * Master Catalog Partial for Gift Items Workstation (ABKit v2)
 * Desktop: 8-col Matrix Table with drag-and-drop & bulk selection.
 * Mobile: Dedicated touch cards with +/- stock & up/down reorder buttons.
 */
$totalItems = count($items);
?>
<section class="ab-card gift-catalog-card">

    <!-- Unified Toolbar -->
    <div class="gift-toolbar">
        <div class="gift-toolbar__row">
            <div class="gift-search">
                <svg class="gift-search__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="search" class="ab-input gift-search__input" id="giftLiveSearch" placeholder="جستجو در عنوان، معرفی یا نشان..." value="<?= e($search) ?>" autocomplete="off">
                <button type="button" class="gift-search__clear" id="giftSearchClear" aria-label="پاک‌کردن جستجو" <?= $search === '' ? 'hidden' : '' ?>>✕</button>
            </div>

            <div class="gift-chips" role="tablist" aria-label="فیلتر نقش اقلام">
                <a href="gift_items.php?role=all" class="gift-chip <?= $roleFilter === 'all' ? 'is-active' : '' ?>">
                    همه <span class="gift-chip__count"><?= toPersianDigits((string)$metrics['total_items']) ?></span>
                </a>
                <a href="gift_items.php?role=post_orderable" class="gift-chip <?= $roleFilter === 'post_orderable' ? 'is-active' : '' ?>">
                    پیشنهاد سبد <span class="gift-chip__count"><?= toPersianDigits((string)$metrics['post_orderable_count']) ?></span>
                </a>
                <a href="gift_items.php?role=giftable" class="gift-chip <?= $roleFilter === 'giftable' ? 'is-active' : '' ?>">
                    هدایای ادمین <span class="gift-chip__count"><?= toPersianDigits((string)$metrics['giftable_count']) ?></span>
                </a>
                <a href="gift_items.php?role=hybrid" class="gift-chip <?= $roleFilter === 'hybrid' ? 'is-active' : '' ?>">
                    دوکاربره <span class="gift-chip__count"><?= toPersianDigits((string)$metrics['hybrid_count']) ?></span>
                </a>
                <a href="gift_items.php?role=low_stock" class="gift-chip <?= $roleFilter === 'low_stock' ? 'is-active' : '' ?>">
                    کم‌موجودی <span class="gift-chip__count"><?= toPersianDigits((string)$metrics['low_stock_count']) ?></span>
                </a>
                <a href="gift_items.php?role=inactive" class="gift-chip <?= $roleFilter === 'inactive' ? 'is-active' : '' ?>">
                    غیرفعال <span class="gift-chip__count"><?= toPersianDigits((string)$metrics['inactive_items']) ?></span>
                </a>
            </div>
        </div>

        <!-- Bulk Action Bar (Revealed when checkboxes selected) -->
        <div class="gift-bulk-bar" id="giftBulkBar" hidden>
            <div class="gift-bulk-bar__info">
                <strong id="giftBulkCount">۰</strong> قلم انتخاب شده
            </div>
            <div class="gift-bulk-bar__actions">
                <button type="button" class="ab-btn ab-btn--sm ab-btn--secondary" data-bulk-op="activate">فعال‌سازی</button>
                <button type="button" class="ab-btn ab-btn--sm ab-btn--secondary" data-bulk-op="deactivate">غیرفعال‌سازی</button>
                <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" data-bulk-op="delete">حذف انتخاب‌شده‌ها</button>
                <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost" id="giftBulkClearBtn">لغو</button>
            </div>
        </div>

        <div class="gift-toolbar__hint">
            <span class="gift-hint-desktop">برای تغییر اولویت نمایش در سبد خرید، ردیف‌ها را با دستگیره <strong>⠿</strong> جابه‌جا کنید.</span>
            <span class="gift-hint-mobile">برای تغییر اولویت در سبد خرید از دکمه‌های ▲ و ▼ هر کارت استفاده کنید.</span>
        </div>
    </div>

    <?php if (empty($items)): ?>
        <?php
        component('empty_state', [
            'title'        => 'هیچ قلمی یافت نشد',
            'message'      => 'هنوز قلم هدیه یا محصول جانبی با این فیلتر ثبت نشده است.',
            'action_label' => 'افزودن اولین قلم',
            'icon'         => '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/></svg>',
        ]);
        ?>
    <?php else: ?>

    <!-- 1. Desktop 8-Column Matrix Table -->
    <div class="gift-table-wrap">
        <table class="gift-table" id="giftItemsTable">
            <thead>
                <tr>
                    <th class="col-select">
                        <input type="checkbox" class="gift-check" id="giftSelectAll" aria-label="انتخاب همه">
                    </th>
                    <th>قلم کالا</th>
                    <th>نقش‌های فعال</th>
                    <th>اطلاعات مالی</th>
                    <th class="text-center">موجودی</th>
                    <th>عملکرد</th>
                    <th class="text-center">وضعیت</th>
                    <th class="text-center">عملیات</th>
                </tr>
            </thead>
            <tbody id="giftTableBody">
                <?php foreach ($items as $idx => $it):
                    $id = (int)$it['id'];
                    $img = !empty($it['image']) ? e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $it['image'], 320)) : '/assets/img/placeholder-sock.svg';
                    $stockVal = (int)$it['stock'];
                    $salePrice = $it['post_order_price'] !== null ? (int)$it['post_order_price'] : null;
                    $margin = $it['margin_percent'];
                    $searchData = mb_strtolower($it['name'] . ' ' . ($it['tagline'] ?? '') . ' ' . ($it['badge_text'] ?? ''));
                    $stockClass = ($stockVal === 0) ? 'is-out' : (($stockVal <= 5) ? 'is-low' : 'is-ok');
                    $marginClass = ($margin !== null) ? (($margin >= 40) ? 'is-high' : (($margin >= 20) ? 'is-mid' : 'is-low')) : '';
                ?>
                <tr id="row-<?= $id ?>" data-id="<?= $id ?>" data-name="<?= e($searchData) ?>" draggable="true">
                    <td class="col-select">
                        <div class="gift-select-drag">
                            <input type="checkbox" class="gift-check gift-row-check" value="<?= $id ?>" aria-label="انتخاب <?= e($it['name']) ?>">
                            <span class="gift-drag-handle" title="کشیدن برای تغییر ترتیب">⠿</span>
                        </div>
                    </td>

                    <td>
                        <div class="gift-item-cell">
                            <div class="gift-thumb">
                                <img src="<?= $img ?>" alt="<?= e($it['name']) ?>" class="gift-thumb__img" loading="lazy">
                                <div class="gift-thumb__zoom" aria-hidden="true">
                                    <img src="<?= $img ?>" alt="">
                                    <span><?= e($it['name']) ?></span>
                                </div>
                            </div>
                            <div class="gift-item-meta">
                                <div class="gift-item-meta__top">
                                    <span class="gift-item-name"><?= e($it['name']) ?></span>
                                    <?php if (!empty($it['badge_text'])): ?>
                                        <span class="gift-badge-tag"><?= e($it['badge_text']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($it['tagline'])): ?>
                                    <div class="gift-item-tagline"><?= e($it['tagline']) ?></div>
                                <?php endif; ?>
                                <div class="gift-item-sub">کد #<?= $id ?> • اولویت <?= toPersianDigits((string)$it['sort_order']) ?></div>
                            </div>
                        </div>
                    </td>

                    <td>
                        <div class="gift-roles">
                            <?php if (!empty($it['is_giftable'])): ?>
                                <span class="gift-role gift-role--gift">هدیه ادمین</span>
                            <?php endif; ?>
                            <?php if (!empty($it['is_post_orderable'])): ?>
                                <span class="gift-role gift-role--cart">فروش در سبد</span>
                            <?php endif; ?>
                        </div>
                    </td>

                    <td>
                        <div class="gift-finance">
                            <div class="gift-finance__top">
                                <?php if ($salePrice !== null): ?>
                                    <strong class="gift-price-sale"><?= formatPrice($salePrice) ?></strong>
                                    <?php if ($margin !== null): ?>
                                        <span class="gift-margin <?= $marginClass ?>"><?= toPersianDigits((string)$margin) ?>٪ سود</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="gift-price-free">هدیه رایگان</span>
                                <?php endif; ?>
                            </div>
                            <div class="gift-finance__sub">
                                <span>بها: <?= formatPrice((int)$it['cost_price']) ?></span>
                                <?php if (!empty($it['min_cart_total'])): ?>
                                    <span class="gift-threshold">سبد ≥ <?= toPersianDigits((string)round($it['min_cart_total'] / 1000)) ?>ه</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>

                    <td class="text-center">
                        <button type="button"
                                class="gift-stock-pill <?= $stockClass ?>"
                                data-stock-btn="<?= $id ?>"
                                title="تغییر سریع موجودی">
                            <?= ($stockVal === 0) ? 'ناموجود' : toPersianDigits((string)$stockVal) ?>
                        </button>
                    </td>

                    <td>
                        <div class="gift-perf">
                            <?php if (!empty($it['sold_units'])): ?>
                                <div>فروش: <strong><?= toPersianDigits((string)$it['sold_units']) ?></strong> <span class="gift-perf__profit">(<?= toPersianDigits((string)round($it['gross_profit'] / 1000)) ?>ه سود)</span></div>
                            <?php endif; ?>
                            <?php if (!empty($it['gifted_units'])): ?>
                                <div>اهدا: <strong><?= toPersianDigits((string)$it['gifted_units']) ?></strong></div>
                            <?php endif; ?>
                            <?php if (empty($it['gifted_units']) && empty($it['sold_units'])): ?>
                                <span class="gift-perf__empty">بدون سفارش</span>
                            <?php endif; ?>
                        </div>
                    </td>

                    <td class="text-center">
                        <label class="gift-switch" title="فعال یا غیرفعال">
                            <input type="checkbox" data-toggle-active="<?= $id ?>" <?= !empty($it['is_active']) ? 'checked' : '' ?>>
                            <span class="gift-switch__track"></span>
                        </label>
                    </td>

                    <td class="text-center">
                        <div class="gift-actions">
                            <button type="button" class="ab-btn ab-btn--sm ab-btn--secondary" data-edit-item="<?= $id ?>" title="ویرایش در استودیو">
                                ویرایش
                            </button>
                            <button type="button" class="ab-icon-btn ab-icon-btn--sm" data-dup-item="<?= $id ?>" title="تکثیر سریع" aria-label="تکثیر <?= e($it['name']) ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            </button>
                            <button type="button" class="ab-icon-btn ab-icon-btn--sm gift-btn-del" data-del-item="<?= $id ?>" title="حذف قلم" aria-label="حذف <?= e($it['name']) ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- 2. Mobile Dedicated Touch Cards (Visible < 1024px) -->
    <div class="gift-mobile-list" id="giftMobileList">
        <?php foreach ($items as $idx => $it):
            $id = (int)$it['id'];
            $img = !empty($it['image']) ? e(mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $it['image'], 320)) : '/assets/img/placeholder-sock.svg';
            $stockVal = (int)$it['stock'];
            $salePrice = $it['post_order_price'] !== null ? (int)$it['post_order_price'] : null;
            $margin = $it['margin_percent'];
            $searchData = mb_strtolower($it['name'] . ' ' . ($it['tagline'] ?? '') . ' ' . ($it['badge_text'] ?? ''));
            $stockClass = ($stockVal === 0) ? 'is-out' : (($stockVal <= 5) ? 'is-low' : 'is-ok');
            $marginClass = ($margin !== null) ? (($margin >= 40) ? 'is-high' : (($margin >= 20) ? 'is-mid' : 'is-low')) : '';
        ?>
        <article class="gift-m-card" id="mcard-<?= $id ?>" data-id="<?= $id ?>" data-name="<?= e($searchData) ?>">
            <div class="gift-m-card__head">
                <input type="checkbox" class="gift-check gift-row-check" value="<?= $id ?>" aria-label="انتخاب <?= e($it['name']) ?>">
                <img src="<?= $img ?>" alt="<?= e($it['name']) ?>" class="gift-m-card__img" loading="lazy">
                <div class="gift-m-card__title-wrap">
                    <div class="gift-m-card__title-row">
                        <h3 class="gift-m-card__title"><?= e($it['name']) ?></h3>
                        <?php if (!empty($it['badge_text'])): ?>
                            <span class="gift-badge-tag"><?= e($it['badge_text']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($it['tagline'])): ?>
                        <p class="gift-m-card__tagline"><?= e($it['tagline']) ?></p>
                    <?php endif; ?>
                </div>
                <label class="gift-switch" aria-label="وضعیت فعال">
                    <input type="checkbox" data-toggle-active="<?= $id ?>" <?= !empty($it['is_active']) ? 'checked' : '' ?>>
                    <span class="gift-switch__track"></span>
                </label>
            </div>

            <div class="gift-m-card__body">
                <div class="gift-m-card__roles">
                    <?php if (!empty($it['is_giftable'])): ?>
                        <span class="gift-role gift-role--gift">هدیه ادمین</span>
                    <?php endif; ?>
                    <?php if (!empty($it['is_post_orderable'])): ?>
                        <span class="gift-role gift-role--cart">فروش در سبد</span>
                    <?php endif; ?>
                    <?php if (!empty($it['min_cart_total'])): ?>
                        <span class="gift-threshold">سبد ≥ <?= toPersianDigits((string)round($it['min_cart_total'] / 1000)) ?>ه</span>
                    <?php endif; ?>
                </div>

                <div class="gift-m-card__metrics">
                    <div class="gift-m-metric">
                        <span class="gift-m-metric__label">قیمت فروش</span>
                        <strong class="gift-m-metric__val"><?= $salePrice !== null ? formatPrice($salePrice) : 'رایگان' ?></strong>
                    </div>
                    <div class="gift-m-metric">
                        <span class="gift-m-metric__label">بها / حاشیه</span>
                        <strong class="gift-m-metric__val">
                            <?= formatPrice((int)$it['cost_price']) ?>
                            <?php if ($margin !== null): ?>
                                <span class="gift-margin <?= $marginClass ?>"><?= toPersianDigits((string)$margin) ?>٪</span>
                            <?php endif; ?>
                        </strong>
                    </div>
                    <div class="gift-m-metric">
                        <span class="gift-m-metric__label">موجودی</span>
                        <button type="button" class="gift-stock-pill <?= $stockClass ?>" data-stock-btn="<?= $id ?>">
                            <?= ($stockVal === 0) ? 'ناموجود' : toPersianDigits((string)$stockVal) ?>
                        </button>
                    </div>
                </div>
            </div>

            <div class="gift-m-card__foot">
                <div class="gift-m-reorder">
                    <button type="button" class="ab-icon-btn gift-m-move" data-move-dir="up" data-move-id="<?= $id ?>" aria-label="انتقال به بالا">▲</button>
                    <button type="button" class="ab-icon-btn gift-m-move" data-move-dir="down" data-move-id="<?= $id ?>" aria-label="انتقال به پایین">▼</button>
                </div>
                <div class="gift-m-actions">
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--secondary" data-edit-item="<?= $id ?>">ویرایش</button>
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost" data-dup-item="<?= $id ?>">کپی</button>
                    <button type="button" class="ab-icon-btn gift-btn-del" data-del-item="<?= $id ?>" aria-label="حذف">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
                    </button>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <!-- Client-Side Search Empty State -->
    <div id="giftNoResultsState" class="gift-no-results" hidden>
        <?php
        component('empty_state', [
            'title'   => 'نتیجه‌ای یافت نشد',
            'message' => 'عبارت جستجو را تغییر دهید یا فیلترها را پاک کنید.',
        ]);
        ?>
    </div>

    <?php endif; ?>
</section>

<!-- Inline Quick Stock Stepper Popover -->
<div class="gift-stock-popover" id="giftStockPopover" hidden>
    <div class="gift-stock-popover__head">
        <span class="gift-stock-popover__title" id="stockPopoverTitle">تنظیم موجودی</span>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm" id="stockPopoverCloseBtn" aria-label="بستن">✕</button>
    </div>
    <div class="gift-stock-popover__stepper">
        <button type="button" class="gift-stepper-btn" data-stock-step="-1" aria-label="کاهش">−</button>
        <input type="number" id="stockPopoverInput" class="ab-input gift-stepper-input" min="0" value="0">
        <button type="button" class="gift-stepper-btn" data-stock-step="1" aria-label="افزایش">+</button>
    </div>
    <div class="gift-stock-popover__foot">
        <button type="button" class="ab-btn ab-btn--sm ab-btn--ghost" id="stockPopoverCancelBtn">انصراف</button>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--primary" id="stockPopoverSaveBtn">ذخیره موجودی</button>
    </div>
</div>

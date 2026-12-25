<?php
/**
 * Storefront Interactive Cart Workspace Fragment
 *
 * Designed for both initial SSR (/cart) and HTML-over-the-Wire AJAX swaps inside [data-ab-cart-root].
 * Props:
 * - cart (array): CartService summary structure (items, subtotal, price_guarantee)
 * - appliedCoupon (array|null): active coupon row
 * - discount (float|int): discount amount in Toman
 * - postOrderResult (array): ['lines' => array, 'total' => int|float]
 * - availablePostOrderItems (array): upsell gift items available for cart add
 * - storeOrderStatus (string): 'active' | 'paused'
 * - storePausedMessage (string): owner notice when paused
 * - minOrderAmount (int|float): minimum cart subtotal required for checkout
 * - isLoggedIn (bool|null): customer auth state (defaults to isCustomerLoggedIn())
 */
$cart = is_array($cart ?? null) ? $cart : ['items' => [], 'subtotal' => 0, 'price_guarantee' => []];
$appliedCoupon = !empty($appliedCoupon) && is_array($appliedCoupon) ? $appliedCoupon : null;
$discount = (float) ($discount ?? 0);
$postOrderResult = is_array($postOrderResult ?? null) ? $postOrderResult : ['lines' => [], 'total' => 0];
$postOrderLines = is_array($postOrderResult['lines'] ?? null) ? $postOrderResult['lines'] : [];
$postOrderTotal = (float) ($postOrderResult['total'] ?? 0);
$availablePostOrderItems = is_array($availablePostOrderItems ?? null) ? $availablePostOrderItems : [];
$storeOrderStatus = (string) ($storeOrderStatus ?? 'active');
$storePausedMessage = (string) ($storePausedMessage ?? 'ثبت سفارش موقتاً متوقف شده است.');
$minOrderAmount = (float) ($minOrderAmount ?? 0);
$loggedIn = isset($isLoggedIn) && $isLoggedIn !== null ? (bool) $isLoggedIn : isCustomerLoggedIn();

$subtotal = (float) ($cart['subtotal'] ?? 0);
$grandTotal = max(0, $subtotal - $discount + $postOrderTotal);
$minOrderMet = $minOrderAmount <= 0 || $subtotal >= $minOrderAmount;
$minOrderPct = $minOrderAmount > 0 ? min(100, (int) round(($subtotal / $minOrderAmount) * 100)) : 100;
$minOrderRemaining = max(0, $minOrderAmount - $subtotal);
?>
<?php if (!empty($cart['price_guarantee']['enabled'])): ?>
    <?php if (!empty($cart['price_guarantee']['active'])): ?>
        <div class="c-cart-guarantee c-cart-guarantee--active" role="status">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
            <span>قیمت کالاهای این سبد تا تاریخ <strong><?= toPersianDigits(date('Y/m/d', strtotime((string) $cart['price_guarantee']['expires_at']))) ?></strong> برای شما تضمین شده است.</span>
        </div>
    <?php else: ?>
        <div class="c-cart-guarantee c-cart-guarantee--expired" role="status">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
            <span>مهلت تضمین قیمت این سبد به پایان رسیده؛ قیمت‌ها بر اساس نرخ لحظه‌ای محاسبه شده‌اند.</span>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if (empty($cart['items']) && empty($cart['boxes'])): ?>
    <section class="c-cart-empty" aria-label="سبد خرید خالی">
        <div class="c-cart-empty__art" aria-hidden="true">
            <svg width="96" height="96" viewBox="0 0 96 96" fill="none">
                <circle cx="48" cy="48" r="44" fill="var(--color-primary-light)" opacity="0.55"/>
                <path d="M34 26h14v24l12 8c4 2.7 5.2 8 2.6 12-2.6 4-7.8 5.2-11.9 2.7L36.5 63.5C34.9 62.5 34 60.8 34 59V26z" fill="var(--color-surface)" stroke="var(--color-primary)" stroke-width="2.5" stroke-linejoin="round"/>
                <path d="M34 33h14" stroke="var(--color-accent)" stroke-width="2.5" stroke-linecap="round"/>
                <path d="M51 22h11v19l9 6c3 2 3.8 6 1.9 9-1.9 3-5.9 3.9-8.9 2l-10.5-6.7C51.6 50.5 51 49.3 51 48V22z" fill="var(--color-white)" stroke="var(--color-primary-dark)" stroke-width="2" stroke-linejoin="round" opacity="0.9"/>
                <circle cx="67" cy="24" r="3" fill="var(--color-accent)"/>
                <circle cx="24" cy="64" r="2.5" fill="var(--color-accent)"/>
            </svg>
        </div>
        <h2 class="c-cart-empty__title">سبد خرید شما هنوز خالی است</h2>
        <p class="c-cart-empty__desc">جوراب‌های نخی، اسپرت و کادویی منتظر شما هستند. اولین انتخاب را اضافه کنید.</p>
        <div class="c-cart-empty__actions">
            <a href="/" class="c-btn c-btn--primary">مشاهده محصولات</a>
            <a href="/search?sort=newest" class="c-btn c-btn--outline">جدیدترین‌ها</a>
            <a href="/search?discount=1" class="c-btn c-btn--outline">تخفیف‌دارها</a>
        </div>
    </section>
<?php else: ?>
    <div class="c-split-summary cart-layout">
        <div class="c-stack c-stack--lg">
            <?php if ($minOrderAmount > 0 && !$minOrderMet): ?>
                <div class="c-cart-progress" role="region" aria-label="پیشرفت حداقل مبلغ سفارش">
                    <div class="c-cart-progress__head">
                        <span>تا تکمیل حداقل مبلغ سفارش (<?= formatPrice($minOrderAmount) ?>)</span>
                        <strong><?= formatPrice($minOrderRemaining) ?> مانده</strong>
                    </div>
                    <progress class="c-cart-progress__bar" value="<?= (int) $minOrderPct ?>" max="100" aria-label="پیشرفت حداقل مبلغ سفارش"></progress>
                </div>
            <?php endif; ?>

            <ul class="c-cart-list" aria-label="کالاهای سبد خرید">
                <?php foreach (($cart['boxes'] ?? []) as $box):
                    $boxUuid = (string) ($box['box_uuid'] ?? '');
                    $boxTitle = (string) ($box['template_title'] ?? 'باکس سفارشی');
                    $boxQty = max(1, (int) ($box['qty'] ?? 1));
                    $boxImgMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $box['template_image'] ?? null, [
                        'sizes' => '(max-width: 680px) 68px, 84px',
                        'preferredWidth' => 320,
                        'maxSrcsetWidth' => 640,
                        'targetWidth' => 84,
                    ]);
                ?>
                <li class="c-cart-card c-cart-box">
                    <div class="c-cart-card__top">
                        <div class="c-cart-card__product">
                            <img src="<?= e($boxImgMedia['src']) ?>"
                                 <?= $boxImgMedia['srcset'] !== '' ? 'srcset="' . e($boxImgMedia['srcset']) . '" sizes="(max-width: 680px) 68px, 84px"' : '' ?>
                                 alt="<?= e($boxTitle) ?>"
                                 width="<?= (int) ($boxImgMedia['width'] ?: 84) ?>"
                                 height="<?= (int) ($boxImgMedia['height'] ?: 84) ?>"
                                 loading="eager"
                                 decoding="async"
                                 class="c-cart-card__img">
                            <div class="c-cart-card__info">
                                <span class="c-cart-card__name"><?= e($boxTitle) ?></span>
                                <div class="c-cart-card__badges">
                                    <span class="c-cart-card__meta-pill"><?= toPersianDigits((string) ($box['slot_count'] ?? count($box['slots'] ?? []))) ?> جفت</span>
                                    <span class="c-cart-card__lock-pill">ارسال رایگان</span>
                                    <?php if (!empty($box['gift_wrap'])): ?>
                                        <span class="c-cart-card__meta-pill">بسته‌بندی هدیه<?php if (!empty($box['gift_wrap_price'])): ?> (<?= formatPrice((int) $box['gift_wrap_price']) ?>)<?php endif; ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (($box['gift_note'] ?? '') !== ''): ?>
                                    <p class="c-cart-box__note">یادداشت هدیه: <?= e($box['gift_note']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($box['stock_issue'])): ?>
                                    <p class="c-cart-box__error" role="alert"><?= e($box['stock_error'] ?? 'موجودی یکی از اقلام این باکس کافی نیست.') ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <form method="post" action="/ajax/box_remove.php" data-ab-async-form="box-remove" class="c-cart-card__remove-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="box_uuid" value="<?= e($boxUuid) ?>">
                            <button type="submit" class="c-cart-card__remove" aria-label="حذف <?= e($boxTitle) ?>" title="حذف باکس">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                            </button>
                        </form>
                    </div>

                    <?php if (!empty($box['slots'])): ?>
                        <ul class="c-cart-box__slots" aria-label="اقلام داخل <?= e($boxTitle) ?>">
                            <?php foreach ($box['slots'] as $slot): ?>
                                <li class="c-cart-box__slot">
                                    <span class="c-cart-box__slot-num"><?= toPersianDigits((string) max(1, (int) ($slot['slot_index'] ?? 1))) ?></span>
                                    <span class="c-cart-box__slot-name"><?= e($slot['product_name'] ?? '') ?></span>
                                    <?php if (!empty($slot['variant_label'])): ?>
                                        <span class="c-cart-box__slot-variant"><?= e($slot['variant_label']) ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <div class="c-cart-card__controls">
                        <div class="c-cart-card__unit">
                            <span class="c-cart-card__label">قیمت واحد باکس</span>
                            <span class="c-cart-card__price"><?= formatPrice((int) ($box['final_unit_price'] ?? 0)) ?></span>
                        </div>

                        <form method="post" action="/ajax/box_update.php" data-ab-async-form="box-update" class="c-cart-card__qty-form" novalidate>
                            <?= csrfField() ?>
                            <input type="hidden" name="box_uuid" value="<?= e($boxUuid) ?>">
                            <?php site_component('qty_stepper', [
                                'name' => 'qty',
                                'value' => $boxQty,
                                'min' => 1,
                                'max' => 20,
                                'autoSubmit' => true,
                                'ariaLabel' => 'تعداد ' . $boxTitle,
                            ]); ?>
                        </form>

                        <div class="c-cart-card__total-wrap">
                            <span class="c-cart-card__label">جمع</span>
                            <span class="c-cart-card__total"><?= formatPrice((int) ($box['line_total'] ?? 0)) ?></span>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>

                <?php foreach ($cart['items'] as $idx => $item):
                    $p = $item['product'];
                    $cartImgMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $p['image'] ?? null, [
                        'sizes' => '(max-width: 680px) 68px, 84px',
                        'preferredWidth' => 320,
                        'maxSrcsetWidth' => 640,
                        'targetWidth' => 84,
                    ]);
                    $variantLabel = !empty($item['variant'])
                        ? trim((string) ($item['variant']['size'] ?? '') . ' ' . (string) ($item['variant']['color'] ?? ''))
                        : '';
                    $imgLoading = $idx < 2 ? 'eager' : 'lazy';
                    $cartBg = resolveProductBackgroundStyle($p);
                ?>
                <li class="c-cart-card">
                    <div class="c-cart-card__top">
                        <a href="/product/<?= e($p['slug']) ?>" class="c-cart-card__product">
                            <img src="<?= e($cartImgMedia['src']) ?>"
                                 <?= $cartImgMedia['srcset'] !== '' ? 'srcset="' . e($cartImgMedia['srcset']) . '" sizes="(max-width: 680px) 68px, 84px"' : '' ?>
                                 alt="<?= e($p['name']) ?>"
                                 width="<?= (int) ($cartImgMedia['width'] ?: 84) ?>"
                                 height="<?= (int) ($cartImgMedia['height'] ?: 84) ?>"
                                 loading="<?= $imgLoading ?>"
                                 decoding="async"
                                 class="c-cart-card__img <?= e($cartBg['class']) ?>">
                            <div class="c-cart-card__info">
                                <span class="c-cart-card__name"><?= e($p['name']) ?></span>
                                <div class="c-cart-card__badges">
                                    <?php if ($variantLabel !== ''): ?>
                                        <span class="c-cart-card__meta-pill"><?= e($variantLabel) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($item['price_locked'])): ?>
                                        <span class="c-cart-card__lock-pill">قیمت تضمین‌شده</span>
                                    <?php endif; ?>
                                </div>
                                <span class="c-cart-card__unit-mobile">فی: <?= formatPrice($item['unit_price']) ?></span>
                            </div>
                        </a>

                        <form method="post" action="/ajax/cart_remove.php" data-ab-async-form="cart-remove" class="c-cart-card__remove-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="key" value="<?= e($item['key']) ?>">
                            <button type="submit" class="c-cart-card__remove" aria-label="حذف <?= e($p['name']) ?>" title="حذف کالا">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                            </button>
                        </form>
                    </div>

                    <div class="c-cart-card__controls">
                        <div class="c-cart-card__unit">
                            <span class="c-cart-card__label">قیمت واحد</span>
                            <span class="c-cart-card__price"><?= formatPrice($item['unit_price']) ?></span>
                        </div>

                        <form method="post" action="/ajax/cart_update.php" data-ab-async-form="cart-update" class="c-cart-card__qty-form" novalidate>
                            <?= csrfField() ?>
                            <input type="hidden" name="key" value="<?= e($item['key']) ?>">
                            <?php site_component('qty_stepper', [
                                'name' => 'qty',
                                'value' => (int) $item['qty'],
                                'min' => 1,
                                'max' => max(1, (int) ($item['stock'] ?? 99)),
                                'autoSubmit' => true,
                                'ariaLabel' => 'تعداد ' . ($p['name'] ?? 'محصول'),
                            ]); ?>
                        </form>

                        <div class="c-cart-card__total-wrap">
                            <span class="c-cart-card__label">جمع</span>
                            <span class="c-cart-card__total"><?= formatPrice($item['line_total']) ?></span>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($postOrderLines !== []): ?>
                <section aria-label="اقلام افزوده‌شده به سبد">
                    <h2 class="c-cart-section-title">پیشنهاد بعد از سبد شما</h2>
                    <ul class="c-cart-list">
                        <?php foreach ($postOrderLines as $line):
                            $giftImgMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $line['image'] ?? null, [
                                'sizes' => '(max-width: 680px) 68px, 84px',
                                'preferredWidth' => 320,
                                'maxSrcsetWidth' => 640,
                                'targetWidth' => 84,
                            ]);
                        ?>
                        <li class="c-cart-card c-cart-card--addon">
                            <div class="c-cart-card__top">
                                <div class="c-cart-card__product">
                                    <img src="<?= e($giftImgMedia['src']) ?>"
                                         <?= $giftImgMedia['srcset'] !== '' ? 'srcset="' . e($giftImgMedia['srcset']) . '" sizes="(max-width: 680px) 68px, 84px"' : '' ?>
                                         alt="<?= e($line['name']) ?>"
                                         width="<?= (int) ($giftImgMedia['width'] ?: 84) ?>"
                                         height="<?= (int) ($giftImgMedia['height'] ?: 84) ?>"
                                         loading="lazy"
                                         decoding="async"
                                         class="c-cart-card__img">
                                    <div class="c-cart-card__info">
                                        <span class="c-cart-card__name"><?= e($line['name']) ?></span>
                                        <div class="c-cart-card__badges">
                                            <span class="c-cart-card__meta-pill">پیشنهاد ویژه سبد</span>
                                            <span class="c-cart-card__meta-pill">تعداد: <?= toPersianDigits((string) $line['quantity']) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <form method="post" action="/ajax/post_order_remove.php" data-ab-async-form="post-order-remove" class="c-cart-card__remove-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="gift_item_id" value="<?= (int) $line['gift_item_id'] ?>">
                                    <button type="submit" class="c-cart-card__remove" aria-label="حذف <?= e($line['name']) ?>" title="حذف">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                                    </button>
                                </form>
                            </div>

                            <div class="c-cart-card__controls">
                                <div class="c-cart-card__unit">
                                    <span class="c-cart-card__label">قیمت واحد</span>
                                    <span class="c-cart-card__price"><?= formatPrice($line['unit_selling_price']) ?></span>
                                </div>
                                <span class="c-cart-card__static-qty"><?= toPersianDigits((string) $line['quantity']) ?> عدد</span>
                                <div class="c-cart-card__total-wrap">
                                    <span class="c-cart-card__label">جمع</span>
                                    <span class="c-cart-card__total"><?= formatPrice($line['line_total']) ?></span>
                                </div>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if ($availablePostOrderItems !== []): ?>
                <section aria-label="پیشنهادهای تکمیلی سبد خرید">
                    <div class="c-cart-upsell-head">
                        <h2 class="c-cart-section-title c-mb-0">می‌خواهید این‌ها رو هم اضافه کنید؟</h2>
                        <span class="c-text-xs c-text-muted">تکمیل سفارش با یک کلیک</span>
                    </div>
                    <div class="c-cart-upsell-rail product-grid<?= count($availablePostOrderItems) === 1 ? ' c-cart-upsell-rail--single' : '' ?>">
                        <?php foreach ($availablePostOrderItems as $gi): ?>
                            <?php site_component('product_card', [
                                'product' => $gi,
                                'variant' => 'compact',
                                'badgeText' => $gi['badge_text'] ?? null,
                                'badgeTone' => 'discount',
                                'actionForm' => [
                                    'action' => '/ajax/post_order_add.php',
                                    'asyncMode' => 'post-order-add',
                                    'submitLabel' => 'افزودن',
                                    'inputs' => [
                                        'gift_item_id' => (int) $gi['id'],
                                        'quantity' => 1,
                                    ],
                                ],
                            ]); ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>

        <?php
        ob_start();
        if ($appliedCoupon): ?>
            <div class="c-cart-coupon__applied">
                <span>کد <strong><?= e($appliedCoupon['code'] ?? '') ?></strong> فعال است</span>
                <form method="post" action="/ajax/coupon_remove.php" data-ab-async-form="coupon-remove">
                    <?= csrfField() ?>
                    <button type="submit" class="c-link-danger c-text-xs remove-btn">حذف کد</button>
                </form>
            </div>
        <?php else: ?>
            <details class="c-cart-coupon">
                <summary class="c-cart-coupon__summary">
                    <span>کد تخفیف دارید؟</span>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </summary>
                <form method="post" action="/ajax/coupon_apply.php" class="c-inline-form c-mt-2" data-ab-async-form="coupon-apply">
                    <?= csrfField() ?>
                    <input class="c-form-control" type="text" name="coupon_code" placeholder="مثلاً: SOCKS10" aria-label="کد تخفیف" autocomplete="off">
                    <button type="submit" class="c-btn c-btn--sm c-btn--outline">اعمال</button>
                </form>
            </details>
        <?php endif;
        $couponFormHtml = (string) ob_get_clean();

        ob_start();
        if ($storeOrderStatus === 'paused'):
            site_component('alert', [
                'state' => 'warning',
                'title' => 'توقف موقت سفارش‌گیری:',
                'message' => $storePausedMessage,
                'class' => 'c-mb-0',
            ]);
        elseif (!$minOrderMet): ?>
            <button type="button" class="c-btn c-btn--primary c-btn--block" disabled>حداقل مبلغ تکمیل نشده است</button>
        <?php else: ?>
            <a href="/checkout" class="c-btn c-btn--primary c-btn--block"<?= !$loggedIn ? ' data-ab-auth-trigger data-ab-auth-next="/checkout" data-ab-auth-tab="login"' : '' ?>>ادامه فرآیند خرید</a>
        <?php endif;

        if (!$loggedIn): ?>
            <p class="c-text-xs c-text-muted c-mt-2 c-mb-0 c-text-center">برای نهایی کردن سفارش، ابتدا حساب کاربری بسازید یا وارد شوید.</p>
        <?php endif; ?>

        <ul class="c-cart-trust" aria-label="تضمین‌های خرید">
            <li class="c-cart-trust__item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span>تضمین اصالت</span>
            </li>
            <li class="c-cart-trust__item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                <span>ارسال سریع</span>
            </li>
            <li class="c-cart-trust__item">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span>پرداخت امن</span>
            </li>
        </ul>
        <?php
        $footerHtml = (string) ob_get_clean();

        site_component('order_summary', [
            'title' => 'خلاصه سبد خرید',
            'showItems' => false,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'couponCode' => $appliedCoupon['code'] ?? '',
            'couponFormHtml' => $couponFormHtml,
            'postOrderTotal' => $postOrderTotal,
            'grandTotal' => $grandTotal,
            'footerHtml' => $footerHtml,
            'class' => 'c-cart-summary',
        ]);
        ?>
    </div>

    <?php if ($storeOrderStatus !== 'paused'): ?>
        <div class="c-cart-mobile-bar" aria-label="خلاصه سریع و ادامه خرید">
            <div class="c-cart-mobile-bar__total">
                <span class="c-cart-mobile-bar__label">مبلغ قابل پرداخت</span>
                <strong class="c-cart-mobile-bar__value"><?= formatPrice($grandTotal) ?></strong>
            </div>
            <?php if (!$minOrderMet): ?>
                <button type="button" class="c-btn c-btn--primary c-cart-mobile-bar__cta" disabled>تکمیل حداقل مبلغ</button>
            <?php else: ?>
                <a href="/checkout" class="c-btn c-btn--primary c-cart-mobile-bar__cta"<?= !$loggedIn ? ' data-ab-auth-trigger data-ab-auth-next="/checkout" data-ab-auth-tab="login"' : '' ?>>ادامه خرید</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

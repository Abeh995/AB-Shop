<?php
$pageStylesheets = ['/assets/css/client-product.css'];
$pageScripts = ['/assets/js/client/product.js'];
require APP_ROOT . '/views/layout/header.php';

$galleryItems = !empty($gallery) ? $gallery : [$product['image'] ?? null];
$galleryCount = count($galleryItems);
$pdpBg = resolveProductBackgroundStyle($product);
$basePrice = (float) ($product['price'] ?? 0);
$hasInitialDiscount = ($basePrice > 0 && $initialPrice < $basePrice);
$initialDiscountPct = $hasInitialDiscount ? (int) round((($basePrice - $initialPrice) / $basePrice) * 100) : 0;

// Pure presentation helper: map Persian variant color/pattern keywords to CSS swatch token classes
$resolveSwatchClass = static function (string $label): string {
    $map = [
        'زرشکی' => 'crimson', 'عنابی' => 'crimson',
        'قرمز' => 'red', 'آلبالویی' => 'red',
        'کرم' => 'cream', 'بژ' => 'cream', 'نباتی' => 'cream', 'استخوانی' => 'cream',
        'سفید' => 'white', 'شیری' => 'white',
        'مشکی' => 'black', 'سیاه' => 'black',
        'سرمه' => 'navy',
        'آبی' => 'blue', 'فیروزه' => 'blue',
        'سبز' => 'green', 'زیتونی' => 'green',
        'صورتی' => 'pink', 'گلبهی' => 'pink',
        'طوسی' => 'gray', 'خاکستری' => 'gray',
        'قهوه' => 'brown', 'شکلاتی' => 'brown', 'نسکافه' => 'brown',
        'خردلی' => 'mustard', 'زرد' => 'mustard',
        'بنفش' => 'purple', 'یاسی' => 'purple',
        'راه راه' => 'striped', 'راه‌راه' => 'striped',
    ];
    foreach ($map as $kw => $token) {
        if (mb_strpos($label, $kw) !== false) {
            return $token;
        }
    }
    return '';
};
$hasFaq = !empty($productFaq['mainEntity']);
$hasOverview = (!empty($product['description']) || !empty($materialSpecs) || !empty($tags));
?>

<div class="container pdp-page">
    <?php site_component('breadcrumb', ['items' => $breadcrumbs ?? []]); ?>

    <section class="pdp-hero" aria-label="مشخصات و خرید محصول">
        <!-- Media Gallery -->
        <div class="pdp-gallery<?= $galleryCount <= 1 ? ' pdp-gallery--single' : '' ?>" data-ab-gallery>
            <?php if ($galleryCount > 1): ?>
            <div class="pdp-thumbs" role="tablist" aria-label="تصاویر محصول">
                <?php foreach ($galleryItems as $i => $img):
                    $thumbAttrs = seoBuildImageAttributes($product, $i + 1, false);
                    $thumbMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $img, [
                        'widths' => MEDIA_PRODUCT_WIDTHS, 'sizes' => '76px', 'preferredWidth' => 320, 'maxSrcsetWidth' => 640, 'targetWidth' => 76,
                    ]);
                ?>
                    <button type="button"
                            class="pdp-thumb<?= $i === 0 ? ' active' : '' ?> <?= e($pdpBg['class']) ?>"
                            data-slide-index="<?= (int) $i ?>"
                            aria-label="نمایش تصویر <?= toPersianDigits((string) ($i + 1)) ?>">
                        <img src="<?= e($thumbMedia['src']) ?>"
                             <?= $thumbMedia['srcset'] !== '' ? 'srcset="' . e($thumbMedia['srcset']) . '" sizes="76px"' : '' ?>
                             width="<?= (int) ($thumbMedia['width'] ?: 76) ?>"
                             height="<?= (int) ($thumbMedia['height'] ?: 76) ?>"
                             loading="lazy"
                             decoding="async"
                             alt="<?= e($thumbAttrs['alt']) ?>"
                             title="<?= e($thumbAttrs['title']) ?>">
                    </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="pdp-stage-wrap">
                <div class="pdp-stage" data-ab-zoom-stage>
                    <span class="pdp-discount-badge" id="productStageDiscount"<?= $hasInitialDiscount ? '' : ' hidden' ?>>
                        <?= $hasInitialDiscount ? toPersianDigits((string) $initialDiscountPct) . '% تخفیف' : '' ?>
                    </span>

                    <div class="pdp-stage-top-actions">
                        <button type="button"
                                class="pdp-glass-icon-btn"
                                data-ab-share
                                data-share-title="<?= e($product['name']) ?>"
                                aria-label="اشتراک‌گذاری محصول"
                                title="اشتراک‌گذاری">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="18" cy="5" r="3"></circle>
                                <circle cx="6" cy="12" r="3"></circle>
                                <circle cx="18" cy="19" r="3"></circle>
                                <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
                                <line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
                            </svg>
                        </button>
                    </div>

                    <div class="pdp-track" data-ab-gallery-track>
                        <?php foreach ($galleryItems as $i => $img):
                            $isPrimary = ($i === 0);
                            $slideAttrs = seoBuildImageAttributes($product, $i + 1, $isPrimary);
                            $slideMedia = $isPrimary
                                ? $mainImageMedia
                                : mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $img, [
                                    'widths' => MEDIA_PRODUCT_WIDTHS,
                                    'sizes' => $mainImageSizes ?? '(max-width: 860px) calc(100vw - 32px), 520px',
                                    'preferredWidth' => 640,
                                    'maxSrcsetWidth' => 1280,
                                    'targetWidth' => 600,
                                ]);
                            $lightboxSrc = !empty($img) ? (UPLOAD_URL . $img) : $mainImage;
                        ?>
                        <div class="pdp-slide<?= $isPrimary ? ' is-active' : '' ?> <?= e($pdpBg['class']) ?>"
                             data-slide-index="<?= (int) $i ?>">
                            <img <?= $isPrimary ? 'id="mainProductImage" ' : '' ?>src="<?= e($slideMedia['src'] ?? $mainImage) ?>"
                                 <?= !empty($slideMedia['srcset']) ? 'srcset="' . e($slideMedia['srcset']) . '" sizes="' . e($slideMedia['sizes']) . '"' : '' ?>
                                 data-lightbox-src="<?= e($lightboxSrc) ?>"
                                 width="<?= (int) ($slideMedia['width'] ?: 600) ?>"
                                 height="<?= (int) ($slideMedia['height'] ?: 600) ?>"
                                 fetchpriority="<?= $isPrimary ? 'high' : 'auto' ?>"
                                 loading="<?= $isPrimary ? 'eager' : 'lazy' ?>"
                                 decoding="<?= $isPrimary ? 'sync' : 'async' ?>"
                                 alt="<?= e($slideAttrs['alt']) ?>"
                                 title="<?= e($slideAttrs['title']) ?>">
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="pdp-stage-overlay">
                        <?php if ($galleryCount > 1): ?>
                        <span class="pdp-glass-pill" data-ab-gallery-counter>
                            <?= toPersianDigits('1') ?> / <?= toPersianDigits((string) $galleryCount) ?>
                        </span>
                        <?php else: ?>
                        <span></span>
                        <?php endif; ?>

                        <button type="button"
                                class="pdp-glass-pill pdp-zoom-btn"
                                data-ab-lightbox-open
                                aria-label="بزرگ‌نمایی تصویر محصول">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                <line x1="11" y1="8" x2="11" y2="14"></line>
                                <line x1="8" y1="11" x2="14" y2="11"></line>
                            </svg>
                            <span>بزرگ‌نمایی</span>
                        </button>
                    </div>
                </div>

                <?php if ($galleryCount > 1): ?>
                <div class="pdp-mobile-progress" aria-hidden="true">
                    <span class="pdp-mobile-progress-bar" data-ab-gallery-progress></span>
                </div>
                <div class="pdp-dots" aria-label="نشانگر اسلایدهای تصویر">
                    <?php for ($d = 0; $d < $galleryCount; $d++): ?>
                        <button type="button"
                                class="pdp-dot<?= $d === 0 ? ' is-active' : '' ?>"
                                data-slide-index="<?= (int) $d ?>"
                                aria-label="اسلاید <?= toPersianDigits((string) ($d + 1)) ?>"></button>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Elevated Buy Box -->
        <div class="pdp-buybox">
            <div class="pdp-meta-links">
                <a href="/category/<?= e($product['category_slug']) ?>" class="pdp-cat-link">
                    <?= e($product['category_name']) ?>
                </a>
                <?php if (!empty($product['brand_name'])): ?>
                    <a href="/search?brand=<?= urlencode((string) $product['brand_name']) ?>" class="pdp-brand-link">
                        برند: <?= e($product['brand_name']) ?>
                    </a>
                <?php endif; ?>
            </div>

            <h1 class="pdp-title"><?= e($product['name']) ?></h1>

            <div class="pdp-price-row" id="productPriceBox">
                <span class="pdp-price-current" id="productPriceCurrent"><?= formatPrice($initialPrice) ?></span>
                <span class="pdp-price-old" id="productPriceOld"<?= $hasInitialDiscount ? '' : ' hidden' ?>><?= $hasInitialDiscount ? formatPrice($basePrice) : '' ?></span>
                <span class="pdp-discount-inline" id="productBadgeDiscount"<?= $hasInitialDiscount ? '' : ' hidden' ?>><?= $hasInitialDiscount ? toPersianDigits((string) $initialDiscountPct) . '%-' : '' ?></span>
            </div>

            <div class="pdp-stock-row" id="productStockInfo">
                <?php if ($initialVariantStock <= 0): ?>
                    <span class="pdp-stock-pill pdp-stock-pill--out">ناموجود</span>
                <?php elseif ($initialVariantStock <= 5): ?>
                    <span class="pdp-stock-pill pdp-stock-pill--low">فقط <?= toPersianDigits((string) $initialVariantStock) ?> عدد باقی مانده</span>
                <?php else: ?>
                    <span class="pdp-stock-pill pdp-stock-pill--ok">موجود در انبار</span>
                <?php endif; ?>
            </div>

            <?php if (!empty($groupSiblings)):
                $selfThumbMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $product['image'] ?? null, [
                    'widths' => MEDIA_PRODUCT_WIDTHS, 'sizes' => '52px', 'preferredWidth' => 160, 'maxSrcsetWidth' => 320, 'targetWidth' => 52,
                ]);
            ?>
            <div class="pdp-siblings-group" data-ab-sibling-preview>
                <div class="pdp-group-label">
                    <span>رنگ / طرح:</span>
                    <span class="pdp-selected-label" data-ab-sibling-label data-default-label="<?= e($product['name']) ?>"><?= e($product['name']) ?></span>
                </div>
                <div class="pdp-siblings-strip" role="list" aria-label="سایر رنگ‌ها و طرح‌های این مدل">
                    <span class="pdp-sibling-swatch is-active <?= e($pdpBg['class']) ?>"
                          role="listitem"
                          aria-current="true"
                          data-sibling-name="<?= e($product['name']) ?>"
                          title="<?= e($product['name']) ?>">
                        <img src="<?= e($selfThumbMedia['src']) ?>"
                             alt="<?= e($product['name']) ?>"
                             width="52"
                             height="52"
                             loading="eager"
                             decoding="async">
                    </span>
                    <?php foreach ($groupSiblings as $sib):
                        $sibOut = ((int) ($sib['effective_stock'] ?? 0) <= 0);
                        $sibBg = resolveProductBackgroundStyle($sib);
                        $sibThumbMedia = mediaBuildResponsiveAttrs(UPLOAD_DIR, UPLOAD_URL, $sib['image'] ?? null, [
                            'widths' => MEDIA_PRODUCT_WIDTHS, 'sizes' => '52px', 'preferredWidth' => 160, 'maxSrcsetWidth' => 320, 'targetWidth' => 52,
                        ]);
                    ?>
                        <a href="/product/<?= e($sib['slug']) ?>"
                           class="pdp-sibling-swatch<?= $sibOut ? ' is-out' : '' ?> <?= e($sibBg['class']) ?>"
                           role="listitem"
                           data-sibling-name="<?= e($sib['name']) ?>"
                           title="<?= e($sib['name']) ?><?= $sibOut ? ' (ناموجود)' : '' ?>">
                            <img src="<?= e($sibThumbMedia['src']) ?>"
                                 alt="<?= e($sib['name']) ?>"
                                 width="52"
                                 height="52"
                                 loading="eager"
                                 decoding="async">
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php
            $notifyEnabled = !empty($stockNotifySettings['enabled']);
            $socialProofMin = (int) ($stockNotifySettings['social_proof_min'] ?? 3);
            $initialVariantId = $selectedVariant ? (int) $selectedVariant['id'] : null;
            $initialSubscribed = $initialVariantId !== null
                ? !empty($customerSubscriptions['variants'][$initialVariantId])
                : !empty($customerSubscriptions['any']);
            $initialTargetWaitlistCount = $initialVariantId !== null
                ? (int) ($waitlistCounts['variants'][$initialVariantId] ?? 0)
                : (int) ($waitlistCounts['total'] ?? 0);
            $showSocialProof = $notifyEnabled && ($initialTargetWaitlistCount >= $socialProofMin);
            $isInitialOutOfStock = $initialVariantStock <= 0;
            ?>

            <?php if ($totalStock > 0 || $hasVariants): ?>
            <form id="addToCartForm" method="post" action="/ajax/cart_add.php" data-ab-async-form="cart-add">
                <?= csrfField() ?>
                <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">

                <?php if ($hasVariants): ?>
                <div class="pdp-variant-group">
                    <div class="pdp-group-label">
                        <span>سایز / رنگ:</span>
                        <span id="selectedVariantLabel" class="pdp-selected-label"><?= e($selectedVariantLabel) ?></span>
                    </div>
                    <div class="variant-options" id="variantOptions" data-ab-variant-group>
                        <?php foreach ($variants as $v):
                            $vid = (int) $v['id'];
                            $label = trim(($v['size'] ?? '') . ' ' . ($v['color'] ?? ''));
                            $isOut = (int) $v['stock'] <= 0;
                            $isSelected = ($selectedVariant && $vid === (int) $selectedVariant['id']);
                            $vPrice = $v['price_override'] !== null ? (float) $v['price_override'] : (float) $finalPrice;
                            $vHasDiscount = ($basePrice > 0 && $vPrice < $basePrice);
                            $vOldFormatted = $vHasDiscount ? formatPrice($basePrice) : '';
                            $vDiscountPct = $vHasDiscount ? (int) round((($basePrice - $vPrice) / $basePrice) * 100) : 0;
                            $swatchClass = $resolveSwatchClass($label);
                            $vSubscribed = !empty($customerSubscriptions['variants'][$vid]);
                            $vWaitlistCount = (int) ($waitlistCounts['variants'][$vid] ?? 0);
                        ?>
                        <label class="variant-chip <?= $isOut ? 'disabled is-out-of-stock' : '' ?> <?= $isSelected ? 'selected' : '' ?>">
                            <input type="radio" name="variant_id" value="<?= $vid ?>"
                                   <?= $isSelected ? 'checked' : '' ?>
                                   data-stock="<?= (int) $v['stock'] ?>"
                                   data-price="<?= (float) $vPrice ?>"
                                   data-price-formatted="<?= formatPrice($vPrice) ?>"
                                   data-old-price-formatted="<?= e($vOldFormatted) ?>"
                                   data-discount-percent="<?= (int) $vDiscountPct ?>"
                                   data-label="<?= e($label ?: 'استاندارد') ?>"
                                   data-subscribed="<?= $vSubscribed ? '1' : '0' ?>"
                                   data-waitlist-count="<?= $vWaitlistCount ?>">
                            <?php if ($swatchClass !== ''): ?>
                                <span class="pdp-swatch pdp-swatch--<?= e($swatchClass) ?>" aria-hidden="true"></span>
                            <?php endif; ?>
                            <span class="variant-chip-text"><?= e($label ?: 'استاندارد') ?></span>
                            <?php if ($isOut): ?>
                                <span class="variant-chip-badge">ناموجود</span>
                            <?php endif; ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="pdp-purchase-row" id="pdpPurchaseRow" <?= $isInitialOutOfStock ? 'hidden' : '' ?>>
                    <?php site_component('qty_stepper', [
                        'id' => 'productQtyInput',
                        'name' => 'qty',
                        'value' => 1,
                        'min' => 1,
                        'max' => $initialMaxQty,
                        'ariaLabel' => 'تعداد سفارش محصول',
                    ]); ?>

                    <button type="submit" id="addToCartBtn" class="c-btn c-btn--primary pdp-cta-btn" <?= $isInitialOutOfStock ? 'disabled' : '' ?>>
                        <?= $isInitialOutOfStock ? 'این گزینه ناموجود است' : 'افزودن به سبد خرید' ?>
                    </button>
                </div>
                <?php if (!empty($headerFreeShipping['bar_enabled'])): ?>
                    <?php
                    $freeShipping = $headerFreeShipping;
                    $fsCompact = true;
                    require APP_ROOT . '/views/site/partials/free_shipping_bar.php';
                    ?>
                <?php endif; ?>
            </form>
            <?php endif; ?>

            <?php if ($notifyEnabled): ?>
            <div class="pdp-notify-box"
                 id="pdpNotifyBox"
                 data-ab-stock-notify
                 data-product-id="<?= (int) $product['id'] ?>"
                 data-redirect="<?= e('/product/' . $product['slug']) ?>"
                 data-social-proof-min="<?= $socialProofMin ?>"
                 data-csrf="<?= e(csrfToken()) ?>"
                 <?= $isInitialOutOfStock ? '' : 'hidden' ?>>
                <div class="pdp-notify-head">
                    <span class="pdp-notify-title" id="pdpNotifyTitle">
                        <?= $hasVariants && $initialVariantId !== null
                            ? 'گزینه «' . e($selectedVariantLabel) . '» فعلاً ناموجود است'
                            : 'این محصول در حال حاضر ناموجود است' ?>
                    </span>
                    <span class="pdp-notify-social" id="pdpNotifySocial" <?= $showSocialProof ? '' : 'hidden' ?>>
                        <?= toPersianDigits((string) $initialTargetWaitlistCount) ?> نفر منتظر موجود شدن هستند
                    </span>
                </div>
                <p class="pdp-notify-desc">به محض شارژ مجدد انبار، از طریق پیامک و ایمیل به شما خبر می‌دهیم.</p>
                <div class="pdp-notify-actions">
                    <button type="button"
                            id="pdpNotifyBtn"
                            class="c-btn <?= $initialSubscribed ? 'c-btn--outline is-subscribed' : 'c-btn--primary' ?> c-btn--block pdp-notify-btn"
                            data-variant-id="<?= $initialVariantId !== null ? $initialVariantId : '' ?>"
                            data-subscribed="<?= $initialSubscribed ? '1' : '0' ?>">
                        <?= $initialSubscribed ? 'در لیست انتظار هستید (لغو اطلاع‌رسانی)' : 'موجود شد خبرم کن' ?>
                    </button>

                    <?php if ($totalStock <= 0 && $hasVariants): ?>
                    <button type="button"
                            id="pdpNotifyAnyBtn"
                            class="c-btn c-btn--outline c-btn--block pdp-notify-any-btn <?= !empty($customerSubscriptions['any']) ? 'is-subscribed' : '' ?>"
                            data-variant-id=""
                            data-subscribed="<?= !empty($customerSubscriptions['any']) ? '1' : '0' ?>">
                        <?= !empty($customerSubscriptions['any'])
                            ? 'در انتظار موجودی هر سایز/رنگی هستید (لغو)'
                            : 'هر سایز یا رنگی موجود شد خبرم کن' ?>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php elseif ($totalStock <= 0 && !$hasVariants): ?>
                <button type="button" class="c-btn c-btn--outline c-btn--block" disabled>در حال حاضر ناموجود</button>
            <?php endif; ?>

            <?php if (!empty($inStockAlternatives)): ?>
            <div class="pdp-alt-box" id="pdpAltBox" <?= $isInitialOutOfStock ? '' : 'hidden' ?>>
                <div class="pdp-alt-title">پیشنهادهای مشابه موجود در انبار</div>
                <div class="pdp-alt-grid">
                    <?php foreach ($inStockAlternatives as $alt):
                        $altPrice = effectivePrice($alt);
                        $altThumb = mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $alt['image'] ?? null, 320);
                    ?>
                    <a href="/product/<?= e($alt['slug']) ?>" class="pdp-alt-card">
                        <img src="<?= e($altThumb) ?>" alt="<?= e($alt['name']) ?>" class="pdp-alt-img" loading="lazy" width="56" height="56">
                        <div class="pdp-alt-meta">
                            <span class="pdp-alt-name"><?= e($alt['name']) ?></span>
                            <span class="pdp-alt-price"><?= formatPrice($altPrice) ?></span>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Trust & Shipping Micro-Badges -->
            <div class="pdp-trust-grid" aria-label="مزایای خرید از فروشگاه">
                <div class="pdp-trust-item">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="1" y="3" width="15" height="13" rx="2"></rect>
                        <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                        <circle cx="5.5" cy="18.5" r="2.5"></circle>
                        <circle cx="18.5" cy="18.5" r="2.5"></circle>
                    </svg>
                    <span>ارسال سریع سراسری</span>
                </div>
                <div class="pdp-trust-item">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                    <span>تضمین کیفیت بافت</span>
                </div>
                <div class="pdp-trust-item">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                        <line x1="2" y1="10" x2="22" y2="10"></line>
                    </svg>
                    <span>پرداخت امن و کارت‌به‌کارت</span>
                </div>
            </div>
        </div>
    </section>

    <!-- Structured Interactive Tabs (Desktop) / Accordions (Mobile) -->
    <section class="pdp-knowledge" data-ab-pdp-tabs aria-label="اطلاعات تکمیلی، راهنمای سایز و پرسش‌ها">
        <div class="pdp-tabs-nav" role="tablist" aria-label="بخش‌های اطلاعات محصول">
            <?php if ($hasOverview): ?>
            <button type="button" class="pdp-tab-btn is-active" role="tab" aria-selected="true" aria-controls="pdpPanelOverview" data-pdp-tab="overview">
                معرفی و مشخصات بافت
            </button>
            <?php endif; ?>
            <button type="button" class="pdp-tab-btn<?= !$hasOverview ? ' is-active' : '' ?>" role="tab" aria-selected="<?= !$hasOverview ? 'true' : 'false' ?>" aria-controls="pdpPanelSize" data-pdp-tab="size">
                راهنمای سایز و نگهداری
            </button>
            <?php if ($hasFaq): ?>
            <button type="button" class="pdp-tab-btn" role="tab" aria-selected="false" aria-controls="pdpPanelFaq" data-pdp-tab="faq">
                پرسش‌های متداول
            </button>
            <?php endif; ?>
        </div>

        <div class="pdp-tabs-panels">
            <?php if ($hasOverview): ?>
            <div class="pdp-tab-panel is-active" id="pdpPanelOverview" role="tabpanel" data-pdp-panel="overview">
                <button type="button" class="pdp-acc-trigger" aria-expanded="true" data-pdp-acc-trigger="overview">
                    <span>معرفی و مشخصات بافت</span>
                    <svg class="pdp-acc-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </button>
                <div class="pdp-acc-body">
                    <div class="pdp-details-section">
                        <?php if (!empty($product['description']) || !empty($tags)): ?>
                        <div class="pdp-detail-card">
                            <h2 class="pdp-section-title">توضیحات محصول</h2>
                            <?php if (!empty($product['description'])): ?>
                                <div class="pdp-description"><?= nl2br(e($product['description'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($tags)): ?>
                                <div class="pdp-tags">
                                    <?php foreach ($tags as $tag): ?>
                                        <a href="/tag/<?= e($tag['slug']) ?>" class="tag-pill" rel="tag"><?= e($tag['name']) ?></a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (!empty($materialSpecs)): ?>
                        <div class="pdp-detail-card">
                            <h2 class="pdp-section-title">مشخصات الیاف و بافت</h2>
                            <ul class="pdp-specs-list">
                                <?php foreach ($materialSpecs as $specKey => $specVal): ?>
                                    <li>
                                        <span class="pdp-specs-key"><?= e($specKey) ?></span>
                                        <span class="pdp-specs-val"><?= e($specVal) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="pdp-tab-panel<?= !$hasOverview ? ' is-active' : '' ?>" id="pdpPanelSize" role="tabpanel" data-pdp-panel="size">
                <button type="button" class="pdp-acc-trigger" aria-expanded="<?= !$hasOverview ? 'true' : 'false' ?>" data-pdp-acc-trigger="size">
                    <span>راهنمای سایز و نگهداری</span>
                    <svg class="pdp-acc-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </button>
                <div class="pdp-acc-body">
                    <div class="pdp-details-section">
                        <div class="pdp-detail-card">
                            <h2 class="pdp-section-title">جدول راهنمای سایز جوراب</h2>
                            <div class="pdp-size-table-wrap">
                                <table class="pdp-size-table">
                                    <thead>
                                        <tr>
                                            <th>سایز کفش (EU)</th>
                                            <th>طول کف پا</th>
                                            <th>مناسب برای</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td>۳۶ تا ۳۸</td>
                                            <td>۲۲.۵ تا ۲۴ سانتی‌متر</td>
                                            <td>ظریف و استاندارد زنانه</td>
                                        </tr>
                                        <tr>
                                            <td>۳۸ تا ۴۲ (فری‌سایز)</td>
                                            <td>۲۴ تا ۲۶.۵ سانتی‌متر</td>
                                            <td>کشسانی استاندارد روزمره</td>
                                        </tr>
                                        <tr>
                                            <td>۴۲ تا ۴۵</td>
                                            <td>۲۶.۵ تا ۲۹ سانتی‌متر</td>
                                            <td>قالب بزرگ و ورزشی</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="pdp-detail-card">
                            <h2 class="pdp-section-title">اصول شستشو و نگهداری بافت</h2>
                            <ul class="pdp-care-list">
                                <li>شستشو با آب سرد یا ولرم (حداکثر ۳۰ درجه سانتی‌گراد) برای حفظ لطافت نخ و کشسانی</li>
                                <li>برای دوام طرح‌های گلدوزی و بافت ظریف، جوراب را پشت‌ورو بشویید</li>
                                <li>عدم استفاده از سفیدکننده و خشک‌کن حرارتی بالا</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($hasFaq): ?>
            <div class="pdp-tab-panel" id="pdpPanelFaq" role="tabpanel" data-pdp-panel="faq">
                <button type="button" class="pdp-acc-trigger" aria-expanded="false" data-pdp-acc-trigger="faq">
                    <span>پرسش‌های متداول مشتریان</span>
                    <svg class="pdp-acc-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </button>
                <div class="pdp-acc-body">
                    <?php site_component('faq_accordion', [
                        'title' => 'پرسش‌های متداول مشتریان درباره ' . ($product['name'] ?? ''),
                        'items' => $productFaq['mainEntity'],
                        'icon' => 'question',
                    ]); ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Related Products Showcase Rail -->
    <?php if (!empty($relatedProducts)):
        $relatedHasNav = count($relatedProducts) > 4;
    ?>
    <section class="pdp-related" aria-label="محصولات مرتبط">
        <div class="pdp-related-header">
            <h2 class="pdp-section-title">محصولات مرتبط در <?= e($product['category_name']) ?></h2>
            <a href="/category/<?= e($product['category_slug']) ?>" class="pdp-related-link">مشاهده همه ←</a>
        </div>
        <div class="pdp-related-carousel carousel-wrap" data-ab-carousel>
            <?php if ($relatedHasNav): ?>
                <button type="button" class="carousel-nav prev pdp-rail-nav" aria-label="محصولات قبلی">›</button>
            <?php endif; ?>
            <div class="pdp-related-grid carousel-track">
                <?php foreach ($relatedProducts as $rel): ?>
                    <?php site_component('product_card', [
                        'product' => $rel,
                        'sizes' => '(max-width: 640px) 168px, 260px',
                    ]); ?>
                <?php endforeach; ?>
            </div>
            <?php if ($relatedHasNav): ?>
                <button type="button" class="carousel-nav next pdp-rail-nav" aria-label="محصولات بعدی">‹</button>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
</div>

<!-- Lightbox Modal -->
<div class="pdp-lightbox" data-ab-lightbox aria-hidden="true" role="dialog" aria-label="بزرگ‌نمایی تصویر محصول">
    <div class="pdp-lightbox-dialog">
        <img src="<?= e($mainImage) ?>" alt="<?= e($product['name']) ?>" class="pdp-lightbox-img <?= e($pdpBg['class']) ?>" data-ab-lightbox-img>
        <div class="pdp-lightbox-controls">
            <?php if ($galleryCount > 1): ?>
            <button type="button" class="pdp-lightbox-btn" data-ab-lightbox-prev aria-label="تصویر قبلی">›</button>
            <span class="pdp-lightbox-counter" data-ab-lightbox-counter>۱ / <?= toPersianDigits((string) $galleryCount) ?></span>
            <button type="button" class="pdp-lightbox-btn" data-ab-lightbox-next aria-label="تصویر بعدی">‹</button>
            <?php endif; ?>
            <button type="button" class="pdp-lightbox-btn" data-ab-lightbox-close aria-label="بستن بزرگ‌نمایی">✕</button>
        </div>
    </div>
</div>

<!-- Sticky Mobile Buy Bar -->
<?php if ($totalStock > 0): ?>
<div class="pdp-mobile-bar" data-ab-pdp-mobile-bar>
    <div class="pdp-mobile-bar-meta">
        <span class="pdp-mobile-bar-price" id="mobileBarPrice"><?= formatPrice($initialPrice) ?></span>
        <?php if ($hasVariants): ?>
            <span class="pdp-mobile-bar-variant" id="mobileBarVariant"><?= e($selectedVariantLabel) ?></span>
        <?php endif; ?>
    </div>
    <button type="button"
            class="c-btn c-btn--primary pdp-mobile-bar-btn"
            id="mobileBarCta"
            <?= ($selectedVariant && (int) $selectedVariant['stock'] <= 0) ? 'disabled' : '' ?>>
        <?= ($selectedVariant && (int) $selectedVariant['stock'] <= 0) ? 'ناموجود' : 'افزودن به سبد' ?>
    </button>
</div>
<?php endif; ?>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

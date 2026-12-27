<?php
/**
 * Storefront Box Builder Studio view — pure presentation.
 * Data is provided by app/controllers/site/box_builder.php.
 */
$hideBottomDock = true;
require APP_ROOT . '/views/layout/header.php';

$studioPayload = [
    'activeTemplateId' => $activeTemplate ? (int) $activeTemplate['id'] : 0,
    'templates' => array_map(static function (array $tpl): array {
        return [
            'id' => (int) $tpl['id'],
            'slug' => (string) $tpl['slug'],
            'title' => (string) $tpl['title'],
            'subtitle' => (string) ($tpl['subtitle'] ?? ''),
            'description' => (string) ($tpl['description'] ?? ''),
            'badge_text' => (string) ($tpl['badge_text'] ?? ''),
            'slot_count' => (int) $tpl['slot_count'],
            'pricing_mode' => (string) $tpl['pricing_mode'],
            'pricing_value' => (int) $tpl['pricing_value'],
            'gift_wrap_price' => (int) $tpl['gift_wrap_price'],
            'allow_gift_note' => !empty($tpl['allow_gift_note']),
            'allow_repeats' => !empty($tpl['allow_repeats']),
            'slots' => array_map(static function (array $s): array {
                return [
                    'slot_index' => (int) $s['slot_index'],
                    'label' => (string) $s['label'],
                    'rule_type' => (string) ($s['rule_type'] ?? 'any'),
                    'rule_value' => (string) ($s['rule_value'] ?? ''),
                    'is_locked' => !empty($s['is_locked']),
                    'default_product_id' => !empty($s['default_product_id']) ? (int) $s['default_product_id'] : null,
                    'default_variant_id' => !empty($s['default_variant_id']) ? (int) $s['default_variant_id'] : null,
                ];
            }, $tpl['slots'] ?? []),
        ];
    }, $templates ?? []),
    'catalog' => array_map(static function (array $p): array {
        return [
            'id' => (int) $p['id'],
            'category_id' => (int) ($p['category_id'] ?? 0),
            'category_name' => (string) ($p['category_name'] ?? ''),
            'name' => (string) $p['name'],
            'slug' => (string) $p['slug'],
            'effective_price' => (int) $p['effective_price'],
            'total_stock' => (int) $p['total_stock'],
            'image_url' => (string) $p['image_url'],
            'image_batch_key' => (string) ($p['image_batch_key'] ?? ''),
            'has_variants' => !empty($p['has_variants']),
            'tags' => array_map(static function (array $t): array {
                return [
                    'id' => (int) $t['tag_id'],
                    'slug' => (string) $t['slug'],
                ];
            }, $p['tags'] ?? []),
            'variants' => array_map(static function (array $v) use ($p): array {
                $label = trim(($v['size'] ?? '') . ' ' . ($v['color'] ?? ''));
                return [
                    'id' => (int) $v['id'],
                    'label' => $label !== '' ? $label : 'استاندارد',
                    'stock' => max(0, (int) $v['stock']),
                    'price' => $v['price_override'] !== null ? (int) $v['price_override'] : (int) $p['effective_price'],
                ];
            }, $p['variants'] ?? []),
        ];
    }, $catalog ?? []),
];
?>
<div class="container box-studio"
     data-ab-box-builder
     data-box-builder-config="<?= e(json_encode($studioPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">

    <header class="box-studio__hero">
        <div class="box-studio__hero-copy">
            <span class="box-studio__eyebrow">چیدمان اختصاصی + ارسال رایگان</span>
            <h1 class="box-studio__title">استودیوی ساخت باکس جوراب</h1>
            <p class="box-studio__subtitle" data-box-hero-subtitle>
                <?= e($activeTemplate['subtitle'] ?? 'مدل باکس مورد نظرتان را انتخاب کنید و جوراب‌های دلخواهتان را داخل جایگاه‌ها بچینید.') ?>
            </p>
        </div>
        <?php if ($activeTemplate && !empty($activeTemplate['badge_text'])): ?>
            <span class="box-studio__hero-badge" data-box-hero-badge><?= e($activeTemplate['badge_text']) ?></span>
        <?php else: ?>
            <span class="box-studio__hero-badge" data-box-hero-badge hidden></span>
        <?php endif; ?>
    </header>

    <?php if (empty($templates)): ?>
        <?php site_component('empty_state', [
            'title' => 'هنوز قالبی برای ساخت باکس تعریف نشده است',
            'description' => 'به‌زودی قالب‌های جدید باکس جوراب اضافه خواهند شد. می‌توانید فعلاً محصولات فروشگاه را مشاهده کنید.',
            'actionUrl' => '/categories',
            'actionText' => 'مشاهده محصولات',
        ]); ?>
    <?php else: ?>
        <!-- Template Switcher Pills -->
        <nav class="box-templates-nav" aria-label="انتخاب قالب باکس">
            <?php foreach ($templates as $tpl):
                $isActiveTpl = $activeTemplate && (int) $tpl['id'] === (int) $activeTemplate['id'];
            ?>
                <button type="button"
                        class="box-tpl-pill<?= $isActiveTpl ? ' is-active' : '' ?>"
                        data-box-tpl-btn="<?= (int) $tpl['id'] ?>"
                        aria-pressed="<?= $isActiveTpl ? 'true' : 'false' ?>">
                    <span class="box-tpl-pill__title"><?= e($tpl['title']) ?></span>
                    <span class="box-tpl-pill__count"><?= toPersianDigits((string) $tpl['slot_count']) ?> جفت</span>
                </button>
            <?php endforeach; ?>
        </nav>

        <!-- 2-Column Studio Grid (Desktop) -->
        <div class="box-studio__grid">
            <!-- Sock Shelf -->
            <section class="box-shelf" aria-label="قفسه انتخاب جوراب">
                <div class="box-shelf__toolbar">
                    <div class="box-shelf__search-wrap">
                        <input type="search"
                               class="c-form-control box-shelf__search"
                               placeholder="جستجوی نام جوراب..."
                               aria-label="جستجوی جوراب در قفسه"
                               data-box-search>
                    </div>
                    <div class="box-shelf__cats" role="group" aria-label="فیلتر دسته‌بندی">
                        <button type="button" class="box-cat-chip is-active" data-box-cat="all" aria-pressed="true">همه</button>
                        <?php foreach ($shelfCategories as $cat): ?>
                            <button type="button"
                                    class="box-cat-chip"
                                    data-box-cat="<?= (int) $cat['id'] ?>"
                                    aria-pressed="false"><?= e($cat['name']) ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="box-shelf__grid" data-box-shelf-grid>
                    <?php
                    $initialBoxLimit = 16;
                    $visibleCatalog = array_slice($catalog, 0, $initialBoxLimit);
                    $remainingCatalogCount = max(0, count($catalog) - count($visibleCatalog));
                    foreach ($visibleCatalog as $prod):
                        $pid = (int) $prod['id'];
                        $variants = $prod['variants'] ?? [];
                        $defaultVariant = null;
                        foreach ($variants as $v) {
                            if ((int) $v['stock'] > 0) {
                                $defaultVariant = $v;
                                break;
                            }
                        }
                        if ($defaultVariant === null && !empty($variants)) {
                            $defaultVariant = $variants[0];
                        }
                        $initialPrice = ($defaultVariant && $defaultVariant['price_override'] !== null)
                            ? (int) $defaultVariant['price_override']
                            : (int) $prod['effective_price'];
                        $batchKey = (string) ($prod['image_batch_key'] ?? '');
                        $imgSrc = $batchKey !== '' ? '/assets/img/placeholder-sock.svg' : (string) $prod['image_url'];
                    ?>
                        <article class="box-sock-card"
                                 data-box-card="<?= $pid ?>"
                                 data-cat-id="<?= (int) ($prod['category_id'] ?? 0) ?>">
                            <div class="box-sock-card__media">
                                <img src="<?= e($imgSrc) ?>"
                                     <?= $batchKey !== '' ? 'data-ab-batch-src="' . e($batchKey) . '" data-ab-batch-fallback="' . e($prod['image_url']) . '"' : '' ?>
                                     alt="<?= e($prod['name']) ?>"
                                     loading="lazy"
                                     decoding="async"
                                     width="180"
                                     height="180">
                            </div>
                            <div class="box-sock-card__body">
                                <span class="box-sock-card__cat"><?= e($prod['category_name'] ?: 'جوراب') ?></span>
                                <h2 class="box-sock-card__name"><?= e($prod['name']) ?></h2>
                                <div class="box-sock-card__price" data-box-card-price><?= formatPrice($initialPrice) ?></div>

                                <?php if (!empty($variants)): ?>
                                    <div class="box-sock-card__variants" role="group" aria-label="انتخاب سایز یا رنگ">
                                        <?php foreach ($variants as $v):
                                            $vid = (int) $v['id'];
                                            $vStock = (int) $v['stock'];
                                            $vLabel = trim(($v['size'] ?? '') . ' ' . ($v['color'] ?? '')) ?: 'استاندارد';
                                            $vPrice = $v['price_override'] !== null ? (int) $v['price_override'] : (int) $prod['effective_price'];
                                            $isSelected = $defaultVariant && (int) $defaultVariant['id'] === $vid;
                                        ?>
                                            <button type="button"
                                                    class="box-var-pill<?= $isSelected ? ' is-selected' : '' ?><?= $vStock <= 0 ? ' is-out' : '' ?>"
                                                    data-box-var-btn="<?= $vid ?>"
                                                    data-var-price="<?= $vPrice ?>"
                                                    <?= $vStock <= 0 ? 'disabled' : '' ?>><?= e($vLabel) ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <button type="button"
                                        class="c-btn c-btn--primary c-btn--sm c-btn--block box-sock-card__add"
                                        data-box-add="<?= $pid ?>">
                                    + افزودن به باکس
                                </button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div class="box-shelf__more" data-box-load-more-wrap<?= $remainingCatalogCount <= 0 ? ' hidden' : '' ?>>
                    <button type="button" class="c-btn c-btn--outline c-btn--block" data-box-load-more>
                        نمایش جوراب‌های بیشتر (<?= toPersianDigits((string) $remainingCatalogCount) ?> مورد دیگر)
                    </button>
                </div>

                <p class="box-shelf__empty" data-box-empty-filter hidden>جورایی با این فیلتر پیدا نشد.</p>
            </section>

            <!-- Sticky 3D Box Tray (Desktop) -->
            <aside class="box-tray-wrap" aria-label="پیش‌نمایش باکس انتخابی">
                <div class="box-tray">
                    <div class="box-tray__head">
                        <div>
                            <h2 class="box-tray__title" data-box-tray-title><?= e($activeTemplate['title']) ?></h2>
                            <span class="box-tray__progress-text" data-box-progress-text>۰ از <?= toPersianDigits((string) $activeTemplate['slot_count']) ?> جفت</span>
                        </div>
                        <button type="button" class="box-tray__reset" data-box-reset>پاک کردن</button>
                    </div>

                    <div class="box-tray__progress-track" aria-hidden="true">
                        <span class="box-tray__progress-fill" data-box-progress-fill></span>
                    </div>

                    <div class="box-tray__seal" data-box-seal hidden>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        <span>باکس تکمیل شد! ارسال رایگان برای کل سفارش فعال است</span>
                    </div>

                    <div class="box-tray__stage">
                        <div class="box-tray__slots" data-box-slots-desktop></div>
                    </div>

                    <div class="box-tray__options">
                        <label class="box-gift-toggle" data-box-gift-wrap-row>
                            <input type="checkbox" data-box-gift-wrap>
                            <span>بسته‌بندی هدیه ویژه</span>
                            <span class="box-gift-toggle__price" data-box-gift-wrap-price></span>
                        </label>

                        <div class="box-gift-note-wrap" data-box-gift-note-row>
                            <label for="boxGiftNoteDesktop" class="box-gift-note-label">یادداشت روی کارت هدیه (اختیاری)</label>
                            <textarea id="boxGiftNoteDesktop"
                                      class="c-form-control box-gift-note-input"
                                      rows="2"
                                      maxlength="500"
                                      placeholder="متن دلخواه شما روی کارت باکس..."
                                      data-box-gift-note></textarea>
                        </div>
                    </div>

                    <div class="box-tray__pricing">
                        <div class="box-price-line">
                            <span>جمع اقلام</span>
                            <strong data-box-items-subtotal>۰ تومان</strong>
                        </div>
                        <div class="box-price-line box-price-line--discount" data-box-discount-row hidden>
                            <span>سود و تخفیف باکس</span>
                            <strong data-box-discount-amount>۰ تومان</strong>
                        </div>
                        <div class="box-price-line" data-box-gift-price-row hidden>
                            <span>بسته‌بندی هدیه</span>
                            <strong data-box-gift-price-val>۰ تومان</strong>
                        </div>
                        <div class="box-price-line box-price-line--total">
                            <span>مبلغ نهایی باکس</span>
                            <strong data-box-final-price>۰ تومان</strong>
                        </div>
                    </div>

                    <button type="button"
                            class="c-btn c-btn--primary c-btn--block box-tray__submit"
                            data-box-submit
                            disabled>
                        افزودن باکس به سبد خرید
                    </button>
                </div>
            </aside>
        </div>

        <!-- Mobile Sticky Glassmorphic Bottom Box Dock -->
        <div class="box-mobile-dock" data-box-mobile-dock>
            <div class="box-mobile-dock__info">
                <div class="box-mobile-dock__dots" data-box-mobile-dots></div>
                <div class="box-mobile-dock__meta">
                    <span data-box-mobile-progress>۰ از <?= toPersianDigits((string) $activeTemplate['slot_count']) ?></span>
                    <strong data-box-mobile-price>۰ تومان</strong>
                </div>
            </div>
            <button type="button" class="c-btn c-btn--primary c-btn--sm box-mobile-dock__btn" data-box-open-sheet>
                مشاهده باکس
            </button>
        </div>

        <!-- Mobile Bottom Sheet Dialog -->
        <dialog class="box-sheet" data-box-sheet aria-label="جزئیات باکس انتخابی">
            <div class="box-sheet__panel">
                <div class="box-sheet__head">
                    <h2 class="box-sheet__title" data-box-sheet-title><?= e($activeTemplate['title']) ?></h2>
                    <button type="button" class="box-sheet__close" data-box-close-sheet aria-label="بستن">✕</button>
                </div>

                <div class="box-tray__seal" data-box-seal-mobile hidden>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <span>باکس تکمیل شد! ارسال رایگان فعال است</span>
                </div>

                <div class="box-sheet__slots" data-box-slots-mobile></div>

                <div class="box-tray__options">
                    <label class="box-gift-toggle" data-box-gift-wrap-row-mobile>
                        <input type="checkbox" data-box-gift-wrap-mobile>
                        <span>بسته‌بندی هدیه ویژه</span>
                        <span class="box-gift-toggle__price" data-box-gift-wrap-price-mobile></span>
                    </label>

                    <div class="box-gift-note-wrap" data-box-gift-note-row-mobile>
                        <label for="boxGiftNoteMobile" class="box-gift-note-label">یادداشت روی کارت هدیه (اختیاری)</label>
                        <textarea id="boxGiftNoteMobile"
                                  class="c-form-control box-gift-note-input"
                                  rows="2"
                                  maxlength="500"
                                  placeholder="متن دلخواه شما روی کارت باکس..."
                                  data-box-gift-note-mobile></textarea>
                    </div>
                </div>

                <div class="box-tray__pricing">
                    <div class="box-price-line box-price-line--discount" data-box-discount-row-mobile hidden>
                        <span>سود شما از باکس</span>
                        <strong data-box-discount-amount-mobile>۰ تومان</strong>
                    </div>
                    <div class="box-price-line box-price-line--total">
                        <span>مبلغ نهایی باکس</span>
                        <strong data-box-final-price-mobile>۰ تومان</strong>
                    </div>
                </div>

                <button type="button"
                        class="c-btn c-btn--primary c-btn--block"
                        data-box-submit-mobile
                        disabled>
                    افزودن باکس به سبد خرید
                </button>
            </div>
        </dialog>
    <?php endif; ?>
</div>
<?php require APP_ROOT . '/views/layout/footer.php'; ?>

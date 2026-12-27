<?php
/**
 * Homepage Box Builder Showcase partial.
 * Expects $boxTemplates (array of active templates from getBoxTemplates(true)).
 */
if (empty($boxTemplates) || !is_array($boxTemplates)) {
    return;
}
?>
<section class="home-section home-box-showcase" aria-labelledby="home-box-showcase-title">
    <div class="home-section__heading">
        <div>
            <span class="home-section__eyebrow">باکس اختصاصی و ارسال رایگان</span>
            <h2 id="home-box-showcase-title" class="home-section__title">باکس جوراب خودت رو بساز</h2>
        </div>
        <a href="/box-builder" class="home-section__more">ورود به استودیو</a>
    </div>

    <div class="home-box-showcase__grid">
        <?php foreach ($boxTemplates as $tpl):
            $slotCount = (int) ($tpl['slot_count'] ?? 4);
            $pricingMode = (string) ($tpl['pricing_mode'] ?? 'sum');
            $pricingValue = (int) ($tpl['pricing_value'] ?? 0);
            $pricingLabel = 'قیمت بر اساس انتخاب شما';
            if ($pricingMode === 'fixed' && $pricingValue > 0) {
                $pricingLabel = 'قیمت پکیج: ' . formatPrice($pricingValue);
            } elseif ($pricingMode === 'percent_discount' && $pricingValue > 0) {
                $pricingLabel = toPersianDigits((string) $pricingValue) . '٪ تخفیف پکیج';
            } elseif ($pricingMode === 'fixed_discount' && $pricingValue > 0) {
                $pricingLabel = formatPrice($pricingValue) . ' تخفیف';
            }
            $tplImg = !empty($tpl['image'])
                ? mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $tpl['image'], 320, '')
                : null;
        ?>
            <a href="/box-builder?template=<?= e($tpl['slug']) ?>" class="home-box-card">
                <div class="home-box-card__visual">
                    <div class="home-box-card__tray" aria-hidden="true">
                        <?php if ($tplImg): ?>
                            <img src="<?= e($tplImg) ?>" alt="" loading="lazy" decoding="async" class="home-box-card__img">
                        <?php else: ?>
                            <div class="home-box-card__slots">
                                <?php for ($s = 0; $s < min($slotCount, 6); $s++): ?>
                                    <span class="home-box-card__slot"></span>
                                <?php endfor; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($tpl['badge_text'])): ?>
                        <span class="home-box-card__badge"><?= e($tpl['badge_text']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="home-box-card__body">
                    <div class="home-box-card__meta">
                        <span class="home-box-card__count"><?= toPersianDigits((string) $slotCount) ?> جفتی</span>
                        <span class="home-box-card__price"><?= e($pricingLabel) ?></span>
                    </div>
                    <h3 class="home-box-card__title"><?= e($tpl['title']) ?></h3>
                    <?php if (!empty($tpl['subtitle'])): ?>
                        <p class="home-box-card__subtitle"><?= e($tpl['subtitle']) ?></p>
                    <?php endif; ?>
                    <span class="home-box-card__cta">
                        <span>چیدمان این باکس</span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
                    </span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
</section>

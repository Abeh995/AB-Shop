<?php
/**
 * Appearance Tab 5 — Announcement Bar & Footer Copy
 */
?>

<div class="appearance-tab-pane" id="pane-announcement">
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap:20px;">

        <!-- 1. Announcement Bar Card -->
        <div class="appearance-card">
            <div class="appearance-card-header">
                <div>
                    <h3 class="appearance-card-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H2v6h4l5 4V5Z"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/></svg>
                        نوار اعلان بالای سایت (Announcement Bar)
                    </h3>
                    <p class="appearance-card-subtitle">پیام اطلاع‌رسانی مهم، جشنواره تخفیف یا شرایط ارسال رایگان در بالاترین بخش سایت.</p>
                </div>
                <span class="appr-pill <?= $announcementBarEnabled ? 'appr-pill-active' : 'appr-pill-muted' ?>">
                    <?= $announcementBarEnabled ? 'اعلان فعال است' : 'اعلان غیرفعال است' ?>
                </span>
            </div>

            <form method="post" action="appearance.php">
                <?= csrfField() ?>
                <input type="hidden" name="section" value="announcement">
                <input type="hidden" name="tab" value="announcement">

                <div class="appearance-card-body">
                    <div style="margin-bottom:14px;">
                        <label class="section-item-label">
                            <input type="checkbox" name="announcement_bar_enabled" <?= $announcementBarEnabled ? 'checked' : '' ?>>
                            <span>نمایش نوار اعلان در بالای تمامی صفحات</span>
                        </label>
                    </div>

                    <div class="form-group">
                        <label style="font-size:0.82rem; font-weight:700;">متن اعلان</label>
                        <input class="form-control" type="text" name="announcement_bar_text" value="<?= e($announcementBarText) ?>" placeholder="مثلاً: ارسال رایگان خریدهای بالای ۵۰۰ هزار تومان">
                    </div>

                    <div class="form-group">
                        <label style="font-size:0.82rem; font-weight:700;">لینک اعلان (اختیاری)</label>
                        <input class="form-control" type="text" name="announcement_bar_link" dir="ltr" value="<?= e($announcementBarLink) ?>" placeholder="https://... یا /categories.php">
                    </div>
                </div>

                <div class="form-actions-bar">
                    <button type="submit" class="btn-appr-save">
                        ذخیره تنظیمات اعلان
                    </button>
                </div>
            </form>
        </div>

        <!-- 2. Footer Copy Card -->
        <div class="appearance-card">
            <div class="appearance-card-header">
                <div>
                    <h3 class="appearance-card-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        متن‌های نمایشی فوتر (Footer)
                    </h3>
                    <p class="appearance-card-subtitle">توضیحات معرفی برند، تگ‌لاین و نمادهای متنی پایین سایت.</p>
                </div>
            </div>

            <form method="post" action="appearance.php">
                <?= csrfField() ?>
                <input type="hidden" name="section" value="footer">
                <input type="hidden" name="tab" value="announcement">

                <div class="appearance-card-body">
                    <div class="form-group">
                        <label style="font-size:0.82rem; font-weight:700;">متن دعوت به درباره ما (Teaser)</label>
                        <input class="form-control" type="text" name="footer_about_teaser_text" value="<?= e($footerAboutTeaserText) ?>" placeholder="درباره فروشگاه جوراب AB">
                    </div>

                    <div class="form-group">
                        <label style="font-size:0.82rem; font-weight:700;">توضیح کوتاه و تگ‌لاین برند در فوتر</label>
                        <textarea class="form-control" name="footer_tagline" rows="2" placeholder="توضیح کوتاه درباره کیفیت، تنوع و رسالت برند..."><?= e($footerTagline) ?></textarea>
                    </div>

                    <div class="form-group">
                        <label style="font-size:0.82rem; font-weight:700;">متن نماد ارسال در فوتر</label>
                        <input class="form-control" type="text" name="footer_shipping_badge_text" value="<?= e($footerShippingBadgeText) ?>" placeholder="ارسال سریع پستی به سراسر کشور">
                    </div>
                </div>

                <div class="form-actions-bar">
                    <button type="submit" class="btn-appr-save">
                        ذخیره متن‌های فوتر
                    </button>
                </div>
            </form>
        </div>

        <!-- 3. Footer Animated Background Colors Card -->
        <?php
        $footerColorFields = [
            'footer_neon_start'  => 'شروع گرادیانت امضا',
            'footer_neon_mid'    => 'میانی گرادیانت امضا',
            'footer_neon_end'    => 'پایان گرادیانت امضا',
            'footer_neon_glow'   => 'درخشش نئونی (Glow)',
            'footer_neon_core'   => 'هسته روشن امضا',
            'footer_neon_stitch' => 'دوخت کاموا',
            'footer_grid_node'   => 'نقاط شبکه و تزیینات',
            'footer_grid_line'   => 'خطوط شبکه مختصاتی',
        ];
        $footerParamFields = [
            'footer_neon_opacity_desktop' => ['label' => 'شفافیت امضا در دسکتاپ (٪)', 'min' => 10, 'max' => 100, 'step' => 1],
            'footer_neon_opacity_tablet'  => ['label' => 'شفافیت امضا در تبلت (٪)', 'min' => 10, 'max' => 100, 'step' => 1],
            'footer_neon_opacity_mobile'  => ['label' => 'شفافیت امضا در موبایل (٪)', 'min' => 10, 'max' => 100, 'step' => 1],
            'footer_card_opacity_desktop' => ['label' => 'شفافیت کارت فوتر در دسکتاپ (٪)', 'min' => 0, 'max' => 100, 'step' => 1],
            'footer_card_opacity_tablet'  => ['label' => 'شفافیت کارت‌های فوتر در تبلت (٪)', 'min' => 0, 'max' => 100, 'step' => 1],
            'footer_card_opacity_mobile'  => ['label' => 'شفافیت کارت‌های فوتر در موبایل (٪)', 'min' => 0, 'max' => 100, 'step' => 1],
            'footer_grid_node_scale'      => ['label' => 'سایز اموجی‌های شبکه (٪)', 'min' => 50, 'max' => 250, 'step' => 5],
            'footer_grid_step'            => ['label' => 'فاصله خطوط مختصاتی (پیکسل)', 'min' => 48, 'max' => 256, 'step' => 4],
            'footer_grid_fade_base'       => ['label' => 'زمان پایه محو نقاط (ثانیه)', 'min' => 1.5, 'max' => 20, 'step' => 0.5],
        ];
        ?>
        <div class="appearance-card footer-colors-card">
            <div class="appearance-card-header">
                <div>
                    <h3 class="appearance-card-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
                        رنگ‌بندی امضای نئونی و شبکه فوتر
                    </h3>
                    <p class="appearance-card-subtitle">تنظیم مستقل رنگ‌های امضا و شبکه مختصاتی فوتر (پیش‌فرض مطابق تمپلیت، جدا از تم کلی سایت).</p>
                </div>
            </div>

            <form method="post" action="appearance.php">
                <?= csrfField() ?>
                <input type="hidden" name="section" value="footer_bg_colors">
                <input type="hidden" name="tab" value="announcement">

                <div class="appearance-card-body">
                    <div class="footer-colors-grid">
                        <?php foreach ($footerColorFields as $colorKey => $colorLabel): ?>
                            <?php $currentColor = $footerBgColors[$colorKey] ?? ($footerBgDefaults[$colorKey] ?? '#c98b78'); ?>
                            <div class="form-group footer-color-item">
                                <div>
                                    <label for="<?= e($colorKey) ?>" class="footer-color-label"><?= e($colorLabel) ?></label>
                                    <code class="footer-color-hex" dir="ltr"><?= e(strtoupper($currentColor)) ?></code>
                                </div>
                                <input id="<?= e($colorKey) ?>" class="footer-color-input" type="color" name="<?= e($colorKey) ?>" value="<?= e($currentColor) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="footer-params-grid">
                        <?php foreach ($footerParamFields as $paramKey => $paramMeta): ?>
                            <?php $currentVal = $footerBgSettings[$paramKey] ?? ($footerBgSettingsDefaults[$paramKey] ?? ''); ?>
                            <div class="form-group footer-param-item">
                                <label for="<?= e($paramKey) ?>" class="footer-param-label"><?= e($paramMeta['label']) ?></label>
                                <input id="<?= e($paramKey) ?>"
                                       class="form-control"
                                       type="number"
                                       dir="ltr"
                                       name="<?= e($paramKey) ?>"
                                       min="<?= e((string) $paramMeta['min']) ?>"
                                       max="<?= e((string) $paramMeta['max']) ?>"
                                       step="<?= e((string) $paramMeta['step']) ?>"
                                       value="<?= e((string) $currentVal) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-actions-bar footer-colors-actions">
                    <button type="submit" name="reset_footer_colors" value="1" class="btn-appr-secondary">
                        بازگردانی به رنگ پیش‌فرض تمپلیت
                    </button>
                    <button type="submit" class="btn-appr-save">
                        ذخیره رنگ‌بندی فوتر
                    </button>
                </div>
            </form>
        </div>

    </div>
</div>

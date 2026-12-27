<?php
/**
 * Admin Product Background Studio View
 * Pure presentation: 0 SQL, 0 $_POST, 0 inline <script>, 0 inline styles.
 */

require APP_ROOT . '/views/admin/layout/header.php';

$editId = (int) ($editingBg['id'] ?? 0);
$editName = (string) ($editingBg['name'] ?? '');
$editType = (string) ($editingBg['type'] ?? 'gradient');
$editColor = (string) ($editingBg['color_hex'] ?? '#f6f2eb');
$editCss = (string) ($editingBg['css_value'] ?? 'radial-gradient(circle at 50% 42%, #ffffff 0%, #f4efe6 62%, #e8dfd1 100%)');
$existingImageUrl = !empty($editingBg['image_path']) ? mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, (string) $editingBg['image_path'], 320, '') : '';
$editIsDefault = !empty($editingBg['is_default']);

$studioSwatches = [
    ['label' => 'استودیو گرم', 'type' => 'gradient', 'color' => '#e8dfd1', 'css' => 'radial-gradient(circle at 50% 42%, #ffffff 0%, #f4efe6 62%, #e8dfd1 100%)'],
    ['label' => 'نور سرد', 'type' => 'gradient', 'color' => '#dde5ee', 'css' => 'radial-gradient(circle at 50% 40%, #ffffff 0%, #eef2f6 65%, #dde5ee 100%)'],
    ['label' => 'پاستلی هلویی', 'type' => 'gradient', 'color' => '#f5d9cb', 'css' => 'radial-gradient(circle at 50% 40%, #fffaf7 0%, #fcebe2 60%, #f5d9cb 100%)'],
    ['label' => 'سبز مریم‌گلی', 'type' => 'gradient', 'color' => '#d6e3da', 'css' => 'radial-gradient(circle at 50% 40%, #fafdfb 0%, #e9f0eb 65%, #d6e3da 100%)'],
    ['label' => 'ذغالی لوکس', 'type' => 'gradient', 'color' => '#1e2430', 'css' => 'radial-gradient(circle at 50% 40%, #3a4252 0%, #242a36 65%, #171b23 100%)'],
];
?>

<div id="bgStudioRoot"
     data-existing-image-url="<?= e($existingImageUrl) ?>"
     data-target-options="<?= e(json_encode($targetOptions, JSON_UNESCAPED_UNICODE)) ?>">

    <div class="bg-studio-card">
        <div class="bg-studio-card__head">
            <div>
                <h2 class="bg-studio-card__title">استودیوی بک‌گراند محصولات شفاف (WebP Alpha)</h2>
                <p class="bg-studio-subtitle">بک‌گراند تمام محصولات سایت را با چند کلیک به صورت سراسری یا شرطی (برند، دسته‌بندی، قد ساق و...) تنظیم کنید.</p>
            </div>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="sync_theme_bg">
                <button type="submit" class="bg-btn bg-btn--outline">همگام‌سازی پیش‌فرض با تم فعال سایت</button>
            </form>
        </div>
    </div>

    <div class="bg-studio-grid">
        <div>
            <div class="bg-studio-card">
                <div class="bg-studio-card__head">
                    <h3 class="bg-studio-card__title"><?= $editId > 0 ? 'ویرایش بک‌گراند' : 'ساخت بک‌گراند جدید' ?></h3>
                    <?php if ($editId > 0): ?>
                        <a href="product_backgrounds.php" class="bg-btn bg-btn--sm bg-btn--outline">انصراف و ساخت جدید</a>
                    <?php endif; ?>
                </div>

                <form method="post" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_bg">
                    <input type="hidden" name="id" value="<?= $editId ?>">
                    <input type="hidden" name="type" id="bgTypeInput" value="<?= e($editType) ?>">

                    <div class="bg-field">
                        <label for="bgNameInput">نام پالت / بک‌گراند</label>
                        <input type="text" id="bgNameInput" name="name" class="bg-input" required placeholder="مثلاً: استودیویی گرم یا بک‌گراند چوبی AI" value="<?= e($editName) ?>">
                    </div>

                    <div class="bg-studio-type-tabs">
                        <button type="button" class="bg-studio-type-btn" data-bg-type="solid">تک‌رنگ</button>
                        <button type="button" class="bg-studio-type-btn" data-bg-type="gradient">گرادیانت استودیویی</button>
                        <button type="button" class="bg-studio-type-btn" data-bg-type="image">تصویر آپلودی (AI / WebP)</button>
                    </div>

                    <div class="bg-field">
                        <label for="bgColorHex">رنگ پایه (یا رنگ جایگزین حین لود)</label>
                        <input type="color" id="bgColorHex" name="color_hex" class="bg-input" value="<?= e($editColor) ?>">
                    </div>

                    <div id="bgPanelGradient">
                        <div class="bg-studio-row-2">
                            <div class="bg-field">
                                <label for="bgGradMode">نوع نورپردازی</label>
                                <select id="bgGradMode" class="bg-input">
                                    <option value="radial">نور استودیویی شعاعی (Radial)</option>
                                    <option value="linear">گرادیانت خطی (Linear)</option>
                                </select>
                            </div>
                            <div class="bg-field">
                                <label for="bgGradAngle">زاویه گرادیانت خطی</label>
                                <input type="range" id="bgGradAngle" min="0" max="360" value="135" class="bg-input">
                            </div>
                        </div>

                        <div class="bg-studio-row-2">
                            <div class="bg-field">
                                <label for="bgGradColor1">رنگ مرکز / شروع</label>
                                <input type="color" id="bgGradColor1" class="bg-input" value="#ffffff">
                            </div>
                            <div class="bg-field">
                                <label for="bgGradColor2">رنگ حاشیه / پایان</label>
                                <input type="color" id="bgGradColor2" class="bg-input" value="#e8dfd1">
                            </div>
                        </div>

                        <div class="bg-field">
                            <label for="bgCssValue">کد CSS گرادیانت</label>
                            <input type="text" id="bgCssValue" name="css_value" class="bg-input" dir="ltr" value="<?= e($editCss) ?>">
                        </div>

                        <div class="bg-field">
                            <label>پالت‌های آماده با یک کلیک:</label>
                            <div class="bg-studio-presets-strip">
                                <?php foreach ($studioSwatches as $sw): ?>
                                    <button type="button" class="bg-studio-swatch-btn" title="<?= e($sw['label']) ?>" data-swatch-type="<?= e($sw['type']) ?>" data-swatch-color="<?= e($sw['color']) ?>" data-swatch-css="<?= e($sw['css']) ?>"></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div id="bgPanelImage" hidden>
                        <div class="bg-field">
                            <label for="bgImageInput">آپلود تصویر پس‌زمینه (تبدیل خودکار به WebP)</label>
                            <input type="file" id="bgImageInput" name="bg_image" class="bg-input" accept="image/jpeg,image/png,image/webp" data-optimize-image="product" data-max-dimension="1280" data-default-quality="0.99">
                        </div>
                    </div>

                    <div class="bg-field">
                        <label>
                            <input type="checkbox" name="is_default" value="1" <?= $editIsDefault ? 'checked' : '' ?>>
                            تنظیم به عنوان بک‌گراند پیش‌فرض کل سایت
                        </label>
                    </div>

                    <button type="submit" class="bg-btn bg-btn--primary"><?= $editId > 0 ? 'به‌روزرسانی بک‌گراند' : 'ذخیره بک‌گراند' ?></button>
                </form>
            </div>
        </div>

        <div class="bg-preview-sticky">
            <div class="bg-studio-card">
                <div class="bg-studio-card__head">
                    <h3 class="bg-studio-card__title">پیش‌نمایش زنده روی کارت محصول</h3>
                </div>

                <div class="bg-preview-controls">
                    <button type="button" class="bg-preview-sock-btn is-active" data-sock-mode="dark">جوراب تیره</button>
                    <button type="button" class="bg-preview-sock-btn" data-sock-mode="light">جوراب روشن</button>
                    <button type="button" class="bg-preview-sock-btn" data-sock-mode="vivid">جوراب رنگی</button>
                </div>

                <div class="bg-preview-card">
                    <div class="bg-preview-stage" id="bgPreviewStage">
                        <span class="bg-preview-badge">۲۰٪-</span>
                        <svg id="bgPreviewSockSvg" viewBox="0 0 200 200" aria-hidden="true">
                            <path data-sock-part="cuff" d="M78 24h44v24H78z" rx="6" fill="#c46c46"/>
                            <path data-sock-part="body" d="M78 48h44v66c0 16 12 24 28 32 10 5 16 14 14 25-2 11-13 17-26 15l-44-8c-12-2-18-11-18-24V48z" fill="#23272f"/>
                            <path data-sock-part="heel" d="M76 112c0 14 8 24 22 26l-10 18c-10-4-14-14-14-26l2-18z" fill="#161920"/>
                        </svg>
                    </div>
                    <div class="bg-preview-card-body">
                        <div class="bg-preview-card-title">جوراب ساق‌بلند نخی نمونه</div>
                        <div class="bg-preview-card-price">۱۴۵,۰۰۰ تومان</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-studio-card">
        <div class="bg-studio-card__head">
            <h3 class="bg-studio-card__title">پالت‌ها و بک‌گراندهای ذخیره‌شده</h3>
        </div>

        <div class="bg-preset-list">
            <?php foreach ($backgrounds as $bg):
                $bgVisual = formatProductBackgroundResult($bg);
            ?>
                <div class="bg-preset-item">
                    <div class="bg-preset-thumb" data-bg-css="<?= e($bgVisual['style']) ?>">
                        <?php if (!empty($bg['is_default'])): ?>
                            <span class="bg-preset-default-pill">پیش‌فرض سایت</span>
                        <?php endif; ?>
                    </div>
                    <div class="bg-preset-meta">
                        <div class="bg-preset-name"><?= e($bg['name']) ?></div>
                        <div class="bg-preset-actions">
                            <a href="product_backgrounds.php?edit_bg=<?= (int) $bg['id'] ?>" class="bg-btn bg-btn--sm bg-btn--outline">ویرایش</a>
                            <?php if (empty($bg['is_default'])): ?>
                                <form method="post" class="bg-inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="set_default_bg">
                                    <input type="hidden" name="id" value="<?= (int) $bg['id'] ?>">
                                    <button type="submit" class="bg-btn bg-btn--sm bg-btn--primary">پیش‌فرض</button>
                                </form>
                                <form method="post" class="bg-inline-form" onsubmit="return confirm('این بک‌گراند و قوانین متصل به آن حذف شود؟');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_bg">
                                    <input type="hidden" name="id" value="<?= (int) $bg['id'] ?>">
                                    <button type="submit" class="bg-btn bg-btn--sm bg-btn--danger">حذف</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="bg-studio-card">
        <div class="bg-studio-card__head">
            <div>
                <h3 class="bg-studio-card__title">قوانین تخصیص هوشمند (Rule Engine)</h3>
                <p class="bg-studio-subtitle">اولویت اعمال: محصول خاص &gt; برند &gt; برچسب &gt; دسته‌بندی &gt; دسته مادر &gt; قد ساق &gt; طرح &gt; جنسیت &gt; پیش‌فرض سایت</p>
            </div>
        </div>

        <form method="post" class="bg-rule-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_rule">

            <div class="bg-field">
                <label for="bgRuleScopeType">اعمال روی:</label>
                <select id="bgRuleScopeType" name="scope_type" class="bg-input">
                    <?php foreach ($scopeLabels as $sKey => $sLabel): ?>
                        <option value="<?= e($sKey) ?>"><?= e($sLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="bg-field">
                <label for="bgRuleScopeValue">انتخاب مورد:</label>
                <select id="bgRuleScopeValue" name="scope_value" class="bg-input" required></select>
            </div>

            <div class="bg-field">
                <label for="bgRuleBgId">بک‌گراند مقصد:</label>
                <select id="bgRuleBgId" name="background_id" class="bg-input" required>
                    <?php foreach ($backgrounds as $bg): ?>
                        <option value="<?= (int) $bg['id'] ?>"><?= e($bg['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="bg-field">
                <label for="bgRulePriority">اولویت دستی:</label>
                <input type="number" id="bgRulePriority" name="priority" class="bg-input" value="0">
            </div>

            <div class="bg-field">
                <button type="submit" class="bg-btn bg-btn--primary">افزودن قانون</button>
            </div>
        </form>

        <?php if (!empty($rules)): ?>
            <div class="bg-table-wrap">
                <table class="bg-table">
                    <thead>
                        <tr>
                            <th>نوع هدف</th>
                            <th>مقدار هدف</th>
                            <th>بک‌گراند</th>
                            <th>اولویت</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rules as $rule):
                            $ruleVisual = formatProductBackgroundResult($rule);
                        ?>
                            <tr>
                                <td><?= e($scopeLabels[$rule['scope_type']] ?? $rule['scope_type']) ?></td>
                                <td><?= e(formatBackgroundRuleTargetLabel((string) $rule['scope_type'], (string) $rule['scope_value'], $targetOptions)) ?></td>
                                <td>
                                    <span class="bg-rule-swatch" data-bg-css="<?= e($ruleVisual['style']) ?>"></span>
                                    <?= e($rule['background_name']) ?>
                                </td>
                                <td><?= (int) $rule['priority'] ?></td>
                                <td>
                                    <form method="post" class="bg-inline-form">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_rule">
                                        <input type="hidden" name="id" value="<?= (int) $rule['id'] ?>">
                                        <button type="submit" class="bg-btn bg-btn--sm bg-btn--danger">حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="bg-studio-subtitle">هنوز قانون خاصی ثبت نشده است؛ تمام محصولات از بک‌گراند پیش‌فرض سایت استفاده می‌کنند.</p>
        <?php endif; ?>
    </div>
</div>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>

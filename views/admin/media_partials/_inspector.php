<aside class="ab-media-inspector" id="abMediaInspector" aria-label="جزئیات و بازرس تصویر">
    <div class="ab-media-inspector__handle" id="abInspectorHandle"></div>

    <div class="ab-media-inspector__head">
        <strong class="ab-media-inspector__title">بازرس تصویر</strong>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abInspectorCloseBtn">بستن</button>
    </div>

    <div class="ab-media-inspector__preview ab-checkerboard" id="abInspectorPreviewBox">
        <img id="abInspectorImg" src="" alt="">
    </div>

    <div class="ab-media-col-gap">
        <div class="ab-media-muted-sm">پیش‌نمایش زنده روی پس‌زمینه محصول:</div>
        <div class="ab-media-bg-strip" id="abInspectorBgStrip">
            <button type="button" class="ab-media-bg-chip ab-checkerboard is-active" data-bg-preview="checker" title="شفاف شطرنجی"></button>
            <button type="button" class="ab-media-bg-chip ab-media-bg-chip--white" data-bg-preview="#ffffff" title="سفید خالص"></button>
            <button type="button" class="ab-media-bg-chip ab-media-bg-chip--sand" data-bg-preview="#f3f1ec" title="کرم استودیو"></button>
            <?php foreach ($backgrounds as $bg): ?>
                <?php
                $bgStyle = ($bg['type'] ?? '') === 'gradient' && !empty($bg['css_value'])
                    ? $bg['css_value']
                    : ($bg['color_hex'] ?? '#f6f2eb');
                ?>
                <button type="button" class="ab-media-bg-chip"
                        data-bg-color="<?= e($bgStyle) ?>"
                        data-bg-preview="<?= e($bgStyle) ?>"
                        title="<?= e($bg['name'] ?? 'پس‌زمینه') ?>"></button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="ab-media-row-gap">
        <button type="button" class="ab-btn ab-btn--primary ab-media-inspector__studio-btn" id="abOpenStudioBtn">
            ویرایش در استودیو
        </button>
        <button type="button" class="ab-btn ab-btn--outline" id="abCopyUrlBtn">کپی لینک</button>
    </div>

    <div class="ab-media-specs">
        <div class="ab-media-spec"><span>ابعاد</span><strong id="abSpecDims">-</strong></div>
        <div class="ab-media-spec"><span>حجم</span><strong id="abSpecSize">-</strong></div>
        <div class="ab-media-spec"><span>شفافیت</span><strong id="abSpecAlpha">-</strong></div>
        <div class="ab-media-spec"><span>رنگ غالب</span><strong id="abSpecColor">-</strong></div>
    </div>

    <form id="abInspectorMetaForm" class="ab-media-col-gap">
        <input type="hidden" id="abMetaAssetId" value="">
        <div class="ab-media-row-between">
            <label for="abMetaTitle" class="ab-media-label-sm">عنوان و سئو (Alt)</label>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abGenerateAltBtn">تولید Alt با Gemini</button>
        </div>
        <input type="text" class="ab-input" id="abMetaTitle" placeholder="عنوان کوتاه تصویر...">
        <input type="text" class="ab-input" id="abMetaAlt" placeholder="متن جایگزین (Alt Text) برای سئو...">
        <input type="text" class="ab-input" id="abMetaTags" placeholder="تگ‌های جستجو (با کاما جدا کنید)...">
        <button type="submit" class="ab-btn ab-btn--sm ab-btn--primary">ذخیره متادیتا</button>
    </form>

    <div class="ab-media-col-gap">
        <div class="ab-media-label-sm">موارد استفاده در سایت:</div>
        <div class="ab-media-usages" id="abInspectorUsages"></div>
    </div>

    <div class="ab-media-inspector__footer">
        <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" id="abInspectorDeleteBtn">حذف تصویر</button>
        <a id="abInspectorDownloadLink" href="#" download class="ab-btn ab-btn--sm ab-btn--outline">دانلود فایل</a>
    </div>
</aside>

<?php
/**
 * Categories Slide-Over Editor Drawer Partial (views/admin/categories_partials/_editor_drawer.php)
 * Two-tab drawer (Basic & Media / SEO & Buying Guide) with live Storefront & SERP previews.
 * Pure presentation: 0 SQL, 0 $_POST.
 */

ob_start();
?>
<form method="post" action="categories.php" id="catForm" class="cat-drawer-form" enctype="multipart/form-data">
    <?= csrfField() ?>
    <input type="hidden" name="action" id="catInputAction" value="create">
    <input type="hidden" name="id" id="catInputId" value="0">

    <!-- Internal Drawer Tabs -->
    <div class="cat-drawer-tabs" role="tablist" aria-label="بخش‌های ویرایش دسته‌بندی">
        <button type="button" class="cat-drawer-tab is-active" role="tab" aria-selected="true" data-cat-tab="basic">
            <span>اطلاعات پایه و تصویر</span>
        </button>
        <button type="button" class="cat-drawer-tab" role="tab" aria-selected="false" data-cat-tab="seo">
            <span>سئو و راهنمای خرید</span>
        </button>
    </div>

    <!-- =============================================================== -->
    <!-- Tab 1: Basic Info, Media & Live Storefront Card Preview         -->
    <!-- =============================================================== -->
    <div class="cat-drawer-panel" data-cat-panel="basic">
        <!-- Live Storefront Card Preview -->
        <div class="cat-preview-card">
            <span class="cat-preview-label">پیش‌نمایش زنده در ویترین فروشگاه</span>
            <div class="cat-storefront-card">
                <div class="cat-storefront-card__thumb">
                    <img src="/assets/img/placeholder-sock.svg" id="catLivePreviewImg" alt="">
                </div>
                <div class="cat-storefront-card__body">
                    <div class="cat-storefront-card__top">
                        <strong id="catLivePreviewName">نام دسته‌بندی</strong>
                        <span class="ab-badge" id="catLivePreviewStatus" data-tone="emerald">منتشرشده</span>
                    </div>
                    <span class="cat-storefront-card__slug" dir="ltr">/category/<span id="catLivePreviewSlug">category-name</span></span>
                </div>
            </div>
        </div>

        <div class="cat-form-group">
            <label class="cat-label" for="catInputName">
                <span>نام دسته‌بندی <span class="cat-req">*</span></span>
            </label>
            <input class="ab-input" type="text" name="name" id="catInputName" placeholder="مثلاً: کالج مردانه نخی" required autocomplete="off">
        </div>

        <div class="cat-form-group">
            <div class="cat-label-row">
                <label class="cat-label" for="catInputSlug">نامک انگلیسی / اسلاگ</label>
                <button type="button" class="ab-slug-suggest-btn" data-ab-slug-suggest="#catInputName" data-ab-slug-target="#catInputSlug">
                    ⚡ پیشنهاد نامک انگلیسی
                </button>
            </div>
            <input class="ab-input" type="text" name="slug" id="catInputSlug" placeholder="men-socks" dir="ltr" pattern="[a-z0-9\-]+" inputmode="latin" autocomplete="off" spellcheck="false" data-ab-slug-clean>
            <div class="cat-slug-preview-box">
                <span class="cat-slug-prefix"><?= e($siteHost) ?>/category/</span>
                <span class="cat-slug-text" id="catSlugPreviewText">category-name</span>
            </div>
        </div>

        <div class="cat-form-row-2">
            <div class="cat-form-group">
                <label class="cat-label" for="catSelectParent">دسته والد</label>
                <select class="ab-select" name="parent_id" id="catSelectParent">
                    <option value="">بدون والد (دسته اصلی)</option>
                    <?php foreach ($topLevelCategories as $tc): ?>
                        <option value="<?= (int) $tc['id'] ?>"><?= e($tc['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cat-form-group">
                <label class="cat-label" for="catInputSort">ترتیب نمایش</label>
                <input class="ab-input" type="number" name="sort_order" id="catInputSort" value="0">
            </div>
        </div>

        <div class="cat-form-group">
            <label class="cat-label" for="catImageInput">تصویر یا آیکون شاخص</label>
            <div class="cat-image-upload-wrap">
                <div class="cat-image-preview-box">
                    <img src="/assets/img/placeholder-sock.svg" id="catImagePreview" class="cat-image-preview-img" alt="">
                </div>
                <div class="cat-image-upload-text">
                    <input type="file" name="image" id="catImageInput" accept="image/*,.heic,.heif" data-optimize-image="category" data-layout="compact" data-max-dimension="1200" data-default-quality="0.99">
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" data-ab-media-picker data-ab-picker-file="#catImageInput" data-ab-picker-folder="products">انتخاب از گالری</button>
                    <input type="hidden" name="remove_image" id="catInputRemoveImage" value="0">
                    <button type="button" id="catBtnRemoveImage" class="cat-btn-remove-img" hidden>✕ حذف تصویر فعلی</button>
                </div>
            </div>
        </div>

        <div class="cat-form-group">
            <label class="cat-label" for="catTextareaDesc">توضیحات کوتاه</label>
            <textarea class="ab-textarea" name="description" id="catTextareaDesc" rows="2" placeholder="توضیحات کوتاه جهت نمایش در پیش‌نمایش‌ها..."></textarea>
        </div>

        <div class="cat-switch-row">
            <div class="cat-switch-label-group">
                <span class="cat-switch-title">انتشار در فروشگاه</span>
                <span class="cat-switch-sub">نمایش در هدر منو و فیلترهای سایت</span>
            </div>
            <label class="cat-switch">
                <input type="checkbox" name="is_active" id="catCheckboxActive" value="1" checked aria-label="انتشار در فروشگاه">
                <span class="cat-slider"></span>
            </label>
        </div>
    </div>

    <!-- =============================================================== -->
    <!-- Tab 2: SEO, Google SERP Preview & Buying Guide                  -->
    <!-- =============================================================== -->
    <div class="cat-drawer-panel" data-cat-panel="seo" hidden>
        <!-- Live Google SERP Preview -->
        <div class="cat-preview-card">
            <span class="cat-preview-label">پیش‌نمایش زنده در نتایج گوگل (SERP)</span>
            <div class="cat-serp-box">
                <div class="cat-serp-url" dir="ltr"><?= e($siteHost) ?> › category › <span id="catSerpSlug">category-name</span></div>
                <div class="cat-serp-title" id="catSerpTitle">عنوان سئو دسته‌بندی در گوگل</div>
                <div class="cat-serp-desc" id="catSerpDesc">توضیحات متای دسته‌بندی برای جذب کلیک بیشتر از نتایج جستجو در اینجا نمایش داده می‌شود.</div>
            </div>
        </div>

        <div class="ab-seo-field-wrap">
            <div class="ab-seo-field-header">
                <label class="cat-label cat-seo-label" for="catInputSeoTitle">عنوان سئو (SEO Title):</label>
                <button type="button" class="ab-seo-help-btn" data-ab-seo-help-toggle="helpCatSeoTitle" aria-expanded="false">
                    <span>راهنما</span>
                </button>
            </div>
            <input class="ab-input" type="text" name="seo_title" id="catInputSeoTitle"
                   placeholder="جوراب ساقدار مردانه | خرید آنلاین با تضمین کیفیت"
                   data-ab-seo-counter data-ab-min="30" data-ab-optimal-min="45" data-ab-optimal-max="60" data-ab-max="70">
            <div class="ab-seo-counter-bar">
                <div class="ab-seo-counter"></div>
                <small class="seo-hint">طول بهینه: ۴۵ تا ۶۰ کاراکتر</small>
            </div>
            <div class="ab-seo-help-card" id="helpCatSeoTitle" hidden>
                <div class="ab-seo-help-title">فرمول عنوان سئو دسته‌بندی</div>
                <div class="ab-seo-help-desc">عنوان دسته باید دقیقاً نام دسته‌بندی و نیت خرید جستجوکننده را هدف بگیرد.</div>
                <div class="ab-seo-help-formula">💡 فرمول: [خرید یا قیمت انواع] + [نام دسته] + [ویژگی/تخفیف] + [برند]</div>
            </div>
        </div>

        <div class="ab-seo-field-wrap">
            <div class="ab-seo-field-header">
                <label class="cat-label cat-seo-label" for="catInputSeoDesc">توضیحات متا (Meta Description):</label>
                <button type="button" class="ab-seo-help-btn" data-ab-seo-help-toggle="helpCatSeoDesc" aria-expanded="false">
                    <span>راهنما</span>
                </button>
            </div>
            <input class="ab-input" type="text" name="seo_description" id="catInputSeoDesc"
                   placeholder="توضیحات جذاب سرپ گوگل برای این دسته (۱۲۰-۱۶۰ حرف)..."
                   data-ab-seo-counter data-ab-min="70" data-ab-optimal-min="120" data-ab-optimal-max="160" data-ab-max="175">
            <div class="ab-seo-counter-bar">
                <div class="ab-seo-counter"></div>
                <small class="seo-hint">طول بهینه: ۱۲۰ تا ۱۶۰ کاراکتر</small>
            </div>
            <div class="ab-seo-help-card" id="helpCatSeoDesc" hidden>
                <div class="ab-seo-help-title">نکات توضیحات متای دسته‌بندی</div>
                <div class="ab-seo-help-desc">کاربر را ترغیب کنید که با کلیک روی لینک، کامل‌ترین تنوع طرح‌ها و ارسال سریع را دریافت می‌کند.</div>
            </div>
        </div>

        <div class="ab-seo-field-wrap">
            <div class="ab-seo-field-header">
                <label class="cat-label cat-seo-label" for="catTextareaIntro">متن مقدمه سربرگ (بالای محصولات):</label>
                <button type="button" class="ab-seo-help-btn" data-ab-seo-help-toggle="helpCatIntro" aria-expanded="false">
                    <span>راهنما</span>
                </button>
            </div>
            <textarea class="ab-textarea" name="seo_intro" id="catTextareaIntro" rows="2"
                      placeholder="متن معرفی کوتاه بالای گرید محصولات..."
                      data-ab-seo-counter data-ab-min="50" data-ab-optimal-min="100" data-ab-optimal-max="250" data-ab-max="350"></textarea>
            <div class="ab-seo-counter-bar">
                <div class="ab-seo-counter"></div>
                <small class="seo-hint">پیشنهادی: ۱۰۰ تا ۲۵۰ کاراکتر</small>
            </div>
            <div class="ab-seo-help-card" id="helpCatIntro" hidden>
                <div class="ab-seo-help-title">مقدمه بالای صفحه دسته‌بندی</div>
                <div class="ab-seo-help-desc">این متن زیر عنوان صفحه و بالای کارت‌های محصول قرار می‌گیرد و نباید خیلی طولانی باشد.</div>
            </div>
        </div>

        <div class="ab-seo-field-wrap">
            <div class="ab-seo-field-header">
                <label class="cat-label cat-seo-label" for="catTextareaGuide">راهنمای جامع خرید و سئو (پایین صفحه):</label>
                <button type="button" class="ab-seo-help-btn" data-ab-seo-help-toggle="helpCatGuide" aria-expanded="false">
                    <span>راهنما</span>
                </button>
            </div>
            <textarea class="ab-textarea" name="seo_guide" id="catTextareaGuide" rows="3"
                      placeholder="متن راهنمای جامع انتخاب جوراب، الیاف و استایل برای انتهای صفحه..."
                      data-ab-seo-counter data-ab-min="150" data-ab-optimal-min="300" data-ab-optimal-max="1200" data-ab-max="2500"></textarea>
            <div class="ab-seo-counter-bar">
                <div class="ab-seo-counter"></div>
                <small class="seo-hint">پیشنهادی: ۳۰۰ تا ۱۲۰۰ کاراکتر</small>
            </div>
            <div class="ab-seo-help-card" id="helpCatGuide" hidden>
                <div class="ab-seo-help-title">نقش راهنمای جامع خرید در انتهای صفحه</div>
                <div class="ab-seo-help-desc">شامل راهنمای انتخاب سایز، مشخصات الیاف و نکات استایل برای اعتبار موضوعی عمیق.</div>
            </div>
        </div>
    </div>
</form>
<?php
$drawerBody = ob_get_clean();

$drawerFooter = '
    <button type="submit" form="catForm" class="ab-btn ab-btn--primary cat-btn-submit" id="catBtnSubmit">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <span>ثبت دسته‌بندی</span>
    </button>
    <button type="button" class="ab-btn ab-btn--ghost" data-ab-modal-close id="catBtnCancel">انصراف</button>
';

component('drawer', [
    'id'             => 'catEditorDrawer',
    'title'          => 'افزودن دسته‌بندی جدید',
    'side'           => 'end',
    'class'          => 'cat-editor-drawer',
    'content'        => $drawerBody,
    'footer_actions' => $drawerFooter,
]);

<?php
/**
 * Settings Partial: SEO, Generative Engine Optimization (GEO/AI), Webmaster & Social Networks
 */
?>
<div class="settings-tab-pane" id="pane-seo_social" role="tabpanel">
    <div class="settings-card">
        <div class="settings-card-header">
            <div>
                <h3 class="settings-card-title">🌐 سئو، موتورهای جستجو، هوش مصنوعی و شبکه‌های اجتماعی</h3>
                <p class="settings-card-subtitle">کنترل ایندکسینگ، احراز هویت وبمستر، پروتکل‌های هوش مصنوعی (llms.txt)، ریدایرکت‌های ۳۰۱ و نمادهای اعتماد</p>
            </div>
        </div>

        <form method="post" action="settings.php">
            <?= csrfField() ?>
            <input type="hidden" name="section" value="social">
            <input type="hidden" name="tab" value="seo_social">

            <div class="settings-card-body">

                <!-- 1. Search Engine Indexing (SEO) -->
                <div class="settings-fieldset">
                    <div class="fieldset-title">
                        <span>🔎 ایندکسینگ در گوگل و موتورهای جستجو (SEO)</span>
                    </div>

                    <label class="settings-toggle-wrap">
                        <div class="toggle-info">
                            <span class="toggle-label">مجوز ثبت و ایندکس صفحات در گوگل و بینگ</span>
                            <p class="toggle-desc">در صورت خاموش بودن، تگ <code>noindex, nofollow</code> در تمام صفحات قرار گرفته و خزنده‌های جستجو از سایت منع می‌شوند.</p>
                        </div>
                        <div class="toggle-switch">
                            <input type="checkbox" name="seo_indexing_enabled" value="1" <?= ($seoIndexingEnabled ?? false) ? 'checked' : '' ?>>
                            <span class="toggle-slider"></span>
                        </div>
                    </label>

                    <div class="settings-grid-2">
                        <div class="form-group">
                            <label class="cat-label">کد تایید Google Search Console (محتوای content تگ meta):</label>
                            <input class="form-control mono-num" type="text" name="google_site_verification" dir="ltr" value="<?= e($googleSiteVerification ?? '') ?>" placeholder="مثلاً: AbCdEf1234567890...">
                        </div>
                        <div class="form-group">
                            <label class="cat-label">کد تایید Bing Webmaster Tools (کد msvalidate.01):</label>
                            <input class="form-control mono-num" type="text" name="bing_site_verification" dir="ltr" value="<?= e($bingSiteVerification ?? '') ?>" placeholder="مثلاً: 9A8B7C6D5E4F3E2D...">
                        </div>
                    </div>

                    <div class="seo-diag-bar">
                        <span class="seo-diag-title">ابزارهای بررسی وضعیت سلامت و خزش:</span>
                        <div class="seo-diag-links">
                            <a href="/robots.txt" target="_blank" class="seo-diag-btn">مشاهده robots.txt ↗</a>
                            <a href="/sitemap.xml" target="_blank" class="seo-diag-btn">مشاهده sitemap.xml ↗</a>
                            <a href="/llms.txt" target="_blank" class="seo-diag-btn">مشاهده خوراک AI (llms.txt) ↗</a>
                        </div>
                    </div>
                </div>

                <!-- 2. Schema Rich Policies (Return & Shipping for Google Merchant) -->
                <div class="settings-fieldset">
                    <div class="fieldset-title">
                        <span>📦 داده‌های ساختاریافته فروش و ارسال (Merchant Schema Policies)</span>
                    </div>
                    <div class="settings-grid-2">
                        <div class="form-group">
                            <label class="cat-label">مهلت بازگشت و مرجوعی کالا (روز):</label>
                            <input class="form-control mono-num" type="number" name="return_policy_days" min="1" max="90" value="<?= (int)($returnPolicyDays ?? 7) ?>">
                        </div>
                        <div class="form-group">
                            <label class="cat-label">زمان آماده‌سازی و تحویل به پست (روز):</label>
                            <input class="form-control mono-num" type="number" name="shipping_lead_time_days" min="1" max="14" value="<?= (int)($shippingLeadTimeDays ?? 2) ?>">
                        </div>
                    </div>
                </div>

                <!-- 3. URL 301 Redirects -->
                <div class="settings-fieldset">
                    <div class="fieldset-title">
                        <span>🔀 مدیریت ریدایرکت‌های ۳۰۱ (جلوگیری از خطای ۴۰۴ و حفظ رتبه)</span>
                    </div>
                    <p class="form-helper">در صورت تغییر اسلاگ محصول یا دسته، ریدایرکت خودکار ثبت می‌شود. همچنین می‌توانید آدرس‌های قدیمی را به آدرس‌های جدید هدایت کنید.</p>

                    <div class="seo-redirect-add-card">
                        <span class="seo-redirect-add-title">افزودن مسیر ریدایرکت دستی جدید:</span>
                        <div class="seo-redirect-grid">
                            <div>
                                <label class="seo-redirect-label">آدرس مبدا (قدیمی):</label>
                                <input class="form-control" type="text" name="new_redirect_source" dir="ltr" placeholder="/product/old-slug">
                            </div>
                            <div>
                                <label class="seo-redirect-label">آدرس مقصد (جدید):</label>
                                <input class="form-control" type="text" name="new_redirect_target" dir="ltr" placeholder="/product/new-slug">
                            </div>
                            <div>
                                <label class="seo-redirect-label">کد وضعیت:</label>
                                <select class="form-control" name="new_redirect_status">
                                    <option value="301">301 (دائمی)</option>
                                    <option value="302">302 (موقت)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($seoRedirects)): ?>
                    <div class="seo-redirect-table-wrap">
                        <table class="seo-redirect-table">
                            <thead>
                                <tr>
                                    <th>مبدا</th>
                                    <th>مقصد</th>
                                    <th class="center-cell">نوع</th>
                                    <th class="center-cell">بازدیدها</th>
                                    <th class="center-cell">عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($seoRedirects as $r): ?>
                                <tr>
                                    <td class="url-cell"><?= e($r['source_url']) ?></td>
                                    <td class="url-cell"><?= e($r['target_url']) ?></td>
                                    <td class="center-cell"><?= e($r['status_code']) ?></td>
                                    <td class="center-cell"><?= toPersianDigits((string)$r['hits']) ?></td>
                                    <td class="center-cell">
                                        <button type="submit" name="delete_redirect_id" value="<?= (int)$r['id'] ?>" class="seo-btn-del" onclick="return confirm('این ریدایرکت حذف شود؟')">حذف</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- 4. Social Media Links -->
                <div class="settings-fieldset">
                    <div class="fieldset-title">
                        <span>📱 شبکه‌های اجتماعی و کانال‌های رسمی</span>
                    </div>
                    <p class="form-helper" style="margin-top:-6px; margin-bottom:16px;">آیکون شبکه‌های فعال به همراه لینک مستقیم در فوتر سایت نمایش داده خواهند شد.</p>

                    <div class="settings-grid-2">
                        <?php foreach (($socialNetworks ?? []) as $sKey => $sLabel): ?>
                            <div style="background:#FFFFFF; border:1px solid var(--set-border); border-radius:var(--set-radius-sm); padding:14px;">
                                <label style="display:flex; align-items:center; justify-content:space-between; cursor:pointer; margin-bottom:10px;">
                                    <span style="font-weight:700; font-size:.88rem;"><?= e($sLabel) ?></span>
                                    <input type="checkbox" name="social_<?= $sKey ?>_enabled" value="1" <?= !empty($socialSettings[$sKey]['enabled']) ? 'checked' : '' ?>>
                                </label>
                                <input class="form-control" type="text" name="social_<?= $sKey ?>_url" dir="ltr" value="<?= e($socialSettings[$sKey]['url'] ?? '') ?>" placeholder="https://...">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 5. Enamad & Trust Badges -->
                <div class="settings-fieldset">
                    <div class="fieldset-title">
                        <span>🛡️ نماد اعتماد الکترونیکی (اینماد)</span>
                    </div>

                    <label class="settings-toggle-wrap">
                        <div class="toggle-info">
                            <span class="toggle-label">فعال‌سازی نمایش اینماد در فروشگاه</span>
                            <p class="toggle-desc">با فعال‌سازی این گزینه، دکمه یا نشان اینماد در بخش‌های مجاز فروشگاه نمایش داده می‌شود.</p>
                        </div>
                        <div class="toggle-switch">
                            <input type="checkbox" name="enamad_enabled" value="1" <?= ($enamadEnabled ?? false) ? 'checked' : '' ?>>
                            <span class="toggle-slider"></span>
                        </div>
                    </label>

                    <div class="form-group">
                        <label class="settings-field-label" for="enamadModeSelect">نحوه بارگذاری و نمایش نشان:</label>
                        <select class="form-control" id="enamadModeSelect" name="enamad_mode">
                            <option value="local_button" <?= ($enamadMode ?? 'local_button') === 'local_button' ? 'selected' : '' ?>>
                                دکمه محلی سریع با SVG اختصاصی روی هاست (پیشنهادی — بدون درخواست به enamad.ir و مقاوم در برابر VPN)
                            </option>
                            <option value="remote_embed" <?= ($enamadMode ?? 'local_button') === 'remote_embed' ? 'selected' : '' ?>>
                                کد HTML مستقیم از سرور اینماد (فقط برای زمان بازرسی دوره‌ای اینماد)
                            </option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="settings-field-label" for="enamadTrustUrlInput">آدرس صفحه استعلام اینماد (TrustSeal URL):</label>
                        <input
                            class="form-control mono-num"
                            id="enamadTrustUrlInput"
                            type="url"
                            name="enamad_trust_url"
                            dir="ltr"
                            value="<?= e($enamadTrustUrl ?? '') ?>"
                            placeholder="https://trustseal.enamad.ir/?id=7773350&Code=..."
                        >
                        <p class="form-helper">
                            در حالت دکمه محلی، کلیک روی دکمه این آدرس را در تب جدید باز می‌کند. اگر خالی باشد به‌طور خودکار از کد HTML پایین استخراج می‌شود.
                            <?php if (empty($enamadTrustUrl) && !empty($enamadResolvedUrl)): ?>
                                <br>آدرس استخراج‌شده فعلی: <span class="mono-num" dir="ltr"><?= e($enamadResolvedUrl) ?></span>
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="form-group">
                        <span class="settings-field-label">صفحات و بخش‌های مجاز برای نمایش اینماد:</span>
                        <div class="settings-grid-3">
                            <label class="settings-check-card">
                                <span>فوتر (تمام صفحات)</span>
                                <input type="checkbox" name="enamad_show_footer" value="1" <?= ($enamadShowFooter ?? true) ? 'checked' : '' ?>>
                            </label>
                            <label class="settings-check-card">
                                <span>صفحه درباره ما</span>
                                <input type="checkbox" name="enamad_show_about" value="1" <?= ($enamadShowAbout ?? true) ? 'checked' : '' ?>>
                            </label>
                            <label class="settings-check-card">
                                <span>صفحه تسویه حساب</span>
                                <input type="checkbox" name="enamad_show_checkout" value="1" <?= ($enamadShowCheckout ?? true) ? 'checked' : '' ?>>
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="settings-field-label" for="enamadEmbedCodeTextarea">کد HTML / اسکریپت نماد اعتماد (پشتیبان و استخراج خودکار):</label>
                        <textarea class="form-control mono-num" id="enamadEmbedCodeTextarea" name="enamad_embed_code" rows="3" dir="ltr" placeholder="<a referrerpolicy=..."><?= e($enamadEmbedCode ?? '') ?></textarea>
                    </div>
                </div>

                <div class="settings-form-actions">
                    <button type="submit" class="btn-set-save">
                        <span>ذخیره تنظیمات سئو و شبکه‌ها</span>
                    </button>
                </div>

            </div>
        </form>
    </div>

    <div class="settings-card settings-card--spaced">
        <div class="settings-card-header">
            <div>
                <h3 class="settings-card-title">🤖 دستیار هوش مصنوعی سئو و جئو (Gemini Vision AI)</h3>
                <p class="settings-card-subtitle">تنظیم کلید API، مدل بینایی و پروکسی اختصاصی برای تولید هوشمند نام، توضیحات، مشخصات و برچسب‌های محصول از روی تصویر</p>
            </div>
        </div>

        <form method="post" action="settings.php">
            <?= csrfField() ?>
            <input type="hidden" name="section" value="gemini_ai">
            <input type="hidden" name="tab" value="seo_social">

            <div class="settings-card-body">

                <label class="settings-toggle-wrap">
                    <div class="toggle-info">
                        <span class="toggle-label">فعال‌سازی دستیار هوش مصنوعی Gemini در فرم محصول</span>
                        <p class="toggle-desc">در صورت فعال بودن و ثبت کلید API، امکان تحلیل خودکار تصویر محصول و پیشنهاد اطلاعات سئو و جئو در فرم محصول فعال می‌شود.</p>
                    </div>
                    <div class="toggle-switch">
                        <input type="checkbox" name="gemini_enabled" value="1" <?= ($geminiEnabled ?? false) ? 'checked' : '' ?>>
                        <span class="toggle-slider"></span>
                    </div>
                </label>

                <div class="settings-fieldset">
                    <div class="fieldset-title">
                        <span>🔑 اتصال، کلید API و پروکسی</span>
                    </div>

                    <div class="form-group">
                        <div class="gemini-key-label-row">
                            <label class="gemini-field-label" for="geminiApiKeyInput">کلید API جمنای (Google AI Studio):</label>
                            <?php if (!empty($geminiHasApiKey)): ?>
                                <span class="ab-badge" data-state="success"><span class="ab-badge-dot"></span>کلید رمزنگاری‌شده ذخیره شده است</span>
                            <?php else: ?>
                                <span class="ab-badge" data-state="muted"><span class="ab-badge-dot"></span>کلید تنظیم نشده است</span>
                            <?php endif; ?>
                        </div>
                        <div class="gemini-key-row">
                            <input
                                class="form-control mono-num"
                                id="geminiApiKeyInput"
                                type="password"
                                name="gemini_api_key"
                                dir="ltr"
                                autocomplete="new-password"
                                value=""
                                placeholder="<?= !empty($geminiHasApiKey) ? '•••••••••••••••••••• (برای حفظ کلید فعلی خالی بگذارید)' : 'AIzaSy...' ?>"
                            >
                            <?php if (!empty($geminiHasApiKey)): ?>
                                <label class="settings-check-card gemini-key-remove">
                                    <span>حذف کلید فعلی</span>
                                    <input type="checkbox" name="remove_gemini_api_key" value="1">
                                </label>
                            <?php endif; ?>
                        </div>
                        <p class="form-helper">کلید با رمزنگاری AES-256-GCM در سرور ذخیره می‌شود و مقدار آن هرگز در کد صفحه یا مرورگر ارسال نخواهد شد.</p>
                    </div>

                    <div class="form-group">
                        <label class="settings-field-label">روش اتصال به Gemini API:</label>
                        <?php $connMode = ($geminiConnectionMode ?? 'doh') === 'proxy' ? 'proxy' : 'doh'; ?>
                        <div class="settings-grid-2">
                            <label class="settings-check-card">
                                <span>DNS &amp; DoH اختصاصی (پیش‌فرض — dns.delusional.ir)</span>
                                <input type="radio" name="gemini_connection_mode" value="doh" <?= $connMode === 'doh' ? 'checked' : '' ?>>
                            </label>
                            <label class="settings-check-card">
                                <span>پروکسی Cloudflare Worker (آدرس اختصاصی)</span>
                                <input type="radio" name="gemini_connection_mode" value="proxy" <?= $connMode === 'proxy' ? 'checked' : '' ?>>
                            </label>
                        </div>
                        <label class="settings-check-card gemini-fallback-toggle">
                            <span>در صورت اختلال DoH، به صورت خودکار از DNS سرور (System DNS Fallback) استفاده شود</span>
                            <input type="checkbox" name="gemini_allow_system_dns_fallback" value="1" <?= !empty($geminiAllowSystemDnsFallback) ? 'checked' : '' ?>>
                        </label>
                        <p class="form-helper">در حالت DoH، آی‌پی دامنه از <code>dns.delusional.ir/dns-query</code> دریافت و کش می‌شود تا زمانی که منقضی یا مسدود نشود؛ با خاموش بودن Fallback، در صورت خطای DoH درخواست به DNS پیش‌فرض سرور ارسال نمی‌شود.</p>
                    </div>

                    <div class="settings-grid-2">
                        <div class="form-group">
                            <label class="settings-field-label" for="geminiModelInput">مدل پیش‌فرض Gemini:</label>
                            <input
                                class="form-control mono-num"
                                id="geminiModelInput"
                                type="text"
                                name="gemini_model"
                                dir="ltr"
                                list="geminiModelOptions"
                                value="<?= e($geminiModel ?? 'gemini-3.5-flash-lite') ?>"
                                placeholder="gemini-3.5-flash-lite"
                            >
                            <datalist id="geminiModelOptions">
                                <option value="gemini-3.5-flash-lite">
                                <option value="gemini-flash-latest">
                                <option value="gemini-3-flash-preview">
                                <option value="gemini-3.1-flash-lite">
                                <option value="gemini-2.5-pro">
                            </datalist>
                            <div class="gemini-model-tools">
                                <button type="button" id="geminiFetchModelsBtn" class="ab-btn ab-btn--outline ab-btn--sm">دریافت مدل‌های فعال از API</button>
                                <span class="form-helper">از فهرست انتخاب کنید یا مدل‌های فعال کلید خود را زنده دریافت نمایید.</span>
                            </div>
                            <div id="geminiModelsPicker" class="gemini-models-picker" hidden></div>
                        </div>

                        <div class="form-group">
                            <label class="settings-field-label" for="geminiImageModelInput">مدل ویرایش تصویر Gemini (گالری):</label>
                            <input
                                class="form-control mono-num"
                                id="geminiImageModelInput"
                                type="text"
                                name="gemini_image_model"
                                dir="ltr"
                                list="geminiImageModelOptions"
                                value="<?= e($geminiImageModel ?? 'gemini-2.5-flash-image') ?>"
                                placeholder="gemini-2.5-flash-image"
                            >
                            <datalist id="geminiImageModelOptions">
                                <option value="gemini-2.5-flash-image">
                                <option value="gemini-2.0-flash-exp-image-generation">
                                <option value="gemini-3-pro-image-preview">
                            </datalist>
                            <p class="form-helper">مدلی که در استودیو گالری برای حذف پس‌زمینه و اصلاح تصویر استفاده می‌شود.</p>
                        </div>

                        <div class="form-group">
                            <label class="settings-field-label" for="geminiEndpointInput">آدرس پروکسی / Base URL اختصاصی (اختیاری):</label>
                            <input
                                class="form-control mono-num"
                                id="geminiEndpointInput"
                                type="url"
                                name="gemini_endpoint"
                                dir="ltr"
                                value="<?= e($geminiEndpoint ?? '') ?>"
                                placeholder="https://your-gemini-proxy.workers.dev"
                            >
                            <p class="form-helper">در سرور اختصاصی VPS می‌توانید از تونل <code>vpn-proxy</code> (تنظیم ثابت <code>GEMINI_PROXY_URL</code> در <code>config.php</code>) یا از یک پروکسی Cloudflare Worker (فایل <code>tools/cloudflare-gemini-proxy.js</code>) برای عبور از محدودیت IP بدون افشای کلید API در مرورگر استفاده کنید.</p>
                        </div>
                    </div>
                </div>

                <div class="settings-form-actions gemini-actions-bar">
                    <button type="button" id="geminiTestConnectionBtn" class="ab-btn ab-btn--outline">تست اتصال به Gemini</button>
                    <button type="submit" class="btn-set-save">
                        <span>ذخیره تنظیمات Gemini AI</span>
                    </button>
                </div>
                <div id="geminiTestStatus" class="gemini-test-status" role="status" aria-live="polite" hidden></div>

            </div>
        </form>
    </div>
</div>

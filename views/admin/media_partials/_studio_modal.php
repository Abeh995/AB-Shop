<dialog id="abStudioModal" class="ab-studio-modal" aria-label="استودیو ویرایش تصویر">
    <div class="ab-studio">
        <header class="ab-studio__header">
            <div class="ab-media-row-gap">
                <strong class="ab-studio__title">استودیو ویرایش تصویر</strong>
                <span id="abStudioDimsBadge" class="ab-media-badge">1200×1200</span>
            </div>
            <div class="ab-media-row-gap">
                <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abStudioResetBtn">بازنشانی</button>
                <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abStudioCloseBtn">بستن</button>
            </div>
        </header>

        <div class="ab-studio__body">
            <!-- Tools Panel (Desktop Right / Mobile Tab 1) -->
            <div class="ab-studio__tools is-tab-active" id="abStudioToolsPanel">
                <div class="ab-studio__group">
                    <h4 class="ab-studio__group-title">نسبت قاب و Out-Padding شفاف</h4>
                    <div class="ab-studio__ratios" id="abStudioRatios">
                        <button type="button" class="ab-studio__ratio-btn is-active" data-ratio="1:1">1:1</button>
                        <button type="button" class="ab-studio__ratio-btn" data-ratio="4:5">4:5</button>
                        <button type="button" class="ab-studio__ratio-btn" data-ratio="3:4">3:4</button>
                        <button type="button" class="ab-studio__ratio-btn" data-ratio="16:9">16:9</button>
                        <button type="button" class="ab-studio__ratio-btn" data-ratio="9:16">9:16</button>
                        <button type="button" class="ab-studio__ratio-btn" data-ratio="free">آزاد</button>
                    </div>
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abStudioFitInsideBtn">
                        جای‌گذاری کامل داخل قاب (بدون برش)
                    </button>
                </div>

                <div class="ab-studio__group">
                    <div class="ab-studio__slider-row">
                        <div class="ab-studio__slider-head">
                            <span>بزرگنمایی / Zoom-Out</span>
                            <strong id="abStudioZoomVal">100%</strong>
                        </div>
                        <input type="range" id="abStudioZoom" min="25" max="300" value="100" step="1">
                    </div>

                    <div class="ab-studio__slider-row">
                        <div class="ab-studio__slider-head">
                            <span>چرخش دقیق (درجه)</span>
                            <strong id="abStudioRotateVal">0°</strong>
                        </div>
                        <input type="range" id="abStudioRotate" min="-180" max="180" value="0" step="1">
                    </div>

                    <div class="ab-media-row-gap">
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abStudioRotLeft">-90°</button>
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abStudioRotRight">+90°</button>
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abStudioFlipH">قرینه افقی</button>
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abStudioFlipV">قرینه عمودی</button>
                    </div>
                </div>

                <div class="ab-studio__group">
                    <h4 class="ab-studio__group-title">پس‌زمینه فضای خالی بوم</h4>
                    <div class="ab-media-row-gap">
                        <button type="button" class="ab-studio__ratio-btn is-active" data-canvas-bg="transparent">شفاف RGBA</button>
                        <button type="button" class="ab-studio__ratio-btn" data-canvas-bg="#ffffff">سفید</button>
                        <button type="button" class="ab-studio__ratio-btn" data-canvas-bg="#f3f1ec">کرم برند</button>
                    </div>
                </div>

                <div class="ab-studio__group">
                    <h4 class="ab-studio__group-title">تنظیمات نور و رنگ</h4>
                    <div class="ab-studio__slider-row">
                        <div class="ab-studio__slider-head"><span>روشنایی</span><strong id="abValBright">100%</strong></div>
                        <input type="range" id="abFilterBright" min="50" max="160" value="100">
                    </div>
                    <div class="ab-studio__slider-row">
                        <div class="ab-studio__slider-head"><span>کنتراست</span><strong id="abValContrast">100%</strong></div>
                        <input type="range" id="abFilterContrast" min="50" max="160" value="100">
                    </div>
                    <div class="ab-studio__slider-row">
                        <div class="ab-studio__slider-head"><span>اشباع رنگ</span><strong id="abValSaturate">100%</strong></div>
                        <input type="range" id="abFilterSaturate" min="0" max="180" value="100">
                    </div>
                </div>
            </div>

            <!-- Canvas Stage (Center) -->
            <div class="ab-studio__canvas-stage" id="abStudioStage">
                <div class="ab-studio__frame ab-checkerboard" id="abStudioFrame">
                    <canvas id="abStudioCanvas"></canvas>

                    <div class="ab-split-compare" id="abStudioCompare" hidden>
                        <img id="abCompareBefore" src="" alt="قبل">
                        <img id="abCompareAfter" class="ab-split-compare__after" src="" alt="بعد">
                        <div class="ab-split-compare__divider" id="abCompareDivider">
                            <div class="ab-split-compare__knob">↔</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mobile Studio Tabs -->
            <div class="ab-studio__mobile-tabs" id="abStudioMobileTabs">
                <button type="button" class="ab-media-pill is-active" data-studio-tab="tools">برش، چرخش و رنگ</button>
                <button type="button" class="ab-media-pill" data-studio-tab="ai">Gemini AI و پس‌زمینه</button>
            </div>

            <!-- Gemini AI & Background Preview Panel (Desktop Left / Mobile Tab 2) -->
            <div class="ab-studio__ai" id="abStudioAiPanel">
                <div class="ab-studio__group">
                    <h4 class="ab-studio__group-title">حذف پس‌زمینه هوشمند (Gemini AI)</h4>
                    <button type="button" class="ab-btn ab-btn--primary" id="abStudioRemoveBgBtn">
                        حذف پس‌زمینه و شفاف‌سازی (RGBA)
                    </button>

                    <div class="ab-ai-status" id="abAiStatusBar" hidden>
                        <div class="ab-media-row-between">
                            <strong id="abAiStatusText">در حال ارسال به Gemini...</strong>
                            <span id="abAiTimer" class="ab-ai-status__timer">۰.۰ ثانیه</span>
                        </div>
                        <div class="ab-ai-progress" id="abAiProgress"><div class="ab-ai-progress__bar"></div></div>
                    </div>
                </div>

                <div class="ab-studio__group" id="abAiReviewBox" hidden>
                    <h4 class="ab-studio__group-title">بازبینی و اصلاح نتیجه Gemini</h4>
                    <textarea class="ab-input" id="abAiRefinePrompt" rows="2"
                              placeholder="اگر لبه‌ای جا مانده بنویسید: مثلاً لبه‌های کش جوراب تمیزتر شود..."></textarea>
                    <div class="ab-media-row-gap">
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--primary" id="abAiAcceptBtn">تایید نتیجه</button>
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abAiRefineBtn">ارسال اصلاح / تلاش مجدد</button>
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" id="abAiDismissBtn">لغو</button>
                    </div>
                </div>

                <div class="ab-studio__group ab-studio__bg-section">
                    <h4 class="ab-studio__group-title">پیش‌نمایش روی پس‌زمینه محصول</h4>
                    <div class="ab-media-bg-strip" id="abStudioBgStrip">
                        <button type="button" class="ab-media-bg-chip ab-checkerboard is-active" data-studio-bg="checker" title="شفاف"></button>
                        <button type="button" class="ab-media-bg-chip ab-media-bg-chip--white" data-studio-bg="#ffffff" title="سفید"></button>
                        <?php foreach ($backgrounds as $bg): ?>
                            <?php $bgStyle = ($bg['type'] ?? '') === 'gradient' && !empty($bg['css_value']) ? $bg['css_value'] : ($bg['color_hex'] ?? '#f6f2eb'); ?>
                            <button type="button" class="ab-media-bg-chip" data-bg-color="<?= e($bgStyle) ?>" data-studio-bg="<?= e($bgStyle) ?>" title="<?= e($bg['name'] ?? '') ?>"></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <footer class="ab-studio__footer">
            <span class="ab-media-muted-sm" id="abStudioHint">
                برای جابه‌جایی تصویر را بکشید؛ برای تغییر کادر Zoom-Out بزنید تا حاشیه شفاف اضافه شود.
            </span>
            <div class="ab-media-row-gap">
                <button type="button" class="ab-btn ab-btn--outline" id="abStudioSaveNewBtn">ذخیره به عنوان فایل جدید</button>
                <button type="button" class="ab-btn ab-btn--primary" id="abStudioReplaceBtn">ذخیره و جایگزینی فایل فعلی</button>
            </div>
        </footer>
    </div>
</dialog>

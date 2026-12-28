<?php
/**
 * Non-SSH Media Reorganizer Modal (Dry-Run Preview + Batch Execution)
 * Pure presentation: wired in assets/js/admin-media.js.
 */
?>
<dialog class="ab-modal ab-reorg-modal" id="abMediaReorgModal" aria-label="سازماندهی و نام‌گذاری هوشمند تصاویر">
    <div class="ab-reorg">
        <header class="ab-reorg__header">
            <div>
                <h2 class="ab-reorg__title">سازماندهی و تغییر نام هوشمند تصاویر</h2>
                <p class="ab-reorg__sub">انتقال ایمن فایل‌های پراکنده محصولات به ساختار استاندارد <code>uploads/products/{brand}/{slug}/</code> همراه با ریدایرکت ۳۰۱ و به‌روزرسانی خودکار دیتابیس</p>
            </div>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abReorgCloseBtn">بستن</button>
        </header>

        <div class="ab-reorg__body">
            <div class="ab-reorg__steps">
                <div class="ab-reorg__step">
                    <strong>مرحله ۱: پیش‌نمایش آزمایشی (Dry-Run)</strong>
                    <p class="ab-media-muted-sm">بدون هیچ تغییری روی دیسک یا دیتابیس، فهرست مسیرهای فعلی و مسیرهای پیشنهادی را بررسی کنید.</p>
                    <button type="button" class="ab-btn ab-btn--outline" id="abReorgPreviewBtn">اجرای پیش‌نمایش آزمایشی</button>
                </div>

                <div class="ab-reorg__step">
                    <strong>مرحله ۲: اجرای دسته‌ای (Batch)</strong>
                    <p class="ab-media-muted-sm">هر دسته حداکثر ۱۰ فایل را منتقل می‌کند تا پردازش بدون وقفه و خطای تایم‌اوت انجام شود.</p>
                    <div class="ab-media-row-gap">
                        <button type="button" class="ab-btn ab-btn--primary" id="abReorgRunBtn" disabled>شروع سازماندهی</button>
                        <button type="button" class="ab-btn ab-btn--outline" id="abReorgStopBtn" hidden>توقف</button>
                    </div>
                </div>
            </div>

            <div class="ab-reorg__progress-wrap" id="abReorgProgressWrap" hidden>
                <div class="ab-media-row-between">
                    <strong id="abReorgStatusText">آماده اجرا...</strong>
                    <span id="abReorgPercent" class="ab-reorg__pct">۰٪</span>
                </div>
                <div class="ab-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <div class="ab-progress__bar" id="abReorgProgressBar"></div>
                </div>
                <div class="ab-reorg__counters">
                    <span class="ab-reorg__counter">پردازش‌شده: <strong id="abReorgProcessed">۰</strong></span>
                    <span class="ab-reorg__counter ab-reorg__counter--ok">منتقل‌شده: <strong id="abReorgMoved">۰</strong></span>
                    <span class="ab-reorg__counter">باقی‌مانده: <strong id="abReorgRemaining">۰</strong></span>
                    <span class="ab-reorg__counter ab-reorg__counter--err">خطا: <strong id="abReorgErrors">۰</strong></span>
                </div>
            </div>

            <div class="ab-reorg__summary" id="abReorgSummary" hidden></div>

            <div class="ab-reorg__table-wrap" id="abReorgTableWrap" hidden>
                <table class="ab-reorg__table">
                    <thead>
                        <tr>
                            <th>مسیر فعلی</th>
                            <th>مسیر جدید (سئو)</th>
                        </tr>
                    </thead>
                    <tbody id="abReorgPreviewBody"></tbody>
                </table>
            </div>

            <div class="ab-reorg__error-log" id="abReorgErrorLog" hidden></div>
        </div>

        <footer class="ab-reorg__footer">
            <span class="ab-media-muted-sm">تمام عملیات با تراکنش و رول‌بک فایل انجام می‌شود؛ تغییر نام‌های قدیمی با 301 حفظ می‌شوند.</span>
            <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abReorgDoneBtn">بستن</button>
        </footer>
    </div>
</dialog>

<?php
/**
 * Central Media Library & AI Image Studio (views/admin/media.php)
 * Pure presentation: 0 SQL, 0 $_POST (Rule 7).
 */

require APP_ROOT . '/views/admin/layout/header.php';
?>

<div class="ab-media-page" id="abMediaPage"
     data-csrf="<?= e(csrfToken()) ?>"
     data-gemini-ready="<?= !empty($geminiReady) ? '1' : '0' ?>"
     data-missing-thumbs="<?= (int) ($kpis['missing_thumbs_count'] ?? 0) ?>">

    <div class="ab-media-head">
        <div>
            <h1 class="ab-media-head__title">گالری رسانه و استودیو تصویر</h1>
            <p class="ab-media-head__sub">مدیریت متمرکز تصاویر محصولات و برندینگ، برش با پس‌زمینه شفاف و حذف پس‌زمینه با Gemini AI</p>
        </div>
        <div class="ab-media-head__actions">
            <button type="button" class="ab-btn ab-btn--outline" id="abMediaGenThumbsBtn"<?= empty($kpis['missing_thumbs_count']) ? ' hidden' : '' ?>>
                ساخت بندانگشتی‌ها (<?= e(toPersianDigits((string) ((int) ($kpis['missing_thumbs_count'] ?? 0)))) ?>)
            </button>
            <button type="button" class="ab-btn ab-btn--outline" id="abMediaReorgBtn">سازماندهی هوشمند</button>
            <button type="button" class="ab-btn ab-btn--outline" id="abMediaSyncBtn">همگام‌سازی فایل‌های دیسک</button>
            <label class="ab-btn ab-btn--primary ab-media-upload-btn" for="abMediaUploadInput" id="abMediaUploadLabel">
                + آپلود تصویر جدید
            </label>
        </div>
    </div>

    <div class="ab-media-upload-zone">
        <input type="file" id="abMediaUploadInput" accept="image/*,.heic,.heif" multiple hidden data-optimize-image="1">
    </div>

    <?php require __DIR__ . '/media_partials/_kpis.php'; ?>
    <?php require __DIR__ . '/media_partials/_toolbar.php'; ?>

    <div class="ab-media-trash-banner" id="abMediaTrashBanner" hidden>
        <div class="ab-media-trash-banner__text">
            <strong>سطل زباله رسانه</strong>
            <span>فایل‌ها پس از ۳۰ روز به صورت خودکار پاکسازی می‌شوند.</span>
        </div>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" id="abMediaEmptyTrashBtn">خالی کردن سطل زباله</button>
    </div>

    <div class="ab-media-workspace is-inspector-closed" id="abMediaWorkspace">
        <?php require __DIR__ . '/media_partials/_folders_sidebar.php'; ?>
        <?php require __DIR__ . '/media_partials/_grid.php'; ?>
        <?php require __DIR__ . '/media_partials/_inspector.php'; ?>
    </div>
</div>

<!-- Kept outside .ab-media-page so container-type: inline-size does not trap position: fixed -->
<div class="ab-media-backdrop" id="abMediaBackdrop"></div>

<div class="ab-media-bulkbar" id="abMediaBulkbar" aria-live="polite">
    <span class="ab-media-bulkbar__count" id="abMediaBulkCount">۰ مورد انتخاب شده</span>
    <div class="ab-media-row-gap">
        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline ab-media-bulkbar__btn" id="abMediaBulkSelectAllBtn">انتخاب همه صفحه</button>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--primary" id="abMediaBulkZipBtn">دانلود ZIP</button>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" id="abMediaBulkDeleteBtn">انتقال به سطل زباله</button>
        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline ab-media-bulkbar__btn" id="abMediaBulkClearBtn">لغو</button>
    </div>
</div>

<?php require __DIR__ . '/media_partials/_reorganize_modal.php'; ?>
<?php require __DIR__ . '/media_partials/_studio_modal.php'; ?>

<script src="<?= e(asset('/assets/js/admin-media-studio.js')) ?>"></script>
<script src="<?= e(asset('/assets/js/admin-media.js')) ?>"></script>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>

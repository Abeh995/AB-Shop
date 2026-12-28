<?php
$totalCount = (int) ($kpis['total_count'] ?? 0);
$totalBytes = (int) ($kpis['total_bytes'] ?? 0);
$orphanCount = (int) ($kpis['orphan_count'] ?? 0);
$missingAltCount = (int) ($kpis['missing_alt_count'] ?? ($kpis['no_alt_count'] ?? 0));
$trashCount = (int) ($kpis['trash_count'] ?? 0);

// Mirror AB.fmt.bytes() unit formatting so SSR and live JS updates never mismatch.
$byteUnits = ['بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت', 'ترابایت'];
if ($totalBytes <= 0) {
    $formattedSize = '۰ بایت';
} else {
    $unitIdx = (int) min(count($byteUnits) - 1, floor(log($totalBytes, 1024)));
    $unitVal = $totalBytes / pow(1024, $unitIdx);
    $formattedSize = toPersianDigits(number_format($unitVal, $unitIdx === 0 ? 0 : 1)) . ' ' . $byteUnits[$unitIdx];
}

// Self-managed VPS soft media budget: 5 GB (5120 MB out of 20 GB total VPS disk)
$quotaBytes = 5368709120;
$quotaPct = min(100, round(($totalBytes / $quotaBytes) * 100, 1));
$quotaTone = $quotaPct >= 85 ? 'is-danger' : ($quotaPct >= 65 ? 'is-warn' : '');
?>
<div class="ab-media-kpis">
    <div class="ab-media-kpi ab-media-kpi--accent">
        <span class="ab-media-kpi__label">کل تصاویر کتابخانه</span>
        <strong class="ab-media-kpi__val" id="kpiTotalCount"><?= e(toPersianDigits((string) $totalCount)) ?> فایل</strong>
    </div>
    <div class="ab-media-kpi">
        <div class="ab-media-row-between">
            <span class="ab-media-kpi__label">حجم کل مصرفی</span>
            <span class="ab-media-kpi__quota-text" id="kpiQuotaText"><?= e(toPersianDigits((string) $quotaPct)) ?>٪ از ۵ GB</span>
        </div>
        <strong class="ab-media-kpi__val" id="kpiTotalSize"><?= e($formattedSize) ?></strong>
        <progress class="ab-media-quota-bar <?= e($quotaTone) ?>" id="kpiQuotaProgress" value="<?= e((string) $quotaPct) ?>" max="100" aria-label="سهمیه فضای دیسک ۵ گیگابایت"></progress>
    </div>
    <div class="ab-media-kpi <?= $orphanCount > 0 ? 'ab-media-kpi--warn' : '' ?>">
        <span class="ab-media-kpi__label">تصاویر بلااستفاده (یتیم)</span>
        <strong class="ab-media-kpi__val" id="kpiOrphanCount"><?= e(toPersianDigits((string) $orphanCount)) ?> مورد</strong>
    </div>
    <div class="ab-media-kpi <?= $missingAltCount > 0 ? 'ab-media-kpi--warn' : '' ?>">
        <span class="ab-media-kpi__label">بدون متن جایگزین (Alt)</span>
        <strong class="ab-media-kpi__val" id="kpiMissingAlt"><?= e(toPersianDigits((string) $missingAltCount)) ?> مورد</strong>
    </div>
    <div class="ab-media-kpi <?= $trashCount > 0 ? 'ab-media-kpi--danger' : '' ?>">
        <span class="ab-media-kpi__label">سطل زباله (۳۰ روزه)</span>
        <strong class="ab-media-kpi__val" id="kpiTrashCount"><?= e(toPersianDigits((string) $trashCount)) ?> فایل</strong>
    </div>
</div>

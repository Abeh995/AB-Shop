<?php
$totalCount = (int) ($kpis['total_count'] ?? 0);
$totalBytes = (int) ($kpis['total_bytes'] ?? 0);
$orphanCount = (int) ($kpis['orphan_count'] ?? 0);
$missingAltCount = (int) ($kpis['missing_alt_count'] ?? 0);
$totalMb = number_format($totalBytes / 1048576, 1);
?>
<div class="ab-media-kpis">
    <div class="ab-media-kpi ab-media-kpi--accent">
        <span class="ab-media-kpi__label">کل تصاویر کتابخانه</span>
        <strong class="ab-media-kpi__val" id="kpiTotalCount"><?= e(toPersianDigits((string) $totalCount)) ?> فایل</strong>
    </div>
    <div class="ab-media-kpi">
        <span class="ab-media-kpi__label">حجم کل مصرفی</span>
        <strong class="ab-media-kpi__val" id="kpiTotalSize"><?= e(toPersianDigits($totalMb)) ?> مگابایت</strong>
    </div>
    <div class="ab-media-kpi <?= $orphanCount > 0 ? 'ab-media-kpi--warn' : '' ?>">
        <span class="ab-media-kpi__label">تصاویر بلااستفاده (یتیم)</span>
        <strong class="ab-media-kpi__val" id="kpiOrphanCount"><?= e(toPersianDigits((string) $orphanCount)) ?> مورد</strong>
    </div>
    <div class="ab-media-kpi <?= $missingAltCount > 0 ? 'ab-media-kpi--warn' : '' ?>">
        <span class="ab-media-kpi__label">بدون متن جایگزین (Alt)</span>
        <strong class="ab-media-kpi__val" id="kpiMissingAlt"><?= e(toPersianDigits((string) $missingAltCount)) ?> مورد</strong>
    </div>
</div>

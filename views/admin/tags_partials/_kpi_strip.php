<?php
/**
 * Compact KPI Strip for Tags & Spec Presets (views/admin/tags_partials/_kpi_strip.php)
 * Renders sleek horizontal cards on Desktop and compact 3-col stat pills on Mobile.
 */
?>
<?php if ($activeTab === 'specs'): ?>
    <section class="tags-kpi-strip" aria-label="آمار مشخصات فنی">
        <div class="tags-stat-pill" data-tone="purple">
            <div class="tags-stat-pill__meta">
                <span class="tags-stat-pill__label">گروه‌های مشخصه</span>
                <strong class="tags-stat-pill__value ab-num" id="kpiSpecKeys"><?= toPersianDigits((string)$specStats['total_keys']) ?></strong>
            </div>
            <span class="tags-stat-pill__icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
            </span>
        </div>
        <div class="tags-stat-pill" data-tone="blue">
            <div class="tags-stat-pill__meta">
                <span class="tags-stat-pill__label">کل مقادیر فنی</span>
                <strong class="tags-stat-pill__value ab-num" id="kpiSpecTotal"><?= toPersianDigits((string)$specStats['total_presets']) ?></strong>
            </div>
            <span class="tags-stat-pill__icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
            </span>
        </div>
        <div class="tags-stat-pill" data-tone="emerald">
            <div class="tags-stat-pill__meta">
                <span class="tags-stat-pill__label">مقادیر فعال</span>
                <strong class="tags-stat-pill__value ab-num" id="kpiSpecActive"><?= toPersianDigits((string)$specStats['active_presets']) ?></strong>
            </div>
            <span class="tags-stat-pill__icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 12 5 5L20 7"/></svg>
            </span>
        </div>
    </section>
<?php else: ?>
    <section class="tags-kpi-strip" aria-label="آمار برچسب‌ها">
        <div class="tags-stat-pill" data-tone="purple">
            <div class="tags-stat-pill__meta">
                <span class="tags-stat-pill__label">کل برچسب‌ها</span>
                <strong class="tags-stat-pill__value ab-num" id="kpiTagsTotal"><?= toPersianDigits((string)$stats['total_tags']) ?></strong>
            </div>
            <span class="tags-stat-pill__icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"/><circle cx="7" cy="7" r="1.5" fill="currentColor"/></svg>
            </span>
        </div>
        <div class="tags-stat-pill" data-tone="emerald">
            <div class="tags-stat-pill__meta">
                <span class="tags-stat-pill__label">متصل به کالا</span>
                <strong class="tags-stat-pill__value ab-num" id="kpiTagsUsed"><?= toPersianDigits((string)$stats['used_tags']) ?></strong>
            </div>
            <span class="tags-stat-pill__icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 12 5 5L20 7"/></svg>
            </span>
        </div>
        <div class="tags-stat-pill" data-tone="amber">
            <div class="tags-stat-pill__meta">
                <span class="tags-stat-pill__label">بدون استفاده</span>
                <strong class="tags-stat-pill__value ab-num" id="kpiTagsUnused"><?= toPersianDigits((string)$stats['unused_tags']) ?></strong>
            </div>
            <span class="tags-stat-pill__icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/></svg>
            </span>
        </div>
    </section>
<?php endif; ?>

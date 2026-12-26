<?php
$colorSwatches = [
    'all'     => ['label' => 'همه رنگ‌ها', 'dot' => ''],
    'black'   => ['label' => 'مشکی', 'dot' => 'black'],
    'white'   => ['label' => 'سفید', 'dot' => 'white'],
    'neutral' => ['label' => 'خاکستری/طوسی', 'dot' => 'neutral'],
    'red'     => ['label' => 'قرمز', 'dot' => 'red'],
    'pink'    => ['label' => 'صورتی', 'dot' => 'pink'],
    'orange'  => ['label' => 'نارنجی/قهوه‌ای', 'dot' => 'orange'],
    'yellow'  => ['label' => 'زرد/کرم', 'dot' => 'yellow'],
    'green'   => ['label' => 'سبز', 'dot' => 'green'],
    'blue'    => ['label' => 'آبی', 'dot' => 'blue'],
    'purple'  => ['label' => 'بنفش', 'dot' => 'purple'],
];
?>
<div class="ab-media-toolbar" id="abMediaToolbar">
    <div class="ab-media-toolbar__row">
        <div class="ab-media-search">
            <input type="search" class="ab-input" id="abMediaSearchInput"
                   value="<?= e($filters['search'] ?? '') ?>"
                   placeholder="جستجو بر اساس نام فایل، برند، عنوان، Alt یا تگ...">
        </div>

        <select class="ab-select ab-media-control-h" id="abMediaFolderSelect" aria-label="فیلتر پوشه">
            <option value="all">همه پوشه‌ها</option>
            <?php foreach ($folders as $fKey => $fMeta): ?>
                <option value="<?= e($fKey) ?>" <?= ($filters['folder'] ?? 'all') === $fKey ? 'selected' : '' ?>>
                    <?= e($fMeta['label']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="ab-select ab-media-control-h" id="abMediaUsageSelect" aria-label="وضعیت کاربرد">
            <option value="all">همه وضعیت‌های کاربرد</option>
            <option value="used" <?= ($filters['usage'] ?? '') === 'used' ? 'selected' : '' ?>>در حال استفاده</option>
            <option value="orphan" <?= ($filters['usage'] ?? '') === 'orphan' ? 'selected' : '' ?>>بلااستفاده (یتیم)</option>
        </select>

        <select class="ab-select ab-media-control-h" id="abMediaSortSelect" aria-label="مرتب‌سازی">
            <option value="newest">جدیدترین</option>
            <option value="oldest">قدیمی‌ترین</option>
            <option value="largest">بیشترین حجم</option>
            <option value="smallest">کمترین حجم</option>
        </select>

        <button type="button" class="ab-media-pill" id="abMediaAlphaToggle" data-alpha="0">
            فقط شفاف (RGBA)
        </button>
    </div>

    <div class="ab-media-pills" id="abMediaColorPills" role="group" aria-label="فیلتر بر اساس رنگ غالب">
        <?php foreach ($colorSwatches as $cKey => $cMeta): ?>
            <button type="button"
                    class="ab-media-pill <?= ($filters['color'] ?? 'all') === $cKey ? 'is-active' : '' ?>"
                    data-color-filter="<?= e($cKey) ?>">
                <?php if ($cMeta['dot'] !== ''): ?>
                    <span class="ab-color-dot ab-color-dot--<?= e($cMeta['dot']) ?>"></span>
                <?php endif; ?>
                <span><?= e($cMeta['label']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</div>

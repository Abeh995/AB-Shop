<?php
/**
 * Spec Presets Studio Tab (views/admin/tags_partials/_tab_specs.php)
 * Manages product_spec_presets grouped by spec_key with inline quick-add, toggle, reorder, and edit.
 */
?>

<section class="specs-studio" aria-label="مدیریت مشخصات فنی محصولات">

    <!-- Group Jump Pills -->
    <?php if (!empty($specGroups)): ?>
        <div class="specs-key-pills" id="specsKeyPills">
            <button type="button" class="specs-key-pill is-active" data-spec-filter="all">
                <span>همه گروه‌ها</span>
                <span class="ab-num">(<?= toPersianDigits((string)count($specGroups)) ?>)</span>
            </button>
            <?php foreach ($specGroups as $grp): ?>
                <button type="button" class="specs-key-pill" data-spec-filter="<?= e($grp['spec_key']) ?>">
                    <span><?= e($grp['spec_key']) ?></span>
                    <span class="ab-num">(<?= toPersianDigits((string)$grp['total_count']) ?>)</span>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Grouped Spec Cards Grid -->
    <div class="specs-groups-grid" id="specsGroupsGrid">
        <?php if (empty($specGroups)): ?>
            <div class="ab-empty">
                <p class="ab-empty__title">هنوز مشخصه فنی ثبت نشده است</p>
                <p class="ab-empty__desc">با دکمه «افزودن مشخصه جدید» اولین گروه مشخصه را ایجاد کنید.</p>
            </div>
        <?php else: ?>
            <?php foreach ($specGroups as $grp): ?>
                <article class="specs-group-card" data-spec-group="<?= e($grp['spec_key']) ?>">
                    <header class="specs-group-card__head">
                        <div class="ab-cluster ab-cluster--sm">
                            <strong class="ab-text-sm"><?= e($grp['spec_key']) ?></strong>
                            <span class="ab-badge ab-num" data-tone="purple">
                                <?= toPersianDigits((string)$grp['active_count']) ?> فعال از <?= toPersianDigits((string)$grp['total_count']) ?>
                            </span>
                        </div>
                    </header>

                    <!-- Inline Quick-Add inside this Group -->
                    <form class="specs-group-card__quick" data-spec-quick-add data-spec-key="<?= e($grp['spec_key']) ?>">
                        <input type="text" name="label" class="ab-input ab-input--sm" placeholder="برچسب کوتاه (مثلاً: مچی)" autocomplete="off">
                        <input type="text" name="spec_value" class="ab-input ab-input--sm" placeholder="مقدار فنی کامل (مثلاً: مچی (Ankle))" required autocomplete="off">
                        <button type="submit" class="ab-btn ab-btn--primary ab-btn--sm">+ افزودن</button>
                    </form>

                    <!-- Spec Items List -->
                    <div class="specs-item-list" data-spec-list="<?= e($grp['spec_key']) ?>">
                        <?php foreach ($grp['items'] as $item): ?>
                            <div class="specs-item-row <?= $item['is_active'] ? '' : 'is-inactive' ?>"
                                 data-spec-row
                                 data-id="<?= (int)$item['id'] ?>"
                                 data-key="<?= e($item['spec_key']) ?>"
                                 data-label="<?= e($item['label']) ?>"
                                 data-value="<?= e($item['spec_value']) ?>"
                                 data-active="<?= $item['is_active'] ? '1' : '0' ?>">
                                <div class="specs-item-row__text">
                                    <span class="specs-item-row__label"><?= e($item['label']) ?></span>
                                    <?php if ($item['label'] !== $item['spec_value']): ?>
                                        <span class="specs-item-row__val"><?= e($item['spec_value']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="specs-item-row__actions">
                                    <button type="button" class="ab-icon-btn ab-icon-btn--sm" data-spec-move="up" title="انتقال به بالا" aria-label="بالا">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 15-6-6-6 6"/></svg>
                                    </button>
                                    <button type="button" class="ab-icon-btn ab-icon-btn--sm" data-spec-move="down" title="انتقال به پایین" aria-label="پایین">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                                    </button>
                                    <button type="button" class="ab-btn ab-btn--outline ab-btn--sm" data-spec-toggle>
                                        <?= $item['is_active'] ? 'فعال' : 'غیرفعال' ?>
                                    </button>
                                    <button type="button" class="ab-icon-btn ab-icon-btn--sm" data-spec-edit title="ویرایش" aria-label="ویرایش">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    </button>
                                    <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-btn--danger" data-spec-delete title="حذف" aria-label="حذف">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/></svg>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<!-- Spec Preset Create / Edit Modal -->
<dialog id="specModal" class="ab-modal ab-modal--sm" data-ab-modal>
    <header class="ab-modal__header">
        <h3 class="ab-modal__title" id="specModalTitle">افزودن مشخصه فنی جدید</h3>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-modal__close" data-ab-modal-close aria-label="بستن">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
    </header>
    <form method="post" action="/admin/tags.php?tab=specs" id="specModalForm">
        <div class="ab-modal__body ab-stack ab-stack--sm">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_spec">
            <input type="hidden" name="id" id="specModalId" value="0">

            <div class="ab-field">
                <label for="specModalKey" class="ab-field__label">گروه مشخصه <span class="ab-field__required">*</span></label>
                <input type="text" name="spec_key" id="specModalKey" class="ab-input" list="specKeysDatalist"
                       placeholder="مثلاً: ارتفاع ساق، درصد پنبه، فصل و ضخامت" required>
                <datalist id="specKeysDatalist">
                    <?php foreach ($specGroups as $grp): ?>
                        <option value="<?= e($grp['spec_key']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="ab-field">
                <label for="specModalLabel" class="ab-field__label">برچسب کوتاه (نمایش در چیپ‌ها)</label>
                <input type="text" name="label" id="specModalLabel" class="ab-input" placeholder="مثلاً: ۱۰۰٪ پنبه سوپر">
            </div>

            <div class="ab-field">
                <label for="specModalValue" class="ab-field__label">مقدار کامل فنی <span class="ab-field__required">*</span></label>
                <input type="text" name="spec_value" id="specModalValue" class="ab-input" placeholder="مثلاً: ۱۰۰٪ نخ‌پنبه سوپر شانه شده" required>
            </div>
        </div>
        <footer class="ab-modal__footer">
            <button type="button" class="ab-btn ab-btn--outline" data-ab-modal-close>انصراف</button>
            <button type="submit" class="ab-btn ab-btn--primary" id="specModalSubmit">ذخیره مشخصه</button>
        </footer>
    </form>
</dialog>

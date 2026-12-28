<?php
/**
 * Bulk Pricing Operations History Tab Partial
 * Responsive timeline cards with Undo (Rollback) trigger.
 */
?>
<section class="pricing-history-section" aria-label="تاریخچه عملیات‌های تغییر قیمت گروهی">
    <?php if (empty($recentOps)): ?>
        <div class="ab-card">
            <?php component('empty_state', [
                'title' => 'هنوز عملیات گروهی ثبت نشده است',
                'body'  => 'پس از اولین تغییر قیمت گروهی، گزارش کامل و امکان بازگردانی در این بخش نمایش داده می‌شود.',
            ]); ?>
        </div>
    <?php else: ?>
        <div class="pricing-history-list">
            <?php foreach ($recentOps as $op):
                $opId = (int) $op['id'];
                $fieldChanged = (string) ($op['field_changed'] ?? 'sale_price');
                $fieldBadgeClass = match ($fieldChanged) {
                    'cost_price'     => 'ab-badge--amber',
                    'discount_price' => 'ab-badge--emerald',
                    default          => 'ab-badge--brand',
                };
                $fieldBadgeLabel = match ($fieldChanged) {
                    'cost_price'     => 'بهای خرید',
                    'discount_price' => 'قیمت فروش ویژه',
                    default          => 'قیمت فروش',
                };
                $isUndoOp = str_starts_with((string) ($op['requested_change'] ?? ''), 'بازگردانی');
            ?>
                <article class="ab-card pricing-history-card">
                    <div class="pricing-history-card__main">
                        <div class="pricing-history-card__head">
                            <span class="pricing-history-id ab-num">#<?= toPersianDigits((string) $opId) ?></span>
                            <span class="ab-badge <?= $fieldBadgeClass ?>">
                                <?= $fieldBadgeLabel ?>
                            </span>
                            <span class="ab-badge ab-badge--emerald">
                                <?= toPersianDigits((string) ($op['product_count'] ?? 0)) ?> کالا
                            </span>
                            <span class="pricing-history-date ab-num">
                                <?= toPersianDigits(date('Y/m/d H:i', strtotime((string) $op['created_at']))) ?>
                            </span>
                        </div>

                        <div class="pricing-history-formula" dir="ltr">
                            <?= e((string) ($op['requested_change'] ?? '')) ?>
                        </div>

                        <div class="pricing-history-meta">
                            <span>دلیل: <?= e($op['reason'] ?: 'ثبت‌نشده') ?></span>
                            <span>مدیر: <?= e($op['admin_username'] ?? '—') ?></span>
                        </div>
                    </div>

                    <?php if (!$isUndoOp && (int) ($op['product_count'] ?? 0) > 0): ?>
                        <div class="pricing-history-card__actions">
                            <button type="button"
                                    class="ab-btn ab-btn--sm ab-btn--outline pricing-undo-btn"
                                    data-undo-op-id="<?= $opId ?>"
                                    data-undo-label="<?= e((string) $op['requested_change']) ?>"
                                    data-undo-count="<?= (int) $op['product_count'] ?>">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
                                بازگردانی قیمت‌ها
                            </button>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

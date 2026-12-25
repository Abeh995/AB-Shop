<?php
/**
 * Live Free Shipping Progress Bar partial.
 * Expects $freeShipping (from getFreeShippingProgress(cartDetails())) and optional $fsCompact (bool).
 */
$fsData = $freeShipping ?? [];
if (empty($fsData['bar_enabled'])) {
    return;
}

$isCompact = !empty($fsCompact);
$isFree = !empty($fsData['is_free']);
$currentUnits = (int) ($fsData['current_units'] ?? 0);
$targetUnits = max(1, (int) ($fsData['target_units'] ?? 4));
$remainingUnits = max(0, (int) ($fsData['remaining_units'] ?? 0));
$percent = max(0, min(100, (int) ($fsData['percent'] ?? 0)));

$stateClass = $isFree ? 'is-unlocked' : ($currentUnits > 0 ? 'is-partial' : 'is-empty');
$faCurrent = toPersianDigits((string) $currentUnits);
$faTarget = toPersianDigits((string) $targetUnits);
$faRemaining = toPersianDigits((string) $remainingUnits);
?>
<div class="fs-bar <?= $isCompact ? 'fs-bar--compact' : 'fs-bar--global' ?> <?= e($stateClass) ?>"
     data-ab-free-shipping-bar
     data-target-units="<?= $targetUnits ?>"
     style="--fs-pct: <?= $percent ?>%;">
    <div class="<?= $isCompact ? 'fs-bar__inner' : 'container fs-bar__inner' ?>">
        <div class="fs-bar__row">
            <span class="fs-bar__icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="1" y="3" width="15" height="13" rx="2"></rect>
                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                    <circle cx="5.5" cy="18.5" r="2.5"></circle>
                    <circle cx="18.5" cy="18.5" r="2.5"></circle>
                </svg>
            </span>
            <span class="fs-bar__text" data-fs-text>
                <?php if ($isFree): ?>
                    ارسال رایگان برای کل سفارش شما فعال شد! از اینجا به بعد هر چی اضافه کنی بدون هزینه ارسال میاد
                <?php elseif ($currentUnits > 0): ?>
                    <?= $faCurrent ?> از <?= $faTarget ?> جفت تا ارسال رایگان (فقط <?= $faRemaining ?> جفت دیگر یا ساخت باکس!)
                <?php else: ?>
                    با ساخت باکس <?= $faTarget ?> جفتی یا خرید <?= $faTarget ?> جفت جوراب، ارسال رایگان بگیرید
                <?php endif; ?>
            </span>
            <?php if (!$isFree): ?>
                <a href="/box-builder" class="fs-bar__cta" data-fs-cta>ساخت باکس</a>
            <?php endif; ?>
        </div>
        <div class="fs-bar__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $percent ?>" data-fs-track>
            <span class="fs-bar__fill" data-fs-fill></span>
        </div>
    </div>
</div>

<?php
/**
 * Unified 3-Step Storefront Checkout Progress Stepper
 *
 * Pure presentation stepper across Cart, Checkout/Card-to-Card, and Order Result.
 * Props:
 * - activeStep (int): 1 = cart, 2 = checkout/payment, 3 = completion
 * - steps (array|null): optional override list of ['label' => string, 'href' => string|null]
 * - class (string): optional extra container class
 */
$activeStep = max(1, min(3, (int) ($activeStep ?? 1)));
$defaultSteps = [
    1 => ['label' => 'سبد خرید', 'href' => '/cart'],
    2 => ['label' => 'اطلاعات و پرداخت', 'href' => null],
    3 => ['label' => 'تایید سفارش', 'href' => null],
];
$steps = !empty($steps) && is_array($steps) ? $steps : $defaultSteps;
$extraClass = isset($class) ? trim((string) $class) : '';
?>
<nav class="c-checkout-stepper<?= $extraClass !== '' ? ' ' . e($extraClass) : '' ?>" aria-label="مراحل خرید">
    <ol class="c-checkout-stepper__list">
        <?php
        $stepIdx = 0;
        foreach ($steps as $num => $step):
            $stepIdx++;
            $numInt = is_int($num) ? $num : $stepIdx;
            $isDone = $numInt < $activeStep;
            $isActive = $numInt === $activeStep;
            $stateClass = $isDone ? ' is-done' : ($isActive ? ' is-active' : ' is-upcoming');
            $href = ($isDone && !empty($step['href'])) ? (string) $step['href'] : '';
        ?>
            <li class="c-checkout-stepper__item<?= $stateClass ?>"<?= $isActive ? ' aria-current="step"' : '' ?>>
                <?php if ($href !== ''): ?>
                    <a href="<?= e($href) ?>" class="c-checkout-stepper__link">
                <?php else: ?>
                    <span class="c-checkout-stepper__node">
                <?php endif; ?>
                        <span class="c-checkout-stepper__num" aria-hidden="true">
                            <?php if ($isDone): ?>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                            <?php else: ?>
                                <?= toPersianDigits((string) $numInt) ?>
                            <?php endif; ?>
                        </span>
                        <span class="c-checkout-stepper__label"><?= e((string) ($step['label'] ?? '')) ?></span>
                <?php if ($href !== ''): ?>
                    </a>
                <?php else: ?>
                    </span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>

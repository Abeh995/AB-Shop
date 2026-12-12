<?php
$pageStylesheets = ['/assets/css/client-checkout.css'];
require APP_ROOT . '/views/layout/header.php';
$cartItemsCount = is_array($cart['items'] ?? null) ? count($cart['items']) : 0;
?>

<div class="container c-section section">
    <?php if ($cartItemsCount > 0): ?>
        <?php site_component('checkout_stepper', ['activeStep' => 1]); ?>
    <?php endif; ?>
    <div class="c-cart-header">
        <div class="c-cart-header__title-wrap">
            <h1 class="c-cart-header__title">سبد خرید</h1>
            <?php if ($cartItemsCount > 0): ?>
                <span class="c-cart-count-pill" data-ab-cart-count-pill><?= toPersianDigits((string) $cartItemsCount) ?> کالا</span>
            <?php else: ?>
                <span class="c-cart-count-pill" data-ab-cart-count-pill hidden></span>
            <?php endif; ?>
        </div>
        <a href="/" class="c-cart-header__back">
            <span>ادامه خرید در فروشگاه</span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
    </div>

    <div class="c-cart-workspace" data-ab-cart-root>
        <?php site_component('cart_workspace', [
            'cart' => $cart,
            'appliedCoupon' => $appliedCoupon,
            'discount' => $discount,
            'postOrderResult' => $postOrderResult,
            'availablePostOrderItems' => $availablePostOrderItems,
            'storeOrderStatus' => $storeOrderStatus,
            'storePausedMessage' => $storePausedMessage,
            'minOrderAmount' => $minOrderAmount,
        ]); ?>
    </div>
</div>

<?php require APP_ROOT . '/views/layout/footer.php'; ?>

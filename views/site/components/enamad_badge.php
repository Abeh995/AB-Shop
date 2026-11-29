<?php
/**
 * Storefront eNamad Trust Badge Component.
 * Renders a fast, local SVG button-link that opens trustseal.enamad.ir in a new tab
 * (avoiding external image requests on page load and VPN/non-Iran blocks),
 * or falls back to the raw admin embed snippet when mode === 'remote_embed'.
 *
 * Props:
 *   $placement (string)  'footer' | 'about' | 'checkout' (default 'footer')
 *   $variant   (string)  'compact' | 'card' (default 'compact')
 *   $class     (string)  Optional extra wrapper/element classes
 *   $config    (?array)  Pre-resolved config from getStorefrontEnamadConfig()
 */

$placement = (string) ($placement ?? 'footer');
$variant = ($variant ?? 'compact') === 'card' ? 'card' : 'compact';
$extraClass = trim((string) ($class ?? ''));
$config = is_array($config ?? null) ? $config : getStorefrontEnamadConfig($placement);

if (empty($config['visible'])) {
    return;
}

if (($config['mode'] ?? 'local_button') === 'remote_embed') {
    $embedCode = (string) ($config['embedCode'] ?? '');
    if ($embedCode === '') {
        return;
    }
    $remoteClass = 'c-enamad-remote' . ($extraClass !== '' ? ' ' . $extraClass : '');
    ?>
    <div class="<?= e($remoteClass) ?>"><?= $embedCode /* Trusted admin-only embed code from enamad.ir */ ?></div>
    <?php
    return;
}

$trustUrl = (string) ($config['trustUrl'] ?? '');
if ($trustUrl === '') {
    return;
}
$code = trim((string) ($config['code'] ?? ''));
$btnClass = 'c-enamad-btn c-enamad-btn--' . $variant . ($extraClass !== '' ? ' ' . $extraClass : '');
?>
<a
    class="<?= e($btnClass) ?>"
    href="<?= e($trustUrl) ?>"
    target="_blank"
    rel="noopener nofollow"
    referrerpolicy="origin"<?= $code !== '' ? "\n    code=\"" . e($code) . '"' : '' ?>
    aria-label="مشاهده گواهی نماد اعتماد الکترونیکی در سایت اینماد (باز شدن در تب جدید)"
>
    <span class="c-enamad-btn__thumb" aria-hidden="true">
        <img
            src="<?= e(asset('/assets/img/enamad-badge.svg')) ?>"
            alt=""
            width="44"
            height="42"
            loading="lazy"
            decoding="async"
        >
    </span>
    <span class="c-enamad-btn__copy">
        <strong class="c-enamad-btn__title">نماد اعتماد الکترونیکی</strong>
        <span class="c-enamad-btn__meta">
            <span>مشاهده گواهی در اینماد</span>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
        </span>
    </span>
    <?php if ($variant === 'card'): ?>
        <span class="c-enamad-btn__badge">تایید رسمی</span>
    <?php endif; ?>
</a>

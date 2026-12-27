<?php
/**
 * Shared site footer.
 * Reads branding, business, and social settings configured under Admin > Store settings.
 */
$footerAboutTeaser = getSetting('footer_about_teaser_text', '');
$footerShippingBadge = getSetting('footer_shipping_badge_text', '');
$footerTagline = getSiteContent('footer_tagline');
$storePhone = getSiteContent('store_phone');
$storeEmail = getSiteContent('store_email');
$storeSupportHours = getSiteContent('store_support_hours');
$footerLogoUrl = siteLogoUrl();
$footerLogoMedia = ($footerLogoUrl !== null)
    ? mediaBuildResponsiveAttrs(BRANDING_UPLOAD_DIR, BRANDING_UPLOAD_URL, getSetting('site_logo', ''), [
        'widths'         => MEDIA_LOGO_WIDTHS,
        'sizes'          => '44px',
        'preferredWidth' => 96,
        'targetHeight'   => 44,
        'fallbackUrl'    => $footerLogoUrl,
    ])
    : null;

$socialLabels = ['instagram' => 'اینستاگرام', 'telegram' => 'تلگرام', 'bale' => 'بله', 'torob' => 'ترب'];
$socialIcons = [
    'instagram' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/></svg>',
    'telegram'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7Z"/></svg>',
    'bale'      => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-8.5 8.5 8.5 8.5 0 0 1-4-1L3 20l1-5.5A8.38 8.38 0 0 1 3 11.5 8.5 8.5 0 0 1 12.5 3 8.38 8.38 0 0 1 21 11.5Z"/></svg>',
    'torob'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41 11 3.83A2 2 0 0 0 9.59 3.2L4 3v5.59a2 2 0 0 0 .59 1.41l9.58 9.59a2 2 0 0 0 2.83 0l3.59-3.59a2 2 0 0 0 0-2.59Z"/><circle cx="8.5" cy="8.5" r="1.5"/></svg>',
];

$activeSocialLinks = [];
foreach (array_keys($socialLabels) as $key) {
    $enabled = getSetting("social_{$key}_enabled", '0') === '1';
    $url = getSetting("social_{$key}_url", '');
    if ($enabled && $url !== '') {
        $activeSocialLinks[$key] = $url;
    }
}

$enamadFooterConfig = getStorefrontEnamadConfig('footer');
$footerBgCfg = activeFooterBgConfig();
$footerGridStep = (int) $footerBgCfg['footer_grid_step'];
$footerNodeScale = number_format(((int) $footerBgCfg['footer_grid_node_scale']) / 100, 2, '.', '');
$footerFadeBase = number_format((float) $footerBgCfg['footer_grid_fade_base'], 2, '.', '');
?>
</main>

<footer class="site-footer"
        data-ab-footer-bg
        data-ab-grid-step="<?= $footerGridStep ?>"
        data-ab-node-scale="<?= e($footerNodeScale) ?>"
        data-ab-fade-base="<?= e($footerFadeBase) ?>">
    <div class="coord-grid-layer" aria-hidden="true">
        <svg class="coord-svg" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <pattern id="abCoordLines" width="<?= $footerGridStep ?>" height="<?= $footerGridStep ?>" patternUnits="userSpaceOnUse">
                    <path d="M <?= $footerGridStep ?> 0 L 0 0 0 <?= $footerGridStep ?>" fill="none" stroke="var(--footer-grid-line)" stroke-width="1" />
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill="url(#abCoordLines)" />
            <g data-ab-coord-nodes></g>
        </svg>
    </div>

    <div class="footer-neon-bg" data-ab-neon-bg aria-hidden="true">
        <svg class="neon-bg-svg" viewBox="0 0 640 260" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <linearGradient id="abNeonPenGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                    <stop offset="0%" stop-color="var(--footer-neon-start)" />
                    <stop offset="50%" stop-color="var(--footer-neon-mid)" />
                    <stop offset="100%" stop-color="var(--footer-neon-end)" />
                </linearGradient>
            </defs>

            <g class="neon-signature-group">
                <path class="bg-ornament" d="M220 56 Q220 68 208 68 Q220 68 220 80 Q220 68 232 68 Q220 68 220 56 Z" />
                <path class="bg-ornament" d="M432 84 C432 78, 424 77, 422 82 C420 77, 412 78, 412 84 C412 91, 422 98, 422 98 C422 98, 432 91, 432 84 Z" />

                <path id="bgPenPath1" class="neon-pen-line"
                    d="M 192 184
                       C 182 156, 206 148, 232 138
                       C 258 126, 272 46, 302 32
                       C 320 24, 324 46, 314 78
                       C 302 118, 280 160, 296 172
                       C 312 184, 338 136, 354 88
                       C 364 60, 366 48, 360 68
                       C 350 104, 330 164, 346 174
                       C 362 184, 392 150, 382 126
                       C 372 104, 332 114, 302 116
                       C 264 118, 224 98, 212 116
                       C 202 130, 218 142, 232 132" />

                <path id="bgPenPath2" class="neon-pen-line"
                    d="M 338 76
                       C 330 64, 350 34, 376 38
                       C 400 42, 402 76, 374 96
                       C 402 102, 414 128, 404 154
                       C 396 170, 416 176, 426 184" />

                <path id="bgPenCore1" class="neon-pen-core"
                    d="M 192 184 C 182 156, 206 148, 232 138 C 258 126, 272 46, 302 32 C 320 24, 324 46, 314 78 C 302 118, 280 160, 296 172 C 312 184, 338 136, 354 88 C 364 60, 366 48, 360 68 C 350 104, 330 164, 346 174 C 362 184, 392 150, 382 126 C 372 104, 332 114, 302 116 C 264 118, 224 98, 212 116 C 202 130, 218 142, 232 132" />
                <path id="bgPenCore2" class="neon-pen-core"
                    d="M 338 76 C 330 64, 350 34, 376 38 C 400 42, 402 76, 374 96 C 402 102, 414 128, 404 154 C 396 170, 416 176, 426 184" />

                <path id="bgPenStitch1" class="neon-pen-stitch"
                    d="M 192 184 C 182 156, 206 148, 232 138 C 258 126, 272 46, 302 32 C 320 24, 324 46, 314 78 C 302 118, 280 160, 296 172 C 312 184, 338 136, 354 88 C 364 60, 366 48, 360 68 C 350 104, 330 164, 346 174 C 362 184, 392 150, 382 126 C 372 104, 332 114, 302 116 C 264 118, 224 98, 212 116 C 202 130, 218 142, 232 132" />
                <path id="bgPenStitch2" class="neon-pen-stitch"
                    d="M 338 76 C 330 64, 350 34, 376 38 C 400 42, 402 76, 374 96 C 402 102, 414 128, 404 154 C 396 170, 416 176, 426 184" />

                <circle class="bg-pen-tip" data-ab-pen-tip cx="192" cy="184" r="6" />
            </g>
        </svg>
    </div>

    <?php if ($footerAboutTeaser !== ''): ?>
    <div class="footer-teaser">
        <div class="container">
            <a href="/about"><?= e($footerAboutTeaser) ?></a>
        </div>
    </div>
    <?php endif; ?>

    <div class="container footer-inner">
        <div class="footer-col footer-col-brand">
            <a href="/" class="footer-logo">
                <?php if ($footerLogoMedia): ?>
                    <img src="<?= e($footerLogoMedia['src']) ?>"
                         <?= $footerLogoMedia['srcset'] !== '' ? 'srcset="' . e($footerLogoMedia['srcset']) . '" sizes="' . e($footerLogoMedia['sizes']) . '"' : '' ?>
                         alt="<?= e(SITE_NAME) ?>"
                         width="<?= (int) ($footerLogoMedia['width'] ?: 44) ?>"
                         height="<?= (int) ($footerLogoMedia['height'] ?: 44) ?>"
                         loading="lazy"
                         decoding="async">
                <?php else: ?>
                    <?= e(SITE_NAME) ?>
                <?php endif; ?>
            </a>
            <?php if ($footerTagline !== ''): ?>
                <p><?= e($footerTagline) ?></p>
            <?php endif; ?>
            <?php if ($storePhone !== ''): ?>
                <a href="tel:<?= e($storePhone) ?>" class="footer-phone" dir="ltr"><?= e($storePhone) ?></a>
            <?php endif; ?>
            <?php if ($footerShippingBadge !== ''): ?>
                <p class="footer-shipping-badge">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                    <?= e($footerShippingBadge) ?>
                </p>
            <?php endif; ?>
        </div>

        <div class="footer-col">
            <h4>دسترسی سریع</h4>
            <a href="/about">درباره ما</a>
            <a href="/contact">تماس با ما</a>
            <a href="/terms">قوانین و مقررات</a>
            <a href="/privacy">حریم خصوصی و امنیت</a>
        </div>

        <div class="footer-col">
            <h4>پشتیبانی</h4>
            <?php if ($storeSupportHours !== ''): ?>
                <p><?= e($storeSupportHours) ?></p>
            <?php endif; ?>
            <?php if ($storeEmail !== ''): ?>
                <a href="mailto:<?= e($storeEmail) ?>" dir="ltr"><?= e($storeEmail) ?></a>
            <?php endif; ?>
        </div>

        <?php if ($activeSocialLinks || !empty($enamadFooterConfig['visible'])): ?>
        <div class="footer-col">
            <h4>ما را دنبال کنید</h4>
            <?php if ($activeSocialLinks): ?>
            <div class="footer-social">
                <?php foreach ($activeSocialLinks as $key => $url): ?>
                    <a href="<?= e($url) ?>" target="_blank" rel="noopener nofollow" title="<?= e($socialLabels[$key]) ?>"><?= $socialIcons[$key] ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($enamadFooterConfig['visible'])): ?>
                <?php site_component('enamad_badge', [
                    'placement' => 'footer',
                    'variant'   => 'compact',
                    'class'     => 'footer-enamad-slot',
                    'config'    => $enamadFooterConfig,
                ]); ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="footer-bottom">
        <div class="container">
            &copy; <?= date('Y') ?> <?= e(SITE_NAME) ?> — تمامی حقوق محفوظ است.
        </div>
    </div>
</footer>

<?php if (empty($hideBottomDock)): ?>
    <?php site_component('bottom_dock'); ?>
<?php endif; ?>

<?php
$currentPath = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$isAuthPage = in_array($currentPath, ['/login', '/signup'], true);
if (!isCustomerLoggedIn() && !$isAuthPage) {
    site_component('auth_modal');
}
?>

<script src="<?= e(asset('/assets/js/ab-client.js')) ?>" defer></script>
<script src="<?= e(asset('/assets/js/client/image-batch.js')) ?>" defer></script>
<?php if (!isCustomerLoggedIn()): ?>
<script src="<?= e(asset('/assets/js/client/auth.js')) ?>" defer></script>
<?php endif; ?>
<?php if (!empty($pageScripts)): ?>
    <?php foreach ((array)$pageScripts as $script): ?>
        <script src="<?= e(asset($script)) ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>

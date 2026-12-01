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
?>
</main>

<footer class="site-footer">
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

<?php site_component('bottom_dock'); ?>

<script src="<?= e(asset('/assets/js/ab-client.js')) ?>" defer></script>
<?php if (!empty($pageScripts)): ?>
    <?php foreach ((array)$pageScripts as $script): ?>
        <script src="<?= e(asset($script)) ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>

<?php
/**
 * Setting & Configuration Service
 *
 * Encapsulates all operations on `settings` and `site_content` tables,
 * logo branding uploads, default configuration fallbacks, and Bento directory KPIs.
 *
 * Invariants:
 * - Zero raw SQL in controllers (Rule 7).
 * - Settings writes are validated and transactional where appropriate.
 * - Branding image uploads are sanitized (SVG & MIME checks) and old files are cleanly unlinked.
 */

/**
 * Extract the trustseal verification URL and verification code from a raw eNamad embed snippet.
 *
 * @return array{url: string, code: string}
 */
function extractEnamadMetaFromEmbed(string $embedCode): array
{
    $url = '';
    $code = '';

    if (preg_match('/href\s*=\s*([\'"])(https?:\/\/[^\'"]*enamad\.ir[^\'"]*)\1/i', $embedCode, $mHref)) {
        $url = html_entity_decode(trim($mHref[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    if (preg_match('/\bcode\s*=\s*([\'"])([a-zA-Z0-9_-]+)\1/i', $embedCode, $mCode)) {
        $code = trim($mCode[2]);
    } elseif ($url !== '' && preg_match('/[?&]Code=([a-zA-Z0-9_-]+)/i', $url, $mUrlCode)) {
        $code = trim($mUrlCode[1]);
    }

    return ['url' => $url, 'code' => $code];
}

/**
 * Resolve eNamad display configuration and placement visibility for storefront templates.
 *
 * @param string $placement One of 'footer', 'about', 'checkout'
 * @return array{visible: bool, mode: string, trustUrl: string, code: string, embedCode: string}
 */
function getStorefrontEnamadConfig(string $placement = 'footer'): array
{
    $allowedPlacements = ['footer', 'about', 'checkout'];
    $safePlacement = in_array($placement, $allowedPlacements, true) ? $placement : 'footer';

    $enabled = getSetting('enamad_enabled', '0') === '1';
    $placementEnabled = getSetting("enamad_show_{$safePlacement}", '1') === '1';
    $mode = getSetting('enamad_mode', 'local_button') === 'remote_embed' ? 'remote_embed' : 'local_button';
    $embedCode = trim((string) getSetting('enamad_embed_code', ''));
    $trustUrl = trim((string) getSetting('enamad_trust_url', ''));

    $meta = extractEnamadMetaFromEmbed($embedCode);
    if ($trustUrl === '' && $meta['url'] !== '') {
        $trustUrl = $meta['url'];
    }

    $code = $meta['code'];
    if ($code === '' && $trustUrl !== '' && preg_match('/[?&]Code=([a-zA-Z0-9_-]+)/i', $trustUrl, $mCode)) {
        $code = trim($mCode[1]);
    }

    $hasValidLocalUrl = $trustUrl !== '' && preg_match('#^https?://#i', $trustUrl) && filter_var($trustUrl, FILTER_VALIDATE_URL) !== false;
    $visible = $enabled && $placementEnabled && ($mode === 'remote_embed' ? $embedCode !== '' : $hasValidLocalUrl);

    return [
        'visible'   => $visible,
        'mode'      => $mode,
        'trustUrl'  => $hasValidLocalUrl ? $trustUrl : '',
        'code'      => $code,
        'embedCode' => $embedCode,
    ];
}

/**
 * Fetch all grouped settings needed for general store configuration and appearance.
 */
function getStoreSettingsData(): array
{
    $socialNetworks = [
        'instagram' => 'اینستاگرام',
        'telegram'  => 'تلگرام',
        'bale'      => 'بله',
        'torob'     => 'ترب',
    ];

    $socialSettings = [];
    foreach (array_keys($socialNetworks) as $key) {
        $socialSettings[$key] = [
            'enabled' => getSetting("social_{$key}_enabled", '0') === '1',
            'url'     => getSetting("social_{$key}_url", ''),
        ];
    }

    $gemini = getGeminiSettings(false);

    return [
        'socialNetworks' => $socialNetworks,
        'socialSettings' => $socialSettings,

        // Payment
        'paymentZarinpalEnabled' => getSetting('payment_zarinpal_enabled', '1') === '1',
        'cardToCardNumber'       => getSetting('card_to_card_number', ''),
        'cardToCardHolder'       => getSetting('card_to_card_holder', ''),
        'cardToCardNote'         => getSetting('card_to_card_note', ''),
        'storeShaba'             => getSetting('store_shaba', ''),
        'storeBankName'          => getSetting('store_bank_name', ''),
        'invoiceFooterNote'      => getSetting('invoice_footer_note', 'از خرید و اعتماد شما به جوراب AB سپاسگزاریم.'),
        'taxEnabled'             => getSetting('tax_enabled', '0') === '1',
        'taxPercentage'          => (float) getSetting('tax_percentage', '0'),

        // Orders & Stock Policies
        'minOrderAmount'         => (int) getSetting('min_order_amount', '0'),
        'c2cTimeoutHours'        => (int) getSetting('c2c_timeout_hours', '24'),
        'storeOrderStatus'       => getSetting('store_order_status', 'active'),
        'storePausedMessage'     => getSetting('store_paused_message', 'ثبت سفارش موقتاً به دلیل انبارگردانی یا تعطیلات متوقف شده است.'),
        'lowStockThreshold'      => (int) getSetting('low_stock_threshold', '3'),

        // Storefront features
        'priceGuaranteeEnabled'  => getSetting('price_guarantee_enabled', '1') === '1',
        'priceGuaranteeDays'     => (int) getSetting('price_guarantee_days', '7'),
        'showProductTags'        => getSetting('show_product_tags', '1') === '1',
        'defaultVariantStrategy' => getSetting('default_variant_strategy', 'highest_stock'),
        'seoIndexingEnabled'     => getSetting('seo_indexing_enabled', '0') === '1',
        'googleSiteVerification' => getSetting('google_site_verification', ''),
        'bingSiteVerification'   => getSetting('bing_site_verification', ''),
        'returnPolicyDays'       => (int) getSetting('return_policy_days', '7'),
        'shippingLeadTimeDays'   => (int) getSetting('shipping_lead_time_days', '2'),
        'seoRedirects'           => seoGetRedirects(50, 0),

        // Live Search
        'searchLiveEnabled'       => getSetting('search_live_enabled', '1') === '1',
        'searchSuggestLimit'      => (int) getSetting('search_suggest_limit', '6'),
        'searchMinChars'          => (int) getSetting('search_min_chars', '2'),
        'searchScopeName'         => getSetting('search_scope_name', '1') === '1',
        'searchScopeDescription'  => getSetting('search_scope_description', '1') === '1',
        'searchIncludeCategories' => getSetting('search_include_categories', '1') === '1',

        // Branding & Storefront visuals
        'siteLogo'                => getSetting('site_logo', ''),
        'siteFavicon'             => getSetting('site_favicon', ''),
        'announcementBarEnabled'  => getSetting('announcement_bar_enabled', '0') === '1',
        'announcementBarText'     => getSetting('announcement_bar_text', ''),
        'announcementBarLink'     => getSetting('announcement_bar_link', ''),

        // Footer copy
        'footerAboutTeaserText'   => getSetting('footer_about_teaser_text', ''),
        'footerShippingBadgeText' => getSetting('footer_shipping_badge_text', ''),
        'footerTagline'           => getSiteContent('footer_tagline'),

        // Business info
        'storeEmail'         => getSiteContent('store_email'),
        'storePhone'         => getSiteContent('store_phone'),
        'storeMobile'        => getSiteContent('store_mobile'),
        'storeAddress'       => getSiteContent('store_address'),
        'storePostalCode'    => getSiteContent('store_postal_code'),
        'storeSupportHours'  => getSiteContent('store_support_hours'),
        'storeStartDate'     => getSiteContent('store_start_date'),
        'contactIntro'       => getSiteContent('contact_intro'),
        'storeEconomicCode'  => getSetting('store_economic_code', ''),
        'storeNationalId'    => getSetting('store_national_id', ''),
        'adminAlertMobile'   => getSetting('admin_alert_mobile', ''),

        // Legal & CMS Content
        'aboutContent'      => getSiteContent('about_content'),
        'termsContent'      => getSiteContent('terms_content'),
        'privacyContent'    => getSiteContent('privacy_content'),

        // Trust badges
        'enamadEnabled'      => getSetting('enamad_enabled', '0') === '1',
        'enamadMode'         => getSetting('enamad_mode', 'local_button') === 'remote_embed' ? 'remote_embed' : 'local_button',
        'enamadTrustUrl'     => getSetting('enamad_trust_url', ''),
        'enamadResolvedUrl'  => extractEnamadMetaFromEmbed((string) getSetting('enamad_embed_code', ''))['url'],
        'enamadEmbedCode'    => getSetting('enamad_embed_code', ''),
        'enamadShowFooter'   => getSetting('enamad_show_footer', '1') === '1',
        'enamadShowAbout'    => getSetting('enamad_show_about', '1') === '1',
        'enamadShowCheckout' => getSetting('enamad_show_checkout', '1') === '1',

        // Footer animated background colors & geometry (independent of site theme)
        'footerBgDefaults'         => footerBgDefaultColors(),
        'footerBgColors'           => (static function (): array {
            $defaults = footerBgDefaultColors();
            $out = [];
            foreach ($defaults as $key => $defaultHex) {
                $val = trim((string) getSetting($key, $defaultHex));
                $out[$key] = preg_match('/^#[0-9a-fA-F]{6}$/', $val) ? $val : $defaultHex;
            }
            return $out;
        })(),
        'footerBgSettingsDefaults' => footerBgDefaultSettings(),
        'footerBgSettings'         => activeFooterBgConfig(),

        // Home Landing sections
        'homeIntroEnabled'          => getSetting('home_intro_enabled', '0') === '1',
        'homeIntroTitle'            => getSetting('home_intro_title', 'جوراب‌هایی که هر روزتان را راحت‌تر می‌کنند'),
        'homeIntroSubtitle'         => getSetting('home_intro_subtitle', 'کیفیت پارچه، دوخت مقاوم و طرح‌های به‌روز؛ مستقیم درِ خانه شما.'),
        'homeCategoriesEnabled'     => getSetting('home_categories_enabled', '0') === '1',
        'homeCategoriesTitle'       => getSetting('home_categories_title', 'دسته‌بندی‌ها'),
        'homeFeaturedEnabled'       => getSetting('home_featured_enabled', '1') === '1',
        'homeFeaturedTitle'         => getSetting('home_featured_title', 'پیشنهاد ویژه'),
        'homeFeaturedLimit'         => (int) getSetting('home_featured_limit', '6'),
        'homeNewestEnabled'         => getSetting('home_newest_enabled', '1') === '1',
        'homeNewestTitle'           => getSetting('home_newest_title', 'آخرین محصولات'),
        'homeNewestLimit'           => (int) getSetting('home_newest_limit', '6'),
        'homeNewestPoolSize'        => (int) getSetting('home_newest_pool_size', '15'),
        'homeNewestOrderMode'       => getSetting('home_newest_order_mode', 'random_pool'),
        'homeNewestStockMode'       => getSetting('home_newest_stock_mode', 'prioritize'),
        'pdpGroupSiblingsEnabled'   => getSetting('pdp_group_siblings_enabled', '1') === '1',
        'pdpRelatedExcludeGroup'    => getSetting('pdp_related_exclude_group', '1') === '1',
        'homeCategoryStripEnabled'  => getSetting('home_category_strip_enabled', '1') === '1',
        'homeCategoryStripTitle'    => getSetting('home_category_strip_title', 'دسته‌بندی‌ها را از همین‌جا هم می‌بینید'),

        // Hero Promo Banner
        'heroBannerEnabled'         => getSetting('hero_banner_enabled', '0') === '1',
        'heroBannerImage'           => getSetting('hero_banner_image', ''),
        'heroBannerBadge'           => getSetting('hero_banner_badge', 'پیشنهاد ویژه این فصل'),
        'heroBannerTitle'           => getSetting('hero_banner_title', 'کالکشن جدید و خاص جوراب‌های AB'),
        'heroBannerSubtitle'        => getSetting('hero_banner_subtitle', 'تنوع بی‌نظیر طرح‌ها و رنگ‌ها با الیاف ۱۰۰٪ نخ‌پنبه و بالاترین دوام'),
        'heroBannerCtaText'         => getSetting('hero_banner_cta_text', 'مشاهده همه محصولات'),
        'heroBannerCtaUrl'          => getSetting('hero_banner_cta_url', '/categories'),

        // Trust Bar / Value Propositions
        'trustBarEnabled'           => getSetting('trust_bar_enabled', '1') === '1',
        'trustItem1Title'           => getSetting('trust_item_1_title', 'ارسال سریع و مطمئن'),
        'trustItem1Desc'            => getSetting('trust_item_1_desc', 'ارسال پستی به سراسر کشور'),
        'trustItem2Title'           => getSetting('trust_item_2_title', 'ضمانت ۷ روزه کیفیت'),
        'trustItem2Desc'            => getSetting('trust_item_2_desc', 'تعویض بی‌قید و شرط در صورت عدم رضایت'),
        'trustItem3Title'           => getSetting('trust_item_3_title', 'الیاف طبیعی نخ‌پنبه'),
        'trustItem3Desc'            => getSetting('trust_item_3_desc', 'ضد حساسیت، لطیف و بسیار با دوام'),
        'trustItem4Title'           => getSetting('trust_item_4_title', 'بسته‌بندی بهداشتی و شیک'),
        'trustItem4Desc'            => getSetting('trust_item_4_desc', 'مناسب برای کادو با بسته‌بندی استاندارد'),

        // Gemini Vision AI
        'geminiEnabled'                  => $gemini['gemini_enabled'],
        'geminiModel'                    => $gemini['gemini_model'],
        'geminiImageModel'               => $gemini['gemini_image_model'],
        'geminiEndpoint'                 => $gemini['gemini_endpoint'],
        'geminiConnectionMode'           => $gemini['gemini_connection_mode'],
        'geminiAllowSystemDnsFallback'   => $gemini['gemini_allow_system_dns_fallback'],
        'geminiHasApiKey'                => $gemini['gemini_has_api_key'],
    ];
}

/**
 * Handle saving any configuration section.
 *
 * @param string $section Section identifier
 * @param array $post POST parameters
 * @param array $files FILES parameters
 * @return array{ok: bool, error: ?string, message: ?string}
 */
function saveStoreSection(string $section, array $post, array $files = []): array
{
    $socialNetworks = ['instagram', 'telegram', 'bale', 'torob'];

    switch ($section) {
        case 'payment':
            setSetting('payment_zarinpal_enabled', isset($post['payment_zarinpal_enabled']) ? '1' : '0');
            $cardNumber = preg_replace('/\D+/', '', trim($post['card_to_card_number'] ?? ''));
            $cardHolder = trim($post['card_to_card_holder'] ?? '');

            if ($cardNumber !== '' && strlen($cardNumber) !== 16) {
                return ['ok' => false, 'error' => 'شماره کارت باید ۱۶ رقم باشد.', 'message' => null];
            }
            if ($cardHolder !== '' && mb_strlen($cardHolder) < 2) {
                return ['ok' => false, 'error' => 'نام صاحب کارت معتبر نیست.', 'message' => null];
            }

            // Shaba formatting: strip IR, spaces, non-digits
            $rawShaba = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', trim($post['store_shaba'] ?? '')));
            if (str_starts_with($rawShaba, 'IR')) {
                $rawShaba = substr($rawShaba, 2);
            }
            if ($rawShaba !== '' && (strlen($rawShaba) !== 24 || !ctype_digit($rawShaba))) {
                return ['ok' => false, 'error' => 'شماره شبا باید ۲۴ رقم عددی باشد (بدون IR).', 'message' => null];
            }

            setSetting('card_to_card_number', $cardNumber);
            setSetting('card_to_card_holder', $cardHolder);
            setSetting('card_to_card_note', trim($post['card_to_card_note'] ?? ''));
            setSetting('store_shaba', $rawShaba);
            setSetting('store_bank_name', trim($post['store_bank_name'] ?? ''));
            setSetting('invoice_footer_note', trim($post['invoice_footer_note'] ?? ''));
            setSetting('tax_enabled', isset($post['tax_enabled']) ? '1' : '0');
            setSetting('tax_percentage', (string) max(0, min(100, (float) ($post['tax_percentage'] ?? 0))));

            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات پرداخت، بانکی و فاکتور با موفقیت ذخیره شد.'];

        case 'orders_policy':
            $minAmount = max(0, (int) preg_replace('/\D+/', '', $post['min_order_amount'] ?? '0'));
            $timeoutHours = max(1, min(168, (int) ($post['c2c_timeout_hours'] ?? 24)));
            $orderStatus = ($post['store_order_status'] ?? '') === 'paused' ? 'paused' : 'active';
            $lowStock = max(0, min(50, (int) ($post['low_stock_threshold'] ?? 3)));

            setSetting('min_order_amount', (string) $minAmount);
            setSetting('c2c_timeout_hours', (string) $timeoutHours);
            setSetting('store_order_status', $orderStatus);
            setSetting('store_paused_message', trim($post['store_paused_message'] ?? ''));
            setSetting('low_stock_threshold', (string) $lowStock);

            return ['ok' => true, 'error' => null, 'message' => 'قوانین و فرآیند سفارش‌ها با موفقیت ذخیره شد.'];

        case 'business':
            foreach (['store_email', 'store_phone', 'store_mobile', 'store_address', 'store_postal_code', 'store_support_hours', 'store_start_date', 'contact_intro', 'store_economic_code', 'store_national_id', 'admin_alert_mobile'] as $key) {
                setSetting($key, trim($post[$key] ?? ''));
            }
            return ['ok' => true, 'error' => null, 'message' => 'اطلاعات کسب‌وکار و تماس به‌روزرسانی شد.'];

        case 'catalog_search':
            setSetting('search_live_enabled', isset($post['search_live_enabled']) ? '1' : '0');
            setSetting('search_suggest_limit', (string) max(2, min(20, (int) ($post['search_suggest_limit'] ?? 6))));
            setSetting('search_min_chars', (string) max(1, min(5, (int) ($post['search_min_chars'] ?? 2))));
            setSetting('search_scope_name', isset($post['search_scope_name']) ? '1' : '0');
            setSetting('search_scope_description', isset($post['search_scope_description']) ? '1' : '0');
            setSetting('search_include_categories', isset($post['search_include_categories']) ? '1' : '0');
            setSetting('show_product_tags', isset($post['show_product_tags']) ? '1' : '0');
            setSetting('price_guarantee_enabled', isset($post['price_guarantee_enabled']) ? '1' : '0');
            setSetting('price_guarantee_days', (string) max(1, (int) ($post['price_guarantee_days'] ?? 7)));
            $strategy = trim($post['default_variant_strategy'] ?? 'highest_stock');
            if (!in_array($strategy, ['highest_stock', 'lowest_stock', 'first_created'], true)) {
                $strategy = 'highest_stock';
            }
            setSetting('default_variant_strategy', $strategy);
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات کاتالوگ، جستجو و ضمانت با موفقیت ذخیره شد.'];

        case 'search':
            setSetting('search_live_enabled', isset($post['search_live_enabled']) ? '1' : '0');
            setSetting('search_suggest_limit', (string) max(2, min(20, (int) ($post['search_suggest_limit'] ?? 6))));
            setSetting('search_min_chars', (string) max(1, min(5, (int) ($post['search_min_chars'] ?? 2))));
            setSetting('search_scope_name', isset($post['search_scope_name']) ? '1' : '0');
            setSetting('search_scope_description', isset($post['search_scope_description']) ? '1' : '0');
            setSetting('search_include_categories', isset($post['search_include_categories']) ? '1' : '0');
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات جستجوی زنده فروشگاه ذخیره شد.'];

        case 'legal_content':
            foreach (['about_content', 'terms_content', 'privacy_content'] as $key) {
                setSetting($key, trim($post[$key] ?? ''));
            }
            return ['ok' => true, 'error' => null, 'message' => 'محتوای صفحات متنی و قوانین ذخیره شد.'];

        case 'social':
            foreach ($socialNetworks as $key) {
                setSetting("social_{$key}_enabled", isset($post["social_{$key}_enabled"]) ? '1' : '0');
                setSetting("social_{$key}_url", trim($post["social_{$key}_url"] ?? ''));
            }
            $enamadMode = ($post['enamad_mode'] ?? 'local_button') === 'remote_embed' ? 'remote_embed' : 'local_button';
            $enamadTrustUrl = trim((string) ($post['enamad_trust_url'] ?? ''));
            if ($enamadTrustUrl !== '' && (!preg_match('#^https?://#i', $enamadTrustUrl) || !filter_var($enamadTrustUrl, FILTER_VALIDATE_URL))) {
                return ['ok' => false, 'error' => 'آدرس صفحه استعلام اینماد معتبر نیست. آدرس باید با https:// شروع شود.', 'message' => null];
            }

            setSetting('enamad_enabled', isset($post['enamad_enabled']) ? '1' : '0');
            setSetting('enamad_mode', $enamadMode);
            setSetting('enamad_trust_url', $enamadTrustUrl);
            setSetting('enamad_show_footer', isset($post['enamad_show_footer']) ? '1' : '0');
            setSetting('enamad_show_about', isset($post['enamad_show_about']) ? '1' : '0');
            setSetting('enamad_show_checkout', isset($post['enamad_show_checkout']) ? '1' : '0');
            setSetting('enamad_embed_code', trim($post['enamad_embed_code'] ?? ''));
            setSetting('seo_indexing_enabled', isset($post['seo_indexing_enabled']) ? '1' : '0');
            setSetting('google_site_verification', trim($post['google_site_verification'] ?? ''));
            setSetting('bing_site_verification', trim($post['bing_site_verification'] ?? ''));
            setSetting('return_policy_days', (string) max(1, (int) ($post['return_policy_days'] ?? 7)));
            setSetting('shipping_lead_time_days', (string) max(1, (int) ($post['shipping_lead_time_days'] ?? 2)));

            if (!empty($post['new_redirect_source']) && !empty($post['new_redirect_target'])) {
                seoRegisterRedirect($post['new_redirect_source'], $post['new_redirect_target'], (int) ($post['new_redirect_status'] ?? 301));
            }
            if (!empty($post['delete_redirect_id'])) {
                seoDeleteRedirect((int) $post['delete_redirect_id']);
            }

            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات سئو، موتورهای جستجو و شبکه‌ها ذخیره شد.'];

        case 'seo':
            setSetting('seo_indexing_enabled', isset($post['seo_indexing_enabled']) ? '1' : '0');
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات سئو و ایندکسینگ موتورهای جستجو ذخیره شد.'];

        case 'tags':
            setSetting('show_product_tags', isset($post['show_product_tags']) ? '1' : '0');
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات نمایش برچسب‌های محصول به‌روز شد.'];

        case 'price_guarantee':
            setSetting('price_guarantee_enabled', isset($post['price_guarantee_enabled']) ? '1' : '0');
            setSetting('price_guarantee_days', (string) max(1, (int) ($post['price_guarantee_days'] ?? 7)));
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات ضمانت قیمت ذخیره شد.'];

        case 'variant_strategy':
            $strategy = trim($post['default_variant_strategy'] ?? 'highest_stock');
            if (!in_array($strategy, ['highest_stock', 'lowest_stock', 'first_created'], true)) {
                $strategy = 'highest_stock';
            }
            setSetting('default_variant_strategy', $strategy);
            return ['ok' => true, 'error' => null, 'message' => 'استراتژی انتخاب واریانت پیش‌فرض ذخیره شد.'];

        case 'home_sections':
            setSetting('home_intro_enabled', isset($post['home_intro_enabled']) ? '1' : '0');
            setSetting('home_intro_title', trim($post['home_intro_title'] ?? ''));
            setSetting('home_intro_subtitle', trim($post['home_intro_subtitle'] ?? ''));

            setSetting('home_categories_enabled', isset($post['home_categories_enabled']) ? '1' : '0');
            setSetting('home_categories_title', trim($post['home_categories_title'] ?? 'دسته‌بندی‌ها'));

            setSetting('home_featured_enabled', isset($post['home_featured_enabled']) ? '1' : '0');
            setSetting('home_featured_title', trim($post['home_featured_title'] ?? 'پیشنهاد ویژه'));
            setSetting('home_featured_limit', (string) max(2, min(24, (int) ($post['home_featured_limit'] ?? 6))));

            setSetting('home_newest_enabled', isset($post['home_newest_enabled']) ? '1' : '0');
            setSetting('home_newest_title', trim($post['home_newest_title'] ?? 'آخرین محصولات'));
            $newestLimit = max(2, min(24, (int) ($post['home_newest_limit'] ?? 6)));
            setSetting('home_newest_limit', (string) $newestLimit);
            $poolSize = max($newestLimit, min(48, (int) ($post['home_newest_pool_size'] ?? 15)));
            setSetting('home_newest_pool_size', (string) $poolSize);
            $orderMode = in_array($post['home_newest_order_mode'] ?? '', ['random_pool', 'ordered'], true)
                ? $post['home_newest_order_mode']
                : 'random_pool';
            setSetting('home_newest_order_mode', $orderMode);
            $stockMode = in_array($post['home_newest_stock_mode'] ?? '', ['prioritize', 'in_stock_only', 'all'], true)
                ? $post['home_newest_stock_mode']
                : 'prioritize';
            setSetting('home_newest_stock_mode', $stockMode);

            setSetting('pdp_group_siblings_enabled', isset($post['pdp_group_siblings_enabled']) ? '1' : '0');
            setSetting('pdp_related_exclude_group', isset($post['pdp_related_exclude_group']) ? '1' : '0');

            setSetting('home_category_strip_enabled', isset($post['home_category_strip_enabled']) ? '1' : '0');
            setSetting('home_category_strip_title', trim($post['home_category_strip_title'] ?? 'دسته‌بندی‌ها را از همین‌جا هم می‌بینید'));
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات بخش‌های صفحه اصلی ذخیره شد.'];

        case 'hero_banner':
            setSetting('hero_banner_enabled', isset($post['hero_banner_enabled']) ? '1' : '0');
            setSetting('hero_banner_badge', trim($post['hero_banner_badge'] ?? ''));
            setSetting('hero_banner_title', trim($post['hero_banner_title'] ?? ''));
            setSetting('hero_banner_subtitle', trim($post['hero_banner_subtitle'] ?? ''));
            setSetting('hero_banner_cta_text', trim($post['hero_banner_cta_text'] ?? ''));
            setSetting('hero_banner_cta_url', trim($post['hero_banner_cta_url'] ?? ''));

            if (!empty($files['hero_banner_image']['name']) && $files['hero_banner_image']['error'] === UPLOAD_ERR_OK) {
                $uploadRes = saveHeroBannerImage($files['hero_banner_image']);
                if (!$uploadRes['ok']) {
                    return $uploadRes;
                }
            } elseif (isset($post['remove_hero_banner_image'])) {
                removeHeroBannerImage();
            }

            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات بنر پروموشن صفحه اصلی با موفقیت ذخیره شد.'];

        case 'trust_bar':
            setSetting('trust_bar_enabled', isset($post['trust_bar_enabled']) ? '1' : '0');
            setSetting('trust_item_1_title', trim($post['trust_item_1_title'] ?? ''));
            setSetting('trust_item_1_desc', trim($post['trust_item_1_desc'] ?? ''));
            setSetting('trust_item_2_title', trim($post['trust_item_2_title'] ?? ''));
            setSetting('trust_item_2_desc', trim($post['trust_item_2_desc'] ?? ''));
            setSetting('trust_item_3_title', trim($post['trust_item_3_title'] ?? ''));
            setSetting('trust_item_3_desc', trim($post['trust_item_3_desc'] ?? ''));
            setSetting('trust_item_4_title', trim($post['trust_item_4_title'] ?? ''));
            setSetting('trust_item_4_desc', trim($post['trust_item_4_desc'] ?? ''));
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات نوار مزایای خرید با موفقیت ذخیره شد.'];

        case 'branding':
            $msg = [];
            // Logo handling
            if (!empty($files['site_logo']['name']) && $files['site_logo']['error'] === UPLOAD_ERR_OK) {
                $uploadRes = saveBrandingLogo($files['site_logo']);
                if (!$uploadRes['ok']) {
                    return $uploadRes;
                }
                $msg[] = 'لوگو با موفقیت بارگذاری شد';
            } elseif (isset($post['remove_logo'])) {
                removeBrandingLogo();
                $msg[] = 'لوگو حذف شد';
            }

            // Favicon handling
            if (!empty($files['site_favicon']['name']) && $files['site_favicon']['error'] === UPLOAD_ERR_OK) {
                $favRes = saveBrandingFavicon($files['site_favicon']);
                if (!$favRes['ok']) {
                    return $favRes;
                }
                $msg[] = 'فاویکون با موفقیت بارگذاری شد';
            } elseif (isset($post['remove_favicon'])) {
                removeBrandingFavicon();
                $msg[] = 'فاویکون حذف شد';
            }

            $message = empty($msg) ? 'بدون تغییر در نشان‌های برند.' : implode(' و ', $msg) . '.';
            return ['ok' => true, 'error' => null, 'message' => $message];

        case 'announcement':
            setSetting('announcement_bar_enabled', isset($post['announcement_bar_enabled']) ? '1' : '0');
            setSetting('announcement_bar_text', trim($post['announcement_bar_text'] ?? ''));
            setSetting('announcement_bar_link', trim($post['announcement_bar_link'] ?? ''));
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات نوار اعلان ذخیره شد.'];

        case 'footer':
            setSetting('footer_about_teaser_text', trim($post['footer_about_teaser_text'] ?? ''));
            setSetting('footer_shipping_badge_text', trim($post['footer_shipping_badge_text'] ?? ''));
            setSetting('footer_tagline', trim($post['footer_tagline'] ?? ''));
            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات فوتر ذخیره شد.'];

        case 'footer_bg_colors':
            $defaults = footerBgDefaultColors();
            $numDefaults = footerBgDefaultSettings();
            if (isset($post['reset_footer_colors'])) {
                foreach ($defaults as $key => $defaultHex) {
                    setSetting($key, $defaultHex);
                }
                foreach ($numDefaults as $key => $defaultVal) {
                    setSetting($key, (string) $defaultVal);
                }
                return ['ok' => true, 'error' => null, 'message' => 'رنگ‌بندی و تنظیمات پس‌زمینه فوتر به پیش‌فرض تمپلیت بازگردانی شد.'];
            }

            foreach ($defaults as $key => $defaultHex) {
                $raw = trim((string) ($post[$key] ?? ''));
                if ($raw !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $raw)) {
                    return ['ok' => false, 'error' => 'کد رنگ واردشده معتبر نیست.', 'message' => null];
                }
                setSetting($key, $raw !== '' ? strtolower($raw) : $defaultHex);
            }

            $intRanges = [
                'footer_neon_opacity_desktop' => [10, 100],
                'footer_neon_opacity_tablet'  => [10, 100],
                'footer_neon_opacity_mobile'  => [10, 100],
                'footer_card_opacity_desktop' => [0, 100],
                'footer_card_opacity_tablet'  => [0, 100],
                'footer_card_opacity_mobile'  => [0, 100],
                'footer_grid_node_scale'      => [50, 250],
                'footer_grid_step'            => [48, 256],
            ];
            foreach ($intRanges as $key => [$min, $max]) {
                $rawVal = $post[$key] ?? $numDefaults[$key];
                $clamped = max($min, min($max, (int) $rawVal));
                setSetting($key, (string) $clamped);
            }
            $fadeRaw = (float) ($post['footer_grid_fade_base'] ?? $numDefaults['footer_grid_fade_base']);
            $fadeClamped = round(max(1.5, min(20.0, $fadeRaw)), 2);
            setSetting('footer_grid_fade_base', (string) $fadeClamped);

            return ['ok' => true, 'error' => null, 'message' => 'رنگ‌بندی و تنظیمات پس‌زمینه فوتر ذخیره شد.'];

        case 'gemini_ai':
            $rawMode = trim((string) ($post['gemini_connection_mode'] ?? 'doh'));
            $connectionMode = in_array($rawMode, ['doh', 'proxy'], true) ? $rawMode : 'doh';

            $rawEndpoint = rtrim(trim((string) ($post['gemini_endpoint'] ?? '')), '/');
            if ($rawEndpoint !== '') {
                $parts = parse_url($rawEndpoint);
                $scheme = strtolower((string) ($parts['scheme'] ?? ''));
                if (!filter_var($rawEndpoint, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                    return ['ok' => false, 'error' => 'آدرس پروکسی/اندپوینت نامعتبر است.', 'message' => null];
                }
            } elseif ($connectionMode === 'proxy') {
                return ['ok' => false, 'error' => 'در حالت پروکسی Cloudflare Worker، وارد کردن آدرس پروکسی الزامی است.', 'message' => null];
            }

            $rawModel = trim((string) ($post['gemini_model'] ?? ''));
            $model = preg_match('/^[a-zA-Z0-9._\-]+$/', $rawModel) ? $rawModel : 'gemini-3.5-flash-lite';

            $rawImageModel = trim((string) ($post['gemini_image_model'] ?? ''));
            $imageModel = preg_match('/^[a-zA-Z0-9._\-]+$/', $rawImageModel) ? $rawImageModel : 'gemini-2.5-flash-image';

            setSetting('gemini_enabled', isset($post['gemini_enabled']) ? '1' : '0');
            setSetting('gemini_connection_mode', $connectionMode);
            setSetting('gemini_allow_system_dns_fallback', isset($post['gemini_allow_system_dns_fallback']) ? '1' : '0');
            setSetting('gemini_model', $model);
            setSetting('gemini_image_model', $imageModel);
            setSetting('gemini_endpoint', $rawEndpoint);

            if (function_exists('recordDohSuccess')) {
                recordDohSuccess('generativelanguage.googleapis.com');
            }

            if (isset($post['remove_gemini_api_key'])) {
                saveGeminiSecretKey('');
            } elseif (trim((string) ($post['gemini_api_key'] ?? '')) !== '') {
                saveGeminiSecretKey(trim((string) $post['gemini_api_key']));
            }

            return ['ok' => true, 'error' => null, 'message' => 'تنظیمات دستیار هوش مصنوعی Gemini ذخیره شد.'];

        default:
            return ['ok' => false, 'error' => 'بخش تنظیمات نامعتبر است.', 'message' => null];
    }
}

/**
 * Handle logo upload and save into BRANDING_UPLOAD_DIR.
 */
function saveBrandingLogo(array $file): array
{
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        return ['ok' => false, 'error' => 'حجم تصویر نباید بیشتر از ۲ مگابایت باشد.', 'message' => null];
    }

    $allowedMimes = [
        'image/jpeg'    => 'jpg',
        'image/png'     => 'png',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'فقط تصاویر JPG، PNG، WEBP یا SVG مجاز هستند.', 'message' => null];
    }

    if ($mime === 'image/svg+xml') {
        $content = file_get_contents($file['tmp_name']);
        if (stripos($content, '<svg') === false || stripos($content, '<script') !== false) {
            return ['ok' => false, 'error' => 'فایل SVG نامعتبر یا دارای اسکریپت غیرمجاز است.', 'message' => null];
        }
    } else {
        $imgSize = @getimagesize($file['tmp_name']);
        if ($imgSize === false) {
            return ['ok' => false, 'error' => 'فایل انتخابی یک تصویر معتبر نیست.', 'message' => null];
        }
    }

    if (!is_dir(BRANDING_UPLOAD_DIR)) {
        mkdir(BRANDING_UPLOAD_DIR, 0755, true);
    }

    $filename = generateStandardFilename('logo', 0, 'site', $allowedMimes[$mime]);
    $destination = BRANDING_UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'error' => 'خطا در ذخیره فایل روی سرور.', 'message' => null];
    }
    @chmod($destination, 0644);

    // Strip EXIF metadata from JPEG
    if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
        $exif = @exif_read_data($destination);
        if ($exif && (!empty($exif['GPS']) || !empty($exif['Make']) || !empty($exif['Model']))) {
            $gd = @imagecreatefromjpeg($destination);
            if ($gd) {
                imagejpeg($gd, $destination, 90);
                imagedestroy($gd);
            }
        }
    }

    // Generate compact WebP variants for raster logos (SVG is kept vector-only)
    if ($mime !== 'image/svg+xml' && function_exists('mediaGenerateVariants')) {
        mediaGenerateVariants(BRANDING_UPLOAD_DIR, $filename, MEDIA_LOGO_WIDTHS, MEDIA_LOGO_QUALITY);
    }

    // Remove old logo file and variants if they exist
    $oldLogo = getSetting('site_logo');
    if ($oldLogo) {
        mediaDeleteWithVariants(BRANDING_UPLOAD_DIR, $oldLogo);
    }

    setSetting('site_logo', $filename);
    return ['ok' => true, 'filename' => $filename, 'error' => null, 'message' => 'لوگو با موفقیت ذخیره شد.'];
}

/**
 * Remove active branding logo file and clear database entry.
 */
function removeBrandingLogo(): bool
{
    $oldLogo = getSetting('site_logo');
    if ($oldLogo) {
        mediaDeleteWithVariants(BRANDING_UPLOAD_DIR, $oldLogo);
    }
    setSetting('site_logo', '');
    return true;
}

/**
 * Handle favicon upload and save into BRANDING_UPLOAD_DIR.
 */
function saveBrandingFavicon(array $file): array
{
    if ($file['size'] > 1048576) { // 1 MB limit for favicon
        return ['ok' => false, 'error' => 'حجم آیکون فاویکون نباید بیشتر از ۱ مگابایت باشد.', 'message' => null];
    }

    $allowedMimes = [
        'image/x-icon'             => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'image/png'                => 'png',
        'image/svg+xml'            => 'svg',
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'فقط فایل‌های ICO، PNG یا SVG برای فاویکون مجاز هستند.', 'message' => null];
    }

    if ($mime === 'image/svg+xml') {
        $content = file_get_contents($file['tmp_name']);
        if (stripos($content, '<svg') === false || stripos($content, '<script') !== false) {
            return ['ok' => false, 'error' => 'فایل SVG نامعتبر یا دارای اسکریپت غیرمجاز است.', 'message' => null];
        }
    }

    if (!is_dir(BRANDING_UPLOAD_DIR)) {
        mkdir(BRANDING_UPLOAD_DIR, 0755, true);
    }

    $filename = generateStandardFilename('favicon', 0, 'site', $allowedMimes[$mime]);
    $destination = BRANDING_UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'error' => 'خطا در ذخیره فایل فاویکون روی سرور.', 'message' => null];
    }
    @chmod($destination, 0644);

    $oldFavicon = getSetting('site_favicon');
    if ($oldFavicon && file_exists(BRANDING_UPLOAD_DIR . $oldFavicon)) {
        @unlink(BRANDING_UPLOAD_DIR . $oldFavicon);
    }

    setSetting('site_favicon', $filename);
    return ['ok' => true, 'filename' => $filename, 'error' => null, 'message' => 'فاویکون با موفقیت ذخیره شد.'];
}

/**
 * Remove active favicon file and clear database setting.
 */
function removeBrandingFavicon(): bool
{
    $oldFavicon = getSetting('site_favicon');
    if ($oldFavicon && file_exists(BRANDING_UPLOAD_DIR . $oldFavicon)) {
        @unlink(BRANDING_UPLOAD_DIR . $oldFavicon);
    }
    setSetting('site_favicon', '');
    return true;
}

/**
 * Handle Hero promo banner image upload and save into BRANDING_UPLOAD_DIR.
 */
function saveHeroBannerImage(array $file): array
{
    if ($file['size'] > 3145728) { // 3 MB limit for hero banner
        return ['ok' => false, 'error' => 'حجم تصویر بنر نباید بیشتر از ۳ مگابایت باشد.', 'message' => null];
    }

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'فقط تصاویر JPG، PNG یا WEBP برای بنر مجاز هستند.', 'message' => null];
    }

    $imgSize = @getimagesize($file['tmp_name']);
    if ($imgSize === false) {
        return ['ok' => false, 'error' => 'فایل انتخابی یک تصویر معتبر نیست.', 'message' => null];
    }

    if (!is_dir(BRANDING_UPLOAD_DIR)) {
        mkdir(BRANDING_UPLOAD_DIR, 0755, true);
    }

    $filename = generateStandardFilename('banner', 0, 'hero', $allowedMimes[$mime]);
    $destination = BRANDING_UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'error' => 'خطا در ذخیره تصویر بنر روی سرور.', 'message' => null];
    }
    @chmod($destination, 0644);

    if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
        $exif = @exif_read_data($destination);
        if ($exif && (!empty($exif['GPS']) || !empty($exif['Make']) || !empty($exif['Model']))) {
            $gd = @imagecreatefromjpeg($destination);
            if ($gd) {
                imagejpeg($gd, $destination, 90);
                imagedestroy($gd);
            }
        }
    }

    if (function_exists('mediaGenerateVariants')) {
        mediaGenerateVariants(BRANDING_UPLOAD_DIR, $filename, MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
    }

    $oldBanner = getSetting('hero_banner_image');
    if ($oldBanner) {
        mediaDeleteWithVariants(BRANDING_UPLOAD_DIR, $oldBanner);
    }

    setSetting('hero_banner_image', $filename);
    return ['ok' => true, 'filename' => $filename, 'error' => null, 'message' => 'تصویر بنر با موفقیت ذخیره شد.'];
}

/**
 * Remove active hero banner image file and clear database setting.
 */
function removeHeroBannerImage(): bool
{
    $oldBanner = getSetting('hero_banner_image');
    if ($oldBanner) {
        mediaDeleteWithVariants(BRANDING_UPLOAD_DIR, $oldBanner);
    }
    setSetting('hero_banner_image', '');
    return true;
}

/**
 * Fetch KPI statistics for Appearance dashboard view.
 */
function getAppearanceStats(): array
{
    $activeSections = 0;
    if (getSetting('home_intro_enabled', '0') === '1') $activeSections++;
    if (getSetting('home_categories_enabled', '0') === '1') $activeSections++;
    if (getSetting('home_featured_enabled', '1') === '1') $activeSections++;
    if (getSetting('home_newest_enabled', '1') === '1') $activeSections++;
    if (getSetting('home_category_strip_enabled', '1') === '1') $activeSections++;

    return [
        'activeSectionsCount'   => $activeSections,
        'heroBannerActive'      => getSetting('hero_banner_enabled', '0') === '1',
        'hasHeroBannerImage'    => !empty(getSetting('hero_banner_image')),
        'trustBarActive'        => getSetting('trust_bar_enabled', '1') === '1',
        'hasLogo'               => !empty(getSetting('site_logo')),
        'hasFavicon'            => !empty(getSetting('site_favicon')),
        'announcementActive'    => getSetting('announcement_bar_enabled', '0') === '1',
    ];
}

/**
 * Fetch Bento Hub KPI statistics for the central Settings Directory.
 */
function getSettingsDirectoryStats(): array
{
    $pdo = db();

    // Shipping count
    $shippingCount = (int) $pdo->query("SELECT COUNT(*) FROM shipping_methods WHERE is_active = 1")->fetchColumn();

    // SMS patterns count
    $smsCount = (int) $pdo->query("SELECT COUNT(*) FROM sms_patterns WHERE is_active = 1")->fetchColumn();

    // Email accounts count
    $emailCount = (int) $pdo->query("SELECT COUNT(*) FROM email_accounts WHERE is_active = 1")->fetchColumn();

    // Admins count
    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE is_active = 1")->fetchColumn();

    // Coupons count
    $couponCount = (int) $pdo->query("SELECT COUNT(*) FROM coupons WHERE is_active = 1")->fetchColumn();

    // Active theme
    $activeTheme = $pdo->query("SELECT name FROM themes WHERE is_active = 1 LIMIT 1")->fetch();
    $activeThemeName = $activeTheme['name'] ?? 'پیش‌فرض';

    // Payment status summary
    $zarinpalOn = getSetting('payment_zarinpal_enabled', '1') === '1';
    $c2cNumber = getSetting('card_to_card_number', '');
    $paymentStatus = [];
    if ($zarinpalOn) $paymentStatus[] = 'زرین‌پال فعال';
    if ($c2cNumber !== '') $paymentStatus[] = 'کارت‌به‌کارت فعال';
    if (empty($paymentStatus)) $paymentStatus[] = 'روش پرداخت غیرفعال';

    return [
        'shippingActiveCount' => $shippingCount,
        'smsActiveCount'      => $smsCount,
        'emailActiveCount'    => $emailCount,
        'adminActiveCount'    => $adminCount,
        'couponActiveCount'   => $couponCount,
        'activeThemeName'     => $activeThemeName,
        'paymentSummary'      => implode(' · ', $paymentStatus),
        'seoIndexed'          => getSetting('seo_indexing_enabled', '0') === '1',
        'hasLogo'             => !empty(getSetting('site_logo')),
        'storeOrderStatus'    => getSetting('store_order_status', 'active'),
        'minOrderAmount'      => (int) getSetting('min_order_amount', '0'),
        'lowStockThreshold'   => (int) getSetting('low_stock_threshold', '3'),
        'c2cTimeoutHours'     => (int) getSetting('c2c_timeout_hours', '24'),
    ];
}

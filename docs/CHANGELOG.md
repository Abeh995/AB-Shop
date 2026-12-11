# Changelog

All notable changes to the AB-Socks project.
This project adheres to [Semantic Versioning](https://semver.org/).

> **Looking for older releases?** Releases prior to v1.40.1 are archived in [CHANGELOG-ARCHIVE.md](./CHANGELOG-ARCHIVE.md).

---

## 1.47.3 — 2026-12-11

### Spatial App PJAX Transitions, Liquid-Drop Physics & Checkout Bar Fixes

- **Continuous Liquid-Drop Engine (`assets/js/ab-client.js`, `assets/css/client-layout.css`)**:
  - Replaced `setTimeout`-based elastic snapping with Web Animations API (`drop.animate`) single-flight geometry interpolation, eliminating mid-flight `transitioncancel` and `.is-instant` snaps across both desktop and mobile docks.
  - Added `.is-subroute` soft droplet state on child/detail routes (e.g., `/product/...`) so the droplet remains anchored to its parent hub with distinct visual feedback.
  - Restored smooth desktop droplet glide when hovering/focusing the Login (`data-ab-auth-trigger`) item while preventing modal-only triggers from committing active hub state on click.
  - Fixed desktop `Categories` hover dropdown staying open after PJAX click and cleared stale sibling `aria-expanded` attributes.
- **Spatial App PJAX Transitions & Smoothness (`assets/js/ab-client.js`, `assets/css/client-layout.css`, `assets/css/client-tokens.css`)**:
  - Added motion tokens (`--dur-vt-mobile`, `--dur-vt-desktop`, `--ease-spatial`, `--ease-liquid`, `--vt-slide-mobile`, `--vt-slide-desktop`) in `client-tokens.css`.
  - Implemented distinct RTL-aware Desktop (`210ms`, `12px`) and Mobile (`280ms`, `24px`, push/pop) transition choreography with `html[data-ab-nav]` classification (`hub-forward`, `hub-back`, `drill-in`, `drill-out`, `cross`) and unified fallback animation for cached restores.
  - Delayed the top hairline progress bar by `120ms` to prevent flashes on fast/cached navigations, and cleared stale touch focus states after PJAX swaps on `(hover: none)` devices.
  - Deferred outgoing hub DOM detachment (`captureCurrentHub(true)`) into the `startViewTransition` callback to eliminate `main.scrollHeight` collapsing to `0` during fetch/capture, removing full-height `scale()` resampling from View Transition keyframes.
- **Mobile Checkout Bar & Stacking-Context Fix (`assets/css/client-checkout.css`, `assets/css/client-layout.css`)**:
  - Added `body:has(.c-checkout-mobile-bar) .dock-container { display: none; }` and bumped `.c-checkout-mobile-bar` to `z-index: 899` so PJAX navigation to `/checkout` hides the bottom dock cleanly.
  - Scoped `view-transition-name` rules to `html[data-ab-nav]` so `<main>` no longer creates a permanent stacking context that trapped fixed bottom bars underneath `.site-footer`.
- **Categories Hero Stats Pill RTL/Bidi (`views/site/categories.php`)**:
  - Moved `.c-num` onto individual numeric spans inside `.hub-stats-pill` and `.category-hub-badge` so Persian RTL text order renders correctly.

---

## 1.47.2 — 2026-12-10

### Checkout Legal Consent & Policy Compliance

- **Mandatory Terms & Privacy Acceptance (`views/site/checkout.php`, `app/controllers/site/checkout.php`, `assets/css/client-checkout.css`)**:
  - Added a required terms and privacy policy acceptance checkbox (`accept_terms`) to the checkout form with links to `/terms` and `/privacy` opening in a new tab.
  - Added server-side validation in the checkout controller enforcing `accept_terms === '1'` before initiating Zarinpal or Card-to-Card payment flows, preserving checkbox state on validation errors.
  - Styled `.c-checkout-terms` using existing checkout design tokens.

---

## 1.47.1 — 2026-12-09

### Storefront Spacing Regression & Product FAQ Fact Grounding

- **Section Gutter Regression (`client-patterns.css`, `client-layout.css`)**:
  - Changed `.section` and `.c-section` to set block padding only, preserving the horizontal padding owned by `.container` across account, cart, checkout, order, search, and category hub pages.
  - Standardized narrow-phone container gutters at 16px.
  - Added a Playwright regression test for cart/account gutter, responsive account columns, touch-target sizing, and overflow behavior at 390px, 768px, and 1280px.
- **Muted Text Contrast (`client-tokens.css`, `functions.php`, `schema.sql`, `033_v1.47.1_storefront_muted_text_contrast.sql`)**:
  - Darkened muted text tokens in the four seeded palettes to meet 4.5:1 against their page and card surfaces.
  - Added a guarded migration that updates only unchanged seed values; merchant-customized theme colors are preserved and require a separate contrast audit.
- **Product FAQ Factuality (`SeoService.php`, `product.php`, `docs/SEO.md`)**:
  - Removed template-generated claims about elastic construction, circulation, shrinkage, pilling resistance, and assumed shoe-size fit.
  - Product FAQ content now uses only explicitly stored fiber/care specifications and actual variant sizes; no FAQ schema is emitted when those facts are absent.
- **Security Documentation Accuracy (`SECURITY.md`)**:
  - Corrected the HTTP header roadmap to reflect the three protections already configured in `.htaccess`; CSP, HSTS, and live-header verification remain open.

---

## 1.47.0 — 2026-12-09

### Storefront Product, Category, Checkout Stepper & PJAX-Safe Client-Kit

- **Product & Category Pages (`product.php`, `category.php`, `categories.php`, `client-product.css`, `client-category.css`, `product.js`, `StorefrontService.php`, `SeoService.php`)**:
  - Redesigned product detail, category, and categories views with dedicated stylesheets, interactive product behaviors, and updated SEO/storefront services.
- **Checkout Stepper & Order Flows (`checkout.php`, `checkout_stepper.php`, `client-checkout.css`, `checkout.js`, `cart.php`, `cart_workspace.php`, `card_to_card.php`, `client-c2c.css`, `order_success.php`, `order_failed.php`)**:
  - Added `checkout_stepper.php` component and `client-checkout.css` for multi-step checkout, plus refined cart, card-to-card, and order status pages.
- **Search, Layout & Client-Kit Registers (`search.php`, `search_workspace.php`, `client-search.css`, `search.js`, `ab-client.js`, `header.php`, `footer.php`, `client-layout.css`, `client-patterns.css`, `client-front.json`, `client-back.json`, `AGENTS.md`, `tools/verify.php`)**:
  - Updated PJAX-safe client-kit behaviors, search workspace, layout templates, quality gate checks, and client-front/client-back registers.

---

## 1.46.3 — 2026-12-09

### Storefront Auth Modal, Cart & Checkout Polish

- **Customer Auth & OTP (`ajax/auth_login.php`, `ajax/auth_signup.php`, `ajax/auth_send_otp.php`, `ajax/auth_verify_otp.php`, `customer_auth.php`, `client-auth.css`, `auth.js`, `auth_modal.php`, `auth_workspace.php`)**:
  - Added AJAX customer authentication, signup, and OTP verification endpoints with unified auth modal and workspace components.
  - Updated `login.php` and `signup.php` controllers and views to integrate with the new storefront auth flow.
- **Cart, Checkout & Layout (`cart.php`, `checkout.php`, `cart_workspace.php`, `header.php`, `footer.php`, `bottom_dock.php`, `ab-client.js`, `client-layout.css`, `client-patterns.css`, `client-tokens.css`)**:
  - Refined cart workspace, checkout flow, storefront header/footer, bottom dock, and client design tokens.
- **Admin Appearance & Registers (`SettingService.php`, `admin-appearance.css`, `_tab_announcement.php`, `client-front.json`, `client-back.json`)**:
  - Updated announcement tab styling/settings and synced client-front and client-back registers.

---

## 1.46.2 — 2026-12-07

### DoH Resolver for Gemini AI & Storefront Client-Kit Polish

- **DNS-over-HTTPS & Gemini AI (`DohResolverService.php`, `GeminiService.php`, `ajax/admin_ai_gemini.php`, `SettingService.php`, `admin-ai-settings.js`, `admin-product-edit.js`)**:
  - Added `DohResolverService.php` for resilient DNS-over-HTTPS resolution and integrated it into `GeminiService.php` and admin AI settings/product edit workflows.
- **Storefront Client-Kit & Search (`ab-client.js`, `search.js`, `client-layout.css`, `header.php`, `bottom_dock.php`, `client-front.json`)**:
  - Enhanced storefront interactive client behaviors, search discovery, bottom dock, and layout styling.

---

## 1.46.1 — 2026-12-02

### Gemini Vision AI Diagnostics, Live Model Discovery & Gemini 4 Support

- **Configuration Diagnostics (`GeminiService.php`, `app/controllers/admin/product_edit.php`, `views/admin/product_edit.php`)**:
  - Added `getGeminiConfigurationStatus()` to distinguish between missing API key and disabled `gemini_enabled` toggle, and updated `testGeminiConnection()` to warn explicitly when the toggle is off.
- **Live Model Discovery & Gemini 4 (`GeminiService.php`, `ajax/admin_ai_gemini.php`, `views/admin/settings_partials/_tab_seo_social.php`, `assets/js/admin-ai-settings.js`, `assets/css/admin-settings.css`, `tools/cloudflare-gemini-proxy.js`)**:
  - Added `listAvailableGeminiModels()` (`GET /v1beta/models`) with `action=list_models` endpoint and interactive model chip picker in Settings, plus `gemini-4-hydrogen`, `gemini-4-neon`, and `gemini-4-carbon` presets.
  - Updated Cloudflare Worker proxy `ALLOWED_PATH_PATTERN` to permit `GET /v1beta/models` alongside model `generateContent` endpoints.

---

## 1.46.0 — 2026-12-01

### Responsive WebP Media Pipeline, Self-Hosted Variable Vazirmatn Font & Gemini Vision Product SEO Assistant

- **Responsive WebP Variants & Media Lifecycle (`app/services/MediaService.php`, `admin/backfill_image_variants.php`, `app/core/functions.php`, `ProductService.php`, `GiftService.php`, `SettingService.php`, `.htaccess`)**:
  - Added deterministic responsive WebP variant generation (`{base}-w{width}.webp`) via PHP GD without altering original masters or requiring schema changes (`MEDIA_PRODUCT_WIDTHS` `[320, 480, 640, 960, 1280]` at quality `76`, `MEDIA_LOGO_WIDTHS` `[96, 192]` at quality `80`).
  - Wired automatic variant generation and `mediaDeleteWithVariants()` cleanup into `handleProductImageUpload()`, `renameUploadedImage()`, `saveBrandingLogo()`, `removeBrandingLogo()`, `saveHeroBannerImage()`, `removeHeroBannerImage()`, `ProductService`, and `GiftService`.
  - Updated storefront layout, controllers, and components (`header.php`, `footer.php`, `home.php`, `product.php`, `category.php`, `categories.php`, `product_card.php`, `search_workspace.php`, `cart_workspace.php`, `ajax/search_suggest.php`, `assets/js/client/product.js`) to emit `mediaBuildResponsiveAttrs()` (`srcset`, `sizes`, `width`/`height`, `decoding`) and LCP `<link rel="preload" imagesrcset imagesizes>` while keeping `og:image`, Schema.org JSON-LD, and sitemaps on high-resolution originals.
  - Added idempotent CLI & `super_admin` batch backfill script (`admin/backfill_image_variants.php`), wired `data-optimize-image` on `site_logo` and `hero_banner_image`, added the `Admin image optimizer guard` in `tools/verify.php` + `AGENTS.md`, added `mod_expires` 1-year caching rules in `.htaccess`, and updated `docs/architecture/theme-and-media.md` and `docs/registers/client-{front,back}.json`.
- **Self-Hosted Variable Vazirmatn Font (`assets/fonts/Vazirmatn-wght-v33.003.woff2`, `assets/fonts/OFL.txt`, `assets/css/{client,admin}-base.css`, `views/layout/header.php`, `views/admin/layout/header.php`, `views/admin/login.php`, `install.php`, `.htaccess`)**:
  - Self-hosted the official variable `Vazirmatn` WOFF2 font (`wght` `100 900`, SIL OFL 1.1) and replaced all `cdn.jsdelivr.net` font stylesheet links and preconnects with local `@font-face` (`font-display: swap`) and `<link rel="preload" as="font" type="font/woff2" crossorigin>`.
  - Added `font/woff2` / `font/woff` 1-year `Expires` and `Cache-Control: public, max-age=31536000, immutable` headers in `.htaccess`, and modernized `install.php` stylesheet references to `admin-tokens.css` / `admin-base.css`.
- **Gemini Vision AI Product SEO & GEO Assistant (`app/core/crypto.php`, `app/services/GeminiService.php`, `ajax/admin_ai_gemini.php`, `assets/js/admin-ai-settings.js`, `assets/js/admin-product-edit.js`, `tools/cloudflare-gemini-proxy.js`)**:
  - Extracted shared AES-256-GCM credential helpers (`encryptAppSecret()`, `decryptAppSecret()`) from `app/core/mailbox.php` into `app/core/crypto.php` to encrypt Gemini API keys at rest using `APP_SECRET`.
  - Built `GeminiService.php` supporting `x-goog-api-key` auth, custom Cloudflare Worker reverse proxy endpoints (`tools/cloudflare-gemini-proxy.js` for Iran shared-hosting access), live connectivity checks (`testGeminiConnection()`), and structured JSON-Schema SEO/GEO/taxonomy suggestions from product images (`suggestProductSeoFromImage()`).
  - Added Admin Settings UI (`views/admin/settings_partials/_tab_seo_social.php`, `app/controllers/admin/settings.php`, `SettingService.php`, `assets/css/admin-settings.css`) and Product Edit AI assistant panel + diff-approval `<dialog id="aiSuggestionModal">` (`views/admin/product_edit.php`, `app/controllers/admin/product_edit.php`, `assets/css/admin-products.css`).

---

## 1.45.0 — 2026-11-30

### Local Fast eNamad Trust Button, Storefront Home Polish & Search Discovery Hub

- **Local Fast eNamad Trust Button (`assets/img/enamad-badge.svg`, `views/site/components/enamad_badge.php`, `SettingService.php`, `032_v1.45.0_enamad_local_badge.sql`)**:
  - Replaced external `trustseal.enamad.ir/logo.aspx` image requests on storefront page loads with a local optimized SVG (`assets/img/enamad-badge.svg`) wrapped in a token-driven button component (`site_component('enamad_badge')`), preventing VPN/foreign-IP timeouts and layout shifts.
  - Preserved `referrerpolicy="origin"` with `rel="noopener nofollow"` (omitting `noreferrer` so browsers send the `Referer` origin required by `trustseal.enamad.ir` when opening the certificate in a new tab).
  - Added `enamad_mode` (`local_button` / `remote_embed`), `enamad_trust_url` (with automatic extraction from legacy `enamad_embed_code`), and per-placement visibility toggles (`enamad_show_footer`, `enamad_show_about`, `enamad_show_checkout`) in Admin Settings (`_tab_seo_social.php`), rendering the badge across [footer.php](views/layout/footer.php), [about.php](views/site/about.php), and [checkout.php](views/site/checkout.php).
- **Storefront Home & Navigation Shell (`views/site/home.php`, `assets/css/client-home.css`, `views/layout/header.php`, `assets/css/client-layout.css`, `assets/js/ab-client.js`)**:
  - Added dedicated `client-home.css` styling and updated `home.php` controller/view hero image selection, trust bar, and category/product sections alongside navigation shell and bottom dock refinements.
- **Search & Discovery Hub (`app/controllers/site/search.php`, `views/site/search.php`, `views/site/components/search_workspace.php`, `ajax/search_results.php`, `ajax/search_suggest.php`, `StorefrontService.php`, `assets/css/client-search.css`, `assets/js/client/search.js`)**:
  - Extracted faceted catalog search (`searchStorefrontCatalog()`, `getSearchHubDiscoveryData()`, `buildStorefrontSearchQueryClause()`, Persian/Arabic text normalization) with Zero-Query discovery, zero-result recovery, live HTML-over-the-Wire filtering, and `noindex, follow` on filtered search queries.
- **Tooling & Registers (`tools/build-deploy.sh`, `docs/registers/client-front.json`, `docs/registers/client-back.json`)**:
  - Added Linux/bash deployment packaging script (`tools/build-deploy.sh`) and registered `SiteEnamadBadge`, `SiteSearchWorkspace`, `ClientHomeCss`, `ClientSearchCss`, `SiteSearchScript`, `StorefrontSettings`, and search endpoints.

---

## 1.44.0 — 2026-11-28

### AB-Client-Kit Architecture Rollout, Progressive Cart & Legacy Storefront Debt Elimination

- **Core Client Runtime & Layered Token CSS (`assets/js/ab-client.js`, `assets/css/client-*.css`, `views/layout/`)**:
  - Replaced monolithic `main.js`, `storefront-hubs.js`, `style.css`, and `storefront-hubs.css` with isolated `ABClient` runtime (`bp`, `fmt`, `events`, `toast`, `api`, `clipboard`, WeakSet `behavior` mount) and `@layer` stylesheets (`client-tokens.css`, `client-base.css`, `client-layout.css`, `client-components.css`, `client-patterns.css`, `client-utilities.css`, `client-c2c.css`).
  - Bound `<meta name="theme-color">` and `:root` tokens dynamically via `activeThemeCssVars()`; moved `[hidden]` into `@layer utilities`; unified the mobile drawer & liquid dock breakpoint at `860px`; enforced `>= 44px` touch targets, `:focus-visible` keyboard rings, `100dvh`, and `visibility: hidden` for closed mobile navigation.
  - Fixed live search `highlight()` to split raw strings before escaping (preventing HTML entity splitting) and synced `#liquidDrop` positioning to `document.fonts.ready` with reduced-motion support.
- **Pure PHP Component Library & Full View Migration (`views/site/components/`, `views/site/*.php`)**:
  - Extracted 10 isolated Pure PHP components (`product_card`, `pagination`, `bottom_dock`, `breadcrumb`, `alert`, `empty_state`, `qty_stepper`, `order_summary`, `faq_accordion`, `cart_workspace`) and removed `views/site/partials/` and all legacy inline `<style>`/`<script>` debt across storefront views.
  - Migrated all `.btn*` and legacy `.form-*` classes (including Batch 5C informational pages `contact.php`, `about.php`, `privacy.php`, `terms.php`), added explicit image `width`/`height` + `fetchpriority="high"` + hero preloading (`controllers/site/home.php`), and wired dock search to `search:toggle`.
- **Page-Scoped Client JS Modules (`assets/js/client/`)**:
  - Extracted lazy modules `product.js` (with `price_override` old-price/discount badge sync and guarded `WeakMap` form feedback), `checkout.js`, `verify-phone.js` (WebOTP + Persian/Arabic digit normalization), and `card-to-card.js` (server receipt discard on remove, retryable cache-busted HEIC loader, 45s upload timeout).
- **Cart SSoT, Progressive Enhancement & Coupon/Stock Parity (`StorefrontService.php`, `cart.php`, `GiftService.php`, `csrf.php`, `ajax/*`)**:
  - Added `getStorefrontCartWorkspaceData()`, `isStorefrontAjaxRequest()`, and `respondCartMutation()` enabling HTML-over-the-Wire swaps with JS and full redirect/flash fallback without JS across cart, coupon, and post-order endpoints plus `ajax/cart_add.php` (with cumulative `cartGetItemQty()` stock check).
  - Enforced `verifyCsrf()` unconditionally on `ajax/shipping_estimate.php` with JSON 403 error responses on AJAX calls (`app/core/csrf.php`), selected `products.category_id` in `cartDetails*()`, rendered `free_shipping` coupons in `order_summary.php`, aligned `CouponService::validate()` arguments across Cart/Shipping Estimate/Checkout/Card-to-Card, and enforced/pruned `min_cart_total` on post-order add-ons.
- **Registers, Docs & Quality Gate (`docs/DESIGN.md`, `docs/registers/`, `.agents/skills/ab-socks-client-front/SKILL.md`, `tools/verify.php`)**:
  - Synced `docs/DESIGN.md` to modern-browser glass guardrails (`contain: layout paint style`, `prefers-reduced-motion`), registered all 22 storefront pages in `client-front.json` (v2.5.0), corrected `CardToCardReceiptService` and AJAX contracts in `client-back.json` (v1.3.0), updated `ab-socks-client-front/SKILL.md`, added `client_view_legacy_class` and full page-coverage checks to `tools/verify.php`, and cleared all client baseline debt.

---

## 1.43.0 — 2026-11-28

### Pure PHP Storefront Consolidation & AB-Client-Kit Phase 0 Foundation

- **Storefront Consolidation (`client_src/`, Landing Studio Removal, `AGENTS.md`)**:
  - Removed the experimental React `client_src/` build tree and Landing Studio admin/dist artifacts (`admin/landing.php`, `app/controllers/admin/landing.php`, `LandingService`, `LandingSchemaService`, `ajax/landing_studio.php`, `ajax/cart_pack_add.php`, `assets/dist/landing/`).
  - Consolidated `app/controllers/site/home.php`, `app/services/StorefrontService.php`, and `views/site/home.php` cleanly on the Pure PHP architecture with zero Node/Vite production dependencies.
- **Component Engine (`app/core/functions.php`)**:
  - Added `site_component()` and `render_site_component()` targeting `views/site/components/` with isolated closure scope and `EXTR_SKIP`, keeping storefront components completely separated from admin `component()`.
- **Registers & Quality Gate Expansion (`docs/registers/`, `tools/verify.php`, `tools/verify-baseline.json`)**:
  - Upgraded `docs/registers/client-front.json` (v2.1.0) with breakpoint tokens, `type` metadata, and `behaviors` schema; upgraded `docs/registers/client-back.json` (v1.2.0) with storefront `ajax` endpoint contracts.
  - Added Section 7 guards (`site_component_registry`, `client_bp_sync`, `client_isolation_guard`, `client_css_*` zero-debt ratchet, `client_inline_style` ratchet covering 20 client view templates) and Section 9 validation for `ajax` and `behaviors` paths.
  - Updated `.agents/skills/ab-socks-client-front/SKILL.md` to reflect modern-browser target baseline.
- **AJAX Flash Leak Fix (`ajax/cart_remove.php`)**:
  - Moved `setFlash()` below the AJAX JSON response branch so asynchronous removals do not persist a stale flash banner until the next full page load.

---

## 1.42.0 — 2026-11-14

### AB-Client-Kit Architecture, Fast Registries & Universal Write-Gate Protocol

- **Client Source Standardization (`client_src/`, `vite.config.ts`, `.gitignore`)**:
  - Reorganized client React codebase from temporary `landing_src/NEW_LandingPage` into canonical root directory `client_src/`.
  - Configured Vite build pipeline to compile bundles (`landing.bundle.js` and `landing.bundle.css`) directly into `assets/dist/landing/`.
  - Established dedicated TypeScript scaffolding for all customer storefront pages in `client_src/src/pages/`: `home/`, `product/`, `category/`, `cart/`, `checkout/`, `track/`, and `tag/`.
- **Fast Machine-Readable Dual Registers (`docs/registers/`)**:
  - `docs/registers/client-front.json`: Cataloged all existing React components, primitives (`Modal`, `Marquee`, `SectionHeading`, `Reveal`), Glassmorphism props, and page routes as a Single Source of Truth.
  - `docs/registers/client-back.json`: Cataloged customer-facing PHP services and functions (`StorefrontService`, `cart.php`, `CustomerAuth`, `CardToCardReceiptService`) with signatures, parameters, and return types to eliminate context waste and code reading overhead for agents.
- **Universal Write-Gate Protocol & Front/Back RFC Tickets (`AGENTS.md`, `.agents/skills/`)**:
  - Enacted Rule 14 in `AGENTS.md` mandating fast registry lookups before writing any storefront code.
  - Established strict Stop & Emit RFC Ticket protocol: agents needing un-registered components or functions must pause immediately and submit structured specifications (Front RFC Ticket for components, Back RFC Ticket for services) rather than hacking inline styles or casual logic.
  - Created specialized agent skills `.agents/skills/ab-socks-client-front` and `.agents/skills/ab-socks-client-back`.
- **Automated Quality Gate Section 9 (`tools/verify.php`)**:
  - Implemented automated architectural verification in `verify.php` ensuring `client-front.json` and `client-back.json` are valid JSON, and every referenced component, primitive, page, and service file exists on disk without ghost references.

---

## 1.41.0 — 2026-11-07

### Master SEO, AI Discovery (GEO) & Product Catalog Infrastructure Expansion

- **English Slug Architecture & Domain Taxonomy Helper (`ab-kit.js`, `SeoService.php`, `ProductService.php`, `admin-product-edit.js`, `admin-categories.js`)**:
  - Implemented client-side real-time `input` and `paste` character filtering enforcing strictly `[a-z0-9-]`, instantly converting uppercase to lowercase and stripping invalid characters.
  - Ported sock domain dictionary (`seoGetDomainDictionary()`) into `SeoService.php` to enable intelligent server-side slug generation even when slug input is left blank.
  - Protected against pure-numeric slugs (e.g. `20`) by automatically prefixing domain descriptor (`socks-20`).
  - Added strict duplicate slug prevention halting product and category saves with validation errors instead of silent hash appending.
  - Added 1-click intelligent slug suggestion button (`.ab-slug-suggest-btn`) in product edit and categories workstations with real-time SERP preview synchronization.
- **Unified Storefront Routing & 301 Redirection (`index.php`, `views/admin/`)**:
  - Corrected legacy `/product.php?slug=` and `/category.php?slug=` links across admin workstations to canonical `/product/{slug}` and `/category/{slug}`.
  - Added early 301 backward-compatibility redirects in `index.php` for `product.php` and `category.php` to eliminate 404 errors from legacy bookmarks or external crawlers.
- **Product Entity Enrichment for Google Merchant Center & Schema.org (`database/migrations/031_v1.41.0_product_entity_enrichment.sql`, `database/schema.sql`, `views/admin/product_edit.php`)**:
  - Enriched `products` table schema with dedicated columns: `barcode` (GTIN/EAN-13/UPC), `mpn` (Manufacturer Part Number), `brand_name` (custom workshop/label), `gender` (`unisex`, `men`, `women`, `kids`), `pattern` (`solid`, `striped`, `graphic`, `novelty`, `geometric`, `floral`, `plaid`), and `cuff_height` (`crew`, `ankle`, `no-show`, `knee-high`, `quarter`, `tights`), indexed via `idx_product_entities`.
  - Added "اطلاعات تجاری و طبقه‌بندی هوشمند (Google Merchant & Schema)" card in product edit workstation.
  - Enhanced `seoBuildProductJsonLd()` in `SeoService.php` to inject `gtin13`, `mpn`, custom `brand`, `audience` (suggestedGender), `pattern`, and physical dimensions into JSON-LD payload.
- **Advanced Technical On-Page SEO, FAQ Rich Snippets & CWV LCP Preloading (`views/layout/header.php`, `views/site/product.php`, `app/controllers/site/product.php`)**:
  - Implemented `seoBuildImageAttributes()` in `SeoService.php` generating descriptive, keyword-optimized `alt` and `title` tags combining Persian name, English slug, and sequential index for all gallery images.
  - Implemented `seoBuildProductFaqJsonLd()` generating factual, product-grounded FAQ schemas (washing care, elastic/cuff durability, fabric shrinkage/pilling resistance, and shoe size fit) and rendered an accessible `<details>` accordion on product pages.
  - Added `<link rel="preload" as="image" ... type="image/webp" fetchpriority="high">` in `header.php` for hero product images, eliminating Largest Contentful Paint delays.
  - Standardized Open Graph image dimension tags (1200x630).
- **LLM/GEO Caching, AI Agent Protocol & CLI Migration Runner (`app/controllers/site/llms.php`, `.well-known/ai-plugin.json`, `.well-known/openapi.yaml`, `robots.php`, `tools/migrate.php`)**:
  - Added Conditional GET support with strong ETag computation and `HTTP 304 Not Modified` fast-exit in `/llms.txt` and `/llms-full.txt` alongside `Cache-Control` headers to protect shared hosting bandwidth against aggressive AI bot polling.
  - Deployed standard AI agent manifest (`.well-known/ai-plugin.json`) and OpenAPI 3.0 specification (`.well-known/openapi.yaml`) for autonomous AI catalog queries.
  - Introduced `tools/migrate.php` CLI migration runner for safe, idempotent schema updates with `schema_migrations` tracking.

## 1.40.1 — 2026-11-07

### Dynamic Technical Product Specification Presets & Taxonomy (`product_spec_presets`)

- **Database-Driven Attribute Taxonomy (`database/migrations/030_v1.40.1_product_spec_presets.sql`, `database/schema.sql`)**:
  - Replaced static view hardcoding with a dedicated relational preset table `product_spec_presets` for managing technical sock specifications (cuff heights, fiber compositions, seasons/thickness, usage/style, toe seam construction, wash care instructions).
  - Seeded initial dictionary covering comprehensive industry taxonomy: 8 cuff heights, 6 fiber compositions, 4 seasonality grades, 6 usage types, 3 toe seam types, and 3 wash care instructions.
- **Service Layer & Process Caching (`app/services/ProductService.php`)**:
  - Implemented `getProductSpecPresets(?string $specKey = null)` with in-memory static process caching and fallback defaults ensuring high performance and zero chance of fatal errors on unmigrated databases.
- **Admin Product Workstation Integration (`app/controllers/admin/product_edit.php`, `views/admin/product_edit.php`)**:
  - Replaced hardcoded chip HTML in the AI Grounding card with dynamic database-driven loops.
  - Connected 1-click quick-fill buttons via declarative `data-ab-quick-chip` allowing effortless administration and future storefront faceted filtering.

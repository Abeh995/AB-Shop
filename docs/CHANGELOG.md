# Changelog

All notable changes to the AB-Socks project.
This project adheres to [Semantic Versioning](https://semver.org/).

> **Looking for older releases?** Releases prior to v1.46.3 are archived in [CHANGELOG-ARCHIVE.md](./CHANGELOG-ARCHIVE.md).

---

## 1.59.0 — 2026-12-28

### Bulk Discount Pricing (`discount_price`) & Bulk Brand Normalization (`brand_name`)

- **Schema (`043_v1.59.0_pricing_discount_history.sql`, `database/schema.sql`)**:
  - Extended `bulk_price_operations.field_changed` and `price_history.field_changed` ENUMs with `discount_price`, added `clear_discount` to `method`, and allowed `NULL` on `price_history.new_value` and `change_amount`.
- **Pricing (`app/services/PricingService.php`, `app/controllers/admin/pricing.php`, `views/admin/pricing_partials/`, `assets/js/admin-pricing.js`, `assets/css/admin-pricing.css`)**:
  - Added `discount_price` target in bulk pricing with percentage-off, fixed-amount-off, direct value, and clear-discount (`NULL`) modes, strict `0 <= discount_price <= price` validation, negative-margin guard, full `price_history` audit trail, and Undo rollback (including restoring `NULL`).
  - Added live Before → After matrix preview, discount status filter (`has_discount` / `no_discount`), and history badge support.
- **Products (`app/services/ProductService.php`, `app/controllers/admin/products.php`, `views/admin/products_partials/_bulk_bar.php`, `assets/js/admin-products.js`, `assets/css/admin-products.css`)**:
  - Added `bulkUpdateProductsBrand()` and bulk brand assignment/normalization input with existing brand datalist in the products bulk action bar.

---

## 1.58.6 — 2026-12-27

### Defensive Guards for Optional Tables & `X-CSRF-Token` Header Support

- **CSRF (`app/core/csrf.php`)**: Accept `X-CSRF-Token` HTTP header fallback alongside `$_POST['csrf_token']` for AJAX/fetch requests.
- **Cart (`app/core/cart.php`)**: Wrap `cart_boxes` queries in `try/catch (Throwable $e)` with `error_log()` so cart operations remain safe if migrations are pending.
- **Stock Notifications (`app/services/StockNotificationService.php`)**: Wrap queue queries in `try/catch (Throwable $e)` returning safe empty fallbacks.

---

## 1.58.5 — 2026-12-27

### Hotfix: Restore RGBA Transparency with Batched WebP Thumbnails & Clean Obsolete `-w*.jpg`

- **Media Service (`app/services/MediaService.php`, `app/services/MediaLibraryService.php`)**:
  - Removed `-w320.jpg` generation (JPEG strips alpha channel, creating solid white squares behind transparent sock images inside colored Product Background Studio cards).
  - Updated `mediaResolveStaticThumb()` and `mediaResolveThumbInfo()` to prefer RGBA `-w320.webp` variants with full `uploads/`-relative `batch_key` (e.g. `products/...-w320.webp`), activating `/img-batch.php` batched loading across both storefront (`image-batch.js`) and admin (`ABMediaImgQueue`) while keeping ~6–10 KB payloads and 100% transparency.
- **Cleanup (`admin/backfill_image_variants.php`)**:
  - Added safe `cleanupObsoleteStaticJpgThumbs()` removing generated `-w\d+.jpg` files only when a sibling original source file exists, freeing disk space on live hosting with a single run.

---

## 1.58.4 — 2026-12-27

### Admin Panel Image Delivery Optimization: Static Micro-Thumbnails, Batched Queue & Lazy Receipts

- **Admin Services (`app/services/MediaLibraryService.php`, `app/services/OrderService.php`, `app/services/AccountingService.php`, `app/services/TagService.php`)**:
  - Updated `mediaResolveThumbInfo()` to prefer static `-w320.jpg` (zero PHP-FPM) and expose `batch_key` + `is_static` for `/img-batch.php` fallback on WebP variants.
  - Switched `OrderService` item `thumb_url` (preserving full `images[]` for gallery lightbox), `AccountingService` report `image_url` (3 read-only queries), and `TagService` `image_url` (replacing nonexistent `160` variant) to `mediaResolveStaticThumbUrl(..., 320)`.
- **Admin Batched Image Queue (`assets/js/admin-media-picker.js`, `assets/js/admin-media.js`, `views/admin/media_partials/_grid.php`)**:
  - Added `/img-batch.php` 12-item batching with in-memory `Map` cache and single-item fallback directly inside `window.ABMediaImgQueue` (preserving strict Admin/Client isolation).
- **Admin Views (`views/admin/product_edit.php`, `views/admin/products.php`, `views/admin/gift_item_edit.php`, `views/admin/product_backgrounds.php`, `views/admin/card_to_card_payments.php`, `products_partials/*`, `pricing_partials/_matrix.php`, `gift_items*`, `categories*`)**:
  - Eliminated raw `UPLOAD_URL` full-resolution thumbnail loads and switched `mediaResolveVariantUrl(..., 320)` to `mediaResolveStaticThumbUrl(..., 320)` across all admin tables, grids, drawers, and studios.
  - Replaced eager `<img src="/admin/order_receipt.php?id=...">` tags on `card_to_card_payments.php` rows with a lightweight **مشاهده فیش** button so receipts load strictly on demand inside the inspect modal.

---

## 1.58.3 — 2026-12-27

### Storefront Image Delivery Optimization: Static Micro-Thumbnails, Batched Proxy & Box Builder Pagination

- **Static JPEG Micro-Thumbnails (`app/services/MediaService.php`, `admin/backfill_image_variants.php`)**:
  - Generated `-w320.jpg` (quality 76, white matte for alpha) alongside WebP variants so Nginx/Apache serve small thumbnails directly with zero PHP-FPM (`/img.php`) worker consumption.
  - Added `mediaStaticThumbFilename()`, `mediaResolveStaticThumb()`, and `mediaResolveStaticThumbUrl()` preferring `-w320.jpg`, then `-w320.webp` (batchable), then original fallback, plus cleanup of `-w*.jpg` in `mediaDeleteWithVariants()`.
  - Added `box_templates` to `admin/backfill_image_variants.php` so legacy uploads (including oversized 1600×1600 site logos and missing product variants) receive `-w320.jpg` / `-w320.webp`.
- **Batched Thumbnail Endpoint (`img-batch.php`, `tools/build-deploy.ps1`, `tools/build-deploy.sh`)**:
  - Added zero-DB, session-lock-free `/img-batch.php` returning up to 24 small thumbnails (≤ 85 KB each, ≤ 1.2 MB total raw) as base64 data URIs in a single cached JSON response with strict `/uploads/` realpath containment, `ETag`/`304`, and `Cache-Control: public, max-age=86400, immutable`.
  - Added `img-batch.php` to production deploy allowlists (`build-deploy.ps1` and `build-deploy.sh`).
- **Storefront Batch Loader & Box Builder (`assets/js/client/image-batch.js`, `views/layout/footer.php`, `app/services/BoxService.php`, `views/site/box_builder.php`, `assets/js/client/box-builder.js`, `assets/css/client-box-builder.css`, `views/site/components/product_card.php`, `views/site/partials/home_box_showcase.php`, `views/site/product.php`)**:
  - Registered PJAX-safe `image-batch` behavior (`ABClient.behavior.register`) using `IntersectionObserver`, 12-item batches, in-memory cache (`Map`), and 2-concurrent fallback queue.
  - Fixed Box Builder serving full 1280×1280 originals (up to 534 KB each / ~15.6 MB projected across 61 socks) by switching to `mediaResolveStaticThumb(..., 320)`, progressive **16-card** pagination with **Load More**, and cached batch URIs inside tray slots.
  - Switched `product_card.php` (non-eager cards), `home_box_showcase.php`, and `product.php` in-stock alternatives from raw `UPLOAD_URL` / WebP bursts to static/batched thumbnails.
  - Registered `image-batch` and new `MediaService` helpers in `docs/registers/client-front.json` and `docs/registers/client-back.json`.

---

## 1.58.2 — 2026-12-27

### Media Library Performance: Thumbnails, Concurrency Queue & Load More Pagination

- **Lightweight Thumbnails & Batch Generator (`app/services/MediaLibraryService.php`, `ajax/admin_media.php`, `docs/registers/admin-back.json`)**:
  - Added `mediaResolveThumbInfo()` (prefers `-w320.webp` / `-w160.webp` / `-w480.webp`, skips `.svg` and `.ico`, falls back to full `url`) and exposed `thumb_url`, `has_thumb`, and `missing_thumbs_count` in `getMediaLibraryData()`.
  - Auto-generates responsive `-w320.webp` / `-w640.webp` variants on new uploads and Studio saves, and added `generateMissingMediaThumbsBatch()` + `POST action=generate_thumbs_batch` for legacy files on shared hosting without SSH.
- **Shared Image Concurrency Queue & Load More (`assets/js/admin-media-picker.js`, `assets/js/admin-media.js`, `app/controllers/admin/media.php`, `views/admin/media.php`, `views/admin/media_partials/_grid.php`, `assets/css/admin-media.css`)**:
  - Added reusable `window.ABMediaImgQueue` (max 4 concurrent loads on mobile `< 768px`, max 6 on desktop) with `IntersectionObserver` (`rootMargin: 200px`), single retry after 600ms, and accessible error fallback with keyboard-operable retry button.
  - Replaced eager 36–48 full-resolution `1280×1280` bursts with responsive **Load More** pagination (`24` desktop / `12` mobile on `media.php`, `18` desktop / `12` mobile in `#abMediaPickerModal`), locked `perPage` sequencing, and `data-asset-id` deduplication while preserving selections.
  - Added conditional `#abMediaGenThumbsBtn` header action when legacy images lack thumbnails and token-based loading/error CSS states (zero raw `#hex`).

---

## 1.58.1 — 2026-12-26

### Hotfix: Nested-Path Usage Detection & Picker Thumbnail Sizing

- **Usage Map & Orphan Counter (`app/services/MediaLibraryService.php`)**: Fixed `mediaNormalizeDbRef()` to prepend the owning folder (`products/` or `branding/`) when a DB reference is a nested relative subpath (e.g. `leroy/garfield-orange-crew-socks/...webp`), restoring accurate product usage tracking and orphan counts after physical reorganization.
- **Gallery Picker Modal (`assets/css/admin-media.css`)**: Added `grid-auto-rows: max-content` on `.ab-picker__grid`, `align-self: start` on `.ab-picker__card`, and `flex: 0 0 auto; min-height: 120px` on `.ab-picker__thumb` to prevent thumbnail cards from collapsing vertically (~15px) when scrolling 48+ items.

---

## 1.58.0 — 2026-12-26

### Media Library v2 Redesign, Brand/Product Folders, 30-Day Trash Bin & Picker Reference Mode

- **Database & Security (`database/migrations/042_v1.58.0_media_library_folders_trash.sql`, `database/schema.sql`, `uploads/.trash/.htaccess`)**:
  - Added `brand_slug`, `product_id`, `product_slug`, `deleted_at`, `trash_path`, and `original_relative_path` columns and indexes (`idx_media_brand`, `idx_media_product`, `idx_media_deleted`) to `media_assets`.
  - Blocked direct web access to `uploads/.trash/` using minimal `Options -Indexes` + `Require all denied` compatible with shared-hosting DirectAdmin Apache rules.
- **Core ABKit Fixes (`views/admin/layout/header.php`, `assets/js/ab-kit.js`)**:
  - Added `<meta name="csrf-token">` in admin `<head>` to eliminate HTTP 403 CSRF failures on AJAX actions in `media.php` and Image Studio.
  - Upgraded `AB.api.post()` to parse JSON error responses and attach `err.status`, `err.code`, and `err.data` so callers distinguish `409 in_use` from `403`, `422`, and `500`.
- **Backend Services & Hardening (`app/services/MediaLibraryService.php`, `app/services/GeminiService.php`, `ajax/admin_media.php`)**:
  - Implemented physical brand/product folder helpers (`mediaBuildProductUploadDir`, `mediaBuildSmartFilename` using `{brand}-{color}-{type}-{desc}-{index}.webp`), recursive disk sync, folder tree counts, and cross-folder-safe DB reference matching/rollback.
  - Implemented 30-day Trash Bin soft-delete lifecycle (`moveMediaAssetToTrash`, `bulkMoveMediaToTrash`, `restoreMediaAssetFromTrash`, `permanentlyDeleteMediaAsset`, `emptyMediaTrash` with lazy purge) and safe rename + Dry-Run/Batch Reorganizer tool (`renameMediaAssetSafely`, `previewMediaReorganization`, `runMediaReorganizationBatch`) registering 301 redirects in `seo_redirects`.
  - Hardened upload validation (`MAX_UPLOAD_SIZE`, `finfo_file()`, raw SVG rejection, non-GD MIME verification) and `GeminiService` (`normalizeGeminiInlineImage`, 45s timeout, SVG rejection, markdown fence stripping, safety `finishReason` reporting).
  - Removed raw SQL from `ajax/admin_media.php` (`ai_alt`) and added `folder_tree`, `bulk_trash`, `trash_list`, `trash_preview`, `restore`, `permanent_delete`, `empty_trash`, `rename`, `reorganize_preview`, and `reorganize_batch`.
- **Product Picker Direct Reference & Multi-Select (`assets/js/admin-media-picker.js`, `views/admin/product_edit.php`, `assets/js/admin-product-edit.js`, `app/services/ProductService.php`)**:
  - Replaced duplicate Blob re-uploads with direct `relative_path` references (`existing_image_path`, `existing_gallery_paths[]`), added multi-select gallery picking, brand filter tabs, and routed new product uploads into `uploads/products/{brand}/{slug}/`.
- **Dual-Viewport UI Redesign, Studio Fixes & Registers (`views/admin/media.php`, `views/admin/media_partials/*`, `assets/css/admin-media.css`, `assets/js/admin-media.js`, `assets/js/admin-media-studio.js`, `docs/registers/admin-*.json`)**:
  - Built 3-column desktop workspace (folder tree, grid, sticky inspector) and mobile horizontal brand chips + bottom-sheet inspector; added bulk delete (`انتقال به سطل زباله`), Select All, safe rename, Reorganizer modal, `'pink'` color swatch, and full ABKit confirmation dialogs replacing native `confirm()`.
  - Fixed RTL centering on `.ab-media-bulkbar` and compare slider, Studio `220×200` initial canvas collapse, aspect-ratio refit, double-click guards, desktop stretched header buttons, horizontal filter toolbars, mobile orphan 5th KPI card, unlayered `.aio-dropzone` cascade override, and explicit `ok: false` error states.
  - Loaded `admin-media.css` on picker host pages (`product_edit.php`, `categories.php`, `gift_items.php`, `gift_item_edit.php`, `appearance.php`) with dedicated `.ab-picker-modal` desktop/mobile layout, zero raw `#hex` colors, and updated `admin-front.json` / `admin-back.json`.

---

## 1.57.0 — 2026-12-26

### Interactive Box Builder & Smart Free Shipping System (Storefront & Admin)

- **Database & Core Services (`database/migrations/041_v1.57.0_box_builder.sql`, `database/schema.sql`, `app/services/BoxService.php`, `app/core/cart.php`, `app/services/ShippingService.php`, `app/services/OrderService.php`)**:
  - Added `box_templates`, `box_template_slots`, `cart_boxes`, `order_boxes`, and `order_items.order_box_id` / `box_slot_index` with a seeded 4-slot default template (`custom-4`).
  - Implemented `BoxService.php` supporting sum/discount and fixed-price box modes, per-slot rules (`any|category|tag|product`, `is_locked`, `allow_repeats`), optional gift wrap/note, proportional per-slot price allocation, and admin KPIs.
  - Extended `cart.php` (`cartAddBox`, `cartUpdateBoxQty`, `cartRemoveBox`, login merge), `ShippingService.php` (free shipping triggered by box presence, `box_free_shipping_min_items`, or subtotal threshold + `getFreeShippingProgress()`), and `OrderService.php` (transactional `order_boxes` + `order_items` cost snapshotting and atomic `UPDATE ... WHERE stock >= ?` stock locking).
- **Admin Box Builder Workstation (`admin/boxes.php`, `app/controllers/admin/boxes.php`, `views/admin/boxes.php`, `assets/css/admin-boxes.css`, `assets/js/admin-boxes.js`)**:
  - Built AB-Kit v2 management workstation for box templates, dynamic per-slot rule configuration, and global free-shipping threshold/bar settings.
- **Dual-Viewport Storefront Box Studio & Live Free Shipping Bar (`/box-builder`, `views/site/box_builder.php`, `assets/css/client-box-builder.css`, `assets/js/client/box-builder.js`, `ajax/box_*.php`)**:
  - **Desktop (`>= 860px`)**: Split-screen studio with a sticky 3D-perspective box tray, stitched slot compartments, 4/4 free-shipping seal, and filterable product shelf with inline variant pills.
  - **Mobile (`< 860px` / `390px`)**: 2-column touch shelf paired with a sticky glassmorphic bottom box dock and `<dialog>` bottom sheet summary.
  - Added sitewide and product-page live free-shipping progress bar (`views/site/partials/free_shipping_bar.php`), homepage box showcase (`views/site/partials/home_box_showcase.php`), and grouped box cards across cart, checkout, customer order detail, and admin order detail.

---

## 1.56.0 — 2026-12-25

### Central Media Library, Dual-Viewport Inspector & AI Image Studio (`admin/media.php`)

- **Database & Media Indexing (`database/migrations/040_v1.56.0_media_library.sql`, `database/schema.sql`, `app/services/MediaLibraryService.php`)**:
  - Added `media_assets` table and `gemini_image_model` setting.
  - Implemented `MediaLibraryService.php` with disk synchronization (`uploads/products/`, `uploads/branding/`, excluding private financial receipts), dominant color extraction, alpha transparency detection, cross-entity usage tracking (`products`, `product_images`, `categories`, `gift_items`, `product_backgrounds`, `settings`), safe deletion, in-place replacement, and bulk `ZIP` export.
- **Dual-Viewport Media Library & Reusable Picker (`views/admin/media.php`, `assets/css/admin-media.css`, `assets/js/admin-media.js`, `assets/js/admin-media-picker.js`)**:
  - **Desktop (`>= 960px`)**: Split-view workspace with KPI strip, color spectrum pills, drag-and-drop upload grid, and sticky Inspector drawer with live product background preview and SEO Alt editor.
  - **Mobile (`< 960px` / `390px`)**: 2-column touch grid, horizontally scrollable filter pills, and swipe-friendly Bottom Sheet Inspector.
  - Wired reusable `[data-ab-media-picker]` modal into product, category, hero banner, and gift item forms.
- **Image Studio Editor & Gemini AI Background Removal (`assets/js/admin-media-studio.js`, `app/services/GeminiService.php`, `ajax/admin_media.php`)**:
  - Built Canvas 2D studio supporting degree-by-degree rotation, flip, color adjustments, aspect ratios (`1:1`, `4:5`, `3:4`, `16:9`, `9:16`, `free`), and **Infinite Transparent Out-Padding** (zoom-out below frame bounds pads outer pixels with RGBA transparency).
  - Integrated `geminiEditMediaImage()` and `geminiGenerateMediaAltText()` with live elapsed status bar, client-side edge-connected white-matte RGBA extraction, Before/After split slider, interactive refine prompt, and dual save (`new` vs `replace`).

---

## 1.55.2 — 2026-12-25

### Admin Gift Items & Cart Add-ons ABKit v2 Dual-Viewport Redesign (`admin/gift_items.php`)

- **ABKit v2 Migration & Token Discipline (`views/admin/gift_items.php`, `assets/css/admin-gift-items.css`, `docs/registers/admin-front.json`)**:
  - Migrated `gift_items` from `legacy` to `v2` using `.ab-page`, `component('page_header', ...)`, `component('kpi_card', ...)`, `component('empty_state', ...)`, and native `<dialog class="ab-modal">` / `<dialog class="ab-drawer">` overlays.
  - Rewrote `assets/css/admin-gift-items.css` with `@layer pages`, CSS Container Queries (`gift-page`, `gift-drawer`), and `admin-tokens.css` variables (zero `:root`, zero raw hex).
- **Desktop & Mobile Dual-Viewport UX (`views/admin/gift_items_partials/*`, `assets/js/admin-gift-items.js`)**:
  - **Desktop (`>= 900px`)**: Full-width 8-column matrix table with bulk selection bar, drag-and-drop reordering, inline quick-stock stepper popover, and a 2-column Slide-Over Studio Drawer (`#giftStudioDrawer`) pairing the form with a live margin gauge and 3-state customer cart simulator (`normal`, `threshold`, `out`).
  - **Mobile (`< 900px` / `390px`)**: `2×2` Bento KPI grid, horizontally scrollable filter chips, dedicated touch item cards (`.gift-mobile-list`) with `>= 44px` `▲`/`▼` reorder buttons, and a full-screen tabbed Studio Drawer.
- **GiftService Enhancements (`app/services/GiftService.php`, `app/controllers/admin/gift_items.php`, `docs/registers/admin-back.json`)**:
  - Added `duplicateGiftItem()` (inactive draft with zero stock) and transactional `bulkUpdateGiftItems()` (`activate`, `deactivate`, `delete` with shared-image safety).

---

## 1.55.1 — 2026-12-25

### Admin Coupons & Promotions Dual-Viewport UI/UX Redesign (`admin/coupons.php`)

- **Dual-Viewport Architecture (`assets/css/admin-coupons.css`, `views/admin/coupons_partials/_table.php`)**:
  - Built container-query driven dual layout (`@container coupons-page`): high-density table on Desktop (`>= 56rem`) and dedicated full-detail Coupon Ticket Cards on Mobile (`< 56rem`) with zero hidden fields and `>= 44px` touch action bars.
  - Added compact `2×2` Bento KPI grid on mobile with clickable quick-filter/sort cards (`_kpis.php`), horizontal scrollable status chip rail, removed duplicate add button, and added `type` & `sort` controls (`_toolbar.php`).
- **Interactive Modal, Live Preview & ROI Drawer (`_modal.php`, `_drawer_stats.php`, `assets/js/admin-coupons.js`)**:
  - Grouped coupon form into 3 logical sections with a real-time Live Coupon Ticket Preview (`#couponLivePreview`) and fixed missing modal/drawer close icons.
  - Added instant client-side Edit hydration (no page reload), instant AJAX status toggle (`app/controllers/admin/coupons.php`), copy-code checkmark feedback, mobile `.admin-subnav-strip` auto-scroll, and Discount-to-Revenue ROI ratio bar in the analytics drawer.
  - Extended `CouponService::getAllFiltered()` with read-only `type` filter (`percent`, `fixed`, `free_shipping`) and registered `admin-coupons.css` in `views/admin/layout/header.php` and `docs/registers/admin-front.json`.

---

## 1.55.0 — 2026-12-25

### Admin Bulk Pricing Workstation ABKit v2 Dual-Viewport Redesign (`admin/pricing.php`)

- **ABKit v2 Migration & Partials (`views/admin/pricing.php`, `views/admin/pricing_partials/*`, `docs/registers/admin-front.json`)**:
  - Migrated `pricing` from `legacy` to `ABKit v2` with `page_header`, `nav_tabs` (`عملیات قیمت‌گذاری` / `تاریخچه عملیات‌ها`), `kpi_grid`, native `<dialog class="ab-modal">` modals, and decomposed partials (`_kpis.php`, `_toolbar.php`, `_matrix.php`, `_formula_rail.php`, `_history_tab.php`, `_modals.php`).
  - Rewrote `assets/css/admin-pricing.css` using `admin-tokens.css` variables (zero `:root`, zero raw hex, `@container (width < 64rem)`).
- **Desktop & Mobile Dual-Viewport UX (`assets/js/admin-pricing.js`)**:
  - **Desktop (`>= 64rem`)**: Compact sticky formula rail fitting within `900px` viewport height, balanced `2×3` preset chips, clean `٪` input suffix, instant client-side filtering/sorting (category, brand, cost status, stock, sort), and inline per-item manual override (`دستی` badge + reset).
  - **Mobile (`< 64rem`)**: Touch-friendly product price cards (`pricing-m-card`) with zero horizontal overflow, floating action dock (`pricing-mobile-dock`) positioned above `admin-bottom-nav`, and slide-up formula Bottom-Sheet (`pricing-formula-sheet`).
- **PricingService Enhancements (`app/services/PricingService.php`, `app/controllers/admin/pricing.php`, `docs/registers/admin-back.json`)**:
  - Extended `getBulkPricingCandidates()` with `variant_count`, `total_stock`, and `margin_pct`.
  - Extended `applyBulkPriceChange()` to accept per-item `$overrides` with negative-margin safety guards.
  - Added `undoBulkPriceOperation()` to safely roll back bulk pricing operations by recording new `price_history` restoration entries.

---

## 1.54.0 — 2026-12-24

### Admin Tags & Spec Presets Dual-Viewport Workstation (`admin/tags.php`)

- **2-Tab Segmented Workstation (`views/admin/tags.php`, `views/admin/tags_partials/*`, `app/controllers/admin/tags.php`)**:
  - Split `admin/tags.php` into `?tab=tags` (Catalog Tags) and `?tab=specs` (Technical Spec Presets) with a compact above-the-fold KPI strip on both Desktop (`1440px`) and Mobile (`390px`).
  - Added **Inline Quick-Add** with live slug auto-generation and SEO URL preview (`/tag/...`), **Desktop Split-View Inspector** with lazy AJAX connected products preview and one-click URL copy, and **Mobile Full-Info Cards** (no hidden columns) with full-screen slide-in detail view.
  - Added **Bulk Actions** floating bar supporting transactional **Bulk Delete** and **Tag Merge** (`TagService::mergeTags()`).
- **Spec Presets Studio (`app/services/SpecPresetService.php`, `ajax/admin_tags.php`)**:
  - Added full CRUD, active/inactive toggle, group filter pills, inline quick-add, and in-place sorting for `product_spec_presets`.
- **ABKit & Register Updates (`assets/css/admin-components.css`, `assets/css/admin-tags.css`, `assets/js/admin-tags.js`, `docs/registers/admin-*.json`)**:
  - Fixed mobile `dialog.ab-modal--sm/--lg/--xl` specificity override in `admin-components.css` so bottom-sheet modals span `100%` width on `< 40rem` viewports.
  - Registered `SpecPresetService`, `ajax/admin_tags.php`, `admin-tags.css`, and `tags_partials` in `admin-front.json` and `admin-back.json`.

---

## 1.53.1 — 2026-12-24

### Admin Categories ABKit v2 Dual-Viewport UI/UX Redesign

- **ABKit v2 Migration & Partials (`views/admin/categories.php`, `views/admin/categories_partials/*`, `docs/registers/admin-front.json`)**:
  - Migrated `categories` from `legacy` split-view monolith to `.ab-page` with `page_header`, `kpi_grid`, and decomposed partials (`_kpis.php`, `_tree_workspace.php`, `_editor_drawer.php`).
  - Replaced the 1800px sticky form column with a 2-tab Slide-Over Drawer (`اطلاعات پایه و تصویر` / `سئو و راهنمای خرید`) featuring live Storefront Card and Google SERP previews, and fixed the double `+ +` submit icon and hardcoded `ab-socks.ir` slug preview domain.
- **Desktop Tree & Mobile Touch Cards (`assets/css/admin-categories.css`, `assets/js/admin-categories.js`, `assets/css/admin-shell.css`)**:
  - Added full-width desktop tree table with expand/collapse branches, quick `+ زیردسته` action, clickable KPI filters, and inline AJAX sort-order stepper.
  - Added dedicated mobile touch cards (`<= 768px`) with `44px+` tap targets, non-clipping KPI subtitles, single-line mobile SEO counters, and a trailing scroll-fade cue on `.admin-subnav-container`.
  - Removed custom `:root` block from `admin-categories.css` in favor of `admin-tokens.css` variables.
- **Backend Inline Sort Endpoint (`app/services/ProductService.php`, `app/controllers/admin/categories.php`, `docs/registers/admin-back.json`)**:
  - Added `quickUpdateCategorySortOrder()` and controller `update_sort` AJAX action.

---

## 1.53.0 — 2026-12-24

### Brand System Enhancement & Admin Nav/Pricing Polish

- **Brand Helpers & Filters (`app/services/ProductService.php`, `app/services/PricingService.php`, `app/services/StorefrontService.php`)**:
  - Added `getDistinctProductBrands()` and `brand` query filtering across admin product catalog, bulk pricing candidates, and storefront search catalog.
- **Admin Product Edit, Bulk Pricing & Catalog (`views/admin/product_edit.php`, `assets/js/admin-product-edit.js`, `views/admin/pricing.php`, `views/admin/products_partials/_toolbar.php`)**:
  - Upgraded `brand_name` input with `<datalist>` and clickable quick-select brand chips (`initBrandPicker`).
  - Added brand filter dropdowns to Bulk Pricing (`pricing.php`) and Admin Products toolbar (`products.php`).
- **Storefront Brand Discovery (`views/site/product.php`, `assets/css/client-product.css`, `views/site/search.php`, `views/site/components/search_workspace.php`, `views/site/category.php`)**:
  - Displayed clickable brand badge on Product Detail Pages linking to `/search?brand=...`, and added brand filtering to Search and Category pages.
- **Admin Navigation & Pricing CSS (`views/admin/layout/nav_config.php`, `assets/css/admin-pricing.css`)**:
  - Included admin navigation config cleanup and pricing workstation CSS refinements.

---

## 1.52.0 — 2026-12-24

### Back-in-Stock Notification System (Waitlist & SMS/Email Events)

- **Database & Core Service (`database/migrations/039_v1.51.0_stock_notifications.sql`, `database/schema.sql`, `app/services/StockNotificationService.php`)**:
  - Added `stock_notifications` table for customer waitlist subscriptions at product or exact variant level (`variant_id NULL` for simple products or "any variant").
  - Implemented `StockNotificationService` with transactional row-locked subscription deduplication, batch-capped automatic dispatch (`stock_notify_batch_limit`), manual admin queue dispatch, demand leaderboard reporting, and customizable HTML email templates.
- **SMS & Stock Restoration Hooks (`app/services/SmsPatternService.php`, `app/services/ProductService.php`, `app/services/OrderService.php`)**:
  - Registered the `back_in_stock` SMS pattern event with `customer_name`, `product_name`, `variant_label`, `price`, `coupon_code`, `product_url`, and `site_title` tokens.
  - Hooked `0 -> >0` stock transitions in `saveProduct()` and `quickUpdateProductStock()` (and optionally `restoreOrderStockAndCoupon()` when `stock_notify_on_order_restore` is enabled).
- **Storefront & Account UI (`ajax/stock_notify_toggle.php`, `views/site/product.php`, `assets/js/client/product.js`, `assets/css/client-product.css`, `views/site/account.php`)**:
  - Made out-of-stock variant chips clickable on the PDP, added one-click "Notify Me" (`#pdpNotifyBox`) for logged-in customers (with login redirect for guests), "any variant" option when all variants are out of stock, social proof counter, and in-stock similar product alternatives.
  - Added active waitlist management in the customer account sidebar.
- **Admin Workstation & Registers (`admin/stock_notifications.php`, `app/controllers/admin/stock_notifications.php`, `views/admin/stock_notifications.php`, `docs/registers/*.json`)**:
  - Added 3-tab admin workstation for Demand Leaderboard, Queue & History, and SMS/Email/Coupon settings; registered all new modules in client and admin registers.

---

## 1.51.2 — 2026-12-24

### Admin All Products Page Dual-Viewport UI/UX Redesign

- **Desktop View Enhancements (`views/admin/products_partials/*`, `assets/css/admin-products.css`, `assets/js/admin-products.js`)**:
  - Added active KPI card highlight (`is-active-kpi`) matching the active status filter, `/` keyboard shortcut hint on catalog search (`Esc` to close drawer/filters or clear selection), non-button `<progress>` profit margin meter (`prod-margin-meter`), and temporary `is-copied` visual feedback on SKU chips.
  - Redesigned Visual Grid cards (`_grid.php`) with hover quick-actions overlay, margin percentage, `<progress>` stock level bar, and labeled publish switch.
  - Enhanced Quick Inspect Drawer (`_drawer_inspect.php`, `products.php`) with category badge, synced `is_active` / `is_featured` toggles, and direct storefront product link.
- **Mobile View Fixes & Ergonomics (`assets/css/admin-products.css`, `views/admin/products_partials/_table.php`, `_toolbar.php`)**:
  - Fixed mobile stacked card CSS selectors from `td[data-col=...]` to `td[data-label=...]` to match `data_table.php` output, added explicit `ویژه` and `انتشار` switch labels, prevented price wrapping, and enforced `44px+` touch targets on card actions and checkboxes.
  - Enabled mobile 2-column Grid View toggle, added scroll-fade mask to status chips, structured `#prodFiltersPanel` with a close header, and adjusted `.prod-bulk-bar` bottom offset (`5.75rem`) above the mobile dock.

---

## 1.51.1 — 2026-12-24

### Admin Image Optimizer UI/UX Redesign & 99% WebP Default Quality

- **Default 99% WebP Quality (`assets/js/admin-image-optimizer.js`, `views/admin/*`)**:
  - Set `0.99` (99% max-quality WebP with EXIF stripping) as the default compression quality across `admin-image-optimizer.js` and all 9 `data-optimize-image` inputs (`product_edit.php`, `product_backgrounds.php`, `gift_item_edit.php`, `gift_items_partials/_studio.php`, `appearance_partials/_tab_hero.php`, `appearance_partials/_tab_branding.php`, `categories.php`).
- **Card, Modal & Mobile Layout Redesign (`assets/js/admin-image-optimizer.js`, `assets/css/admin.css`, `assets/css/admin-patterns.css`)**:
  - Replaced emoji glyphs with crisp SVG icons, separated `حجم` and `ابعاد` into a non-overlapping 2-row stats block on `.aio-card`, and rewrote `.aio-*` styles using `admin-tokens.css` variables (zero raw hex colors).
  - Refactored `FullscreenInspector` into a Studio layout with a compact topbar and bottom-docked `.aio-inspector-controls` (`44px+` touch targets, high-contrast metadata, and visible touch-hold `نگه‌داشتن: عکس اصلی` compare button on mobile).
  - Replaced the inline 2-column grid in `product_edit.php` with `.pe-edit-layout` in `admin-patterns.css` so mobile viewports collapse cleanly to 1 column without horizontal clipping.

---

## 1.51.0 — 2026-12-24

### Unified Admin Price Input Formatting (`AB.priceInput`) & Card-to-Card Rial Default

- **Admin Kit Price Input (`assets/js/ab-kit.js`, `assets/css/admin-components.css`, `docs/registers/admin-front.json`)**:
  - Added `AB.fmt.parseDigits()`, `AB.fmt.formatThousands()`, `AB.fmt.tomanScaleHint()`, and `AB.priceInput` (`[data-ab-price-input]`) with real-time 3-digit comma grouping, cursor preservation, live Persian Toman + Rial hint (`.ab-price-hint`), and automatic comma stripping on form submit.
  - Wired `data-ab-price-input` across `product_edit.php`, `pricing.php`, `gift_items_partials/_studio.php`, `coupons_partials/_modal.php`, `shipping_methods_partials/_studio.php`, and `settings_partials/_tab_orders.php` with comma-safe parsing in `CouponService.php` and admin page scripts.
- **Storefront Card-to-Card Rial Default (`views/site/card_to_card.php`, `assets/js/client/card-to-card.js`, `assets/css/client-c2c.css`, `assets/js/ab-client.js`, `docs/registers/client-front.json`)**:
  - Defaulted the payable amount display and `#btnCopyAmount` copy payload to Rials (`grandTotal * 10`) with a secondary Toman equivalent and a `[data-ab-c2c-unit-toggle]` switcher (`c2c-unit-toggle`).

---

## 1.50.1 — 2026-12-24

### Admin Fixed Navbar UI/UX Redesign (Desktop Sidebar & Mobile Bottom Dock)

- **Admin Shell & Rich Status (`views/admin/layout/header.php`, `views/admin/layout/footer.php`)**:
  - Added the live operations strip (`.admin-sidebar-pulse`) with pending orders counter, pending card-to-card receipt counter, and `+ محصول جدید` quick shortcut without adding DB queries.
  - Added the admin identity card (`.sidebar-admin-card`) in the sidebar footer, wired domain `data-tone` attributes across sidebar groups and bottom-nav items, and removed the duplicate `data-ab-sidebar-toggle` attribute on `#adminMobileMenuBtn` that caused a double-toggle bug.
- **Desktop & Mobile Styles (`assets/css/admin-shell.css`)**:
  - Fixed button reset specificity via `:where(.admin-sidebar button)` so group headers maintain `40px` height, added domain `--tone` active indicator bars, improved sub-item contrast, and kept `#sidebarToggleBtn` visible with a rotated icon in collapsed rail mode (`72px`).
  - Converted the mobile floating bottom dock (`.admin-bottom-nav`) to a 5-column equal CSS Grid (`min-height: 48px` touch targets), added `env(safe-area-inset-bottom)` support, and added a contrasting badge border.
- **Sidebar Behavior (`assets/js/admin.js`)**:
  - Synced `aria-expanded` on `#sidebarToggleBtn` and defaulted non-active accordion groups to closed unless explicitly opened by the user.

---

## 1.50.0 — 2026-12-20

### Admin Products Catalog UI/UX Redesign, Product Backgrounds & AB-Admin-Kit Registers

- **Admin Products Catalog Redesign (`views/admin/products.php`, `products_partials/*`, `assets/css/admin-products.css`, `assets/js/admin-products.js`, `app/services/ProductService.php`)**:
  - Added `discounted_products` count to `getProductCatalogStats()` for consistent status chip counters and removed the duplicate `+ محصول جدید` toolbar button.
  - Added Desktop **Table / Visual Grid View** switcher (`_grid.php`, persisted in `localStorage`) with synchronized selection, live search, and status switches.
  - Added **Inline Quick-Edit Stock** on simple product rows via `quick_stock` AJAX, auto-submitting filter `<select>`s, 3-column balanced drawer metrics, spinner-free numeric steppers, and clickable gallery preview.
  - Redesigned Mobile (`390px`) layout using container queries: `2×2` compact KPI grid, single-row horizontally scrollable status chips, collapsible filter panel, compact product cards with horizontal action bar, and dock-aware Floating Bulk Bar.
- **Product Backgrounds & Storefront Polish (`admin/product_backgrounds.php`, `ProductBackgroundService.php`, `database/migrations/038_v1.50.0_product_backgrounds.sql`, `database/schema.sql`, `views/site/product.php`)**:
  - Added product background management (migration `038`, admin controller/service/view, and storefront product card/page integration).
- **AB-Admin-Kit & Quality Gate (`docs/registers/admin-front.json`, `docs/registers/admin-back.json`, `tools/verify.php`)**:
  - Added `admin-front.json` and `admin-back.json` Single Source of Truth registers and Section 10 verification in `tools/verify.php`.

---

## 1.49.1 — 2026-12-13

### Landing Page Hero Redesign: Interactive 3D Card Deck & Center Fan Mobile UX

- **Storefront Service & Controller (`app/services/StorefrontService.php`, `app/controllers/site/home.php`)**:
  - Added `getHomeHeroDeckProducts()` to assemble 3–5 deduplicated real catalog slides (in-stock featured first, then newest) with corrected mobile `sizes` attributes and zero extra DB queries.
  - Trimmed `home.php` controller from 119 to 110 lines, preserved LCP preload on the lead slide/banner, and lazily loaded `hero-deck.js` only when multiple deck slides are present.
- **Hero View & Dual-Viewport Styling (`views/site/home.php`, `assets/css/client-home.css`)**:
  - Replaced the pillarboxed single product image and redundant logo square with a hybrid architecture: full-bleed spotlight mode for custom admin wide banners, and an interactive 3D card deck (`object-fit: cover`, rounded corners, Liquid Glass floating product/price chip, direct `/product/<slug>` links) for catalog mode.
  - **Desktop (`≥861px`)**: Left-fanned 3D card stack with pointer tilt, centered arrow/dot controls, `draggable="false"`, and click-and-hold horizontal drag flipping.
  - **Mobile/Tablet (`<861px`)**: Symmetric 3D Center Fan deck (`data-pos="1"` left, `data-pos="-1"` right) with `touch-action: pan-y` safe horizontal swipe, side-card tap navigation, one-time peek nudge affordance, and preserved trust bar visibility above the floating bottom dock.
  - Added `prefers-reduced-motion` guards and zero raw `#hex` colors.
- **PJAX-Safe Behavior & Registry (`assets/js/client/hero-deck.js`, `docs/registers/client-front.json`)**:
  - Added `ABClient.behavior.register('hero-deck', '[data-ab-hero-deck]', ...)` handling unified horizontal drag/swipe, RTL keyboard arrows, pointer tilt, and side-card click/tap selection; registered `SiteHeroDeckScript` and `hero-deck` in `client-front.json`.

---

## 1.49.0 — 2026-12-13

### QA Audit Fixes: Payment Attempts History, Double-Restore Guard, Stale Order Expiry & Checkout/Admin UX

- **Schema & Migrations (`database/migrations/037_v1.48.2_order_payment_attempts.sql`, `database/schema.sql`)**:
  - Added `order_payment_attempts` table tracking every Zarinpal authority issued per order (preventing multi-tab retry races from orphaning valid paid callbacks).
  - Mirrored `orders.idx_payment_authority` (`036`) and `order_payment_attempts` (`037`) into `database/schema.sql`.
- **Financial, Payment & Stock Integrity (`OrderService.php`, `GiftService.php`, `ProductService.php`, `zarinpal_callback.php`, `retry.php`, `checkout.php`, `shipping_estimate.php`)**:
  - Recorded and looked up payment authority tokens via `order_payment_attempts` with safe fallback to `orders.payment_authority`.
  - Wrapped `OrderService::updatePaymentStatus()` and `OrderService::updateTrackingCode()` in `FOR UPDATE` transactions blocking `paid` -> `unpaid`/`failed`, `cancelled` -> `paid`, and tracking updates on `cancelled` orders.
  - Added `OrderService::expireStaleUnpaidOrders()` (invoked lazily every 5 minutes from admin orders) to cancel abandoned unpaid orders and restore stock/coupon once.
  - Blocked `removeGiftFromOrder()` on `cancelled` or already-restored orders (double stock restoration fix), blocked `assignGiftToOrder()` on `delivered` orders, and added read-only `$pruneSession = false` mode to `validatePostOrderSelection()`.
  - Wrapped variant upsert/delete in `ProductService::saveProduct()` inside a `FOR UPDATE` transaction and routed new variant `cost_price` writes through `PricingService::recordPriceChange()`.
- **Storefront Fixes (`checkout.php`, `order_summary.php`, `checkout.js`, `cart.php`, `ab-client.js`, `product.js`, `account.php`, `account_order.php`, `order_failed.php`)**:
  - Fixed duplicate DOM IDs between mobile and desktop checkout `order_summary` using `data-ab-shipping-row` / `data-ab-shipping-cost` / `data-ab-grand-total`; converted province input to a 31-province `<select>` with instant `change` recalculation and added `autocomplete` attributes.
  - Unified `/cart` subtitle pill count with header `cartCount()`; added toast feedback when product qty exceeds stock; added `confirm()` dialog on customer order cancellation; switched `/account` & `/account/order` dates to Shamsi; displayed payment status/method and upsell sidebar total on `/account`; gated retry text in `order_failed.php`.
- **Admin Fixes (`order_detail.php`, `orders.php`, `card_to_card_payments.php`, `dashboard.php`, `product_edit.php`)**:
  - Eliminated 404 requests to `order_receipt.php` on orders without receipts; disabled terminal status selects, hid tracking/gift controls on terminal orders, added unpaid-confirmed warning banner, and clarified combined product+gift COGS label.
  - Fixed C2C modal empty bank `()`, swapped prev/next labels & tooltips, missing upsell/shipping/discount line items, missing `role="dialog"`, and nested `<main>` landmark.
  - Relabeled paid upsell badge in `orders.php`, excluded cancelled orders from dashboard `latestC2cOrder`, clarified `همه اخیر` tab label, and added `min="0"` to `variant_stock[]` inputs.

---

## 1.48.0 — 2026-12-12

### Full Lifecycle Bug Audit Fixes (Stock Restoration, Payments, Finance, Admin & Live UI)

- **Schema & Migration (`database/migrations/035_v1.48.0_orders_stock_restored_at.sql`, `database/schema.sql`)**:
  - Added idempotent `orders.stock_restored_at DATETIME NULL DEFAULT NULL` for once-only transactional stock and coupon restoration.
- **P0 — Stock, Checkout, Payments & Concurrency (`OrderService.php`, `cart.php`, `cart_update.php`, `ProductService.php`, `checkout.php`, `card_to_card.php`, `zarinpal_callback.php`, `retry.php`, `ZarinpalService.php`)**:
  - Added transactional `restoreOrderStockAndCoupon()` (`FOR UPDATE`) wired into single/bulk cancellation, order deletion, and card-to-card receipt rejection (`mode='cancel'`).
  - Added dual card-to-card reject modes (`await_resubmit` keeps stock reserved; `cancel` restores stock/coupon), guarded `verifyCardToCardReceipt()` / `rejectCardToCardReceiptWithReason()` against non-C2C, paid, and cancelled orders, and unified verified payment status to `confirmed`.
  - Removed Ghost Variant Fallback and silent cart clamping/dropping; surfaced `stock_issue` and `clamped` warnings; cleaned up `cart_items` on variant deletion.
  - Added `phone_verified_at` guard before checkout and card-to-card pages, finalized zero-total orders directly without gateway redirect, and defaulted first payment method `checked`.
  - Locked `zarinpal_callback.php` with `FOR UPDATE`, guarded failure updates against overwriting `paid`, blocked silent reactivation of `cancelled` orders, removed CSRF-less `GET` retry branch, and validated `!empty($data['authority'])`.
  - Rewrote `cancelOrderByCustomer()` inside a single `FOR UPDATE` transaction to eliminate TOCTOU race conditions.
- **P1 — Pricing, Accounting, Coupons, Shipping, OTP & Admin (`PricingService.php`, `AccountingService.php`, `CouponService.php`, `ShippingService.php`, `VerificationService.php`, `CardToCardReceiptService.php`, `admin-orders.js`, `orders.php`, `order_detail.php`)**:
  - Fixed bulk variant sale-price column (`price` -> `price_override`) and surfaced loop failures in `PricingService.php`.
  - Filtered all 10 `AccountingService.php` aggregate queries and `OrderService::getAdminOrderStats()` by `payment_status = 'paid'`.
  - Hardened `CouponService.php` with atomic `max_uses` checks, `customer_id OR phone` per-customer limit, and category-scoped discount subtotal.
  - Normalized Persian/Arabic digits in `ShippingService.php`, stored `NULL` for empty/non-numeric costs, skipped empty `match_value`, and blocked disabling the last active `default` method.
  - Handled `not_configured` honestly across all `ajax/auth_*.php` endpoints, returned HTTP `503` on gateway failures, aligned OTP expiry on MySQL clock, and preserved existing verified timestamps via `COALESCE`.
  - Deferred `discardPending()` until after `optimizeToWebp()` succeeds, added receipt cache-busting, and fixed `card_to_card_bank` -> `store_bank_name`.
  - Escaped dynamic fields in `admin-orders.js` (XSS fix), exposed real negative gross profits in `orders.php`, distinguished `post_order` items from gifts, fixed `updateStepperUI()` / `openReceiptModal()`, and exposed dual reject mode across admin screens.
- **P2 & Live UI/Runtime Fixes (`account_order.php`, `order_success.php`, `order_failed.php`, `GiftService.php`, `ab-client.js`, `header.php`, `client-layout.css`, `cart_workspace.php`)**:
  - Added tracking code, ref ID, retry payment, receipt re-upload, and cancel-order actions to `account_order.php`; guarded `order_success.php` / `order_failed.php`.
  - Blocked gifting cancelled orders, allowed nullable `$adminId`, added `removeGiftFromOrder()`, and filtered `GiftService.php` metrics by `payment_status = 'paid'`.
  - Deduplicated PJAX navigation against `purpose: prefetch`, sent raw requested cart qty to surface stock-limit warning toasts, hid `#cartCount` / dock badges at `0`, wrapped `@AB_SOCKS` in `<bdi dir="ltr">`, aligned hero preload, and isolated mobile cart remove buttons.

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


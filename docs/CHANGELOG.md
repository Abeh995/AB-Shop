# Changelog

All notable changes to the AB-Socks project.
This project adheres to [Semantic Versioning](https://semver.org/).

> **Looking for older releases?** Releases prior to v1.58.3 are archived in [CHANGELOG-ARCHIVE.md](./CHANGELOG-ARCHIVE.md).

---

## 1.62.1 — 2026-12-30

### Storefront UI/UX Polish: PDP Group Siblings Swatcher, Showcase Rails & Mobile Sticky Buy Bar

- **PDP Group Siblings Swatch Strip (`views/site/product.php`, `assets/css/client-product.css`, `assets/js/client/product.js`)**:
  - Moved "سایر رنگ‌ها و طرح‌های این مدل" into the Buy Box as a compact `52×52px` thumbnail swatch strip with active ring, dimmed out-of-stock diagonal indicator, mobile horizontal snap scroll, and hover/focus label preview (`pdp-sibling-preview`), removing the duplicate bottom card grid.
- **PDP Related Products & Mobile Sticky Buy Bar (`views/site/product.php`, `assets/css/client-product.css`, `assets/js/client/product.js`)**:
  - Converted Desktop Related Products (`> 640px`) into a 4-up horizontal showcase rail reusing `ABClient` `carousel` navigation controls, eliminating orphan row-2 cards.
  - Tuned Mobile Related Products (`<= 640px`) card width (`calc(43.5% - 6px)`) with a trailing-edge fade mask so the 3rd card clearly peeks into view.
  - Guarded `pdp-mobile-bar` `IntersectionObserver` with `window.scrollY > 40` so it stays hidden at `scrollY = 0` and never overlaps the bottom dock.
- **Homepage Newest Products Showcase (`views/site/home.php`, `assets/css/client-home.css`)**:
  - Converted Desktop "آخرین محصولات" (`>= 1180px`) into a 5-up horizontal scroll-snap rail with prev/next controls (eliminating orphan row-2 cards) while keeping the 2-column mobile grid with `object-fit: cover` square image framing.

---

## 1.62.0 — 2026-12-30

### Product Groups (Multi-Lead Colorway/Style Grouping) & Configurable Newest/Related Storefront Logic

- **Database Schema (`database/migrations/044_v1.62.0_product_groups.sql`, `database/schema.sql`)**:
  - Added `product_groups` table and `products.group_id` (FK `ON DELETE SET NULL`) + `products.is_group_lead` columns with composite index `idx_product_group`.
  - Seeded default storefront settings (`home_newest_pool_size=15`, `home_newest_order_mode=random_pool`, `home_newest_stock_mode=prioritize`, `pdp_group_siblings_enabled=1`, `pdp_related_exclude_group=1`).
- **Product Group Service & Admin UI (`app/services/ProductGroupService.php`, `admin/product_groups.php`, `views/admin/product_edit.php`)**:
  - Added `ProductGroupService` with CRUD, member assignment, multi-lead toggling, and `syncProductGroupFromForm()` wired into `ProductService::saveProduct()`.
  - Added dedicated `product_groups.php` admin workstation (sidebar list, group rename/delete, grid/list member view, lead toggles, and product search assignment) and inline group/sibling lead management inside `product_edit.php`.
- **Storefront Newest Pool & PDP Siblings/Related (`app/services/StorefrontService.php`, `app/services/SettingService.php`, `views/site/product.php`, `views/admin/appearance_partials/_tab_sections.php`)**:
  - Updated `getHomeNewestProducts()` to deduplicate groups via `is_group_lead` (with automatic in-stock/newest fallback), slice the configurable recent pool (`home_newest_pool_size`), apply configurable stock filtering (`prioritize` / `in_stock_only` / `all`), and support `random_pool` vs `ordered` display.
  - Added `getProductGroupSiblings()` for the optional PDP "سایر رنگ‌ها و طرح‌های این مدل" section and upgraded `getRelatedProducts()` to prioritize matching brand/cuff_height/category while optionally excluding same-group siblings and deduplicating other groups.

---

## 1.61.0 — 2026-12-29

### Automated VPS Deployment Pipeline, Stdin Migration Runner & Off-Site Backup Pull

- **Automated VPS Deployment (`tools/deploy.sh`, `.env.deploy.example`, `.gitignore`)**:
  - Added `tools/deploy.sh` (supporting `--dry-run`) implementing a 6-step production pipeline: local `php tools/verify.php` quality gate, remote pre-deploy backup (`backup.sh`), production allowlist staging + `rsync` to `/srv/stacks/absocks/site/` (preserving `config/config.php` and `uploads/`), stdin migration execution, Apache `graceful` OPcache reload, and HTTP smoke tests (`/` -> `200`, `/database/migrations/` -> `403`, `/admin/` -> `200|302`, `.webp` -> `image/webp`).
  - Added `.env.deploy.example` template and gitignored `.env.deploy` so VPS credentials/IPs stay out of version control.
- **Stdin Migration Runner & DB Access Hardening (`tools/migrate.php`, `database/.htaccess`)**:
  - Updated `tools/migrate.php` with `ABSOCKS_ROOT` env support so it can be streamed over SSH stdin into `absocks-web` (`docker exec -i -e ABSOCKS_ROOT=/var/www/html absocks-web php`).
  - Added `database/.htaccess` (`Require all denied`, `Options -Indexes`) to block direct HTTP access to `database/schema.sql` and `database/migrations/`.
- **Off-Site Backup Pull (`tools/backup-pull.sh`)**:
  - Added `tools/backup-pull.sh` (with `--install-timer` for daily `04:15` systemd user timer / cron) to sync `/home/<user>/backups/absocks/` from the VPS to local off-site storage (`~/Backups/absocks/`).

---

## 1.60.0 — 2026-12-29

### Self-Managed Docker VPS Migration, Selective `vpn-proxy`, Native WebP & Docs Overhaul

- **VPS Production Sync (`app/services/GeminiService.php`, `.htaccess`, `ajax/admin_ai_gemini.php`, `app/bootstrap.php`, `config/config.example.php`)**:
  - Added `CURLOPT_PROXY` / `GEMINI_PROXY_URL` (`http://vpn-proxy:10809`) support in `GeminiService.php` and `app/bootstrap.php` for selective outbound routing of Gemini AI calls through `vpn-proxy` while keeping Zarinpal, FarazSMS, Caddy, and web traffic 100% direct.
  - Added `X-Forwarded-Proto` HTTPS awareness in `.htaccess` behind the Caddy reverse proxy, and resolved subfolder image paths in `ajax/admin_ai_gemini.php`.
- **Native WebP Serving (`.htaccess`, `docs/architecture/theme-and-media.md`)**:
  - Retired the `.htaccess` `.webp` -> `/img.php` rewrite in favor of native `php:8.2-apache` `image/webp` serving (retaining `img.php` for legacy compatibility).
- **VPS & Docker Diagnostics (`app/services/DiagnosticService.php`, `views/admin/diagnostics_partials/`, `views/admin/media_partials/`, `assets/css/admin-diagnostics.css`, `assets/js/admin-media.js`)**:
  - Updated `DiagnosticService.php` and admin diagnostics/media KPIs to reflect self-managed VPS/Docker budgets (`1 GB` DB soft budget, `5 GB` uploads soft quota, `20 GB` real disk awareness).
- **Documentation & Skills Overhaul (`README.md`, `SECURITY.md`, `AGENTS.md`, `docs/ARCHITECTURE.md`, `docs/DESIGN.md`, `docs/architecture/*`, `.claude/skills/*`, `tools/verify.php`)**:
  - Updated public GitHub documentation, agent instructions, architecture domain docs, skills, and `verify.php` checks for the Dockerized Ubuntu VPS (`caddy:2-alpine`, `php:8.2-apache`, `mariadb:10.11`, `vpn-proxy`) and selective proxy invariant.
  - Archived releases `1.46.3`–`1.58.2` into `docs/CHANGELOG-ARCHIVE.md`.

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

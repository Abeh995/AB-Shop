# Theme System & Media Processing Pipeline

This document details the client-side image optimization architecture, serverless WebP streaming proxy, and the database-backed theme engine.

---

## 1. Client-Side Image Optimizer Pipeline

Constrained PHP containers (`mem_limit: 192m`) and mobile upload connections should not waste memory/CPU decoding massive raw smartphone photos (48-megapixel JPEGs or 30–40 MB files) on the server.

### Browser-First Compression (`assets/js/admin-image-optimizer.js`)
All image resizing, metadata stripping, and format conversion occur **entirely inside the admin's browser** prior to form submission:

1. **HTML5 Canvas Processing**:
   - High-resolution images are rendered into an off-screen HTML5 Canvas.
   - Resized proportionally to a maximum bounding dimension of 1600px for products and 1000px for brand logos.
2. **100% Privacy & Metadata Stripping**:
   - Because Canvas reads and re-encodes raw pixel buffers, all camera EXIF metadata, camera serial numbers, and sensitive GPS geolocation tags are completely stripped at the client level.
   - Backend functions (`handleProductImageUpload`, `handleBrandingImageUpload`) perform complementary EXIF sanitation.
3. **iPhone HEIC/HEIF Decoding**:
   - When an iPhone `.heic` or `.heif` image is selected, the browser lazy-loads `assets/js/vendor/heic2any.min.js` to convert the raw buffer to JPEG in memory before feeding it into the WebP canvas pipeline.
4. **Interactive Quality & Live Preview**:
   - The admin UI displays a live comparison card: original file size, compressed size, savings percentage (typically 90-98%), and a quality slider (10% to 90%, default: 30%).
   - Includes a full-screen inspector with Zoom (20% to 500%), Pan/drag, and hold-to-compare against the raw original.
5. **Form Integration via DataTransfer**:
   - The resulting WebP blob is converted to a `File` object and injected directly into the standard `<input type="file">` via the standard `DataTransfer` API.
   - Form submission proceeds via normal POST with standard CSRF validation, uploading lightweight files (< 200 KB) with zero server-side CPU stress.

---

## 2. Standardized Asset Naming

All uploaded files are assigned deterministic, human-readable, and collision-free names:
- **Product Main Image**: `product-{ID}-main-{hash}.webp`
- **Product Gallery Image**: `product-{ID}-g{sort}-{hash}.webp`
- **Gift Item Image**: `giftitem-{ID}-main-{hash}.webp`
- **Branding Logo**: `logo-0-site-{hash}.{ext}`
- **Branding Favicon**: `favicon-0-site-{hash}.{ext}`
- **Hero Promo Banner**: `banner-0-hero-{hash}.{ext}`

Helper functions `generateStandardFilename()` and `renameUploadedImage()` in `app/core/functions.php` manage standard naming upon database record insertion.

### Responsive WebP Variants (`app/services/MediaService.php`)
To avoid serving 1600px master images into 40px–300px storefront slots while preserving original high-resolution masters for `og:image`, Schema.org JSON-LD, and sitemaps:
- **Deterministic Variant Naming**: `{base}-w{width}.webp` alongside the original `{base}.{ext}` (zero database schema changes).
- **Product, Category, Gift & Hero Banner Widths**: `[320, 480, 640, 960, 1280]` generated via PHP GD (`quality = 76`), never upscaling above original width.
- **Branding Logo Widths**: `[96, 192]` generated via PHP GD (`quality = 80`; `.svg` logos bypass rasterization).
- **Lifecycle & Cleanup**: `handleProductImageUpload()`, `renameUploadedImage()`, `saveBrandingLogo()`, and `saveHeroBannerImage()` generate variants automatically on upload; `mediaDeleteWithVariants()` removes all variants whenever an image is replaced or deleted.
- **Storefront Resolution**: `mediaBuildResponsiveAttrs()` emits `src`, `srcset`, `sizes`, and aspect-accurate `width`/`height` attributes (with safe fallback to the original URL if variants are absent), synced with `<link rel="preload" as="image" imagesrcset="..." imagesizes="...">` on LCP hero/product images.
- **Backfill**: `admin/backfill_image_variants.php` safely creates missing variants for existing uploads in CLI mode or batched super-admin AJAX mode without modifying originals.
- **Admin Upload Guard**: Every image `<input type="file">` in `views/admin/` must declare `data-optimize-image` (or explicit `data-optimize-exempt`), enforced by `php tools/verify.php`.

---

## 3. WebP Delivery Architecture (Native Apache & Legacy `img.php`)

Under `php:8.2-apache`, `.webp` assets in `uploads/` are served natively by Apache with `Content-Type: image/webp` and zero PHP overhead. The legacy `img.php` endpoint remains in the repository for backwards compatibility (validating paths via `realpath`, emitting `Content-Type: image/webp`, 1-year `Cache-Control`, and `ETag`/`304 Not Modified`). Native images (WebP, JPG, PNG, GIF, SVG) are served directly by the web server.

---

## 4. Theme System & Dynamic Design Tokens

The visual style of AB-Socks is driven by design tokens rather than ad-hoc inline styles.

### Single Source of Truth
- Base storefront tokens are defined in `@layer tokens` `:root` inside `assets/css/client-tokens.css` (plus derived `color-mix()` semantic surfaces and 5-hub glass dock variables):
  ```css
  --color-bg, --color-surface, --color-text, --color-muted, --color-border,
  --color-primary, --color-primary-dark, --color-primary-light, --color-accent,
  --color-success, --color-warning, --color-danger, --color-info,
  --radius-sm, --radius-md, --radius-lg, --shadow-sm, --shadow-md,
  --dock-bg, --dock-border, --drop-bg, --glass-blur
  ```
- Storefront theme overrides (`activeThemeCssVars()`) emit an unlayered `<style id="active-theme-vars">` block in `views/layout/header.php`, automatically cascading above `@layer tokens` without `!important`.

### Database-Backed Theme Switcher
- The `themes` table stores named palettes.
- The `theme_tokens` table stores individual `(theme_id, token_group, token_key, token_value)` records.
- The active theme is tracked by the `active_theme_id` record in the `settings` table.
- Function `activeThemeCssVars()` in `app/core/settings.php` reads the active theme's tokens and injects an overriding `<style>:root { ... }</style>` block in `views/layout/header.php`.
- **Zero-Deploy Theme Switching**: An administrator can customize and switch between themes directly from `admin/themes.php` without touching CSS files or executing a deployment.

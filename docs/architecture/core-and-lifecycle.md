# Core Architecture & Request Lifecycle

This document describes the request lifecycle, lightweight routing, directory layout, and webserver integration for the AB-Socks application.

---

## 1. Directory Structure & Layer Responsibilities

```
/
├── index.php                  # Public front controller (routes public requests)
├── install.php                # Single-use web-based admin installer
├── img.php                    # Legacy WebP streaming proxy (kept for backwards compatibility)
├── .htaccess                  # Root rewrite rules, HTTPS enforcement, and security headers
│
├── config/                    # Application secrets (protected by .htaccess Deny)
│   └── config.php             # DB credentials, API keys, SMTP configuration (gitignored)
│
├── app/                       # Protected backend logic (protected by .htaccess Deny)
│   ├── bootstrap.php          # Central bootstrap loaded by every entry point
│   ├── core/                  # Shared infrastructure (db, auth, csrf, cart, settings, mailbox)
│   ├── services/              # Pure business logic and database transaction handlers
│   └── controllers/           # Thin input parsers and view presenters (site/ and admin/)
│
├── views/                     # Presentation templates (protected by .htaccess Deny)
│   ├── layout/                # Public header, footer, search bar, and meta tags
│   ├── site/                  # Storefront page templates
│   └── admin/                 # Admin panel views and layout templates
│
├── admin/                     # Public admin entry points (thin wrappers requiring bootstrap)
├── ajax/                      # Asynchronous AJAX endpoints (cart, checkout, admin search)
├── payment/                   # Payment callbacks and gateway redirect handlers
├── assets/                    # Static public assets (vanilla CSS, JS, favicons, fonts)
├── uploads/                   # Runtime user uploads (products, branding, receipts)
└── database/                  # Schema baseline (schema.sql) and sequential migrations
```

---

## 2. Request Lifecycle

### Public Storefront Request (e.g. `/product/men-cotton-socks`)
1. **Web Server Interception**: `.htaccess` intercepts the request. Unless the path matches a physical file in `assets/`, `ajax/`, `admin/`, or `uploads/`, the request is rewritten to `index.php?route=product/men-cotton-socks`.
2. **Bootstrap (`app/bootstrap.php`)**:
   - Sets secure session parameters (`session.cookie_httponly = 1`, `session.cookie_samesite = Lax`, `session.cookie_secure` when HTTPS).
   - Starts the session (`session_start()`).
   - Loads `config/config.php` and derives runtime constants (e.g. `BRANDING_UPLOAD_DIR`, `CARD_TO_CARD_UPLOAD_DIR`).
   - Loads core dependencies (`db.php`, `functions.php`, `csrf.php`, `settings.php`, `auth.php`, `customer_auth.php`, `cart.php`).
   - Registers service classes.
3. **Routing (`index.php`)**:
   - Parses the `route` query parameter into segments via `explode('/', ...)`.
   - Uses an explicit `switch/case` router to dispatch the request to the matching controller (e.g. `app/controllers/site/product.php`).
4. **Controller Execution**:
   - The controller validates GET/POST parameters.
   - Calls models/services to fetch data.
   - Dispatches data to the presentation layer via `renderView('site/product', [...])`.
5. **View Presentation**:
   - `renderView()` extracts the data array in a local scope and includes `views/site/product.php`.
   - The view includes `views/layout/header.php` and `views/layout/footer.php` to emit standard semantic HTML, Open Graph tags, JSON-LD structured data, and CSS token links.

### Storefront 5-Hub Information Architecture
The client interface is structured around 5 core hubs, accessible via the desktop header and the mobile/tablet Liquid Glass floating dock (`views/site/components/bottom_dock.php`):
1. **Home Hub (`/`)**: Landing catalog, promotional announcements, and mobile horizontal carousel (`[FEAT-C003]`) optimized for ~3 cards per viewport.
2. **Categories Hub (`/categories`)**: Category hierarchy catalog tree, active product counters, and direct subcategory chips (`app/controllers/site/categories.php`).
3. **Cart & Checkout Hub (`/cart`, `/checkout`)**: Cart line item management via HTML-over-the-Wire progressive enhancement (`views/site/components/cart_workspace.php` + `StorefrontService.php`), price guarantee locks, post-order gifts, and card-to-card receipt upload (`assets/js/client/card-to-card.js`).
4. **Search Hub (`/search`)**: Real-time autocomplete suggestions modal and full-text search results page.
5. **Account Hub (`/account`)**: Customer identity profile, verified credentials, real-time active cart summary, and historical order tracking via `CustomerService` (`[BUG-C005]`).


### Admin Panel Request (e.g. `/admin/orders.php`)
1. Physical entry script `admin/orders.php` is accessed directly by Apache.
2. The script loads `app/bootstrap.php`, invokes `requireAdmin()` (or `requireSuperAdmin()`) to enforce session authentication and RBAC.
3. Includes the controller `app/controllers/admin/orders.php`.
4. The controller prepares orders and metrics, then calls `renderView('admin/orders', [...])`.

### AJAX Endpoints (e.g. `/ajax/cart_add.php`)
- Standalone PHP scripts located in `ajax/`.
- Directly require `app/bootstrap.php`, verify CSRF tokens where applicable, parse JSON or POST inputs, invoke appropriate services, and output clean JSON responses (`header('Content-Type: application/json')`).

---

## 3. Web Server, Docker Stack & Selective Proxy Architecture

### Caddy + `php:8.2-apache` + MariaDB 10.11 Setup
The production stack under `/srv/stacks/absocks` runs **Caddy (`caddy:2-alpine`)** as the HTTPS reverse proxy (automatic Let's Encrypt TLS and `X-Forwarded-Proto`) in front of **`absocks-web` (`php:8.2-apache`, `mem_limit: 192m`, OPcache enabled)** and **`absocks-db` (`mariadb:10.11`, `mem_limit: 192m`, `innodb_buffer_pool_size=64M`)**.

### `.htaccess` Invariant Rules
Keep `.htaccess` rules clean and standard:
- **`uploads/.htaccess` Policy**: Kept minimal with only script execution blocking (`<FilesMatch "\.(php|php[3-8]?|phtml|pl|py|cgi|asp|sh)$"> Require all denied </FilesMatch>`) and `Options -Indexes`.
- Avoid exotic directives (`Options -ExecCGI`, `php_flag`, `ForceType`) so both Docker Apache and local dev environments stay consistent.

### Native WebP Delivery (and Legacy `/img.php`)
- `php:8.2-apache` natively serves `.webp` files with `Content-Type: image/webp`, so root `.htaccess` no longer rewrites `.webp` requests to `/img.php`.
- `img.php` remains in the repository for legacy compatibility (validates path via `realpath`, sets `Content-Type: image/webp`, 1-year `Cache-Control`, `ETag`/`304`), while all static images (WebP, JPG, PNG, GIF, SVG) are served directly by Apache without invoking PHP.

### Selective Internal Proxy (`vpn-proxy` on `vpn_net`)
- Container `vpn-proxy` (`teddysun/xray:latest`, `mem_limit: 64m`) exposes internal HTTP/SOCKS5 ports on `vpn_net` and `127.0.0.1:10808/10809` without `TUN` mode or OS-wide routing changes.
- Only **Gemini AI** (`GEMINI_PROXY_URL=http://vpn-proxy:10809`) and planned **Telegram Bot / Mini App** integrations use `vpn-proxy`; **Zarinpal**, **FarazSMS**, **Caddy**, **SSH**, and normal web traffic remain 100% direct. Global `http_proxy`/`https_proxy` variables are never set.

---

## 4. Database Connection & Timezone Synchronization

The database layer is managed through a lightweight PDO singleton in `app/core/db.php`:
- **Singleton Connection**: `db()` returns a shared `PDO` instance configured with `ATTR_ERRMODE => ERRMODE_EXCEPTION` and `ATTR_DEFAULT_FETCH_MODE => FETCH_ASSOC`.
- **Dynamic Timezone Synchronization**: MariaDB/MySQL containers may run in `UTC`, while PHP defaults to `Asia/Tehran` (`UTC+3:30`). Without synchronization, database timestamps (`CURRENT_TIMESTAMP`) differ by 3.5 hours from PHP's `time()`, causing rate limits and token expiry checks to fail.
- **Fix**: Upon PDO connection, `db()` calculates PHP's current timezone offset and immediately executes `SET time_zone = '+HH:MM'` on the MySQL session, ensuring complete synchronization.

---

## 5. Domain Mailbox & Email Architecture

The email subsystem operates on two distinct layers:
1. **System & Authentication SMTP (`EmailService.php`)**:
   - Dispatches transactional customer verification codes (OTP) using global credentials from `config.php` (`SMTP_HOST`, `SMTP_PORT`, etc.).
   - Full SMTP conversation is captured and logged into `email_log.debug_info`.
2. **Domain Mailboxes & Webmail Client (`MailboxService.php`, `admin/emails.php`)**:
   - Manages custom domain mailboxes (`info@`, `support@`) stored in `email_accounts`.
   - Passwords encrypted at rest using AES-256-GCM via `encryptMailboxSecret()`.
   - Connects to IMAP via PHP extension with multipart MIME body extraction and XSS sanitization.
   - Dispatches rich HTML emails via authenticated SMTP with official store branding and account signatures.
   - Live socket diagnostics (`testConnection()`) testing both IMAP and SMTP ports.

---

## 6. System Diagnostics, Host Health & Unified Log Studio (`DiagnosticService.php`)

To guarantee long-term stability and observability on the 1 GB RAM VPS directly from the admin panel, the diagnostics subsystem was consolidated into a unified service:
1. **VPS Storage & Database Quota Monitoring**:
   - Tracks soft operational budgets (**1 GB soft database budget** and **5 GB soft uploads/app budget** within the 20 GB VPS disk).
   - `DiagnosticService::getServerHealthMetrics()` measures live database size using `information_schema.TABLES` and tracks recursive byte counts across all upload directories (`products`, `branding`, `card_to_card`, `expenses`, `tmp`).
   - Visual progress gauges provide early warnings before storage usage approaches the 20 GB VPS disk budget.
2. **Server Environment & Invariant Auditing**:
   - Real-time audit of PHP runtime constraints (`memory_limit`, `upload_max_filesize`, `max_execution_time`).
   - Validates existence and functioning of critical PHP extensions: `pdo_mysql`, `curl`, `mbstring`, `gd` (specifically `imagewebp` for WebP generation), `openssl`, and `imap`.
   - Continuous verification of clock synchronization between PHP and MySQL session (`drift_seconds <= 60`).
3. **Safe Outbound Connectivity Testing**:
   - `DiagnosticService::testConnectivity()` executes non-destructive diagnostic probes:
     - Faraz SMS balance & credit check without decrementing wallet funds.
     - OTP pattern validation checking remote variable definitions.
     - SMTP live socket handshake verifying STARTTLS and credentials.
     - MySQL database query roundtrip ping latency in milliseconds.
     - Outbound HTTP probe verifying reachability of Zarinpal payment gateway.
4. **Unified Error & Security Logging**:
   - `storage_errors.log` parser reading and categorizing fatal PHP exceptions and PDO connection dropouts with 1-click log rotation/clearing.
   - Centralized viewer for `admin_audit_logs` tracking sensitive administrative actions.
   - Unified notification log viewer (`sms_log` and `email_log`) with keyword search and debug payload inspectors.
   - Housekeeping tool (`cleanTemporaryUploads()`) garbage-collecting temporary card-to-card upload receipts older than 24 hours.

---

## 7. Front-End Component Registry & Client Framework (`AB-Kit`)

To strictly uphold Rule 11 (Reuse-First Protocol & Anti-Duplication Invariant) and eliminate scattered JavaScript and inline CSS:
1. **AB-Kit Client Library (`assets/js/ab-kit.js`)**:
   - Single Source of Truth for formatters (`AB.fmt.faDigits`, `AB.fmt.price`, `AB.fmt.bytes`, `AB.fmt.esc`, `AB.fmt.normalizeText`).
   - Accessible Toast Notification Center (`AB.toast` / `window.showToast`) with CSS micro-animations.
   - Declarative Modals (`AB.modal` via `data-ab-modal-open` / `data-ab-modal-close`) and live client-side table filter (`AB.tableFilter` via `data-ab-table-filter`).
   - Lightweight AJAX fetch helper (`AB.api`) with automatic CSRF header injection.
2. **Provider-Based Search Architecture (`SearchService.php`, `ajax/admin_search.php`, `AB.autocomplete`)**:
   - Pluggable provider system for administrative search (`tags`, `products`, `customers`, `orders`).
   - Multi-token autocomplete and live suggestions via `AB.autocomplete`.
3. **Server-Side Presentation Component Engine (`app/core/functions.php`, `views/admin/components/`)**:
   - Global `component(string $name, array $props)` renderer ensuring 100% view purity (0 SQL queries, 0 DB mutations).
   - Core presentation components: `kpi_card`, `kpi_grid`, `nav_tabs`, `empty_state`, `badge`.
4. **CSS Tokens & Cache-Busting**:
   - Centralized `:root` design tokens in `assets/css/admin.css` and shared UI kit `assets/css/admin-components.css`.
   - Asset helpers `asset()` and `assetUrl()` appending mtime timestamps (`?v=1.32.2.<mtime>`) for reliable browser cache invalidation without server-side build steps.

---

## 8. SEO, Generative Engine Optimization (GEO) & Machine Protocols

To ensure maximum organic search visibility and full discoverability across modern AI search engines (ChatGPT Search, Perplexity, Claude, Gemini):
1. **English Slug Architecture & Domain Mapping Helper (`ab-kit.js`, `SeoService.php`)**:
   - Standardizes product and category URLs to clean, lowercase ASCII kebab-case (`/product/cotton-crew-socks-deer-navy`).
   - Domain dictionary in `assets/js/ab-kit.js` automatically maps Persian sock terms (cuff heights, fibers, demographics, patterns, colors) to standard English terms with 1-click suggestion in admin workstations.
   - Server-side sanitizer `sanitizeEnglishSlug()` prevents non-ASCII and percent-encoded characters from persisting to database.
   - Automatic 301 redirection tracking (`url_redirects`) seamlessly preserves link equity on slug transitions.
2. **Product Entity Enrichment & Schema.org / Merchant Center (`SeoService.php`)**:
   - `products` schema enriched with `barcode` (GTIN-13/UPC), `mpn`, `brand_name`, `gender`, `cuff_height`, and `pattern`.
   - Injected into `schema.org/Product` JSON-LD with Rial pricing (`IRR`), real-time stock availability, 7-day merchant return policy (`hasMerchantReturnPolicy`), and shipping lead time.
   - Injected `schema.org/FAQPage` structured data grounded in product facts (washing temperatures, cuff elastic durability, shrinkage, shoe size conversion) paired with accessible HTML `<details>` accordions on storefront product views.
3. **Core Web Vitals & LCP Preloading (`views/layout/header.php`)**:
   - Injects `<link rel="preload" as="image" href="..." type="image/webp" fetchpriority="high">` for the hero product image, eliminating Largest Contentful Paint delays.
   - Enforces standardized Open Graph social share dimensions (1200x630).
4. **GEO Rate Protection & AI Agent Manifest (`app/controllers/site/llms.php`, `.well-known/`)**:
   - `/llms.txt` and `/llms-full.txt` serve high-density Markdown catalogs for AI engines with conditional GET support (`ETag` and `HTTP 304 Not Modified`) plus `Cache-Control` headers, protecting VPS bandwidth (`100 GB/month`).
   - Deploys `.well-known/ai-plugin.json` and `.well-known/openapi.yaml` for autonomous AI agents to query live stock and product specs programmatically.


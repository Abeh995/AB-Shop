/**
 * AB-Socks Central Media Library Controller (assets/js/admin-media.js)
 * Handles folder tree & mobile chips, live filtering, drag-and-drop upload with
 * partial-error reporting, 30-day Trash Bin (restore / permanent delete / empty),
 * safe rename, bulk Move to Trash & ZIP download, Reorganizer dry-run/batch modal,
 * Desktop Inspector / Mobile Bottom-Sheet, and Gemini Auto-Alt.
 */
(function () {
    'use strict';

    const page = document.getElementById('abMediaPage');
    if (!page) return;

    const QUOTA_BYTES = 1610612736; // 1.5 GB shared hosting quota

    const grid = document.getElementById('abMediaGrid');
    const gridWrap = document.getElementById('abMediaGridWrap');
    const workspace = document.getElementById('abMediaWorkspace');
    const inspector = document.getElementById('abMediaInspector');
    const backdrop = document.getElementById('abMediaBackdrop');
    const bulkbar = document.getElementById('abMediaBulkbar');
    const trashBanner = document.getElementById('abMediaTrashBanner');
    const breadcrumbEl = document.getElementById('abMediaBreadcrumb');
    const resultCountEl = document.getElementById('abMediaResultCount');

    const FOLDER_LABELS = {
        all: 'همه تصاویر',
        products: 'محصولات',
        branding: 'برندینگ و بنرها',
        brands: 'لیبل برندها',
        trash: 'سطل زباله'
    };

    const initPaginationEl = document.getElementById('abMediaPagination');
    function getPerPage() {
        return window.innerWidth < 768 ? 12 : 24;
    }

    const state = {
        mode: 'folder',      // 'folder' | 'no_brand' | 'orphan' | 'trash'
        folder: 'all',
        brand: 'all',
        productSlug: '',
        color: 'all',
        usage: 'all',
        alpha: 'all',
        search: '',
        sort: 'newest',
        page: Number(initPaginationEl?.dataset.page || 1),
        perPage: Number(initPaginationEl?.dataset.perPage || 0) || getPerPage(),
        totalItems: Number(initPaginationEl?.dataset.totalItems || 0),
        totalPages: Math.max(1, Number(initPaginationEl?.dataset.totalPages || 1)),
        loadingMore: false,
        selectedIds: new Set(),
        activeAsset: null,
        items: [],
        folderTree: null
    };

    function observeGridImages() {
        if (window.ABMediaImgQueue && typeof window.ABMediaImgQueue.observe === 'function') {
            window.ABMediaImgQueue.observe(grid);
            return;
        }
        // Safe fallback if shared queue script is unavailable
        grid.querySelectorAll('img[data-src]').forEach((img) => {
            if (img.dataset.abLoaded === '1') return;
            img.src = img.dataset.src;
            img.dataset.abLoaded = '1';
            const wrap = img.closest('.ab-media-card__thumb');
            if (wrap) wrap.classList.remove('is-img-loading');
        });
    }

    let searchTimer = null;
    let confirmDialogEl = null;

    // =========================================================================
    // Reusable ABKit-style Confirmation Dialog (zero browser confirm())
    // =========================================================================
    function ensureConfirmDialog() {
        if (confirmDialogEl) return confirmDialogEl;
        confirmDialogEl = document.createElement('dialog');
        confirmDialogEl.className = 'ab-confirm-modal';
        confirmDialogEl.innerHTML = `
            <div class="ab-confirm">
                <h3 class="ab-confirm__title" id="abConfirmTitle"></h3>
                <p class="ab-confirm__message" id="abConfirmMessage"></p>
                <ul class="ab-confirm__list" id="abConfirmList" hidden></ul>
                <div class="ab-confirm__actions">
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abConfirmCancelBtn">انصراف</button>
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--primary" id="abConfirmOkBtn">تایید</button>
                </div>
            </div>`;
        document.body.appendChild(confirmDialogEl);
        return confirmDialogEl;
    }

    function askConfirm(opts) {
        return new Promise((resolve) => {
            const dlg = ensureConfirmDialog();
            const titleEl = dlg.querySelector('#abConfirmTitle');
            const msgEl = dlg.querySelector('#abConfirmMessage');
            const listEl = dlg.querySelector('#abConfirmList');
            const okBtn = dlg.querySelector('#abConfirmOkBtn');
            const cancelBtn = dlg.querySelector('#abConfirmCancelBtn');

            titleEl.textContent = opts.title || 'تایید عملیات';
            msgEl.textContent = opts.message || '';

            const items = Array.isArray(opts.items) ? opts.items : [];
            if (items.length > 0) {
                listEl.innerHTML = items.map(it => `<li>${AB.fmt.esc(it)}</li>`).join('');
                listEl.hidden = false;
            } else {
                listEl.innerHTML = '';
                listEl.hidden = true;
            }

            okBtn.textContent = opts.confirmText || 'تایید';
            cancelBtn.textContent = opts.cancelText || 'انصراف';
            okBtn.classList.toggle('ab-btn--danger', Boolean(opts.danger));
            okBtn.classList.toggle('ab-btn--primary', !opts.danger);

            let settled = false;
            const finish = (val) => {
                if (settled) return;
                settled = true;
                dlg.close();
                okBtn.removeEventListener('click', onOk);
                cancelBtn.removeEventListener('click', onCancel);
                dlg.removeEventListener('cancel', onCancel);
                resolve(val);
            };
            const onOk = () => finish(true);
            const onCancel = () => finish(false);

            okBtn.addEventListener('click', onOk);
            cancelBtn.addEventListener('click', onCancel);
            dlg.addEventListener('cancel', onCancel);
            dlg.showModal();
        });
    }

    function setBtnLoading(btn, loading, busyText) {
        if (!btn) return;
        if (loading) {
            if (!btn.dataset.origText) btn.dataset.origText = btn.textContent;
            btn.disabled = true;
            btn.classList.add('is-loading');
            if (busyText) btn.textContent = busyText;
        } else {
            btn.disabled = false;
            btn.classList.remove('is-loading');
            if (btn.dataset.origText) {
                btn.textContent = btn.dataset.origText;
                delete btn.dataset.origText;
            }
        }
    }

    // =========================================================================
    // Folder Tree & Mobile Chips
    // =========================================================================
    function renderFolderTreeError(message) {
        const brandTreeEl = document.getElementById('abMediaBrandTree');
        if (brandTreeEl) {
            brandTreeEl.innerHTML = `<li class="ab-media-tree__hint ab-media-tree__hint--error">${AB.fmt.esc(message)}</li>`;
        }
    }

    async function fetchFolderTree() {
        const fallbackMsg = 'دسته‌بندی برندها در دسترس نیست (ابتدا مایگریشن 042 را اجرا کنید)';
        try {
            const res = await fetch('/ajax/admin_media.php?action=folder_tree', { credentials: 'same-origin' });
            const data = await res.json();
            if (!data || !data.ok) {
                renderFolderTreeError((data && data.error) ? data.error : fallbackMsg);
                return;
            }
            state.folderTree = data;
            renderFolderTree(data);
        } catch (err) {
            renderFolderTreeError(fallbackMsg);
        }
    }

    function setCountNodes(attr, value) {
        document.querySelectorAll(`[${attr}]`).forEach(el => {
            if (el.getAttribute(attr) === value.key) {
                el.textContent = AB.fmt.faDigits(value.count);
            }
        });
    }

    function renderFolderTree(tree) {
        const folders = Array.isArray(tree.folders) ? tree.folders : [];
        const byKey = {};
        folders.forEach(f => { byKey[f.key] = f; });

        const counts = [
            { key: 'all', count: tree.total_active || 0 },
            { key: 'products', count: (byKey.products && byKey.products.count) || 0 },
            { key: 'branding', count: (byKey.branding && byKey.branding.count) || 0 },
            { key: 'brands', count: (byKey.brands && byKey.brands.count) || 0 },
            { key: 'no_brand', count: tree.no_brand_count || 0 },
            { key: 'orphan', count: tree.orphan_count || 0 },
            { key: 'trash', count: tree.trash_count || 0 }
        ];
        counts.forEach(c => {
            setCountNodes('data-tree-count', c);
            setCountNodes('data-chip-count', c);
        });

        const brands = (byKey.products && Array.isArray(byKey.products.brands)) ? byKey.products.brands : [];

        // Desktop brand tree under Products
        const brandTreeEl = document.getElementById('abMediaBrandTree');
        if (brandTreeEl) {
            if (brands.length === 0) {
                brandTreeEl.innerHTML = '<li class="ab-media-tree__hint">هنوز برندی سازماندهی نشده است</li>';
            } else {
                brandTreeEl.innerHTML = brands.map(b => {
                    const slug = String(b.slug || '');
                    const isActive = state.mode === 'folder' && state.folder === 'products' && state.brand === slug;
                    return `
                        <li>
                            <button type="button" class="ab-media-tree__item${isActive ? ' is-active' : ''}"
                                    data-nav-mode="folder" data-nav-folder="products" data-nav-brand="${AB.fmt.esc(slug)}">
                                <span class="ab-media-tree__label" dir="ltr">${AB.fmt.esc(slug)}</span>
                                <span class="ab-media-tree__badge">${AB.fmt.faDigits(b.count || 0)}</span>
                            </button>
                        </li>`;
                }).join('');
            }
        }

        // Mobile brand chips
        const mobileBrandsEl = document.getElementById('abMediaMobileBrands');
        if (mobileBrandsEl) {
            mobileBrandsEl.innerHTML = brands.map(b => {
                const slug = String(b.slug || '');
                const isActive = state.mode === 'folder' && state.folder === 'products' && state.brand === slug;
                return `
                    <button type="button" class="ab-media-chip${isActive ? ' is-active' : ''}"
                            data-nav-mode="folder" data-nav-folder="products" data-nav-brand="${AB.fmt.esc(slug)}">
                        <span dir="ltr">${AB.fmt.esc(slug)}</span>
                        <span class="ab-media-chip__count">${AB.fmt.faDigits(b.count || 0)}</span>
                    </button>`;
            }).join('');
        }

        syncActiveNavHighlights();
    }

    function syncActiveNavHighlights() {
        document.querySelectorAll('[data-nav-mode]').forEach(el => {
            const m = el.dataset.navMode;
            const f = el.dataset.navFolder || 'all';
            const b = el.dataset.navBrand || 'all';
            const active = (m === state.mode) &&
                (m !== 'folder' || (f === state.folder && b === state.brand));
            el.classList.toggle('is-active', active);
        });

        const folderSel = document.getElementById('abMediaFolderSelect');
        if (folderSel && state.mode !== 'trash') {
            folderSel.value = state.folder === 'trash' ? 'all' : state.folder;
        }
        const usageSel = document.getElementById('abMediaUsageSelect');
        if (usageSel && state.mode === 'orphan') {
            usageSel.value = 'orphan';
        }
        if (trashBanner) {
            trashBanner.hidden = state.mode !== 'trash';
        }
        const bulkDeleteBtn = document.getElementById('abMediaBulkDeleteBtn');
        if (bulkDeleteBtn) {
            bulkDeleteBtn.hidden = state.mode === 'trash';
        }
        const bulkZipBtn = document.getElementById('abMediaBulkZipBtn');
        if (bulkZipBtn) {
            bulkZipBtn.hidden = state.mode === 'trash';
        }
    }

    function navigateTo(opts) {
        state.mode = opts.mode || 'folder';
        state.folder = opts.folder || 'all';
        state.brand = opts.brand || 'all';
        state.productSlug = opts.productSlug || '';
        state.usage = state.mode === 'orphan' ? 'orphan' : (opts.usage || 'all');
        state.page = 1;
        state.selectedIds.clear();
        updateBulkbar();
        closeInspector();
        syncActiveNavHighlights();
        renderBreadcrumb();
        fetchMediaList();
    }

    function renderBreadcrumb() {
        if (!breadcrumbEl) return;
        const crumbs = [];
        crumbs.push({ label: 'همه تصاویر', action: () => navigateTo({ mode: 'folder', folder: 'all', brand: 'all' }) });

        if (state.mode === 'trash') {
            crumbs.push({ label: 'سطل زباله', current: true });
        } else if (state.mode === 'orphan') {
            crumbs.push({ label: 'بلااستفاده / یتیم', current: true });
        } else if (state.mode === 'no_brand') {
            crumbs.push({ label: 'محصولات', action: () => navigateTo({ mode: 'folder', folder: 'products', brand: 'all' }) });
            crumbs.push({ label: 'بدون برند', current: true });
        } else if (state.folder !== 'all') {
            const label = FOLDER_LABELS[state.folder] || state.folder;
            const hasBrand = state.brand && state.brand !== 'all';
            crumbs.push({
                label,
                current: !hasBrand && !state.productSlug,
                action: hasBrand ? () => navigateTo({ mode: 'folder', folder: state.folder, brand: 'all' }) : null
            });
            if (hasBrand) {
                const brandLabel = state.brand === '__none__' ? 'بدون برند' : state.brand;
                crumbs.push({
                    label: brandLabel,
                    dir: state.brand === '__none__' ? 'rtl' : 'ltr',
                    current: !state.productSlug,
                    action: state.productSlug ? () => navigateTo({ mode: 'folder', folder: state.folder, brand: state.brand }) : null
                });
            }
            if (state.productSlug) {
                crumbs.push({ label: state.productSlug, dir: 'ltr', current: true });
            }
        } else {
            crumbs[0].current = true;
        }

        breadcrumbEl.innerHTML = crumbs.map((c, idx) => {
            const sep = idx > 0 ? '<span class="ab-media-breadcrumb__sep">/</span>' : '';
            const dir = c.dir ? ` dir="${c.dir}"` : '';
            return `${sep}<button type="button" class="ab-media-breadcrumb__item${c.current ? ' is-current' : ''}" data-crumb-idx="${idx}"${dir}>${AB.fmt.esc(c.label)}</button>`;
        }).join('');

        breadcrumbEl.querySelectorAll('[data-crumb-idx]').forEach(btn => {
            const idx = Number(btn.dataset.crumbIdx);
            const c = crumbs[idx];
            if (c && typeof c.action === 'function' && !c.current) {
                btn.addEventListener('click', c.action);
            }
        });
    }

    // =========================================================================
    // Media Listing & Rendering
    // =========================================================================
    async function fetchMediaList(append = false) {
        const isTrash = state.mode === 'trash';
        if (append) {
            if (state.loadingMore || state.page >= state.totalPages) return;
            state.loadingMore = true;
            const moreBtn = document.getElementById('abMediaLoadMoreBtn');
            if (moreBtn) setBtnLoading(moreBtn, true, 'در حال بارگذاری...');
        } else {
            state.page = 1;
            state.perPage = getPerPage();
        }

        const targetPage = append ? (state.page + 1) : state.page;
        const params = new URLSearchParams({
            action: isTrash ? 'trash_list' : 'list',
            color: state.color,
            alpha: state.alpha,
            q: state.search,
            sort: state.sort,
            page: String(targetPage),
            per_page: String(state.perPage)
        });
        if (!isTrash) {
            params.set('folder', state.folder);
            params.set('brand', state.mode === 'no_brand' ? '__none__' : state.brand);
            if (state.productSlug) params.set('product_slug', state.productSlug);
            params.set('usage', state.mode === 'orphan' ? 'orphan' : state.usage);
            if (state.mode === 'orphan') params.set('orphan', '1');
        }

        try {
            const res = await fetch('/ajax/admin_media.php?' + params.toString(), { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'خطا در دریافت لیست');

            const fetched = Array.isArray(data.items) ? data.items : [];
            const pg = data.pagination || {};
            const totalItems = Number(pg.total_items ?? pg.total ?? fetched.length);
            const totalPages = Math.max(1, Number(pg.total_pages || 1));

            state.page = Number(pg.page || targetPage);
            state.totalItems = totalItems;
            state.totalPages = totalPages;

            renderKpis(data.kpis);
            if (append) {
                state.items = state.items.concat(fetched);
                appendGridItems(fetched);
            } else {
                state.items = fetched;
                renderGrid(state.items);
            }
            renderPagination({
                page: state.page,
                total_items: state.totalItems,
                total_pages: state.totalPages
            });
            if (resultCountEl) {
                resultCountEl.textContent = AB.fmt.faDigits(totalItems) + ' مورد';
            }
            observeGridImages();
        } catch (err) {
            AB.toast(err.message || 'خطا در بارگذاری گالری', 'error');
            if (append) {
                renderPagination({
                    page: state.page,
                    total_items: state.totalItems,
                    total_pages: state.totalPages
                });
            }
        } finally {
            state.loadingMore = false;
        }
    }

    function renderKpis(kpis) {
        if (!kpis) return;
        const totalEl = document.getElementById('kpiTotalCount');
        const sizeEl = document.getElementById('kpiTotalSize');
        const orphanEl = document.getElementById('kpiOrphanCount');
        const altEl = document.getElementById('kpiMissingAlt');
        const trashEl = document.getElementById('kpiTrashCount');
        const quotaTextEl = document.getElementById('kpiQuotaText');
        const quotaProgEl = document.getElementById('kpiQuotaProgress');
        const genThumbsBtn = document.getElementById('abMediaGenThumbsBtn');

        if (totalEl) totalEl.textContent = AB.fmt.faDigits(kpis.total_count || 0) + ' فایل';
        if (sizeEl) sizeEl.textContent = AB.fmt.bytes(kpis.total_bytes || 0);
        if (orphanEl) orphanEl.textContent = AB.fmt.faDigits(kpis.orphan_count || 0) + ' مورد';
        if (altEl) altEl.textContent = AB.fmt.faDigits(kpis.missing_alt_count ?? kpis.no_alt_count ?? 0) + ' مورد';
        if (trashEl) trashEl.textContent = AB.fmt.faDigits(kpis.trash_count || 0) + ' فایل';

        if (genThumbsBtn && kpis.missing_thumbs_count !== undefined && !genThumbsBtn.classList.contains('is-loading')) {
            const missingCount = Number(kpis.missing_thumbs_count || 0);
            page.dataset.missingThumbs = String(missingCount);
            genThumbsBtn.hidden = missingCount <= 0;
            if (missingCount > 0) {
                genThumbsBtn.textContent = `ساخت بندانگشتی‌ها (${AB.fmt.faDigits(missingCount)})`;
            }
        }

        const pct = Math.min(100, Math.round(((Number(kpis.total_bytes || 0) / QUOTA_BYTES) * 1000)) / 10);
        if (quotaTextEl) quotaTextEl.textContent = AB.fmt.faDigits(pct) + '٪ از ۱.۵ GB';
        if (quotaProgEl) {
            quotaProgEl.value = pct;
            quotaProgEl.classList.toggle('is-warn', pct >= 65 && pct < 85);
            quotaProgEl.classList.toggle('is-danger', pct >= 85);
        }
    }

    function buildCardHtml(item, isTrashMode) {
        const id = Number(item.id);
        const isTrash = isTrashMode || Boolean(item.deleted_at);
        const checked = state.selectedIds.has(id) ? 'checked' : '';
        const selectedCls = (state.activeAsset && Number(state.activeAsset.id) === id) ? 'is-selected' : '';
        const dims = Number(item.width) > 0 ? `${AB.fmt.faDigits(item.width)}×${AB.fmt.faDigits(item.height)}` : 'SVG';
        const kb = AB.fmt.faDigits(Math.round(Number(item.file_size || 0) / 1024)) + ' KB';
        const displayTitle = (item.title && item.title.trim() !== '') ? item.title : item.filename;
        const colorFamily = item.color_family && item.color_family !== 'all' ? item.color_family : '';
        const dotHtml = colorFamily ? `<span class="ab-color-dot ab-color-dot--${AB.fmt.esc(colorFamily)}" title="${AB.fmt.esc(colorFamily)}"></span>` : '';
        const thumbUrl = item.thumb_url || item.url;

        let badgesHtml = '';
        if (isTrash) {
            const daysRem = item.days_remaining !== undefined ? Number(item.days_remaining) : 30;
            badgesHtml = `<span class="ab-media-badge ab-media-badge--danger">${AB.fmt.faDigits(daysRem)} روز باقی‌مانده</span>`;
        } else {
            const alphaBadge = Number(item.has_alpha) === 1 ? '<span class="ab-media-badge ab-media-badge--alpha">شفاف</span>' : '<span></span>';
            const usageBadge = Number(item.usage_count) === 0
                ? '<span class="ab-media-badge ab-media-badge--orphan">یتیم</span>'
                : `<span class="ab-media-badge">${AB.fmt.faDigits(item.usage_count)} محصول</span>`;
            badgesHtml = alphaBadge + usageBadge;
        }

        const trashActions = isTrash ? `
            <div class="ab-media-card__trash-actions">
                <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" data-trash-restore="${id}">بازگردانی</button>
                <button type="button" class="ab-btn ab-btn--sm ab-btn--danger" data-trash-delete="${id}">حذف دائم</button>
            </div>` : '';

        return `
            <article class="ab-media-card${isTrash ? ' is-trashed' : ''} ${selectedCls}" data-asset-id="${id}">
                <div class="ab-media-card__thumb ab-checkerboard is-img-loading">
                    <label class="ab-media-card__check" title="انتخاب">
                        <input type="checkbox" class="ab-media-select-cb" value="${id}" ${checked}>
                    </label>
                    <img data-src="${AB.fmt.esc(thumbUrl)}"${item.batch_key ? ' data-batch-key="' + AB.fmt.esc(item.batch_key) + '"' : ''} alt="" decoding="async">
                    <div class="ab-media-card__img-fallback">
                        <span class="ab-media-card__img-fallback-label">خطا در بارگذاری</span>
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--outline ab-media-img-retry">تلاش مجدد</button>
                    </div>
                    <div class="ab-media-card__badges">${badgesHtml}</div>
                </div>
                <div class="ab-media-card__meta">
                    <div class="ab-media-card__title-row">${dotHtml}<div class="ab-media-card__name" title="${AB.fmt.esc(item.filename)}">${AB.fmt.esc(displayTitle)}</div></div>
                    <div class="ab-media-card__sub"><span>${dims}</span><span>${kb}</span></div>
                    ${trashActions}
                </div>
            </article>`;
    }

    function renderGrid(items) {
        if (!items || items.length === 0) {
            const title = state.mode === 'trash'
                ? 'سطل زباله خالی است.'
                : 'هیچ تصویری با فیلترهای فعلی یافت نشد.';
            const sub = state.mode === 'trash'
                ? 'تصاویر حذف‌شده به مدت ۳۰ روز در اینجا نگهداری می‌شوند.'
                : 'فیلترها را تغییر دهید یا تصویر جدیدی آپلود کنید.';
            grid.innerHTML = `<div class="ab-media-empty"><strong class="ab-media-empty__title">${AB.fmt.esc(title)}</strong><span class="ab-media-empty__sub">${AB.fmt.esc(sub)}</span></div>`;
            return;
        }

        const isTrashMode = state.mode === 'trash';
        grid.innerHTML = items.map(item => buildCardHtml(item, isTrashMode)).join('');
        grid.querySelectorAll('.ab-media-card').forEach((card, idx) => {
            card._assetData = items[idx];
        });
    }

    function appendGridItems(items) {
        if (!items || items.length === 0) return;
        const isTrashMode = state.mode === 'trash';
        const existingIds = new Set(
            Array.from(grid.querySelectorAll('.ab-media-card[data-asset-id]'))
                .map(el => el.dataset.assetId)
        );
        const fresh = items.filter(item => !existingIds.has(String(item.id)));
        if (fresh.length === 0) return;
        const wrap = document.createElement('div');
        wrap.innerHTML = fresh.map(item => buildCardHtml(item, isTrashMode)).join('');
        Array.from(wrap.children).forEach((card, idx) => {
            card._assetData = fresh[idx];
            grid.appendChild(card);
        });
    }

    function renderPagination(pg) {
        const box = document.getElementById('abMediaPagination');
        if (!box) return;
        const loadedCount = grid.querySelectorAll('.ab-media-card').length;
        const totalItems = Number((pg && (pg.total_items ?? pg.total)) || 0);
        const currentPage = Number((pg && pg.page) || 1);
        const totalPages = Math.max(1, Number((pg && pg.total_pages) || 1));

        box.dataset.page = String(currentPage);
        box.dataset.perPage = String(state.perPage);
        box.dataset.totalItems = String(totalItems);
        box.dataset.totalPages = String(totalPages);

        const remaining = Math.max(0, totalItems - loadedCount);
        const hasMore = currentPage < totalPages && remaining > 0;

        if (!hasMore) {
            box.innerHTML = '';
            return;
        }

        box.innerHTML = `<button type="button" class="ab-btn ab-btn--outline ab-media-load-more" id="abMediaLoadMoreBtn" data-next-page="${currentPage + 1}">بارگذاری بیشتر (${AB.fmt.faDigits(remaining)} باقی‌مانده)</button>`;
        const btn = box.querySelector('#abMediaLoadMoreBtn');
        if (btn) {
            btn.addEventListener('click', () => fetchMediaList(true));
        }
    }

    // =========================================================================
    // Inspector Panel (Desktop Side / Mobile Bottom-Sheet)
    // =========================================================================
    function renderInspectorPath(asset) {
        const box = document.getElementById('abInspectorPathLinks');
        if (!box) return;
        const parts = [];
        const folder = asset.folder || 'products';
        parts.push({ label: FOLDER_LABELS[folder] || folder, mode: 'folder', folder, brand: 'all', slug: '' });
        if (asset.brand_slug) {
            parts.push({ label: asset.brand_slug, dir: 'ltr', mode: 'folder', folder, brand: asset.brand_slug, slug: '' });
        }
        if (asset.product_slug) {
            parts.push({ label: asset.product_slug, dir: 'ltr', mode: 'folder', folder, brand: asset.brand_slug || 'all', slug: asset.product_slug });
        }

        box.innerHTML = parts.map((p, idx) => {
            const sep = idx > 0 ? '<span class="ab-media-breadcrumb__sep">/</span>' : '';
            const dir = p.dir ? ` dir="${p.dir}"` : '';
            return `${sep}<button type="button" class="ab-media-path-link" data-path-idx="${idx}"${dir}>${AB.fmt.esc(p.label)}</button>`;
        }).join('');

        box.querySelectorAll('[data-path-idx]').forEach(btn => {
            const p = parts[Number(btn.dataset.pathIdx)];
            if (p) {
                btn.addEventListener('click', () => navigateTo({
                    mode: p.mode,
                    folder: p.folder,
                    brand: p.brand,
                    productSlug: p.slug
                }));
            }
        });
    }

    function openInspector(asset) {
        if (!asset) return;
        state.activeAsset = asset;
        const isTrash = state.mode === 'trash' || Boolean(asset.deleted_at);

        workspace.classList.remove('is-inspector-closed');
        if (window.innerWidth < 768) {
            inspector.classList.add('is-mobile-open');
            backdrop.classList.add('is-open');
        }

        grid.querySelectorAll('.ab-media-card').forEach(c => {
            c.classList.toggle('is-selected', Number(c.dataset.assetId) === Number(asset.id));
        });

        document.getElementById('abInspectorImg').src = asset.url;
        document.getElementById('abSpecDims').textContent = Number(asset.width) > 0
            ? `${AB.fmt.faDigits(asset.width)}×${AB.fmt.faDigits(asset.height)}` : 'SVG';
        document.getElementById('abSpecSize').textContent = AB.fmt.bytes(asset.file_size);
        document.getElementById('abSpecAlpha').textContent = Number(asset.has_alpha) === 1 ? 'دارد (RGBA)' : 'ندارد';
        document.getElementById('abSpecColor').textContent = asset.dominant_color || asset.color_family || '-';

        renderInspectorPath(asset);

        const renameInput = document.getElementById('abInspRenameInput');
        if (renameInput) {
            const fn = String(asset.filename || '');
            renameInput.value = fn.replace(/\.[^.]+$/, '');
        }

        document.getElementById('abMetaAssetId').value = asset.id;
        document.getElementById('abMetaTitle').value = asset.title || '';
        document.getElementById('abMetaAlt').value = asset.alt_text || '';
        document.getElementById('abMetaTags').value = asset.tags || '';
        document.getElementById('abInspectorDownloadLink').href = asset.url;

        // Toggle active vs trash sections
        const toggleEl = (id, show) => { const el = document.getElementById(id); if (el) el.hidden = !show; };
        toggleEl('abInspectorActiveActions', !isTrash);
        toggleEl('abInspectorBgSection', !isTrash);
        toggleEl('abInspectorRenameBox', !isTrash);
        toggleEl('abInspectorMetaForm', !isTrash);
        toggleEl('abInspectorUsageSection', !isTrash);
        toggleEl('abInspectorActiveFooter', !isTrash);
        toggleEl('abInspectorTrashNotice', isTrash);
        toggleEl('abInspectorTrashFooter', isTrash);

        if (isTrash) {
            const daysEl = document.getElementById('abInspectorTrashDays');
            if (daysEl) {
                const daysRem = asset.days_remaining !== undefined ? Number(asset.days_remaining) : 30;
                daysEl.textContent = `${AB.fmt.faDigits(daysRem)} روز باقی‌مانده`;
            }
        }

        const usagesBox = document.getElementById('abInspectorUsages');
        if (usagesBox) {
            if (!asset.usages || asset.usages.length === 0) {
                usagesBox.innerHTML = '<span class="ab-media-muted-sm">در هیچ محصول یا بخشی استفاده نشده است (یتیم).</span>';
            } else {
                usagesBox.innerHTML = asset.usages.map(u =>
                    `<a class="ab-media-usage-link" href="/admin/${AB.fmt.esc(u.url)}"><span>${AB.fmt.esc(u.label)}</span><span>←</span></a>`
                ).join('');
            }
        }
    }

    function closeInspector() {
        workspace.classList.add('is-inspector-closed');
        inspector.classList.remove('is-mobile-open');
        backdrop.classList.remove('is-open');
        state.activeAsset = null;
        grid.querySelectorAll('.ab-media-card').forEach(c => c.classList.remove('is-selected'));
    }

    function updateBulkbar() {
        const count = state.selectedIds.size;
        bulkbar.classList.toggle('is-visible', count > 0);
        document.getElementById('abMediaBulkCount').textContent = `${AB.fmt.faDigits(count)} مورد انتخاب شده`;
    }

    // =========================================================================
    // Trash, Restore, Permanent Delete & Safe Rename Actions
    // =========================================================================
    async function moveAssetToTrash(asset) {
        if (!asset) return;
        const id = Number(asset.id);
        try {
            await AB.api.post('/ajax/admin_media.php', { action: 'delete', id });
            AB.toast('تصویر به سطل زباله منتقل شد.', 'success');
            closeInspector();
            state.selectedIds.delete(id);
            updateBulkbar();
            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            if (err.status === 409 && err.code === 'in_use') {
                const usages = (err.data && Array.isArray(err.data.usages)) ? err.data.usages : [];
                const labels = usages.map(u => u.label || u.url || 'بخش فعال سایت');
                const ok = await askConfirm({
                    title: 'این تصویر در سایت استفاده شده است',
                    message: 'این تصویر در بخش‌های زیر فعال است. آیا مایلید از محصولات جدا شده و به سطل زباله منتقل شود؟',
                    items: labels,
                    confirmText: 'جدا کردن از محصولات و انتقال به سطل زباله',
                    cancelText: 'انصراف',
                    danger: true
                });
                if (!ok) return;
                try {
                    await AB.api.post('/ajax/admin_media.php', { action: 'delete', id, force: 1 });
                    AB.toast('تصویر از محصولات جدا و به سطل زباله منتقل شد.', 'success');
                    closeInspector();
                    state.selectedIds.delete(id);
                    updateBulkbar();
                    fetchMediaList();
                    fetchFolderTree();
                } catch (e2) {
                    AB.toast(e2.message || 'خطا در انتقال به سطل زباله', 'error');
                }
            } else if (err.status === 403) {
                AB.toast('نشست شما منقضی شده یا خطای CSRF رخ داده است. صفحه را رفرش کنید.', 'error');
            } else {
                AB.toast(err.message || 'خطا در انتقال به سطل زباله', 'error');
            }
        }
    }

    async function restoreAsset(id) {
        try {
            await AB.api.post('/ajax/admin_media.php', { action: 'restore', id });
            AB.toast('فایل با موفقیت بازگردانی شد.', 'success');
            closeInspector();
            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            AB.toast(err.message || 'خطا در بازگردانی فایل', 'error');
        }
    }

    async function permDeleteAsset(id) {
        const ok = await askConfirm({
            title: 'حذف دائمی فایل',
            message: 'این فایل برای همیشه از دیسک و دیتابیس پاک می‌شود و قابل بازگردانی نیست. ادامه می‌دهید؟',
            confirmText: 'حذف دائمی',
            cancelText: 'انصراف',
            danger: true
        });
        if (!ok) return;
        try {
            await AB.api.post('/ajax/admin_media.php', { action: 'permanent_delete', id });
            AB.toast('فایل برای همیشه حذف شد.', 'success');
            closeInspector();
            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            AB.toast(err.message || 'خطا در حذف دائمی', 'error');
        }
    }

    async function handleBulkTrash() {
        const ids = Array.from(state.selectedIds);
        if (ids.length === 0) return;

        const ok = await askConfirm({
            title: 'انتقال گروهی به سطل زباله',
            message: `${AB.fmt.faDigits(ids.length)} تصویر انتخاب‌شده به سطل زباله ۳۰ روزه منتقل شوند؟`,
            confirmText: 'انتقال به سطل زباله',
            cancelText: 'انصراف',
            danger: true
        });
        if (!ok) return;

        const btn = document.getElementById('abMediaBulkDeleteBtn');
        setBtnLoading(btn, true, 'در حال انتقال...');
        try {
            const res = await AB.api.post('/ajax/admin_media.php', { action: 'bulk_trash', ids });
            const trashedCount = Array.isArray(res.trashed) ? res.trashed.length : 0;
            const skipped = Array.isArray(res.skipped_in_use) ? res.skipped_in_use : [];

            if (trashedCount > 0) {
                AB.toast(`${AB.fmt.faDigits(trashedCount)} تصویر به سطل زباله منتقل شد.`, 'success');
                res.trashed.forEach(id => state.selectedIds.delete(Number(id)));
            }

            if (skipped.length > 0) {
                const details = skipped.map(s => {
                    const labels = Array.isArray(s.usages) ? s.usages.map(u => u.label).join('، ') : '';
                    return `#${AB.fmt.faDigits(s.id)}: ${labels || s.error}`;
                });
                const forceOk = await askConfirm({
                    title: `${AB.fmt.faDigits(skipped.length)} تصویر در حال استفاده هستند`,
                    message: 'این موارد به محصولات متصل‌اند. آیا می‌خواهید جدا شوند و به سطل زباله بروند؟',
                    items: details,
                    confirmText: 'جدا کردن از محصولات و انتقال به سطل زباله',
                    cancelText: 'نگه داشتن',
                    danger: true
                });
                if (forceOk) {
                    const forceIds = skipped.map(s => Number(s.id));
                    const r2 = await AB.api.post('/ajax/admin_media.php', { action: 'bulk_trash', ids: forceIds, force: 1 });
                    const n2 = Array.isArray(r2.trashed) ? r2.trashed.length : 0;
                    if (n2 > 0) {
                        AB.toast(`${AB.fmt.faDigits(n2)} تصویر دیگر به سطل زباله منتقل شد.`, 'success');
                        r2.trashed.forEach(id => state.selectedIds.delete(Number(id)));
                    }
                }
            }

            updateBulkbar();
            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            AB.toast(err.message || 'خطا در انتقال گروهی', 'error');
        } finally {
            setBtnLoading(btn, false);
        }
    }

    async function handleEmptyTrash() {
        const ok = await askConfirm({
            title: 'خالی کردن سطل زباله',
            message: 'تمام فایل‌های موجود در سطل زباله برای همیشه حذف می‌شوند. این عملیات غیرقابل بازگشت است.',
            confirmText: 'خالی کردن سطل زباله',
            cancelText: 'انصراف',
            danger: true
        });
        if (!ok) return;

        const btn = document.getElementById('abMediaEmptyTrashBtn');
        setBtnLoading(btn, true, 'در حال پاکسازی...');
        try {
            const res = await AB.api.post('/ajax/admin_media.php', { action: 'empty_trash' });
            AB.toast(`سطل زباله خالی شد (${AB.fmt.faDigits(res.deleted || 0)} فایل پاکسازی شد).`, 'success');
            closeInspector();
            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            AB.toast(err.message || 'خطا در خالی کردن سطل زباله', 'error');
        } finally {
            setBtnLoading(btn, false);
        }
    }

    // =========================================================================
    // Non-SSH Reorganizer Modal (Dry-Run Preview + Batch Loop)
    // =========================================================================
    const reorgModal = document.getElementById('abMediaReorgModal');
    let reorgStopRequested = false;

    function openReorgModal() {
        if (!reorgModal) return;
        reorgStopRequested = false;
        reorgModal.showModal();
    }

    async function runReorgPreview() {
        const btn = document.getElementById('abReorgPreviewBtn');
        const runBtn = document.getElementById('abReorgRunBtn');
        const summary = document.getElementById('abReorgSummary');
        const tableWrap = document.getElementById('abReorgTableWrap');
        const tbody = document.getElementById('abReorgPreviewBody');

        setBtnLoading(btn, true, 'در حال بررسی...');
        try {
            const res = await fetch('/ajax/admin_media.php?action=reorganize_preview&limit=200', { credentials: 'same-origin' });
            const data = await res.json();
            if (!data || !data.ok) {
                throw new Error((data && data.error) ? data.error : 'خطا در دریافت پیش‌نمایش سازماندهی');
            }

            const total = Number(data.total_candidates || 0);
            const items = Array.isArray(data.items) ? data.items : [];
            summary.hidden = false;
            summary.classList.remove('is-error');
            if (total === 0) {
                summary.textContent = 'تمام تصاویر محصولات هم‌اکنون در ساختار استاندارد سازماندهی شده‌اند.';
                tableWrap.hidden = true;
                runBtn.disabled = true;
                return;
            }

            summary.textContent = `${AB.fmt.faDigits(total)} تصویر برای انتقال و نام‌گذاری هوشمند شناسایی شد (نمایش ${AB.fmt.faDigits(items.length)} مورد اول).`;
            tbody.innerHTML = items.map(it => `
                <tr>
                    <td class="ab-reorg__path">${AB.fmt.esc(it.old_path)}</td>
                    <td class="ab-reorg__path ab-reorg__path--new">${AB.fmt.esc(it.new_path)}</td>
                </tr>`).join('');
            tableWrap.hidden = false;
            runBtn.disabled = false;
            document.getElementById('abReorgRemaining').textContent = AB.fmt.faDigits(total);
            reorgModal.dataset.totalCandidates = String(total);
        } catch (err) {
            const errMsg = (err && err.message) ? err.message : 'خطا در پیش‌نمایش سازماندهی';
            if (summary) {
                summary.hidden = false;
                summary.classList.add('is-error');
                summary.textContent = errMsg;
            }
            if (tableWrap) tableWrap.hidden = true;
            if (runBtn) runBtn.disabled = true;
            AB.toast(errMsg, 'error');
        } finally {
            setBtnLoading(btn, false);
        }
    }

    async function runReorgBatches() {
        const runBtn = document.getElementById('abReorgRunBtn');
        const stopBtn = document.getElementById('abReorgStopBtn');
        const previewBtn = document.getElementById('abReorgPreviewBtn');
        const progWrap = document.getElementById('abReorgProgressWrap');
        const progBar = document.getElementById('abReorgProgressBar');
        const statusText = document.getElementById('abReorgStatusText');
        const pctEl = document.getElementById('abReorgPercent');
        const processedEl = document.getElementById('abReorgProcessed');
        const movedEl = document.getElementById('abReorgMoved');
        const remainingEl = document.getElementById('abReorgRemaining');
        const errorsEl = document.getElementById('abReorgErrors');
        const errorLog = document.getElementById('abReorgErrorLog');

        reorgStopRequested = false;
        const initialTotal = Math.max(1, Number(reorgModal.dataset.totalCandidates || 1));
        let totalMoved = 0;
        let totalErrors = 0;
        let allErrorLines = [];

        progWrap.hidden = false;
        stopBtn.hidden = false;
        runBtn.disabled = true;
        previewBtn.disabled = true;
        errorLog.hidden = true;
        errorLog.textContent = '';
        const summary = document.getElementById('abReorgSummary');
        if (summary) summary.classList.remove('is-error');

        try {
            while (!reorgStopRequested) {
                statusText.textContent = 'در حال اجرای دسته...';
                const res = await AB.api.post('/ajax/admin_media.php', { action: 'reorganize_batch', batch_size: 10 });
                const moved = Number(res.moved || 0);
                const remaining = Number(res.remaining || 0);
                const errs = Array.isArray(res.errors) ? res.errors : [];

                totalMoved += moved;
                totalErrors += errs.length;
                if (errs.length > 0) {
                    allErrorLines = allErrorLines.concat(errs);
                    errorLog.hidden = false;
                    errorLog.innerHTML = allErrorLines.map(line => `<div>${AB.fmt.esc(line)}</div>`).join('');
                }

                const processed = totalMoved + totalErrors;
                const pct = Math.min(100, Math.round((processed / initialTotal) * 100));
                progBar.style.width = pct + '%';
                pctEl.textContent = AB.fmt.faDigits(pct) + '٪';
                processedEl.textContent = AB.fmt.faDigits(processed);
                movedEl.textContent = AB.fmt.faDigits(totalMoved);
                remainingEl.textContent = AB.fmt.faDigits(remaining);
                errorsEl.textContent = AB.fmt.faDigits(totalErrors);

                if (remaining === 0 || (moved === 0 && errs.length === 0)) {
                    statusText.textContent = 'سازماندهی با موفقیت به پایان رسید.';
                    progBar.style.width = '100%';
                    pctEl.textContent = '۱۰۰٪';
                    break;
                }
                // Safety guard: if batch made no progress because all remaining items errored
                if (moved === 0 && errs.length > 0) {
                    statusText.textContent = 'متوقف شد: برخی فایل‌ها با خطا مواجه شدند.';
                    break;
                }
            }

            if (reorgStopRequested) {
                statusText.textContent = 'عملیات توسط کاربر متوقف شد.';
            }

            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            statusText.textContent = err.message || 'خطا در اجرای دسته‌ای';
            AB.toast(err.message || 'خطا در سازماندهی', 'error');
        } finally {
            stopBtn.hidden = true;
            previewBtn.disabled = false;
        }
    }

    // =========================================================================
    // Event Bindings
    // =========================================================================
    // Bind initial SSR cards
    grid.querySelectorAll('.ab-media-card').forEach(card => {
        try { card._assetData = JSON.parse(card.dataset.asset || '{}'); } catch (e) {}
    });

    // Folder tree & mobile chip delegation
    document.addEventListener('click', (e) => {
        const navBtn = e.target.closest('[data-nav-mode]');
        if (!navBtn || !page.contains(navBtn)) return;
        navigateTo({
            mode: navBtn.dataset.navMode,
            folder: navBtn.dataset.navFolder || 'all',
            brand: navBtn.dataset.navBrand || 'all'
        });
    });

    document.getElementById('abMediaProductsToggle')?.addEventListener('click', (e) => {
        const grp = document.getElementById('abMediaProductsGroup');
        if (!grp) return;
        const expanded = grp.classList.toggle('is-expanded');
        e.currentTarget.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    });

    // Grid click delegation
    grid.addEventListener('click', (e) => {
        const retryBtn = e.target.closest('.ab-media-img-retry');
        if (retryBtn) {
            e.stopPropagation();
            const thumb = retryBtn.closest('.ab-media-card__thumb');
            const img = thumb && thumb.querySelector('img[data-src]');
            if (img && window.ABMediaImgQueue) {
                window.ABMediaImgQueue.retry(img);
            } else if (img && img.dataset.src) {
                img.src = img.dataset.src;
            }
            return;
        }
        const restoreBtn = e.target.closest('[data-trash-restore]');
        if (restoreBtn) {
            e.stopPropagation();
            restoreAsset(Number(restoreBtn.dataset.trashRestore));
            return;
        }
        const delBtn = e.target.closest('[data-trash-delete]');
        if (delBtn) {
            e.stopPropagation();
            permDeleteAsset(Number(delBtn.dataset.trashDelete));
            return;
        }
        const cb = e.target.closest('.ab-media-select-cb');
        if (cb) {
            const id = Number(cb.value);
            if (cb.checked) state.selectedIds.add(id);
            else state.selectedIds.delete(id);
            updateBulkbar();
            return;
        }
        const card = e.target.closest('.ab-media-card');
        if (card && card._assetData) {
            openInspector(card._assetData);
        }
    });

    // Inspector actions
    document.getElementById('abInspectorCloseBtn')?.addEventListener('click', closeInspector);
    backdrop?.addEventListener('click', closeInspector);

    document.querySelectorAll('#abInspectorBgStrip [data-bg-preview]').forEach(chip => {
        if (chip.dataset.bgColor) chip.style.background = chip.dataset.bgColor;
        chip.addEventListener('click', () => {
            document.querySelectorAll('#abInspectorBgStrip .ab-media-bg-chip').forEach(c => c.classList.remove('is-active'));
            chip.classList.add('is-active');
            const box = document.getElementById('abInspectorPreviewBox');
            const val = chip.dataset.bgPreview;
            if (val === 'checker') {
                box.classList.add('ab-checkerboard');
                box.style.background = '';
            } else {
                box.classList.remove('ab-checkerboard');
                box.style.background = val;
            }
        });
    });

    document.getElementById('abOpenStudioBtn')?.addEventListener('click', () => {
        if (!state.activeAsset || !window.ABMediaStudio) return;
        window.ABMediaStudio.open(state.activeAsset, (savedAsset) => {
            fetchMediaList();
            fetchFolderTree();
            if (savedAsset) openInspector(savedAsset);
        });
    });

    document.getElementById('abCopyUrlBtn')?.addEventListener('click', async () => {
        if (!state.activeAsset) return;
        try {
            await navigator.clipboard.writeText(window.location.origin + state.activeAsset.url);
            AB.toast('لینک تصویر کپی شد.', 'success');
        } catch (e) {
            AB.toast(state.activeAsset.url, 'info');
        }
    });

    document.getElementById('abInspRenameBtn')?.addEventListener('click', async (e) => {
        if (!state.activeAsset) return;
        const btn = e.currentTarget;
        const newName = (document.getElementById('abInspRenameInput')?.value || '').trim();
        if (!newName) {
            AB.toast('نام جدید را وارد کنید.', 'warning');
            return;
        }
        setBtnLoading(btn, true, '...');
        try {
            const res = await AB.api.post('/ajax/admin_media.php', {
                action: 'rename',
                id: state.activeAsset.id,
                new_name: newName
            });
            if (res.asset) {
                state.activeAsset = Object.assign({}, state.activeAsset, res.asset);
                openInspector(state.activeAsset);
            }
            AB.toast('نام فایل با موفقیت تغییر کرد و ریدایرکت ۳۰۱ ثبت شد.', 'success');
            fetchMediaList();
        } catch (err) {
            AB.toast(err.message || 'خطا در تغییر نام فایل', 'error');
        } finally {
            setBtnLoading(btn, false);
        }
    });

    document.getElementById('abInspectorMetaForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = Number(document.getElementById('abMetaAssetId').value);
        if (!id) return;
        const title = document.getElementById('abMetaTitle').value;
        const altText = document.getElementById('abMetaAlt').value;
        const tags = document.getElementById('abMetaTags').value;
        const saveBtn = document.getElementById('abMetaSaveBtn');

        setBtnLoading(saveBtn, true, 'در حال ذخیره...');
        try {
            await AB.api.post('/ajax/admin_media.php', {
                action: 'update_meta',
                id,
                title,
                alt_text: altText,
                tags
            });
            if (state.activeAsset && Number(state.activeAsset.id) === id) {
                state.activeAsset = Object.assign({}, state.activeAsset, { title, alt_text: altText, tags });
            }
            AB.toast('متادیتا ذخیره شد.', 'success');
            fetchMediaList();
        } catch (err) {
            AB.toast(err.message || 'خطا در ذخیره متادیتا', 'error');
        } finally {
            setBtnLoading(saveBtn, false);
        }
    });

    document.getElementById('abGenerateAltBtn')?.addEventListener('click', async (e) => {
        if (!state.activeAsset) return;
        const btn = e.currentTarget;
        setBtnLoading(btn, true, 'در حال تحلیل...');
        try {
            AB.toast('در حال تحلیل تصویر با Gemini...', 'info');
            const res = await AB.api.post('/ajax/admin_media.php', { action: 'ai_alt', id: state.activeAsset.id });
            const title = res.title || '';
            const altText = res.alt_text || '';
            document.getElementById('abMetaTitle').value = title;
            document.getElementById('abMetaAlt').value = altText;
            state.activeAsset = Object.assign({}, state.activeAsset, { title, alt_text: altText });
            AB.toast('عنوان و Alt با Gemini تولید و ذخیره شد.', 'success');
            fetchMediaList();
        } catch (err) {
            AB.toast(err.message || 'خطا در تولید Alt', 'error');
        } finally {
            setBtnLoading(btn, false);
        }
    });

    document.getElementById('abInspectorDeleteBtn')?.addEventListener('click', () => moveAssetToTrash(state.activeAsset));
    document.getElementById('abInspRestoreBtn')?.addEventListener('click', () => {
        if (state.activeAsset) restoreAsset(Number(state.activeAsset.id));
    });
    document.getElementById('abInspPermDeleteBtn')?.addEventListener('click', () => {
        if (state.activeAsset) permDeleteAsset(Number(state.activeAsset.id));
    });

    // Toolbar filters
    document.getElementById('abMediaSearchInput')?.addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.search = e.target.value.trim();
            state.page = 1;
            fetchMediaList();
        }, 250);
    });
    document.getElementById('abMediaFolderSelect')?.addEventListener('change', (e) => {
        navigateTo({ mode: 'folder', folder: e.target.value, brand: 'all' });
    });
    document.getElementById('abMediaUsageSelect')?.addEventListener('change', (e) => {
        if (state.mode === 'trash') state.mode = 'folder';
        state.usage = e.target.value;
        state.mode = state.usage === 'orphan' ? 'orphan' : 'folder';
        state.page = 1;
        syncActiveNavHighlights();
        renderBreadcrumb();
        fetchMediaList();
    });
    document.getElementById('abMediaSortSelect')?.addEventListener('change', (e) => {
        state.sort = e.target.value;
        state.page = 1;
        fetchMediaList();
    });
    document.getElementById('abMediaAlphaToggle')?.addEventListener('click', (e) => {
        const btn = e.currentTarget;
        const active = btn.dataset.alpha === '1';
        btn.dataset.alpha = active ? '0' : '1';
        btn.classList.toggle('is-active', !active);
        state.alpha = active ? 'all' : '1';
        state.page = 1;
        fetchMediaList();
    });
    document.querySelectorAll('#abMediaColorPills [data-color-filter]').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('#abMediaColorPills [data-color-filter]').forEach(b => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            state.color = btn.dataset.colorFilter;
            state.page = 1;
            fetchMediaList();
        });
    });

    // Header actions: Sync, Reorg, Upload
    document.getElementById('abMediaReorgBtn')?.addEventListener('click', openReorgModal);
    document.getElementById('abReorgCloseBtn')?.addEventListener('click', () => reorgModal?.close());
    document.getElementById('abReorgDoneBtn')?.addEventListener('click', () => reorgModal?.close());
    document.getElementById('abReorgPreviewBtn')?.addEventListener('click', runReorgPreview);
    document.getElementById('abReorgRunBtn')?.addEventListener('click', runReorgBatches);
    document.getElementById('abReorgStopBtn')?.addEventListener('click', () => { reorgStopRequested = true; });

    document.getElementById('abMediaGenThumbsBtn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        if (btn.classList.contains('is-loading')) return;
        let totalGenerated = 0;
        let totalErrors = 0;

        setBtnLoading(btn, true, 'در حال ساخت بندانگشتی...');
        try {
            while (true) {
                const res = await AB.api.post('/ajax/admin_media.php', {
                    action: 'generate_thumbs_batch',
                    batch_size: 10
                });
                const generated = Number(res.generated || 0);
                const remaining = Number(res.remaining || 0);
                const errs = Array.isArray(res.errors) ? res.errors : [];

                totalGenerated += generated;
                totalErrors += errs.length;
                btn.textContent = `در حال ساخت... (${AB.fmt.faDigits(remaining)} باقی‌مانده)`;

                if (remaining === 0 || (generated === 0 && errs.length === 0)) {
                    break;
                }
                if (generated === 0 && errs.length > 0) {
                    break;
                }
            }
            if (totalErrors > 0) {
                AB.toast(`${AB.fmt.faDigits(totalGenerated)} بندانگشتی ساخته شد (${AB.fmt.faDigits(totalErrors)} خطا).`, 'warning');
            } else {
                AB.toast(`ساخت بندانگشتی‌ها کامل شد (${AB.fmt.faDigits(totalGenerated)} تصویر).`, 'success');
            }
        } catch (err) {
            AB.toast(err.message || 'خطا در ساخت بندانگشتی‌ها', 'error');
        } finally {
            setBtnLoading(btn, false);
            fetchMediaList(false);
        }
    });

    document.getElementById('abMediaSyncBtn')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        setBtnLoading(btn, true, 'در حال همگام‌سازی...');
        try {
            const res = await AB.api.post('/ajax/admin_media.php', { action: 'sync' });
            AB.toast(`همگام‌سازی انجام شد: ${AB.fmt.faDigits(res.added || 0)} جدید، ${AB.fmt.faDigits(res.removed || 0)} پاک‌سازی.`, 'success');
            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            AB.toast(err.message || 'خطا در همگام‌سازی', 'error');
        } finally {
            setBtnLoading(btn, false);
        }
    });

    document.getElementById('abMediaEmptyTrashBtn')?.addEventListener('click', handleEmptyTrash);

    async function uploadFiles(fileList) {
        if (!fileList || fileList.length === 0) return;
        const uploadLabel = document.getElementById('abMediaUploadLabel');
        const uploadInput = document.getElementById('abMediaUploadInput');
        if (uploadLabel) uploadLabel.classList.add('is-loading');
        if (uploadInput) uploadInput.disabled = true;

        const fd = new FormData();
        fd.append('action', 'upload');
        fd.append('csrf_token', page.dataset.csrf || '');
        const uploadFolder = (state.mode === 'folder' && state.folder && state.folder !== 'all' && state.folder !== 'trash')
            ? state.folder
            : 'products';
        fd.append('folder', uploadFolder);
        Array.from(fileList).forEach(f => fd.append('files[]', f));

        try {
            const res = await fetch('/ajax/admin_media.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': page.dataset.csrf || '' },
                body: fd,
                credentials: 'same-origin'
            });
            const data = await res.json();
            const uploadedCount = Array.isArray(data.uploaded) ? data.uploaded.length : 0;
            const errors = Array.isArray(data.errors) ? data.errors : [];

            if (!data.ok && uploadedCount === 0) {
                throw new Error(data.error || errors.join(' | ') || 'خطا در آپلود');
            }
            if (uploadedCount > 0) {
                AB.toast(`${AB.fmt.faDigits(uploadedCount)} تصویر آپلود شد.`, 'success');
            }
            if (errors.length > 0) {
                AB.toast(`خطا در ${AB.fmt.faDigits(errors.length)} فایل: ${errors.join(' | ')}`, 'warning', 6000);
            }
            fetchMediaList();
            fetchFolderTree();
        } catch (err) {
            AB.toast(err.message || 'خطا در آپلود تصویر', 'error');
        } finally {
            if (uploadLabel) uploadLabel.classList.remove('is-loading');
            if (uploadInput) {
                uploadInput.disabled = false;
                uploadInput.value = '';
            }
        }
    }

    document.getElementById('abMediaUploadInput')?.addEventListener('change', (e) => uploadFiles(e.target.files));

    if (gridWrap) {
        gridWrap.addEventListener('dragover', (e) => { e.preventDefault(); gridWrap.classList.add('is-dragover'); });
        gridWrap.addEventListener('dragleave', () => gridWrap.classList.remove('is-dragover'));
        gridWrap.addEventListener('drop', (e) => {
            e.preventDefault();
            gridWrap.classList.remove('is-dragover');
            uploadFiles(e.dataTransfer?.files);
        });
    }

    // Bulk actions: Select All, ZIP, Move to Trash, Clear
    document.getElementById('abMediaBulkSelectAllBtn')?.addEventListener('click', () => {
        const cbs = grid.querySelectorAll('.ab-media-select-cb');
        const allChecked = cbs.length > 0 && Array.from(cbs).every(cb => cb.checked);
        cbs.forEach(cb => {
            const id = Number(cb.value);
            if (allChecked) {
                cb.checked = false;
                state.selectedIds.delete(id);
            } else {
                cb.checked = true;
                state.selectedIds.add(id);
            }
        });
        updateBulkbar();
    });

    document.getElementById('abMediaBulkDeleteBtn')?.addEventListener('click', handleBulkTrash);

    document.getElementById('abMediaBulkClearBtn')?.addEventListener('click', () => {
        state.selectedIds.clear();
        grid.querySelectorAll('.ab-media-select-cb').forEach(cb => { cb.checked = false; });
        updateBulkbar();
    });

    document.getElementById('abMediaBulkZipBtn')?.addEventListener('click', () => {
        if (state.selectedIds.size === 0) return;
        const ids = Array.from(state.selectedIds).join(',');
        window.location.href = '/ajax/admin_media.php?action=zip_download&ids=' + encodeURIComponent(ids);
    });

    // Bind initial SSR Load More button
    document.getElementById('abMediaLoadMoreBtn')?.addEventListener('click', () => fetchMediaList(true));

    // Initial load — defer image queue observation so footer.php (admin-media-picker.js) has loaded
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', observeGridImages, { once: true });
    } else {
        observeGridImages();
    }
    fetchFolderTree();
    renderBreadcrumb();
})();

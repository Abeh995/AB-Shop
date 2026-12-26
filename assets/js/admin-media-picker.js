/**
 * AB-Socks Reusable Central Media Picker (assets/js/admin-media-picker.js)
 *
 * Declarative usage (direct reference mode — recommended, zero Blob re-upload):
 *   Single-select:
 *     <button type="button" data-ab-media-picker
 *             data-picker-ref-input="#existingImagePath"
 *             data-picker-preview="#productCoverPreview"
 *             data-ab-picker-folder="products">انتخاب از گالری</button>
 *
 *   Multi-select (writes hidden inputs or JSON array into ref-input target):
 *     <button type="button" data-ab-media-picker
 *             data-picker-multi="1"
 *             data-picker-ref-input="#pickedGalleryInputs"
 *             data-picker-preview="#pickedGalleryPreview"
 *             data-ab-picker-folder="products">انتخاب چندتایی از گالری</button>
 *
 * Legacy fallback (Blob -> DataTransfer -> <input type="file">):
 *   Used ONLY when no ref-input / input / onSelect callback is provided.
 *
 * Programmatic usage:
 *   window.ABMediaPicker.open({ multi: true, folder: 'products', onSelect: (assets) => {} });
 */
(function () {
    'use strict';

    let dialog = null;
    let state = {
        trigger: null,
        multi: false,
        folder: 'all',
        brand: 'all',
        search: '',
        refInput: '',
        preview: '',
        fileInput: '',
        onSelect: null,
        selected: new Map(), // relative_path -> asset
        items: [],
        folderTree: null,
        searchTimer: null,
    };

    function ensureModal() {
        if (dialog) return dialog;
        dialog = document.createElement('dialog');
        dialog.id = 'abMediaPickerModal';
        dialog.className = 'ab-modal ab-picker-modal';
        dialog.innerHTML = `
            <div class="ab-picker">
                <header class="ab-picker__header">
                    <strong class="ab-picker__title" id="abPickerTitle">انتخاب تصویر از گالری رسانه</strong>
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--outline ab-picker__close" id="abPickerCloseBtn">بستن</button>
                </header>
                <div class="ab-picker__toolbar">
                    <input type="search" id="abPickerSearchInput" class="ab-input ab-picker__search" placeholder="جستجو در نام، برند، عنوان یا تگ...">
                    <select id="abPickerFolderSelect" class="ab-select ab-picker__folder-select">
                        <option value="all">همه پوشه‌ها</option>
                        <option value="products">تصاویر محصولات</option>
                        <option value="branding">برندینگ و بنرها</option>
                        <option value="brands">برندها و لیبل‌ها</option>
                    </select>
                </div>
                <div class="ab-picker__body">
                    <aside class="ab-picker__sidebar" id="abPickerSidebar">
                        <div class="ab-picker__brands" id="abPickerBrands"></div>
                    </aside>
                    <div class="ab-picker__grid" id="abPickerGrid"></div>
                </div>
                <footer class="ab-picker__footer">
                    <div class="ab-picker__footer-info" id="abPickerFooterInfo">روی تصویر مورد نظر کلیک کنید</div>
                    <div class="ab-picker__footer-actions">
                        <a href="/admin/media.php" target="_blank" class="ab-btn ab-btn--sm ab-btn--outline ab-picker__manage-link">مدیریت گالری</a>
                        <button type="button" class="ab-btn ab-btn--sm ab-btn--primary ab-picker__confirm" id="abPickerConfirmBtn" disabled>تایید انتخاب</button>
                    </div>
                </footer>
            </div>`;
        document.body.appendChild(dialog);

        dialog.querySelector('#abPickerCloseBtn').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (e) => {
            if (e.target === dialog) dialog.close();
        });
        dialog.querySelector('#abPickerSearchInput').addEventListener('input', (e) => {
            clearTimeout(state.searchTimer);
            state.searchTimer = setTimeout(() => {
                state.search = e.target.value.trim();
                loadPickerItems();
            }, 220);
        });
        dialog.querySelector('#abPickerFolderSelect').addEventListener('change', (e) => {
            state.folder = e.target.value;
            state.brand = 'all';
            renderBrandChips();
            loadPickerItems();
        });
        dialog.querySelector('#abPickerConfirmBtn').addEventListener('click', confirmSelection);
        dialog.querySelector('#abPickerBrands').addEventListener('click', (e) => {
            const chip = e.target.closest('.ab-picker__brand-chip');
            if (!chip) return;
            state.brand = chip.dataset.brand || 'all';
            if (state.brand !== 'all' && state.folder !== 'products') {
                state.folder = 'products';
                dialog.querySelector('#abPickerFolderSelect').value = 'products';
            }
            renderBrandChips();
            loadPickerItems();
        });

        return dialog;
    }

    function updateFooter() {
        if (!dialog) return;
        const info = dialog.querySelector('#abPickerFooterInfo');
        const confirmBtn = dialog.querySelector('#abPickerConfirmBtn');
        const count = state.selected.size;

        if (state.multi) {
            info.textContent = count > 0
                ? `${AB.fmt.faDigits(count)} تصویر انتخاب شده است`
                : 'چند تصویر را انتخاب کنید و سپس دکمه تایید را بزنید';
            confirmBtn.textContent = count > 0 ? `افزودن ${AB.fmt.faDigits(count)} تصویر` : 'تایید انتخاب';
        } else {
            info.textContent = count > 0
                ? '۱ تصویر انتخاب شده — برای اعمال روی دکمه تایید کلیک کنید'
                : 'روی تصویر مورد نظر کلیک کنید';
            confirmBtn.textContent = 'تایید انتخاب';
        }
        confirmBtn.disabled = count === 0;
    }

    function renderBrandChips() {
        if (!dialog) return;
        const sidebar = dialog.querySelector('#abPickerSidebar');
        const wrap = dialog.querySelector('#abPickerBrands');
        if (!wrap || !sidebar) return;

        const showBrands = state.folder === 'all' || state.folder === 'products';
        const tree = state.folderTree;
        const productsFolder = tree && Array.isArray(tree.folders)
            ? tree.folders.find((f) => f.key === 'products')
            : null;
        const brands = productsFolder && Array.isArray(productsFolder.brands) ? productsFolder.brands : [];
        const noBrandCount = tree ? Number(tree.no_brand_count || 0) : 0;

        if (!showBrands || (brands.length === 0 && noBrandCount === 0)) {
            sidebar.hidden = true;
            wrap.innerHTML = '';
            return;
        }

        sidebar.hidden = false;
        const totalProducts = productsFolder ? Number(productsFolder.count || 0) : 0;
        const chips = [];
        chips.push(
            `<button type="button" class="ab-picker__brand-chip${state.brand === 'all' ? ' is-active' : ''}" data-brand="all">
                <span class="ab-picker__brand-label">همه برندها</span>
                <span class="ab-picker__brand-count">${AB.fmt.esc(AB.fmt.faDigits(totalProducts))}</span>
            </button>`
        );
        brands.forEach((b) => {
            const slug = String(b.slug || '');
            const active = state.brand === slug ? ' is-active' : '';
            chips.push(
                `<button type="button" class="ab-picker__brand-chip${active}" data-brand="${AB.fmt.esc(slug)}">
                    <span class="ab-picker__brand-label" dir="ltr">${AB.fmt.esc(slug)}</span>
                    <span class="ab-picker__brand-count">${AB.fmt.esc(AB.fmt.faDigits(b.count || 0))}</span>
                </button>`
            );
        });
        if (noBrandCount > 0) {
            chips.push(
                `<button type="button" class="ab-picker__brand-chip${state.brand === '__none__' ? ' is-active' : ''}" data-brand="__none__">
                    <span class="ab-picker__brand-label">بدون برند</span>
                    <span class="ab-picker__brand-count">${AB.fmt.esc(AB.fmt.faDigits(noBrandCount))}</span>
                </button>`
            );
        }
        wrap.innerHTML = chips.join('');
    }

    async function loadFolderTree() {
        try {
            const res = await fetch('/ajax/admin_media.php?action=folder_tree', { credentials: 'same-origin' });
            const data = await res.json();
            if (data && data.ok) {
                state.folderTree = data;
                renderBrandChips();
            }
        } catch (err) {
            // Non-fatal: picker still works without brand sidebar
            console.warn('ABMediaPicker folder_tree failed', err);
        }
    }

    async function loadPickerItems() {
        const grid = dialog.querySelector('#abPickerGrid');
        grid.innerHTML = '<div class="ab-picker__state">در حال بارگذاری...</div>';

        const params = new URLSearchParams({
            action: 'list',
            folder: state.folder,
            brand: state.brand,
            q: state.search,
            per_page: '48',
        });

        try {
            const res = await fetch('/ajax/admin_media.php?' + params.toString(), { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'خطا در دریافت لیست رسانه');

            state.items = Array.isArray(data.items) ? data.items : [];
            if (state.items.length === 0) {
                grid.innerHTML = '<div class="ab-picker__state">تصویری یافت نشد.</div>';
                return;
            }

            grid.innerHTML = state.items.map((item, idx) => {
                const isSelected = state.selected.has(item.relative_path);
                return `
                    <button type="button" class="ab-picker__card${isSelected ? ' is-selected' : ''}"
                            data-idx="${idx}"
                            data-rel="${AB.fmt.esc(item.relative_path)}"
                            aria-pressed="${isSelected ? 'true' : 'false'}">
                        <span class="ab-picker__check" aria-hidden="true">✓</span>
                        <div class="ab-picker__thumb">
                            <img src="${AB.fmt.esc(item.url)}" alt="${AB.fmt.esc(item.alt_text || '')}" loading="lazy">
                        </div>
                        <div class="ab-picker__meta">
                            <span class="ab-picker__name" dir="ltr">${AB.fmt.esc(item.filename)}</span>
                        </div>
                    </button>`;
            }).join('');

            grid.querySelectorAll('.ab-picker__card').forEach((card) => {
                card.addEventListener('click', () => onCardClick(card));
                card.addEventListener('dblclick', () => {
                    if (!state.multi) {
                        const idx = Number(card.dataset.idx);
                        const asset = state.items[idx];
                        if (asset) {
                            state.selected.clear();
                            state.selected.set(asset.relative_path, asset);
                            confirmSelection();
                        }
                    }
                });
            });
        } catch (err) {
            grid.innerHTML = `<div class="ab-picker__state ab-picker__state--error">${AB.fmt.esc(err.message)}</div>`;
        }
    }

    function onCardClick(card) {
        const idx = Number(card.dataset.idx);
        const asset = state.items[idx];
        if (!asset) return;

        const key = asset.relative_path;
        if (state.multi) {
            if (state.selected.has(key)) {
                state.selected.delete(key);
                card.classList.remove('is-selected');
                card.setAttribute('aria-pressed', 'false');
            } else {
                state.selected.set(key, asset);
                card.classList.add('is-selected');
                card.setAttribute('aria-pressed', 'true');
            }
        } else {
            state.selected.clear();
            state.selected.set(key, asset);
            dialog.querySelectorAll('.ab-picker__card.is-selected').forEach((el) => {
                el.classList.remove('is-selected');
                el.setAttribute('aria-pressed', 'false');
            });
            card.classList.add('is-selected');
            card.setAttribute('aria-pressed', 'true');
        }

        updateFooter();
    }

    function writeRefTarget(targetEl, assets) {
        if (!targetEl) return;
        const paths = assets.map((a) => a.relative_path);

        if (targetEl.tagName === 'INPUT' || targetEl.tagName === 'TEXTAREA') {
            targetEl.value = state.multi ? JSON.stringify(paths) : (paths[0] || '');
            targetEl.dispatchEvent(new Event('input', { bubbles: true }));
            targetEl.dispatchEvent(new Event('change', { bubbles: true }));
            return;
        }

        // Container element: write hidden inputs for multi-select direct reference mode
        const inputName = targetEl.dataset.inputName || 'existing_gallery_paths[]';
        const existingValues = new Set(
            Array.from(targetEl.querySelectorAll(`input[name="${inputName}"]`)).map((el) => el.value)
        );
        paths.forEach((p) => {
            if (existingValues.has(p)) return;
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = inputName;
            hidden.value = p;
            targetEl.appendChild(hidden);
            existingValues.add(p);
        });
    }

    async function confirmSelection() {
        const assets = Array.from(state.selected.values());
        if (assets.length === 0) return;

        const firstAsset = assets[0];
        const hasDirectRef = Boolean(state.refInput);
        const hasCallback = typeof state.onSelect === 'function';

        if (hasDirectRef) {
            const targetEl = document.querySelector(state.refInput);
            writeRefTarget(targetEl, assets);
        }

        if (state.preview) {
            const previewEl = document.querySelector(state.preview);
            if (previewEl && previewEl.tagName === 'IMG' && firstAsset) {
                previewEl.src = firstAsset.url;
                previewEl.hidden = false;
            }
        }

        if (hasCallback) {
            state.onSelect(state.multi ? assets : firstAsset, assets);
        }

        // Legacy fallback: Blob -> DataTransfer -> <input type="file">
        // Executed ONLY when no direct reference input or callback is configured.
        if (!hasDirectRef && !hasCallback && state.fileInput && firstAsset) {
            const fileEl = document.querySelector(state.fileInput);
            if (fileEl) {
                try {
                    const resp = await fetch(firstAsset.url, { credentials: 'same-origin' });
                    const blob = await resp.blob();
                    const file = new File([blob], firstAsset.filename || 'media.webp', { type: blob.type || 'image/webp' });
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    fileEl.files = dt.files;
                    fileEl.dispatchEvent(new Event('change', { bubbles: true }));
                } catch (err) {
                    AB.toast('خطا در انتقال فایل به فرم.', 'error');
                }
            }
        }

        if (state.trigger) {
            const detail = Object.assign({}, firstAsset, {
                asset: firstAsset,
                assets: assets,
                multi: state.multi,
            });
            state.trigger.dispatchEvent(new CustomEvent('ab:media-picked', { bubbles: true, detail: detail }));
        }

        AB.toast(
            state.multi
                ? `${AB.fmt.faDigits(assets.length)} تصویر از گالری انتخاب شد.`
                : 'تصویر از گالری انتخاب شد.',
            'success'
        );
        dialog.close();
    }

    function openPicker(options) {
        const opts = options || {};
        ensureModal();

        state.trigger = opts.trigger || null;
        state.multi = Boolean(opts.multi);
        state.folder = opts.folder || 'all';
        state.brand = opts.brand || 'all';
        state.search = '';
        state.refInput = opts.refInput || '';
        state.preview = opts.preview || '';
        state.fileInput = opts.fileInput || '';
        state.onSelect = typeof opts.onSelect === 'function' ? opts.onSelect : null;
        state.selected = new Map();

        dialog.querySelector('#abPickerTitle').textContent = state.multi
            ? 'انتخاب چندتایی تصاویر از گالری رسانه'
            : 'انتخاب تصویر از گالری رسانه';
        dialog.querySelector('#abPickerSearchInput').value = '';
        dialog.querySelector('#abPickerFolderSelect').value = state.folder;

        renderBrandChips();
        updateFooter();
        dialog.showModal();
        loadFolderTree();
        loadPickerItems();
    }

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-ab-media-picker]');
        if (!trigger) return;
        e.preventDefault();

        const ds = trigger.dataset;
        const multiVal = ds.pickerMulti || ds.abPickerMulti || '';
        openPicker({
            trigger: trigger,
            multi: multiVal === '1' || multiVal === 'true',
            folder: ds.pickerFolder || ds.abPickerFolder || 'all',
            brand: ds.pickerBrand || ds.abPickerBrand || 'all',
            refInput: ds.pickerRefInput || ds.abPickerRefInput || ds.abPickerInput || '',
            preview: ds.pickerPreview || ds.abPickerPreview || '',
            fileInput: ds.pickerFile || ds.abPickerFile || '',
        });
    });

    window.ABMediaPicker = {
        open: openPicker,
    };
})();

/**
 * AB-Socks Central Media Library Controller (assets/js/admin-media.js)
 * Handles live filtering, drag-and-drop upload, disk sync, Desktop Inspector /
 * Mobile Bottom Sheet, Gemini Auto-Alt, safe deletion, and bulk ZIP download.
 */
(function () {
    'use strict';

    const page = document.getElementById('abMediaPage');
    if (!page) return;

    const grid = document.getElementById('abMediaGrid');
    const gridWrap = document.getElementById('abMediaGridWrap');
    const workspace = document.getElementById('abMediaWorkspace');
    const inspector = document.getElementById('abMediaInspector');
    const backdrop = document.getElementById('abMediaBackdrop');
    const bulkbar = document.getElementById('abMediaBulkbar');

    const state = {
        folder: 'all',
        color: 'all',
        usage: 'all',
        alpha: 'all',
        search: '',
        sort: 'newest',
        page: 1,
        selectedIds: new Set(),
        activeAsset: null
    };

    let searchTimer = null;

    async function fetchMediaList() {
        const params = new URLSearchParams({
            action: 'list',
            folder: state.folder,
            color: state.color,
            usage: state.usage,
            alpha: state.alpha,
            q: state.search,
            sort: state.sort,
            page: String(state.page)
        });
        try {
            const res = await fetch('/ajax/admin_media.php?' + params.toString(), { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'خطا در دریافت لیست');
            renderKpis(data.kpis);
            renderGrid(data.items);
            renderPagination(data.pagination);
        } catch (err) {
            AB.toast(err.message || 'خطا در بارگذاری گالری', 'error');
        }
    }

    function renderKpis(kpis) {
        if (!kpis) return;
        document.getElementById('kpiTotalCount').textContent = AB.fmt.faDigits(kpis.total_count) + ' فایل';
        document.getElementById('kpiTotalSize').textContent = AB.fmt.bytes(kpis.total_bytes);
        document.getElementById('kpiOrphanCount').textContent = AB.fmt.faDigits(kpis.orphan_count) + ' مورد';
        document.getElementById('kpiMissingAlt').textContent = AB.fmt.faDigits(kpis.missing_alt_count) + ' مورد';
    }

    function renderGrid(items) {
        if (!items || items.length === 0) {
            grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:48px 16px;color:var(--text-muted);">هیچ تصویری با فیلترهای فعلی یافت نشد.</div>';
            return;
        }
        grid.innerHTML = items.map(item => {
            const id = Number(item.id);
            const checked = state.selectedIds.has(id) ? 'checked' : '';
            const selectedCls = (state.activeAsset && Number(state.activeAsset.id) === id) ? 'is-selected' : '';
            const dims = Number(item.width) > 0 ? `${AB.fmt.faDigits(item.width)}×${AB.fmt.faDigits(item.height)}` : 'SVG';
            const kb = AB.fmt.faDigits(Math.round(Number(item.file_size || 0) / 1024)) + ' KB';
            const alphaBadge = Number(item.has_alpha) === 1 ? '<span class="ab-media-badge ab-media-badge--alpha">شفاف</span>' : '<span></span>';
            const usageBadge = Number(item.usage_count) === 0
                ? '<span class="ab-media-badge ab-media-badge--orphan">یتیم</span>'
                : `<span class="ab-media-badge">${AB.fmt.faDigits(item.usage_count)} کاربرد</span>`;

            return `
                <article class="ab-media-card ${selectedCls}" data-asset-id="${id}">
                    <div class="ab-media-card__thumb ab-checkerboard">
                        <label class="ab-media-card__check" title="انتخاب">
                            <input type="checkbox" class="ab-media-select-cb" value="${id}" ${checked}>
                        </label>
                        <img src="${AB.fmt.esc(item.url)}" alt="${AB.fmt.esc(item.alt_text || item.filename)}" loading="lazy" decoding="async">
                        <div class="ab-media-card__badges">${alphaBadge}${usageBadge}</div>
                    </div>
                    <div class="ab-media-card__meta">
                        <div class="ab-media-card__name" title="${AB.fmt.esc(item.filename)}">${AB.fmt.esc(item.filename)}</div>
                        <div class="ab-media-card__sub"><span>${dims}</span><span>${kb}</span></div>
                    </div>
                </article>`;
        }).join('');

        grid.querySelectorAll('.ab-media-card').forEach((card, idx) => {
            card._assetData = items[idx];
        });
    }

    function renderPagination(pg) {
        const box = document.getElementById('abMediaPagination');
        if (!box || !pg || pg.total_pages <= 1) {
            if (box) box.innerHTML = '';
            return;
        }
        let html = '';
        for (let p = 1; p <= pg.total_pages; p++) {
            const cls = p === pg.page ? 'ab-btn ab-btn--sm ab-btn--primary' : 'ab-btn ab-btn--sm ab-btn--outline';
            html += `<button type="button" class="${cls}" data-page="${p}">${AB.fmt.faDigits(p)}</button>`;
        }
        box.innerHTML = html;
        box.querySelectorAll('[data-page]').forEach(btn => {
            btn.addEventListener('click', () => {
                state.page = Number(btn.dataset.page);
                fetchMediaList();
            });
        });
    }

    function openInspector(asset) {
        state.activeAsset = asset;
        workspace.classList.remove('is-inspector-closed');
        if (window.innerWidth < 1024) {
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
        document.getElementById('abSpecColor').textContent = asset.dominant_color || '-';

        document.getElementById('abMetaAssetId').value = asset.id;
        document.getElementById('abMetaTitle').value = asset.title || '';
        document.getElementById('abMetaAlt').value = asset.alt_text || '';
        document.getElementById('abMetaTags').value = asset.tags || '';
        document.getElementById('abInspectorDownloadLink').href = asset.url;

        const usagesBox = document.getElementById('abInspectorUsages');
        if (!asset.usages || asset.usages.length === 0) {
            usagesBox.innerHTML = '<span style="font-size:0.78rem;color:var(--text-muted);">در هیچ محصول یا بخشی استفاده نشده است (یتیم).</span>';
        } else {
            usagesBox.innerHTML = asset.usages.map(u =>
                `<a class="ab-media-usage-link" href="/admin/${AB.fmt.esc(u.url)}"><span>${AB.fmt.esc(u.label)}</span><span>←</span></a>`
            ).join('');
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

    // Bind initial SSR cards
    grid.querySelectorAll('.ab-media-card').forEach(card => {
        try { card._assetData = JSON.parse(card.dataset.asset || '{}'); } catch (e) {}
    });

    // Grid click delegation
    grid.addEventListener('click', (e) => {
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

    document.getElementById('abInspectorMetaForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = Number(document.getElementById('abMetaAssetId').value);
        if (!id) return;
        try {
            await AB.api.post('/ajax/admin_media.php', {
                action: 'update_meta',
                id,
                title: document.getElementById('abMetaTitle').value,
                alt_text: document.getElementById('abMetaAlt').value,
                tags: document.getElementById('abMetaTags').value
            });
            AB.toast('متادیتا ذخیره شد.', 'success');
            fetchMediaList();
        } catch (err) {
            AB.toast(err.message || 'خطا در ذخیره متادیتا', 'error');
        }
    });

    document.getElementById('abGenerateAltBtn')?.addEventListener('click', async () => {
        if (!state.activeAsset) return;
        try {
            AB.toast('در حال تحلیل تصویر با Gemini...', 'info');
            const res = await AB.api.post('/ajax/admin_media.php', { action: 'ai_alt', id: state.activeAsset.id });
            document.getElementById('abMetaTitle').value = res.title || '';
            document.getElementById('abMetaAlt').value = res.alt_text || '';
            AB.toast('عنوان و Alt با Gemini تولید و ذخیره شد.', 'success');
            fetchMediaList();
        } catch (err) {
            AB.toast(err.message || 'خطا در تولید Alt', 'error');
        }
    });

    document.getElementById('abInspectorDeleteBtn')?.addEventListener('click', async () => {
        if (!state.activeAsset) return;
        try {
            await AB.api.post('/ajax/admin_media.php', { action: 'delete', id: state.activeAsset.id });
            AB.toast('تصویر با موفقیت حذف شد.', 'success');
            closeInspector();
            fetchMediaList();
        } catch (err) {
            if (confirm((err.message || 'این تصویر در سایت استفاده شده است.') + '\nآیا از حذف اجباری مطمئن هستید؟')) {
                try {
                    await AB.api.post('/ajax/admin_media.php', { action: 'delete', id: state.activeAsset.id, force: 1 });
                    AB.toast('تصویر حذف شد.', 'success');
                    closeInspector();
                    fetchMediaList();
                } catch (e2) {
                    AB.toast(e2.message || 'خطا در حذف', 'error');
                }
            }
        }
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
    document.getElementById('abMediaFolderSelect')?.addEventListener('change', (e) => { state.folder = e.target.value; state.page = 1; fetchMediaList(); });
    document.getElementById('abMediaUsageSelect')?.addEventListener('change', (e) => { state.usage = e.target.value; state.page = 1; fetchMediaList(); });
    document.getElementById('abMediaSortSelect')?.addEventListener('change', (e) => { state.sort = e.target.value; state.page = 1; fetchMediaList(); });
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

    // Sync Disk
    document.getElementById('abMediaSyncBtn')?.addEventListener('click', async () => {
        try {
            const res = await AB.api.post('/ajax/admin_media.php', { action: 'sync' });
            AB.toast(`همگام‌سازی انجام شد: ${AB.fmt.faDigits(res.added)} جدید، ${AB.fmt.faDigits(res.removed)} پاک‌سازی.`, 'success');
            fetchMediaList();
        } catch (err) {
            AB.toast(err.message || 'خطا در همگام‌سازی', 'error');
        }
    });

    // Upload files
    async function uploadFiles(fileList) {
        if (!fileList || fileList.length === 0) return;
        const fd = new FormData();
        fd.append('action', 'upload');
        fd.append('folder', state.folder === 'branding' ? 'branding' : 'products');
        Array.from(fileList).forEach(f => fd.append('files[]', f));
        try {
            const res = await fetch('/ajax/admin_media.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': page.dataset.csrf || '' },
                body: fd,
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'خطا در آپلود');
            AB.toast(`${AB.fmt.faDigits(data.uploaded.length)} تصویر آپلود شد.`, 'success');
            fetchMediaList();
        } catch (err) {
            AB.toast(err.message || 'خطا در آپلود تصویر', 'error');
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

    // Bulk ZIP & Clear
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
})();

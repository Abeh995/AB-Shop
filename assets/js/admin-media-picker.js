/**
 * AB-Socks Reusable Central Media Picker (assets/js/admin-media-picker.js)
 *
 * Usage on any admin button:
 *   <button type="button" data-ab-media-picker
 *           data-ab-picker-file="#targetFileInput"
 *           data-ab-picker-folder="products">انتخاب از گالری رسانه</button>
 */
(function () {
    'use strict';

    let dialog = null;
    let activeTrigger = null;
    let pickerFolder = 'all';
    let pickerSearch = '';
    let searchTimer = null;

    function ensureModal() {
        if (dialog) return dialog;
        dialog = document.createElement('dialog');
        dialog.id = 'abMediaPickerModal';
        dialog.className = 'ab-modal ab-picker-modal';
        dialog.innerHTML = `
            <div class="ab-picker" style="display:grid;grid-template-rows:auto auto minmax(0,1fr) auto;height:100%;max-height:85vh;">
                <header class="ab-modal__header" style="display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid var(--border);">
                    <strong style="font-size:1rem;">انتخاب تصویر از گالری رسانه</strong>
                    <button type="button" class="ab-btn ab-btn--sm ab-btn--outline" id="abPickerCloseBtn">بستن</button>
                </header>
                <div style="display:flex;gap:8px;flex-wrap:wrap;padding:10px 16px;border-bottom:1px solid var(--border);">
                    <input type="search" id="abPickerSearchInput" class="ab-input" style="flex:1 1 200px;" placeholder="جستجو در نام، عنوان یا تگ...">
                    <select id="abPickerFolderSelect" class="ab-select">
                        <option value="all">همه پوشه‌ها</option>
                        <option value="products">تصاویر محصولات</option>
                        <option value="branding">برندینگ و بنرها</option>
                    </select>
                </div>
                <div id="abPickerGrid" style="padding:14px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;align-content:start;"></div>
                <footer style="padding:10px 16px;border-top:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
                    <span style="font-size:0.78rem;color:var(--text-muted);">روی تصویر مورد نظر کلیک کنید</span>
                    <a href="/admin/media.php" target="_blank" class="ab-btn ab-btn--sm ab-btn--outline">مدیریت گالری در تب جدید</a>
                </footer>
            </div>`;
        document.body.appendChild(dialog);

        dialog.querySelector('#abPickerCloseBtn').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (e) => {
            if (e.target === dialog) dialog.close();
        });
        dialog.querySelector('#abPickerSearchInput').addEventListener('input', (e) => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                pickerSearch = e.target.value.trim();
                loadPickerItems();
            }, 220);
        });
        dialog.querySelector('#abPickerFolderSelect').addEventListener('change', (e) => {
            pickerFolder = e.target.value;
            loadPickerItems();
        });

        return dialog;
    }

    async function loadPickerItems() {
        const grid = dialog.querySelector('#abPickerGrid');
        grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:32px;color:var(--text-muted);">در حال بارگذاری...</div>';

        const params = new URLSearchParams({
            action: 'list',
            folder: pickerFolder,
            q: pickerSearch,
            per_page: '48'
        });

        try {
            const res = await fetch('/ajax/admin_media.php?' + params.toString(), { credentials: 'same-origin' });
            const data = await res.json();
            if (!data.ok) throw new Error(data.error || 'خطا');

            if (!data.items || data.items.length === 0) {
                grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:32px;color:var(--text-muted);">تصویری یافت نشد.</div>';
                return;
            }

            grid.innerHTML = data.items.map(item => `
                <button type="button" class="ab-picker-card" data-url="${AB.fmt.esc(item.url)}" data-rel="${AB.fmt.esc(item.relative_path)}" data-filename="${AB.fmt.esc(item.filename)}"
                        style="border:1.5px solid var(--border);border-radius:10px;overflow:hidden;background:var(--surface);padding:0;cursor:pointer;text-align:right;display:flex;flex-direction:column;">
                    <div style="aspect-ratio:1/1;width:100%;background:var(--surface-2);display:flex;align-items:center;justify-content:center;overflow:hidden;">
                        <img src="${AB.fmt.esc(item.url)}" alt="" style="width:100%;height:100%;object-fit:contain;" loading="lazy">
                    </div>
                    <div style="padding:6px 8px;font-size:0.74rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;width:100%;direction:ltr;">
                        ${AB.fmt.esc(item.filename)}
                    </div>
                </button>
            `).join('');

            grid.querySelectorAll('.ab-picker-card').forEach((card, idx) => {
                card.addEventListener('click', () => handleSelect(data.items[idx]));
            });
        } catch (err) {
            grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:32px;color:var(--danger);">${AB.fmt.esc(err.message)}</div>`;
        }
    }

    async function handleSelect(asset) {
        if (!activeTrigger || !asset) return;

        const fileSelector = activeTrigger.dataset.abPickerFile;
        const inputSelector = activeTrigger.dataset.abPickerInput;
        const previewSelector = activeTrigger.dataset.abPickerPreview;

        if (inputSelector) {
            const targetInput = document.querySelector(inputSelector);
            if (targetInput) {
                targetInput.value = asset.relative_path;
                targetInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        if (previewSelector) {
            const img = document.querySelector(previewSelector);
            if (img) img.src = asset.url;
        }
        if (fileSelector) {
            const fileInput = document.querySelector(fileSelector);
            if (fileInput) {
                try {
                    const resp = await fetch(asset.url, { credentials: 'same-origin' });
                    const blob = await resp.blob();
                    const file = new File([blob], asset.filename || 'media.webp', { type: blob.type || 'image/webp' });
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    fileInput.files = dt.files;
                    fileInput.dispatchEvent(new Event('change', { bubbles: true }));
                } catch (err) {
                    AB.toast('خطا در انتقال فایل به فرم.', 'error');
                }
            }
        }

        activeTrigger.dispatchEvent(new CustomEvent('ab:media-picked', { bubbles: true, detail: asset }));
        AB.toast('تصویر از گالری انتخاب شد.', 'success');
        dialog.close();
    }

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-ab-media-picker]');
        if (!trigger) return;
        e.preventDefault();
        activeTrigger = trigger;
        ensureModal();
        pickerFolder = trigger.dataset.abPickerFolder || 'all';
        dialog.querySelector('#abPickerFolderSelect').value = pickerFolder;
        dialog.showModal();
        loadPickerItems();
    });
})();

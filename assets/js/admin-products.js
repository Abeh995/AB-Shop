/**
 * AB-Socks Admin Products Catalog Client Logic (admin-products.js)
 * High-Density Workstation: Side Dossier Drawer, Optimistic Toggles, Steppers, & Floating Bulk Actions.
 */

(function () {
    'use strict';

    // 1. State & Dataset Initialization
    var csrfToken = (window.AB && window.AB.api) ? window.AB.api.csrfToken() : '';
    if (!csrfToken) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) csrfToken = meta.content;
        else {
            var input = document.querySelector('input[name="csrf_token"]');
            if (input && input.value) csrfToken = input.value;
        }
    }

    var jsonEl = document.getElementById('productsJsonData');
    var productsMap = {};
    if (jsonEl && jsonEl.textContent) {
        try {
            productsMap = JSON.parse(jsonEl.textContent);
        } catch (e) {
            console.error('[Products] Failed to parse productsJsonData:', e);
        }
    } else if (window.productsDataMap) {
        productsMap = window.productsDataMap;
    }
    window.productsDataMap = productsMap;

    var activeDrawerId = null;
    var lastCheckedCheckbox = null;

    // Note: showToast and toFaDigits are provided globally by assets/js/ab-kit.js

    // =========================================================================
    // 2. Side Dossier Quick Inspect Drawer
    // =========================================================================
    function openDrawer(id) {
        var p = productsMap[id];
        var drawer = document.getElementById('prodDrawer');
        if (!p || !drawer) return;
        activeDrawerId = id;

        // Highlight active row in table
        document.querySelectorAll('.prod-row').forEach(function (r) {
            r.classList.remove('is-active-drawer');
        });
        var activeRow = document.getElementById('prod-row-' + id);
        if (activeRow) activeRow.classList.add('is-active-drawer');

        // Populate Header
        var thumb = document.getElementById('drawerThumb');
        if (thumb) thumb.src = p.image_url || '/assets/img/placeholder-sock.svg';

        var nameEl = document.getElementById('drawerName');
        if (nameEl) nameEl.textContent = p.name;

        var skuEl = document.getElementById('drawerSku');
        if (skuEl) skuEl.textContent = p.sku ? 'کد SKU: ' + p.sku : 'بدون SKU';

        var catEl = document.getElementById('drawerCategory');
        if (catEl) {
            if (p.category_name) {
                catEl.textContent = p.category_name;
                catEl.removeAttribute('hidden');
            } else {
                catEl.setAttribute('hidden', '');
            }
        }

        var activeSw = document.getElementById('drawerActiveSwitch');
        if (activeSw) {
            activeSw.setAttribute('data-id', id);
            activeSw.checked = !!p.is_active;
        }

        var featuredSw = document.getElementById('drawerFeaturedSwitch');
        if (featuredSw) {
            featuredSw.setAttribute('data-id', id);
            featuredSw.checked = !!p.is_featured;
        }

        var storeLink = document.getElementById('drawerStoreLink');
        if (storeLink) {
            if (p.slug) {
                storeLink.href = '/product/' + encodeURIComponent(p.slug);
                storeLink.removeAttribute('hidden');
            } else {
                storeLink.setAttribute('hidden', '');
            }
        }

        var fullEditBtn = document.getElementById('drawerFullEdit');
        if (fullEditBtn) fullEditBtn.href = 'product_edit.php?id=' + id;

        // Populate Financial KPIs
        var priceEl = document.getElementById('drawerPrice');
        if (priceEl) priceEl.textContent = p.price_fmt;

        var costEl = document.getElementById('drawerCost');
        if (costEl) costEl.textContent = p.cost_fmt || '—';

        var marginEl = document.getElementById('drawerMargin');
        if (marginEl) {
            if (p.margin_percent !== null && p.margin_percent !== undefined) {
                var pctStr = (window.AB && window.AB.fmt) ? window.AB.fmt.faDigits(p.margin_percent) : String(p.margin_percent);
                marginEl.textContent = pctStr + '٪';
            } else {
                marginEl.textContent = '—';
            }
        }

        // Populate Gallery Strip
        var galleryBox = document.getElementById('drawerGallery');
        var gallerySection = document.getElementById('drawerGallerySection');
        if (galleryBox && gallerySection) {
            galleryBox.innerHTML = '';
            if (p.gallery_urls && p.gallery_urls.length > 0) {
                gallerySection.removeAttribute('hidden');
                p.gallery_urls.forEach(function (url, idx) {
                    var img = document.createElement('img');
                    img.src = url;
                    img.className = 'prod-gallery-item' + (idx === 0 ? ' is-active' : '');
                    img.alt = '';
                    img.addEventListener('click', function () {
                        if (thumb) thumb.src = url;
                        galleryBox.querySelectorAll('.prod-gallery-item').forEach(function (el) {
                            el.classList.remove('is-active');
                        });
                        img.classList.add('is-active');
                    });
                    galleryBox.appendChild(img);
                });
            } else {
                gallerySection.setAttribute('hidden', '');
            }
        }

        // Populate Quick Stock Editor
        var stockContainer = document.getElementById('drawerStockEditor');
        if (stockContainer) {
            stockContainer.innerHTML = '';
            if (p.variants && p.variants.length > 0) {
                var table = document.createElement('table');
                table.className = 'ab-table prod-stock-table';
                table.innerHTML = '<thead><tr><th>واریانت (سایز / رنگ)</th><th style="width:130px;text-align:center;">موجودی</th></tr></thead><tbody></tbody>';
                var tbody = table.querySelector('tbody');

                p.variants.forEach(function (v) {
                    var label = [v.size, v.color].filter(Boolean).join(' - ') || 'پیش‌فرض';
                    var tr = document.createElement('tr');
                    var safeLabel = window.AB && window.AB.fmt ? window.AB.fmt.esc(label) : label;
                    tr.innerHTML = '<td><strong>' + safeLabel + '</strong></td>' +
                        '<td style="text-align:center;">' +
                        '<div class="prod-stepper">' +
                        '<button type="button" class="prod-stepper-btn btn-step-minus" data-target="v_' + v.id + '" aria-label="کاهش">−</button>' +
                        '<input type="number" min="0" class="prod-stepper-input" id="drawer_v_' + v.id + '" value="' + v.stock + '">' +
                        '<button type="button" class="prod-stepper-btn btn-step-plus" data-target="v_' + v.id + '" aria-label="افزایش">+</button>' +
                        '</div>' +
                        '</td>';
                    tbody.appendChild(tr);
                });
                stockContainer.appendChild(table);
            } else {
                // Simple product without variants
                var div = document.createElement('div');
                div.className = 'ab-cluster ab-cluster--between';
                div.style.padding = 'var(--space-3)';
                div.style.background = 'var(--surface-2)';
                div.style.borderRadius = 'var(--radius-md)';
                div.innerHTML = '<span>موجودی کل انبار:</span>' +
                    '<div class="prod-stepper">' +
                    '<button type="button" class="prod-stepper-btn btn-step-minus" data-target="parent" aria-label="کاهش">−</button>' +
                    '<input type="number" min="0" class="prod-stepper-input" id="drawer_parent_stock" value="' + (p.stock || 0) + '">' +
                    '<button type="button" class="prod-stepper-btn btn-step-plus" data-target="parent" aria-label="افزایش">+</button>' +
                    '</div>';
                stockContainer.appendChild(div);
            }
        }

        // Open Dialog Drawer via AB.modal
        if (window.AB && window.AB.modal) {
            window.AB.modal.open('prodDrawer');
        } else if (typeof drawer.showModal === 'function') {
            drawer.showModal();
        } else {
            drawer.setAttribute('open', '');
        }
    }

    function closeDrawer() {
        var drawer = document.getElementById('prodDrawer');
        if (!drawer) return;

        if (window.AB && window.AB.modal) {
            window.AB.modal.close('prodDrawer');
        } else if (typeof drawer.close === 'function') {
            drawer.close();
        } else {
            drawer.removeAttribute('open');
        }

        if (activeDrawerId) {
            var activeRow = document.getElementById('prod-row-' + activeDrawerId);
            if (activeRow) activeRow.classList.remove('is-active-drawer');
            activeDrawerId = null;
        }
    }

    function updateStockBadges(id, newStock) {
        var stockFa = (window.AB && window.AB.fmt) ? window.AB.fmt.faDigits(newStock) : String(newStock);
        var state = newStock === 0 ? 'danger' : (newStock <= 3 ? 'warning' : 'success');

        var tableBadge = document.getElementById('stock-badge-' + id);
        if (tableBadge) {
            tableBadge.setAttribute('data-state', state);
            tableBadge.setAttribute('data-stock', String(newStock));
            var valSpan = tableBadge.querySelector('.prod-inline-stock__val');
            if (valSpan) valSpan.textContent = stockFa + ' عدد';
            else tableBadge.textContent = stockFa + ' عدد';
        }

        var gridBadge = document.getElementById('grid-stock-badge-' + id);
        if (gridBadge) {
            gridBadge.setAttribute('data-state', state);
            gridBadge.textContent = stockFa + ' عدد';
        }
    }

    // Save Quick Stock
    function saveStock() {
        if (!activeDrawerId || !productsMap[activeDrawerId]) return;
        var p = productsMap[activeDrawerId];
        var payload = new FormData();
        payload.append('action', 'quick_stock');
        payload.append('id', activeDrawerId);
        payload.append('csrf_token', csrfToken);
        payload.append('ajax', '1');

        var totalStockCalc = 0;
        if (p.variants && p.variants.length > 0) {
            p.variants.forEach(function (v) {
                var input = document.getElementById('drawer_v_' + v.id);
                var val = input ? parseInt(input.value, 10) || 0 : v.stock;
                payload.append('variant_stocks[' + v.id + ']', val);
                totalStockCalc += val;
            });
        } else {
            var pInput = document.getElementById('drawer_parent_stock');
            var pVal = pInput ? parseInt(pInput.value, 10) || 0 : 0;
            payload.append('stock', pVal);
            totalStockCalc = pVal;
        }

        var saveBtn = document.getElementById('drawerSaveStock');
        if (saveBtn) {
            saveBtn.disabled = true;
            saveBtn.textContent = 'در حال ذخیره...';
        }

        fetch('products.php', {
            method: 'POST',
            body: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.ok) {
                    showToast('موجودی انبار با موفقیت به‌روز شد.', 'success');
                    p.stock = totalStockCalc;
                    if (p.variants && p.variants.length > 0) {
                        p.variants.forEach(function (v) {
                            var inp = document.getElementById('drawer_v_' + v.id);
                            if (inp) v.stock = parseInt(inp.value, 10) || 0;
                        });
                    }

                    // Reactive update of row & grid stock badges
                    updateStockBadges(activeDrawerId, totalStockCalc);
                    closeDrawer();
                } else {
                    showToast(data.error || 'خطا در به‌روزرسانی موجودی.', 'error');
                }
            })
            .catch(function () {
                showToast('خطای ارتباط با سرور.', 'error');
            })
            .finally(function () {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'ذخیره تغییرات موجودی';
                }
            });
    }

    // =========================================================================
    // 3. Optimistic AJAX Toggles
    // =========================================================================
    function handleToggle(checkbox) {
        var id = checkbox.getAttribute('data-id');
        var field = checkbox.getAttribute('data-field');
        var isChecked = checkbox.checked;
        var switchWrapper = checkbox.closest('.ab-switch, .prod-switch');

        if (switchWrapper) switchWrapper.classList.add('is-busy');

        var payload = new FormData();
        payload.append('action', 'toggle');
        payload.append('id', id);
        payload.append('field', field);
        payload.append('csrf_token', csrfToken);
        payload.append('ajax', '1');

        fetch('products.php', {
            method: 'POST',
            body: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (!data.ok) {
                    checkbox.checked = !isChecked;
                    showToast(data.error || 'خطا در تغییر وضعیت.', 'error');
                } else {
                    showToast('وضعیت کالا تغییر کرد.', 'success');
                    if (productsMap[id]) {
                        productsMap[id][field] = data.new_value;
                    }
                    document.querySelectorAll('input[data-id="' + id + '"][data-field="' + field + '"]').forEach(function (other) {
                        if (other !== checkbox) other.checked = !!data.new_value;
                    });
                }
            })
            .catch(function () {
                checkbox.checked = !isChecked;
                showToast('خطای شبکه در ثبت وضعیت.', 'error');
            })
            .finally(function () {
                if (switchWrapper) switchWrapper.classList.remove('is-busy');
            });
    }

    // =========================================================================
    // 4. Checkboxes & Floating Bulk Action Bar
    // =========================================================================
    function getRowCheckboxes() {
        return document.querySelectorAll('#productsTable input[name="selected_ids[]"]');
    }

    function updateBulkBar() {
        var rowCbs = getRowCheckboxes();
        var selected = Array.from(rowCbs).filter(function (cb) { return cb.checked; });
        var count = selected.length;
        var bulkBar = document.getElementById('prodBulkBar');
        var bulkCountEl = document.getElementById('prodBulkCount');
        var checkAll = document.querySelector('[data-ab-select-all]') || document.getElementById('prodCheckAll');

        if (!bulkBar) return;

        if (count > 0) {
            bulkBar.classList.add('is-visible');
            var countFa = (window.AB && window.AB.fmt) ? window.AB.fmt.faDigits(count) : String(count);
            if (bulkCountEl) bulkCountEl.textContent = countFa + ' کالا انتخاب شد';
        } else {
            bulkBar.classList.remove('is-visible');
        }

        // Update select-all state
        if (checkAll) {
            checkAll.checked = count > 0 && count === rowCbs.length;
            checkAll.indeterminate = count > 0 && count < rowCbs.length;
        }

        // Highlight selected rows & sync grid cards
        rowCbs.forEach(function (cb) {
            var row = cb.closest('.prod-row, tr');
            if (row) row.classList.toggle('is-selected', cb.checked);
            var gridCb = document.querySelector('.prod-grid-check[data-sync-id="' + cb.value + '"]');
            if (gridCb) {
                gridCb.checked = cb.checked;
                var card = gridCb.closest('.prod-card');
                if (card) card.classList.toggle('is-selected', cb.checked);
            }
        });
    }

    function getSelectedIds() {
        return Array.from(getRowCheckboxes())
            .filter(function (cb) { return cb.checked; })
            .map(function (cb) { return parseInt(cb.value, 10); })
            .filter(Boolean);
    }

    function executeBulkAction(action, extraParams) {
        var ids = getSelectedIds();
        if (ids.length === 0) return;

        var payload = new FormData();
        payload.append('action', action);
        payload.append('csrf_token', csrfToken);
        payload.append('ajax', '1');

        ids.forEach(function (id) {
            payload.append('ids[]', id);
        });

        if (extraParams) {
            for (var key in extraParams) {
                payload.append(key, extraParams[key]);
            }
        }

        fetch('products.php', {
            method: 'POST',
            body: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.ok) {
                    showToast('عملیات گروهی با موفقیت اعمال شد.', 'success');
                    setTimeout(function () { window.location.reload(); }, 600);
                } else {
                    showToast(data.error || 'خطا در اجرای عملیات گروهی.', 'error');
                }
            })
            .catch(function () {
                showToast('خطای ارتباط با سرور.', 'error');
            });
    }

    // =========================================================================
    // 5. Event Binding & DOM Ready
    // =========================================================================
    function init() {
        // Toggle Switches
        document.querySelectorAll('.ab-switch input[data-field], .prod-switch input[data-field]').forEach(function (input) {
            input.addEventListener('change', function () {
                handleToggle(this);
            });
        });

        // Stepper Buttons in Drawer
        var drawer = document.getElementById('prodDrawer');
        if (drawer) {
            drawer.addEventListener('click', function (e) {
                var btn = e.target.closest('.prod-stepper-btn');
                if (!btn) return;
                var target = btn.getAttribute('data-target');
                var input = target === 'parent'
                    ? document.getElementById('drawer_parent_stock')
                    : document.getElementById('drawer_' + target);
                if (!input) return;

                var currentVal = parseInt(input.value, 10) || 0;
                if (btn.classList.contains('btn-step-plus')) {
                    input.value = currentVal + 1;
                } else if (btn.classList.contains('btn-step-minus')) {
                    input.value = Math.max(0, currentVal - 1);
                }
            });
        }

        // Save Stock in Drawer
        var drawerSave = document.getElementById('drawerSaveStock');
        if (drawerSave) drawerSave.addEventListener('click', saveStock);

        // SKU Copy Click
        document.querySelectorAll('.prod-sku-chip, [data-sku]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                var el = this;
                var sku = el.getAttribute('data-sku') || el.textContent.trim();
                if (!sku) return;
                var markCopied = function () {
                    el.classList.add('is-copied');
                    setTimeout(function () { el.classList.remove('is-copied'); }, 1400);
                };
                if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                    navigator.clipboard.writeText(sku).then(function () {
                        markCopied();
                        showToast('کد SKU کپی شد: ' + sku, 'info');
                    }).catch(function () {
                        showToast('کد SKU: ' + sku, 'info');
                    });
                } else {
                    showToast('کد SKU: ' + sku, 'info');
                }
            });
        });

        // Select All Handler
        var checkAll = document.querySelector('[data-ab-select-all]') || document.getElementById('prodCheckAll');
        if (checkAll) {
            checkAll.addEventListener('change', function () {
                var isChecked = this.checked;
                getRowCheckboxes().forEach(function (cb) {
                    cb.checked = isChecked;
                });
                updateBulkBar();
            });
        }

        // Row Checkboxes change & Shift+Click range
        document.addEventListener('change', function (e) {
            if (e.target.matches('input[name="selected_ids[]"], .prod-check-row')) {
                updateBulkBar();
            }
        });

        document.addEventListener('click', function (e) {
            var cb = e.target.closest('input[name="selected_ids[]"], .prod-check-row');
            if (cb) {
                var rowCbs = Array.from(getRowCheckboxes());
                if (e.shiftKey && lastCheckedCheckbox && lastCheckedCheckbox !== cb) {
                    var inRange = false;
                    rowCbs.forEach(function (item) {
                        if (item === cb || item === lastCheckedCheckbox) {
                            inRange = !inRange;
                        }
                        if (inRange || item === cb || item === lastCheckedCheckbox) {
                            item.checked = lastCheckedCheckbox.checked;
                        }
                    });
                }
                lastCheckedCheckbox = cb;
                updateBulkBar();
            }
        });

        // Delegated Drawer Openers
        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('.btn-inspect, .prod-title-link, [data-inspect]');
            if (trigger) {
                e.preventDefault();
                var id = trigger.getAttribute('data-id') || trigger.getAttribute('data-inspect');
                if (id) openDrawer(id);
            }
        });

        // Bulk Actions
        var bulkActivate = document.getElementById('bulkActivate');
        if (bulkActivate) {
            bulkActivate.addEventListener('click', function () {
                executeBulkAction('bulk_status', { field: 'is_active', value: 1 });
            });
        }

        var bulkDeactivate = document.getElementById('bulkDeactivate');
        if (bulkDeactivate) {
            bulkDeactivate.addEventListener('click', function () {
                executeBulkAction('bulk_status', { field: 'is_active', value: 0 });
            });
        }

        var bulkDelete = document.getElementById('bulkDelete');
        if (bulkDelete) {
            bulkDelete.addEventListener('click', function () {
                var count = getSelectedIds().length;
                var countFa = (window.AB && window.AB.fmt) ? window.AB.fmt.faDigits(count) : String(count);
                if (confirm('آیا از حذف قطعی ' + countFa + ' محصول انتخاب‌شده اطمینان دارید؟ این عملیات غیرقابل بازگشت است.')) {
                    executeBulkAction('bulk_delete');
                }
            });
        }

        var bulkCategory = document.getElementById('bulkCategory');
        if (bulkCategory) {
            bulkCategory.addEventListener('click', function () {
                var catSelect = document.getElementById('bulkCategorySelect');
                var catId = catSelect ? parseInt(catSelect.value, 10) : 0;
                if (!catId) {
                    alert('لطفاً دسته‌بندی مقصد را انتخاب کنید.');
                    return;
                }
                executeBulkAction('bulk_category', { category_id: catId });
            });
        }

        var bulkBrand = document.getElementById('bulkBrand');
        if (bulkBrand) {
            bulkBrand.addEventListener('click', function () {
                var brandInput = document.getElementById('bulkBrandInput');
                var brandName = brandInput ? brandInput.value.trim() : '';
                if (!brandName) {
                    alert('لطفاً نام برند را وارد کنید.');
                    return;
                }
                executeBulkAction('bulk_brand', { brand_name: brandName });
            });
        }

        var bulkCancel = document.getElementById('bulkCancel');
        if (bulkCancel) {
            bulkCancel.addEventListener('click', function () {
                getRowCheckboxes().forEach(function (cb) { cb.checked = false; });
                if (checkAll) checkAll.checked = false;
                updateBulkBar();
            });
        }

        // Desktop View Switcher (Table / Grid)
        var viewToggle = document.getElementById('prodViewToggle');
        var tableWrap = document.querySelector('#prodCatalogView .ab-table-wrap') || document.getElementById('productsTable');
        var gridView = document.getElementById('prodGridView');
        var catalogView = document.getElementById('prodCatalogView');

        function setCatalogView(mode) {
            if (!tableWrap || !gridView || !catalogView) return;
            var isGrid = mode === 'grid';
            catalogView.setAttribute('data-view', isGrid ? 'grid' : 'table');
            if (isGrid) {
                tableWrap.setAttribute('hidden', '');
                gridView.removeAttribute('hidden');
            } else {
                gridView.setAttribute('hidden', '');
                tableWrap.removeAttribute('hidden');
            }
            if (viewToggle) {
                viewToggle.querySelectorAll('.prod-view-btn').forEach(function (btn) {
                    var active = btn.getAttribute('data-view-mode') === (isGrid ? 'grid' : 'table');
                    btn.classList.toggle('is-active', active);
                    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
            }
        }

        if (viewToggle) {
            var savedMode = 'table';
            try { savedMode = localStorage.getItem('ab_prod_view_mode') || 'table'; } catch (e) {}
            setCatalogView(savedMode);

            viewToggle.addEventListener('click', function (e) {
                var btn = e.target.closest('.prod-view-btn');
                if (!btn) return;
                var mode = btn.getAttribute('data-view-mode') || 'table';
                try { localStorage.setItem('ab_prod_view_mode', mode); } catch (err) {}
                setCatalogView(mode);
            });
        }

        // Sync Grid Checkboxes with Table Checkboxes
        document.addEventListener('change', function (e) {
            if (e.target.matches('.prod-grid-check')) {
                var syncId = e.target.getAttribute('data-sync-id');
                var tableCb = document.querySelector('#productsTable input[name="selected_ids[]"][value="' + syncId + '"]');
                if (tableCb) tableCb.checked = e.target.checked;
                updateBulkBar();
            }
        });

        // Sync Live Search with Grid Cards
        var searchInput = document.querySelector('input[data-ab-filter-target="#productsTable"]');
        if (searchInput && gridView) {
            searchInput.addEventListener('input', function () {
                var q = this.value.trim().toLowerCase();
                gridView.querySelectorAll('.prod-card').forEach(function (card) {
                    var hay = (card.getAttribute('data-search') || '').toLowerCase();
                    card.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
                });
            });
        }

        // Auto-submit Filter Selects
        var filterForm = document.getElementById('prodFilterForm');
        if (filterForm) {
            filterForm.querySelectorAll('select[data-auto-submit="true"]').forEach(function (sel) {
                sel.addEventListener('change', function () {
                    filterForm.submit();
                });
            });
        }

        // Mobile Filter Panel Toggle & Close
        var filterToggle = document.getElementById('prodFilterToggle');
        var filtersPanel = document.getElementById('prodFiltersPanel');
        var filterClose = document.getElementById('prodFilterClose');
        if (filterToggle && filtersPanel) {
            filterToggle.addEventListener('click', function () {
                var isOpen = filtersPanel.classList.toggle('is-open');
                filterToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
            if (filterClose) {
                filterClose.addEventListener('click', function () {
                    filtersPanel.classList.remove('is-open');
                    filterToggle.setAttribute('aria-expanded', 'false');
                });
            }
        }

        // Desktop Keyboard Shortcuts (/ to focus search, Esc to close/clear)
        document.addEventListener('keydown', function (e) {
            var tag = e.target && e.target.tagName ? e.target.tagName.toUpperCase() : '';
            var isTyping = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target && e.target.isContentEditable);

            if (e.key === '/' && !isTyping && !e.ctrlKey && !e.metaKey && !e.altKey) {
                var sInput = document.getElementById('prodSearchInput');
                if (sInput) {
                    e.preventDefault();
                    sInput.focus();
                    sInput.select();
                }
            } else if (e.key === 'Escape') {
                var drawerEl = document.getElementById('prodDrawer');
                if (drawerEl && drawerEl.hasAttribute('open')) {
                    closeDrawer();
                    return;
                }
                if (filtersPanel && filtersPanel.classList.contains('is-open')) {
                    filtersPanel.classList.remove('is-open');
                    if (filterToggle) filterToggle.setAttribute('aria-expanded', 'false');
                    return;
                }
                if (getSelectedIds().length > 0) {
                    getRowCheckboxes().forEach(function (cb) { cb.checked = false; });
                    if (checkAll) checkAll.checked = false;
                    updateBulkBar();
                }
            }
        });

        // Inline Stock Quick-Edit (Simple Products)
        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('.prod-inline-stock__trigger');
            if (!trigger) return;
            var wrap = trigger.closest('.prod-inline-stock');
            if (!wrap || wrap.querySelector('.prod-inline-editor')) return;

            var pid = trigger.getAttribute('data-inline-stock');
            var currentStock = parseInt(trigger.getAttribute('data-stock'), 10) || 0;
            trigger.setAttribute('hidden', '');

            var editor = document.createElement('div');
            editor.className = 'prod-inline-editor';
            editor.innerHTML =
                '<button type="button" class="prod-stepper-btn prod-inline-minus" aria-label="کاهش">−</button>' +
                '<input type="number" min="0" class="prod-stepper-input prod-inline-input" value="' + currentStock + '" aria-label="تعداد موجودی">' +
                '<button type="button" class="prod-stepper-btn prod-inline-plus" aria-label="افزایش">+</button>' +
                '<button type="button" class="ab-icon-btn ab-icon-btn--sm ab-btn--primary prod-inline-save" title="ذخیره" aria-label="ذخیره">✓</button>' +
                '<button type="button" class="ab-icon-btn ab-icon-btn--sm prod-inline-cancel" title="انصراف" aria-label="انصراف">✕</button>';
            wrap.appendChild(editor);

            var inp = editor.querySelector('.prod-inline-input');
            if (inp) { inp.focus(); inp.select(); }

            function closeInline() {
                editor.remove();
                trigger.removeAttribute('hidden');
            }

            function commitInline() {
                var newVal = Math.max(0, parseInt(inp.value, 10) || 0);
                var payload = new FormData();
                payload.append('action', 'quick_stock');
                payload.append('id', pid);
                payload.append('stock', newVal);
                payload.append('csrf_token', csrfToken);
                payload.append('ajax', '1');

                var saveBtn = editor.querySelector('.prod-inline-save');
                if (saveBtn) saveBtn.disabled = true;

                fetch('products.php', {
                    method: 'POST',
                    body: payload,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (data.ok) {
                            if (productsMap[pid]) productsMap[pid].stock = newVal;
                            updateStockBadges(pid, newVal);
                            showToast('موجودی کالا به‌روز شد.', 'success');
                            closeInline();
                        } else {
                            showToast(data.error || 'خطا در ذخیره موجودی.', 'error');
                            if (saveBtn) saveBtn.disabled = false;
                        }
                    })
                    .catch(function () {
                        showToast('خطای ارتباط با سرور.', 'error');
                        if (saveBtn) saveBtn.disabled = false;
                    });
            }

            editor.addEventListener('click', function (ev) {
                if (ev.target.closest('.prod-inline-minus')) {
                    inp.value = Math.max(0, (parseInt(inp.value, 10) || 0) - 1);
                } else if (ev.target.closest('.prod-inline-plus')) {
                    inp.value = (parseInt(inp.value, 10) || 0) + 1;
                } else if (ev.target.closest('.prod-inline-save')) {
                    commitInline();
                } else if (ev.target.closest('.prod-inline-cancel')) {
                    closeInline();
                }
            });

            inp.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); commitInline(); }
                else if (ev.key === 'Escape') { ev.preventDefault(); closeInline(); }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Global hooks
    window.openProductDrawer = openDrawer;
    window.closeProductDrawer = closeDrawer;

})();

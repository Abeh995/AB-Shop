/**
 * Admin Product Tags & Spec Presets Workstation JS (assets/js/admin-tags.js)
 * Handles Split-View Inspector, Inline Quick-Add, Live Slug Preview, Bulk Delete/Merge,
 * Lazy Connected Products Fetch, and Spec Presets Studio CRUD/Reorder.
 */
(function () {
    'use strict';

    const AJAX_URL = '/ajax/admin_tags.php';

    function slugifyLocal(text) {
        return String(text || '')
            .trim()
            .toLowerCase()
            .replace(/[\s_]+/g, '-')
            .replace(/[^\u0600-\u06FFa-z0-9-]/g, '')
            .replace(/-+/g, '-')
            .replace(/^-|-$/g, '');
    }

    function updateTagKpis(stats) {
        if (!stats) return;
        const map = {
            kpiTagsTotal: stats.total_tags,
            kpiTagsUsed: stats.used_tags,
            kpiTagsUnused: stats.unused_tags,
            tabTagsCount: stats.total_tags
        };
        Object.keys(map).forEach(function (id) {
            const el = document.getElementById(id);
            if (el && map[id] !== undefined) {
                el.textContent = AB.fmt.faDigits(String(map[id]));
            }
        });
    }

    function updateSpecKpis(stats) {
        if (!stats) return;
        const map = {
            kpiSpecKeys: stats.total_keys,
            kpiSpecTotal: stats.total_presets,
            kpiSpecActive: stats.active_presets,
            tabSpecsCount: stats.total_presets
        };
        Object.keys(map).forEach(function (id) {
            const el = document.getElementById(id);
            if (el && map[id] !== undefined) {
                el.textContent = AB.fmt.faDigits(String(map[id]));
            }
        });
    }

    function initTagsTab() {
        const splitRoot = document.getElementById('tagsSplitRoot');
        if (!splitRoot) return;

        const quickForm = document.getElementById('quickAddTagForm');
        const quickName = document.getElementById('quickTagName');
        const quickSlug = document.getElementById('quickTagSlug');
        const quickPreviewWrap = document.getElementById('quickSlugPreviewWrap');
        const quickPreview = document.getElementById('quickSlugPreview');
        const focusBtn = document.getElementById('tagsFocusQuickAddBtn');

        const listContainer = document.getElementById('tagsListContainer');
        const searchInput = document.getElementById('tagsSearchInput');
        const sortSelect = document.getElementById('tagsSortSelect');

        const inspectorTitle = document.getElementById('inspectorTitle');
        const inspectorCountBadge = document.getElementById('inspectorCountBadge');
        const inspectorBody = document.getElementById('inspectorBody');
        const inspectorEmpty = document.getElementById('inspectorEmptyState');
        const inspectorEditForm = document.getElementById('inspectorEditForm');
        const inspectorTagId = document.getElementById('inspectorTagId');
        const inspectorName = document.getElementById('inspectorNameInput');
        const inspectorSlug = document.getElementById('inspectorSlugInput');
        const inspectorSeoUrl = document.getElementById('inspectorSeoUrl');
        const inspectorAllLink = document.getElementById('inspectorAllProductsLink');
        const inspectorProductsList = document.getElementById('inspectorProductsList');
        const inspectorDeleteBtn = document.getElementById('inspectorDeleteBtn');
        const inspectorBackBtn = document.getElementById('inspectorBackBtn');
        const copySeoUrlBtn = document.getElementById('copySeoUrlBtn');

        const bulkBar = document.getElementById('tagsBulkBar');
        const bulkCount = document.getElementById('tagsBulkCount');
        const bulkMergeBtn = document.getElementById('bulkMergeBtn');
        const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
        const mergeModal = document.getElementById('mergeTagsModal');
        const mergeForm = document.getElementById('mergeTagsForm');
        const mergeTargetSelect = document.getElementById('mergeTargetSelect');

        let quickSlugManual = false;

        if (focusBtn && quickName) {
            focusBtn.addEventListener('click', function () {
                quickName.focus();
                quickName.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        }

        function refreshQuickPreview() {
            if (!quickName || !quickSlug || !quickPreviewWrap || !quickPreview) return;
            const rawName = quickName.value.trim();
            if (!quickSlugManual) {
                quickSlug.value = slugifyLocal(rawName);
            }
            const effectiveSlug = slugifyLocal(quickSlug.value || rawName);
            if (effectiveSlug) {
                quickPreview.textContent = '/tag/' + effectiveSlug;
                quickPreviewWrap.hidden = false;
            } else {
                quickPreviewWrap.hidden = true;
            }
        }

        if (quickName) {
            quickName.addEventListener('input', refreshQuickPreview);
        }
        if (quickSlug) {
            quickSlug.addEventListener('input', function () {
                quickSlugManual = quickSlug.value.trim() !== '';
                refreshQuickPreview();
            });
        }

        function renderConnectedProducts(items, total) {
            if (!inspectorProductsList) return;
            if (!items || items.length === 0) {
                inspectorProductsList.innerHTML = '<p class="ab-text-xs ab-text-muted">هنوز کالایی به این برچسب متصل نشده است.</p>';
                return;
            }
            inspectorProductsList.innerHTML = items.map(function (p) {
                const imgHtml = p.image_url
                    ? '<img src="' + AB.fmt.esc(p.image_url) + '" alt="" class="tags-product-mini__thumb" loading="lazy">'
                    : '<span class="tags-product-mini__thumb"></span>';
                return '<a href="/admin/product_edit.php?id=' + p.id + '" class="tags-product-mini">'
                    + imgHtml
                    + '<div class="tags-product-mini__info">'
                    + '<span class="tags-product-mini__name">' + AB.fmt.esc(p.name) + '</span>'
                    + '<span class="tags-product-mini__meta ab-num">'
                    + AB.fmt.price(p.effective_price) + ' · موجودی: ' + AB.fmt.faDigits(String(p.effective_stock))
                    + '</span></div></a>';
            }).join('');
        }

        function selectTagRow(row, openMobileDetail) {
            if (!row) return;
            listContainer.querySelectorAll('[data-tag-row]').forEach(function (r) {
                r.classList.remove('is-active');
            });
            row.classList.add('is-active');

            const id = row.getAttribute('data-id');
            const name = row.getAttribute('data-name') || '';
            const slug = row.getAttribute('data-slug') || '';
            const count = parseInt(row.getAttribute('data-count') || '0', 10);

            if (inspectorTitle) inspectorTitle.textContent = 'ویرایش: ' + name;
            if (inspectorCountBadge) {
                inspectorCountBadge.hidden = false;
                inspectorCountBadge.textContent = AB.fmt.faDigits(String(count)) + ' کالا';
                inspectorCountBadge.setAttribute('data-tone', count > 0 ? 'purple' : 'neutral');
            }
            if (inspectorBody) inspectorBody.hidden = false;
            if (inspectorEmpty) inspectorEmpty.hidden = true;
            if (inspectorTagId) inspectorTagId.value = id;
            if (inspectorName) inspectorName.value = name;
            if (inspectorSlug) inspectorSlug.value = slug;
            if (inspectorSeoUrl) inspectorSeoUrl.textContent = '/tag/' + slug;
            if (inspectorAllLink) inspectorAllLink.href = '/admin/products.php?tag_id=' + id;

            if (openMobileDetail && window.innerWidth < 1024) {
                splitRoot.setAttribute('data-split-view', 'detail');
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            if (inspectorProductsList) {
                inspectorProductsList.innerHTML = '<p class="ab-text-xs ab-text-muted">در حال دریافت کالاهای متصل...</p>';
                fetch(AJAX_URL + '?action=connected_products&tag_id=' + encodeURIComponent(id), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.ok) {
                            renderConnectedProducts(res.items, res.total);
                        }
                    })
                    .catch(function () {
                        inspectorProductsList.innerHTML = '<p class="ab-text-xs ab-text-muted">خطا در دریافت کالاها.</p>';
                    });
            }
        }

        if (inspectorBackBtn) {
            inspectorBackBtn.addEventListener('click', function () {
                splitRoot.setAttribute('data-split-view', 'master');
            });
        }

        if (inspectorSlug && inspectorSeoUrl) {
            inspectorSlug.addEventListener('input', function () {
                const s = slugifyLocal(inspectorSlug.value);
                inspectorSeoUrl.textContent = '/tag/' + (s || '...');
            });
        }

        if (copySeoUrlBtn && inspectorSeoUrl) {
            copySeoUrlBtn.addEventListener('click', function () {
                const fullUrl = window.location.origin + inspectorSeoUrl.textContent.trim();
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(fullUrl).then(function () {
                        AB.toast('آدرس سئو کپی شد.', 'success');
                    });
                }
            });
        }

        function createTagRowElement(tag) {
            const cnt = parseInt(tag.products_count || 0, 10);
            const div = document.createElement('div');
            div.className = 'tags-row';
            div.setAttribute('data-tag-row', '');
            div.setAttribute('data-id', String(tag.id));
            div.setAttribute('data-name', tag.name);
            div.setAttribute('data-slug', tag.slug);
            div.setAttribute('data-count', String(cnt));
            div.setAttribute('data-search', tag.name + ' ' + tag.slug);
            div.innerHTML =
                '<label class="tags-row__check" onclick="event.stopPropagation()">'
                + '<input type="checkbox" class="ab-checkbox" data-tag-checkbox value="' + tag.id + '" aria-label="انتخاب ' + AB.fmt.esc(tag.name) + '">'
                + '</label>'
                + '<div class="tags-row__main">'
                + '<div class="tags-row__title-line"><span class="tags-row__name">' + AB.fmt.esc(tag.name) + '</span></div>'
                + '<div class="tags-row__meta"><code class="tags-row__slug" dir="ltr">' + AB.fmt.esc(tag.slug) + '</code><span class="ab-num">هم‌اکنون</span></div>'
                + '</div>'
                + '<div class="tags-row__count"><span class="ab-badge" data-tone="' + (cnt > 0 ? 'purple' : 'neutral') + '">'
                + (cnt > 0 ? AB.fmt.faDigits(String(cnt)) + ' کالا' : 'بدون کالا')
                + '</span></div>'
                + '<span class="tags-row__chevron ab-text-muted" aria-hidden="true">'
                + '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>'
                + '</span>';
            return div;
        }

        if (quickForm) {
            quickForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const nameVal = quickName ? quickName.value.trim() : '';
                const slugVal = quickSlug ? quickSlug.value.trim() : '';
                if (!nameVal) return;

                AB.api.post(AJAX_URL, {
                    action: 'save_tag',
                    name: nameVal,
                    slug: slugVal
                }).then(function (res) {
                    if (!res.ok) {
                        AB.toast(res.error || 'خطا در ایجاد برچسب', 'error');
                        return;
                    }
                    const emptyEl = document.getElementById('tagsEmptyState');
                    if (emptyEl) emptyEl.remove();

                    const newRow = createTagRowElement(res.tag);
                    listContainer.prepend(newRow);
                    quickForm.reset();
                    quickSlugManual = false;
                    refreshQuickPreview();
                    updateTagKpis(res.stats);
                    selectTagRow(newRow, false);
                    AB.toast('برچسب «' + res.tag.name + '» ایجاد شد.', 'success');
                }).catch(function (err) {
                    AB.toast(err.message || 'خطا در ارتباط با سرور', 'error');
                });
            });
        }

        if (inspectorEditForm) {
            inspectorEditForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const id = parseInt(inspectorTagId.value || '0', 10);
                const nameVal = inspectorName.value.trim();
                const slugVal = inspectorSlug.value.trim();
                if (!id || !nameVal) return;

                AB.api.post(AJAX_URL, {
                    action: 'save_tag',
                    id: id,
                    name: nameVal,
                    slug: slugVal
                }).then(function (res) {
                    if (!res.ok) {
                        AB.toast(res.error || 'خطا در ذخیره تغییرات', 'error');
                        return;
                    }
                    const row = listContainer.querySelector('[data-tag-row][data-id="' + id + '"]');
                    if (row) {
                        row.setAttribute('data-name', res.tag.name);
                        row.setAttribute('data-slug', res.tag.slug);
                        row.setAttribute('data-search', res.tag.name + ' ' + res.tag.slug);
                        const nameEl = row.querySelector('.tags-row__name');
                        const slugEl = row.querySelector('.tags-row__slug');
                        if (nameEl) nameEl.textContent = res.tag.name;
                        if (slugEl) slugEl.textContent = res.tag.slug;
                    }
                    if (inspectorTitle) inspectorTitle.textContent = 'ویرایش: ' + res.tag.name;
                    if (inspectorSlug) inspectorSlug.value = res.tag.slug;
                    if (inspectorSeoUrl) inspectorSeoUrl.textContent = '/tag/' + res.tag.slug;
                    updateTagKpis(res.stats);
                    AB.toast('تغییرات برچسب ذخیره شد.', 'success');
                }).catch(function (err) {
                    AB.toast(err.message || 'خطا در ارتباط با سرور', 'error');
                });
            });
        }

        if (inspectorDeleteBtn) {
            inspectorDeleteBtn.addEventListener('click', function () {
                const id = parseInt(inspectorTagId.value || '0', 10);
                if (!id || !confirm('آیا از حذف این برچسب اطمینان دارید؟')) return;

                AB.api.post(AJAX_URL, {
                    action: 'delete_tag',
                    id: id
                }).then(function (res) {
                    if (!res.ok) {
                        AB.toast(res.error || 'خطا در حذف برچسب', 'error');
                        return;
                    }
                    const row = listContainer.querySelector('[data-tag-row][data-id="' + id + '"]');
                    if (row) row.remove();
                    updateTagKpis(res.stats);
                    splitRoot.setAttribute('data-split-view', 'master');

                    const nextRow = listContainer.querySelector('[data-tag-row]');
                    if (nextRow) {
                        selectTagRow(nextRow, false);
                    } else {
                        if (inspectorBody) inspectorBody.hidden = true;
                        if (inspectorEmpty) inspectorEmpty.hidden = false;
                        if (inspectorTitle) inspectorTitle.textContent = 'یک برچسب را انتخاب کنید';
                        if (inspectorCountBadge) inspectorCountBadge.hidden = true;
                    }
                    syncBulkBar();
                    AB.toast('برچسب حذف شد.', 'success');
                }).catch(function (err) {
                    AB.toast(err.message || 'خطا در ارتباط با سرور', 'error');
                });
            });
        }

        listContainer.addEventListener('click', function (e) {
            if (e.target.closest('[data-tag-checkbox]') || e.target.closest('.tags-row__check')) return;
            const row = e.target.closest('[data-tag-row]');
            if (row) {
                selectTagRow(row, true);
            }
        });

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const q = AB.fmt.normalizeText(searchInput.value);
                listContainer.querySelectorAll('[data-tag-row]').forEach(function (row) {
                    const hay = AB.fmt.normalizeText(row.getAttribute('data-search') || '');
                    row.hidden = q !== '' && hay.indexOf(q) === -1;
                });
            });
        }

        if (sortSelect) {
            sortSelect.addEventListener('change', function () {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', 'tags');
                url.searchParams.set('sort', sortSelect.value);
                window.location.href = url.toString();
            });
        }

        function getCheckedIds() {
            return Array.from(listContainer.querySelectorAll('[data-tag-checkbox]:checked')).map(function (cb) {
                return parseInt(cb.value, 10);
            }).filter(function (v) { return v > 0; });
        }

        function syncBulkBar() {
            const ids = getCheckedIds();
            if (!bulkBar) return;
            if (ids.length === 0) {
                bulkBar.hidden = true;
                return;
            }
            bulkBar.hidden = false;
            if (bulkCount) {
                bulkCount.textContent = AB.fmt.faDigits(String(ids.length)) + ' برچسب انتخاب شده';
            }
            if (bulkMergeBtn) {
                bulkMergeBtn.disabled = ids.length < 2;
            }
        }

        listContainer.addEventListener('change', function (e) {
            if (e.target.matches('[data-tag-checkbox]')) {
                syncBulkBar();
            }
        });

        if (bulkDeleteBtn) {
            bulkDeleteBtn.addEventListener('click', function () {
                const ids = getCheckedIds();
                if (ids.length === 0) return;
                if (!confirm('آیا از حذف گروهی ' + ids.length + ' برچسب انتخاب‌شده اطمینان دارید؟')) return;

                AB.api.post(AJAX_URL, {
                    action: 'bulk_delete',
                    ids: ids
                }).then(function (res) {
                    if (!res.ok) {
                        AB.toast(res.error || 'خطا در حذف گروهی', 'error');
                        return;
                    }
                    ids.forEach(function (id) {
                        const r = listContainer.querySelector('[data-tag-row][data-id="' + id + '"]');
                        if (r) r.remove();
                    });
                    updateTagKpis(res.stats);
                    syncBulkBar();
                    AB.toast(AB.fmt.faDigits(String(res.deleted_count)) + ' برچسب حذف شد.', 'success');
                }).catch(function (err) {
                    AB.toast(err.message || 'خطا در ارتباط با سرور', 'error');
                });
            });
        }

        if (bulkMergeBtn && mergeModal && mergeTargetSelect) {
            bulkMergeBtn.addEventListener('click', function () {
                const ids = getCheckedIds();
                if (ids.length < 2) return;
                mergeTargetSelect.innerHTML = '';
                ids.forEach(function (id) {
                    const row = listContainer.querySelector('[data-tag-row][data-id="' + id + '"]');
                    if (row) {
                        const opt = document.createElement('option');
                        opt.value = String(id);
                        opt.textContent = row.getAttribute('data-name') + ' (' + AB.fmt.faDigits(row.getAttribute('data-count') || '0') + ' کالا)';
                        mergeTargetSelect.appendChild(opt);
                    }
                });
                AB.modal.open('mergeTagsModal', bulkMergeBtn);
            });
        }

        if (mergeForm) {
            mergeForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const ids = getCheckedIds();
                const targetId = parseInt(mergeTargetSelect.value || '0', 10);
                if (ids.length < 2 || !targetId) return;

                AB.api.post(AJAX_URL, {
                    action: 'merge_tags',
                    source_ids: ids,
                    target_id: targetId
                }).then(function (res) {
                    if (!res.ok) {
                        AB.toast(res.error || 'خطا در ادغام برچسب‌ها', 'error');
                        return;
                    }
                    AB.modal.close('mergeTagsModal');
                    AB.toast('برچسب‌ها با موفقیت ادغام شدند.', 'success');
                    window.location.href = '/admin/tags.php?tab=tags&selected=' + targetId;
                }).catch(function (err) {
                    AB.toast(err.message || 'خطا در ارتباط با سرور', 'error');
                });
            });
        }
    }

    function initSpecsTab() {
        const grid = document.getElementById('specsGroupsGrid');
        if (!grid) return;

        const pillsWrap = document.getElementById('specsKeyPills');
        const specModal = document.getElementById('specModal');
        const specModalTitle = document.getElementById('specModalTitle');
        const specModalForm = document.getElementById('specModalForm');
        const specModalId = document.getElementById('specModalId');
        const specModalKey = document.getElementById('specModalKey');
        const specModalLabel = document.getElementById('specModalLabel');
        const specModalValue = document.getElementById('specModalValue');
        const addGroupBtn = document.getElementById('specAddGroupBtn');

        if (pillsWrap) {
            pillsWrap.addEventListener('click', function (e) {
                const pill = e.target.closest('[data-spec-filter]');
                if (!pill) return;
                const filterKey = pill.getAttribute('data-spec-filter');
                pillsWrap.querySelectorAll('[data-spec-filter]').forEach(function (p) {
                    p.classList.toggle('is-active', p === pill);
                });
                grid.querySelectorAll('[data-spec-group]').forEach(function (card) {
                    const cardKey = card.getAttribute('data-spec-group');
                    card.hidden = filterKey !== 'all' && cardKey !== filterKey;
                });
            });
        }

        if (addGroupBtn && specModalForm) {
            addGroupBtn.addEventListener('click', function () {
                specModalForm.reset();
                if (specModalId) specModalId.value = '0';
                if (specModalTitle) specModalTitle.textContent = 'افزودن مشخصه فنی جدید';
            });
        }

        grid.addEventListener('submit', function (e) {
            const form = e.target.closest('[data-spec-quick-add]');
            if (!form) return;
            e.preventDefault();

            const specKey = form.getAttribute('data-spec-key') || '';
            const labelInput = form.querySelector('input[name="label"]');
            const valueInput = form.querySelector('input[name="spec_value"]');
            const specValue = valueInput ? valueInput.value.trim() : '';
            const label = labelInput ? labelInput.value.trim() : '';
            if (!specKey || !specValue) return;

            AB.api.post(AJAX_URL, {
                action: 'save_spec',
                spec_key: specKey,
                label: label,
                spec_value: specValue,
                is_active: 1
            }).then(function (res) {
                if (!res.ok) {
                    AB.toast(res.error || 'خطا در ثبت مشخصه', 'error');
                    return;
                }
                AB.toast('مشخصه فنی اضافه شد.', 'success');
                window.location.href = '/admin/tags.php?tab=specs';
            }).catch(function (err) {
                AB.toast(err.message || 'خطا در ارتباط با سرور', 'error');
            });
        });

        grid.addEventListener('click', function (e) {
            const row = e.target.closest('[data-spec-row]');
            if (!row) return;
            const id = parseInt(row.getAttribute('data-id') || '0', 10);

            if (e.target.closest('[data-spec-toggle]')) {
                const btn = e.target.closest('[data-spec-toggle]');
                AB.api.post(AJAX_URL, { action: 'toggle_spec', id: id }).then(function (res) {
                    if (!res.ok) return AB.toast(res.error || 'خطا', 'error');
                    row.classList.toggle('is-inactive', !res.is_active);
                    row.setAttribute('data-active', res.is_active ? '1' : '0');
                    btn.textContent = res.is_active ? 'فعال' : 'غیرفعال';
                    updateSpecKpis(res.stats);
                    AB.toast('وضعیت مشخصه تغییر کرد.', 'success');
                });
                return;
            }

            if (e.target.closest('[data-spec-edit]') && specModal) {
                if (specModalId) specModalId.value = String(id);
                if (specModalKey) specModalKey.value = row.getAttribute('data-key') || '';
                if (specModalLabel) specModalLabel.value = row.getAttribute('data-label') || '';
                if (specModalValue) specModalValue.value = row.getAttribute('data-value') || '';
                if (specModalTitle) specModalTitle.textContent = 'ویرایش مشخصه فنی';
                AB.modal.open('specModal', e.target);
                return;
            }

            if (e.target.closest('[data-spec-delete]')) {
                if (!confirm('آیا از حذف این مشخصه اطمینان دارید؟')) return;
                AB.api.post(AJAX_URL, { action: 'delete_spec', id: id }).then(function (res) {
                    if (!res.ok) return AB.toast(res.error || 'خطا در حذف', 'error');
                    row.remove();
                    updateSpecKpis(res.stats);
                    AB.toast('مشخصه حذف شد.', 'success');
                });
                return;
            }

            const moveBtn = e.target.closest('[data-spec-move]');
            if (moveBtn) {
                const dir = moveBtn.getAttribute('data-spec-move');
                const list = row.closest('[data-spec-list]');
                if (!list) return;
                if (dir === 'up' && row.previousElementSibling) {
                    list.insertBefore(row, row.previousElementSibling);
                } else if (dir === 'down' && row.nextElementSibling) {
                    list.insertBefore(row.nextElementSibling, row);
                } else {
                    return;
                }
                const orderedIds = Array.from(list.querySelectorAll('[data-spec-row]')).map(function (r) {
                    return parseInt(r.getAttribute('data-id') || '0', 10);
                });
                AB.api.post(AJAX_URL, {
                    action: 'reorder_specs',
                    spec_key: list.getAttribute('data-spec-list'),
                    ordered_ids: orderedIds
                }).then(function (res) {
                    if (res.ok) AB.toast('ترتیب ذخیره شد.', 'success');
                });
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initTagsTab();
        initSpecsTab();
    });
})();

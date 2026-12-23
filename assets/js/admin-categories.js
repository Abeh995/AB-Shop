/**
 * AB-Socks Admin Categories Client Logic (assets/js/admin-categories.js)
 * Tree-First Workspace, Slide-Over Drawer (2 Tabs), Live Storefront & SERP Previews,
 * Expand/Collapse Tree Branches, Inline AJAX Sort Stepper & Optimistic Toggles.
 */

(function () {
    'use strict';

    var categoriesMap = window.categoriesDataMap || {};
    var activeEditingId = null;
    var currentFilter = 'all';
    var collapsedParents = {};

    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!csrfToken) {
        var csrfInput = document.querySelector('input[name="csrf_token"]');
        if (csrfInput) csrfToken = csrfInput.value;
    }

    // Drawer & Form Elements
    var drawerEl = document.getElementById('catEditorDrawer');
    var drawerTitle = drawerEl ? drawerEl.querySelector('.ab-modal__title') : null;
    var form = document.getElementById('catForm');
    var inputId = document.getElementById('catInputId');
    var inputAction = document.getElementById('catInputAction');
    var inputName = document.getElementById('catInputName');
    var inputSlug = document.getElementById('catInputSlug');
    var selectParent = document.getElementById('catSelectParent');
    var inputSort = document.getElementById('catInputSort');
    var textareaDesc = document.getElementById('catTextareaDesc');
    var inputSeoTitle = document.getElementById('catInputSeoTitle');
    var inputSeoDesc = document.getElementById('catInputSeoDesc');
    var textareaIntro = document.getElementById('catTextareaIntro');
    var textareaGuide = document.getElementById('catTextareaGuide');
    var checkboxActive = document.getElementById('catCheckboxActive');
    var btnSubmit = document.getElementById('catBtnSubmit');
    var slugPreview = document.getElementById('catSlugPreviewText');
    var imageInput = document.getElementById('catImageInput');
    var imagePreview = document.getElementById('catImagePreview');
    var btnRemoveImage = document.getElementById('catBtnRemoveImage');
    var inputRemoveImage = document.getElementById('catInputRemoveImage');

    // Live Preview Elements
    var livePreviewImg = document.getElementById('catLivePreviewImg');
    var livePreviewName = document.getElementById('catLivePreviewName');
    var livePreviewSlug = document.getElementById('catLivePreviewSlug');
    var livePreviewStatus = document.getElementById('catLivePreviewStatus');
    var serpSlug = document.getElementById('catSerpSlug');
    var serpTitle = document.getElementById('catSerpTitle');
    var serpDesc = document.getElementById('catSerpDesc');

    // Workspace Elements
    var searchInput = document.getElementById('catSearchInput');
    var filterBtns = document.querySelectorAll('.cat-chip');
    var btnToggleAllTree = document.getElementById('catToggleAllTree');
    var emptyNotice = document.getElementById('catEmptySearch');
    var kpiEmpty = document.getElementById('kpiEmptyCategories');
    var kpiActive = document.getElementById('kpiActiveCategories');
    var allItems = document.querySelectorAll('.cat-row, .cat-mobile-card');

    function openCategoryDrawer() {
        if (!drawerEl) return;
        if (window.AB && window.AB.modal && typeof window.AB.modal.open === 'function') {
            window.AB.modal.open(drawerEl);
        } else if (typeof drawerEl.showModal === 'function' && !drawerEl.open) {
            drawerEl.showModal();
        }
    }

    function switchDrawerTab(tabKey) {
        if (!drawerEl) return;
        drawerEl.querySelectorAll('.cat-drawer-tab').forEach(function (tab) {
            var active = tab.getAttribute('data-cat-tab') === tabKey;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        drawerEl.querySelectorAll('.cat-drawer-panel').forEach(function (panel) {
            var active = panel.getAttribute('data-cat-panel') === tabKey;
            panel.hidden = !active;
        });
    }

    function updateLivePreviews() {
        var nameVal = (inputName && inputName.value.trim()) || 'نام دسته‌بندی';
        var slugVal = (inputSlug && inputSlug.value.trim()) || 'category-name';
        var descVal = (textareaDesc && textareaDesc.value.trim()) || '';
        var seoTitleVal = (inputSeoTitle && inputSeoTitle.value.trim()) || nameVal;
        var seoDescVal = (inputSeoDesc && inputSeoDesc.value.trim()) || descVal || 'توضیحات متای دسته‌بندی برای جذب کلیک بیشتر از نتایج جستجو در اینجا نمایش داده می‌شود.';
        var isActive = checkboxActive ? checkboxActive.checked : true;

        if (slugPreview) slugPreview.textContent = slugVal;
        if (livePreviewName) livePreviewName.textContent = nameVal;
        if (livePreviewSlug) livePreviewSlug.textContent = slugVal;
        if (livePreviewImg && imagePreview) livePreviewImg.src = imagePreview.src;
        if (livePreviewStatus) {
            livePreviewStatus.textContent = isActive ? 'منتشرشده' : 'پیش‌نویس';
            livePreviewStatus.setAttribute('data-tone', isActive ? 'emerald' : 'amber');
        }

        if (serpSlug) serpSlug.textContent = slugVal;
        if (serpTitle) serpTitle.textContent = seoTitleVal;
        if (serpDesc) serpDesc.textContent = seoDescVal;
    }

    function setSubmitButtonState(isEdit) {
        if (!btnSubmit) return;
        if (isEdit) {
            btnSubmit.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg><span>ذخیره تغییرات</span>';
        } else {
            btnSubmit.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg><span>ثبت دسته‌بندی</span>';
        }
    }

    function openCreateMode(parentId) {
        activeEditingId = null;
        if (form) form.reset();
        if (inputId) inputId.value = '0';
        if (inputAction) inputAction.value = 'create';
        if (inputSlug) inputSlug.removeAttribute('data-manual');
        if (selectParent) selectParent.value = parentId ? String(parentId) : '';
        if (inputSort) inputSort.value = '0';
        if (checkboxActive) checkboxActive.checked = true;
        if (inputRemoveImage) inputRemoveImage.value = '0';
        if (imagePreview) imagePreview.src = '/assets/img/placeholder-sock.svg';
        if (btnRemoveImage) btnRemoveImage.hidden = true;

        if (drawerTitle) {
            drawerTitle.textContent = parentId && categoriesMap[parentId]
                ? 'افزودن زیردسته برای «' + categoriesMap[parentId].name + '»'
                : 'افزودن دسته‌بندی جدید';
        }
        setSubmitButtonState(false);

        allItems.forEach(function (el) {
            el.classList.remove('is-active-editing');
        });

        switchDrawerTab('basic');
        updateLivePreviews();
        if (window.AB && window.AB.seoFieldHelper && drawerEl) {
            window.AB.seoFieldHelper.autoInit(drawerEl);
        }
        openCategoryDrawer();
        if (inputName) setTimeout(function () { inputName.focus(); }, 60);
    }

    function openEditMode(id) {
        var c = categoriesMap[id];
        if (!c) return;

        activeEditingId = id;
        if (inputId) inputId.value = c.id;
        if (inputAction) inputAction.value = 'update';
        if (inputName) inputName.value = c.name || '';
        if (inputSlug) {
            inputSlug.value = c.slug || '';
            inputSlug.setAttribute('data-manual', 'true');
        }
        if (selectParent) selectParent.value = c.parent_id !== null ? String(c.parent_id) : '';
        if (inputSort) inputSort.value = String(c.sort_order || 0);
        if (textareaDesc) textareaDesc.value = c.description || '';
        if (inputSeoTitle) inputSeoTitle.value = c.seo_title || '';
        if (inputSeoDesc) inputSeoDesc.value = c.seo_description || '';
        if (textareaIntro) textareaIntro.value = c.seo_intro || '';
        if (textareaGuide) textareaGuide.value = c.seo_guide || '';
        if (checkboxActive) checkboxActive.checked = !!c.is_active;

        if (inputRemoveImage) inputRemoveImage.value = '0';
        if (imageInput) imageInput.value = '';
        if (c.image && imagePreview) {
            imagePreview.src = c.image_url || ('/uploads/' + c.image);
            if (btnRemoveImage) btnRemoveImage.hidden = false;
        } else if (imagePreview) {
            imagePreview.src = '/assets/img/placeholder-sock.svg';
            if (btnRemoveImage) btnRemoveImage.hidden = true;
        }

        if (drawerTitle) drawerTitle.textContent = 'ویرایش: ' + c.name;
        setSubmitButtonState(true);

        allItems.forEach(function (el) {
            el.classList.toggle('is-active-editing', el.getAttribute('data-id') == id);
        });

        switchDrawerTab('basic');
        updateLivePreviews();
        if (window.AB && window.AB.seoFieldHelper && drawerEl) {
            window.AB.seoFieldHelper.autoInit(drawerEl);
        }
        openCategoryDrawer();
    }

    function handleToggle(checkbox) {
        var id = checkbox.getAttribute('data-id');
        var isChecked = checkbox.checked;
        var switchWrapper = checkbox.closest('.cat-switch');
        if (switchWrapper) switchWrapper.classList.add('is-busy');

        var payload = new FormData();
        payload.append('action', 'toggle');
        payload.append('id', id);
        payload.append('csrf_token', csrfToken);
        payload.append('ajax', '1');

        fetch('categories.php', {
            method: 'POST',
            body: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.ok) {
                    window.showToast('وضعیت انتشار دسته تغییر کرد.', 'success');
                    if (categoriesMap[id]) categoriesMap[id].is_active = data.new_value;
                    document.querySelectorAll('.cat-switch-row-input[data-id="' + id + '"]').forEach(function (cb) {
                        cb.checked = !!data.new_value;
                    });
                    document.querySelectorAll('[data-id="' + id + '"]').forEach(function (el) {
                        if (el.hasAttribute('data-active')) {
                            el.setAttribute('data-active', data.new_value ? '1' : '0');
                        }
                    });
                    if (activeEditingId == id && checkboxActive) {
                        checkboxActive.checked = !!data.new_value;
                        updateLivePreviews();
                    }
                } else {
                    checkbox.checked = !isChecked;
                    window.showToast(data.error || 'خطا در تغییر وضعیت.', 'error');
                }
            })
            .catch(function () {
                checkbox.checked = !isChecked;
                window.showToast('خطای شبکه در ثبت وضعیت.', 'error');
            })
            .finally(function () {
                if (switchWrapper) switchWrapper.classList.remove('is-busy');
            });
    }

    function syncSortOrder(id, newOrder, stepperEl) {
        var prevOrder = categoriesMap[id] ? categoriesMap[id].sort_order : 0;
        if (stepperEl) stepperEl.classList.add('is-busy');

        var payload = new FormData();
        payload.append('action', 'update_sort');
        payload.append('id', id);
        payload.append('sort_order', String(newOrder));
        payload.append('csrf_token', csrfToken);
        payload.append('ajax', '1');

        fetch('categories.php', {
            method: 'POST',
            body: payload,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.ok) {
                    if (categoriesMap[id]) categoriesMap[id].sort_order = newOrder;
                    document.querySelectorAll('.cat-sort-input[data-id="' + id + '"]').forEach(function (inp) {
                        inp.value = String(newOrder);
                    });
                    window.showToast('ترتیب نمایش ذخیره شد.', 'success');
                } else {
                    document.querySelectorAll('.cat-sort-input[data-id="' + id + '"]').forEach(function (inp) {
                        inp.value = String(prevOrder);
                    });
                    window.showToast(data.error || 'خطا در ذخیره ترتیب.', 'error');
                }
            })
            .catch(function () {
                document.querySelectorAll('.cat-sort-input[data-id="' + id + '"]').forEach(function (inp) {
                    inp.value = String(prevOrder);
                });
                window.showToast('خطای شبکه در ذخیره ترتیب.', 'error');
            })
            .finally(function () {
                if (stepperEl) stepperEl.classList.remove('is-busy');
            });
    }

    function isAncestorCollapsed(parentId) {
        var curr = parentId;
        var guard = 0;
        while (curr && curr !== '0' && guard < 10) {
            if (collapsedParents[curr]) return true;
            var parentObj = categoriesMap[curr];
            curr = parentObj && parentObj.parent_id ? String(parentObj.parent_id) : null;
            guard++;
        }
        return false;
    }

    function applySearchFilterAndTree() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var isFiltering = q !== '' || currentFilter !== 'all';
        var visibleTableCount = 0;

        allItems.forEach(function (item) {
            var name = (item.getAttribute('data-name') || '').toLowerCase();
            var slug = (item.getAttribute('data-slug') || '').toLowerCase();
            var depth = parseInt(item.getAttribute('data-depth') || '0', 10);
            var count = parseInt(item.getAttribute('data-count') || '0', 10);
            var active = item.getAttribute('data-active') === '1';
            var parentId = item.getAttribute('data-parent-id') || '0';

            var matchesQuery = !q || name.indexOf(q) !== -1 || slug.indexOf(q) !== -1;
            var matchesFilter = true;
            if (currentFilter === 'root') matchesFilter = depth === 0;
            else if (currentFilter === 'active') matchesFilter = active;
            else if (currentFilter === 'empty') matchesFilter = count === 0;

            var collapsed = !isFiltering && isAncestorCollapsed(parentId);
            var show = matchesQuery && matchesFilter && !collapsed;

            item.classList.toggle('is-collapsed-hidden', !show && collapsed);
            item.style.display = (matchesQuery && matchesFilter) ? '' : 'none';

            if (item.classList.contains('cat-row') && show) {
                visibleTableCount++;
            }
        });

        if (emptyNotice) {
            emptyNotice.hidden = visibleTableCount > 0;
        }
    }

    function setFilter(filterName) {
        currentFilter = filterName;
        filterBtns.forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-filter') === filterName);
        });
        if (kpiEmpty) kpiEmpty.classList.toggle('is-filter-active', filterName === 'empty');
        if (kpiActive) kpiActive.classList.toggle('is-filter-active', filterName === 'active');
        applySearchFilterAndTree();
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Drawer Open Triggers
        document.querySelectorAll('[data-cat-create]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openCreateMode(null);
            });
        });

        document.querySelectorAll('.btn-cat-add-child').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openCreateMode(this.getAttribute('data-parent-id'));
            });
        });

        document.querySelectorAll('.btn-cat-edit').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var id = this.getAttribute('data-id');
                if (id) openEditMode(id);
            });
        });

        // Drawer Tabs
        if (drawerEl) {
            drawerEl.querySelectorAll('.cat-drawer-tab').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    switchDrawerTab(this.getAttribute('data-cat-tab'));
                });
            });
        }

        // Live Previews & Auto-slug
        if (inputName && inputSlug) {
            inputName.addEventListener('input', function () {
                if (!activeEditingId || inputSlug.getAttribute('data-manual') !== 'true') {
                    var raw = this.value;
                    inputSlug.value = (window.AB && window.AB.slugHelper)
                        ? window.AB.slugHelper.generate(raw)
                        : String(raw || '').toLowerCase().trim().replace(/[^a-z0-9\-]/g, '-').replace(/-+/g, '-').replace(/^-+|-+$/g, '');
                }
                updateLivePreviews();
            });
            inputSlug.addEventListener('input', function () {
                this.setAttribute('data-manual', 'true');
                updateLivePreviews();
            });
        }

        [textareaDesc, inputSeoTitle, inputSeoDesc, checkboxActive].forEach(function (el) {
            if (el) {
                el.addEventListener('input', updateLivePreviews);
                el.addEventListener('change', updateLivePreviews);
            }
        });

        if (imageInput && imagePreview) {
            imageInput.addEventListener('change', function () {
                var file = this.files && this.files[0];
                if (file) {
                    var reader = new FileReader();
                    reader.onload = function (e) {
                        imagePreview.src = e.target.result;
                        updateLivePreviews();
                    };
                    reader.readAsDataURL(file);
                    if (btnRemoveImage) btnRemoveImage.hidden = false;
                    if (inputRemoveImage) inputRemoveImage.value = '0';
                }
            });
        }

        if (btnRemoveImage) {
            btnRemoveImage.addEventListener('click', function () {
                if (inputRemoveImage) inputRemoveImage.value = '1';
                if (imageInput) imageInput.value = '';
                if (imagePreview) imagePreview.src = '/assets/img/placeholder-sock.svg';
                this.hidden = true;
                updateLivePreviews();
            });
        }

        // Tree Expand / Collapse
        document.querySelectorAll('.cat-tree-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = this.getAttribute('data-id');
                var nextExpanded = this.getAttribute('aria-expanded') !== 'true';
                collapsedParents[id] = !nextExpanded;
                document.querySelectorAll('.cat-tree-toggle[data-id="' + id + '"]').forEach(function (b) {
                    b.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
                });
                applySearchFilterAndTree();
            });
        });

        if (btnToggleAllTree) {
            btnToggleAllTree.addEventListener('click', function () {
                var currentlyExpanded = this.getAttribute('data-expanded') === 'true';
                var nextExpanded = !currentlyExpanded;
                this.setAttribute('data-expanded', nextExpanded ? 'true' : 'false');
                var label = this.querySelector('span');
                if (label) label.textContent = nextExpanded ? 'بستن همه شاخه‌ها' : 'باز کردن همه شاخه‌ها';

                document.querySelectorAll('.cat-tree-toggle').forEach(function (b) {
                    var id = b.getAttribute('data-id');
                    collapsedParents[id] = !nextExpanded;
                    b.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
                });
                applySearchFilterAndTree();
            });
        }

        // Inline Sort Stepper
        document.querySelectorAll('.cat-sort-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var stepper = this.closest('.cat-sort-stepper');
                var id = stepper ? stepper.getAttribute('data-id') : null;
                var inp = stepper ? stepper.querySelector('.cat-sort-input') : null;
                if (!id || !inp) return;
                var delta = parseInt(this.getAttribute('data-delta') || '0', 10);
                var nextVal = (parseInt(inp.value || '0', 10) || 0) + delta;
                inp.value = String(nextVal);
                syncSortOrder(id, nextVal, stepper);
            });
        });

        document.querySelectorAll('.cat-sort-input').forEach(function (inp) {
            inp.addEventListener('change', function () {
                var id = this.getAttribute('data-id');
                var stepper = this.closest('.cat-sort-stepper');
                var nextVal = parseInt(this.value || '0', 10) || 0;
                this.value = String(nextVal);
                if (id) syncSortOrder(id, nextVal, stepper);
            });
        });

        // Toggle Switches
        document.querySelectorAll('.cat-switch-row-input').forEach(function (cb) {
            cb.addEventListener('change', function () {
                handleToggle(this);
            });
        });

        // Search & Filter Chips
        if (searchInput) {
            searchInput.addEventListener('input', applySearchFilterAndTree);
        }
        filterBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                setFilter(this.getAttribute('data-filter') || 'all');
            });
        });
        if (kpiEmpty) {
            kpiEmpty.addEventListener('click', function () {
                setFilter(currentFilter === 'empty' ? 'all' : 'empty');
            });
        }
        if (kpiActive) {
            kpiActive.addEventListener('click', function () {
                setFilter(currentFilter === 'active' ? 'all' : 'active');
            });
        }
    });
})();

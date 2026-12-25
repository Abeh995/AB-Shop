/**
 * AB-Socks Gift Box & Post-Order Workstation Engine (ABKit v2)
 * Uses AB.toast, AB.modal, AB.fmt, AB.priceInput from assets/js/ab-kit.js.
 */
(function () {
    'use strict';

    let giftItemsMap = {};
    let csrfToken = '';
    let currentPopoverItemId = null;
    let pendingDeleteIds = [];
    let simState = 'normal';
    let draggedRow = null;

    const fa = (v) => (window.AB && AB.fmt ? AB.fmt.faDigits(v) : String(v));
    const fmtPrice = (v) => (window.AB && AB.fmt ? AB.fmt.price(v) : Number(v).toLocaleString('fa-IR') + ' تومان');
    const toast = (msg, type = 'success') => (window.AB && AB.toast ? AB.toast(msg, type) : null);

    document.addEventListener('DOMContentLoaded', function () {
        giftItemsMap = window.__GIFT_ITEMS_DATA__ || {};
        csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        initToolbarAndSearch();
        initTableAndCardActions();
        initBulkSelection();
        initDragAndDrop();
        initStockPopover();
        initStudioDrawer();

        if (window.__GIFT_EDIT_ID__ && giftItemsMap[window.__GIFT_EDIT_ID__]) {
            openStudioForEdit(window.__GIFT_EDIT_ID__);
        }
    });

    async function postAction(formData) {
        formData.append('csrf_token', csrfToken);
        const res = await fetch('gift_items.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        });
        return res.json();
    }

    // =========================================================================
    // 1. Live Search (Syncs Desktop Table + Mobile Cards)
    // =========================================================================
    function initToolbarAndSearch() {
        const input = document.getElementById('giftLiveSearch');
        const clearBtn = document.getElementById('giftSearchClear');
        const noRes = document.getElementById('giftNoResultsState');
        if (!input) return;

        const applyFilter = () => {
            const q = input.value.trim().toLowerCase();
            if (clearBtn) clearBtn.hidden = (q === '');

            let visible = 0;
            document.querySelectorAll('#giftTableBody tr[data-name]').forEach((row) => {
                const match = q === '' || (row.getAttribute('data-name') || '').includes(q);
                row.style.display = match ? '' : 'none';
                if (match) visible++;
            });

            document.querySelectorAll('#giftMobileList .gift-m-card[data-name]').forEach((card) => {
                const match = q === '' || (card.getAttribute('data-name') || '').includes(q);
                card.style.display = match ? '' : 'none';
            });

            if (noRes) noRes.hidden = visible > 0 || Object.keys(giftItemsMap).length === 0;
        };

        input.addEventListener('input', applyFilter);
        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                input.value = '';
                applyFilter();
                input.focus();
            });
        }
    }

    // =========================================================================
    // 2. Delegated Actions (Edit, Duplicate, Delete, Toggle, Mobile Reorder)
    // =========================================================================
    function initTableAndCardActions() {
        document.addEventListener('click', async function (e) {
            const createBtn = e.target.closest('[data-ab-studio-create]');
            if (createBtn) {
                resetStudioToCreate();
                AB.modal.open('giftStudioDrawer');
                return;
            }

            const editBtn = e.target.closest('[data-edit-item]');
            if (editBtn) {
                openStudioForEdit(parseInt(editBtn.getAttribute('data-edit-item'), 10));
                return;
            }

            const dupBtn = e.target.closest('[data-dup-item]');
            if (dupBtn) {
                const id = parseInt(dupBtn.getAttribute('data-dup-item'), 10);
                dupBtn.disabled = true;
                const fd = new FormData();
                fd.append('action', 'duplicate');
                fd.append('id', id);
                try {
                    const res = await postAction(fd);
                    if (res.ok) {
                        toast('نسخه کپی ایجاد شد.');
                        window.location.reload();
                    } else {
                        toast(res.error || 'خطا در تکثیر قلم.', 'error');
                    }
                } catch {
                    toast('خطای ارتباط با سرور.', 'error');
                } finally {
                    dupBtn.disabled = false;
                }
                return;
            }

            const delBtn = e.target.closest('[data-del-item]');
            if (delBtn) {
                const id = parseInt(delBtn.getAttribute('data-del-item'), 10);
                const item = giftItemsMap[id];
                openDeleteModal([id], `آیا از حذف قلم «${item ? item.name : '#' + id}» اطمینان دارید؟`);
                return;
            }

            const moveBtn = e.target.closest('[data-move-id]');
            if (moveBtn) {
                const id = parseInt(moveBtn.getAttribute('data-move-id'), 10);
                const dir = moveBtn.getAttribute('data-move-dir');
                await moveMobileCard(id, dir);
            }
        });

        document.addEventListener('change', async function (e) {
            const toggle = e.target.closest('[data-toggle-active]');
            if (!toggle) return;

            const id = parseInt(toggle.getAttribute('data-toggle-active'), 10);
            const checked = toggle.checked;
            const fd = new FormData();
            fd.append('action', 'toggle_active');
            fd.append('id', id);

            try {
                const res = await postAction(fd);
                if (res.ok) {
                    if (giftItemsMap[id]) giftItemsMap[id].is_active = res.is_active;
                    document.querySelectorAll(`[data-toggle-active="${id}"]`).forEach((el) => {
                        el.checked = !!res.is_active;
                    });
                    toast(res.is_active ? 'قلم فعال شد.' : 'قلم غیرفعال شد.');
                } else {
                    toggle.checked = !checked;
                    toast(res.error || 'خطا در تغییر وضعیت.', 'error');
                }
            } catch {
                toggle.checked = !checked;
                toast('خطای ارتباط با سرور.', 'error');
            }
        });

        const delConfirmBtn = document.getElementById('giftDeleteConfirmBtn');
        if (delConfirmBtn) {
            delConfirmBtn.addEventListener('click', executePendingDelete);
        }
    }

    function openDeleteModal(ids, message) {
        pendingDeleteIds = ids;
        const msgEl = document.getElementById('giftDeleteMessage');
        if (msgEl) msgEl.textContent = message;
        AB.modal.open('giftDeleteModal');
    }

    async function executePendingDelete() {
        if (!pendingDeleteIds.length) return;
        const btn = document.getElementById('giftDeleteConfirmBtn');
        if (btn) btn.disabled = true;

        const fd = new FormData();
        if (pendingDeleteIds.length === 1) {
            fd.append('action', 'delete');
            fd.append('id', pendingDeleteIds[0]);
        } else {
            fd.append('action', 'bulk');
            fd.append('operation', 'delete');
            pendingDeleteIds.forEach((id) => fd.append('ids[]', id));
        }

        try {
            const res = await postAction(fd);
            if (res.ok) {
                toast('حذف با موفقیت انجام شد.');
                window.location.reload();
            } else {
                toast(res.error || 'خطا در حذف.', 'error');
            }
        } catch {
            toast('خطای ارتباط با سرور.', 'error');
        } finally {
            if (btn) btn.disabled = false;
            AB.modal.close('giftDeleteModal');
        }
    }

    // =========================================================================
    // 3. Bulk Selection & Actions
    // =========================================================================
    function initBulkSelection() {
        const selectAll = document.getElementById('giftSelectAll');
        const bulkBar = document.getElementById('giftBulkBar');
        const bulkCount = document.getElementById('giftBulkCount');
        const clearBtn = document.getElementById('giftBulkClearBtn');

        const getSelectedIds = () => {
            const set = new Set();
            document.querySelectorAll('.gift-row-check:checked').forEach((cb) => set.add(parseInt(cb.value, 10)));
            return Array.from(set);
        };

        const syncBulkUi = () => {
            const ids = getSelectedIds();
            if (bulkBar) bulkBar.hidden = ids.length === 0;
            if (bulkCount) bulkCount.textContent = fa(ids.length);
        };

        document.addEventListener('change', (e) => {
            if (e.target.id === 'giftSelectAll') {
                const checked = e.target.checked;
                document.querySelectorAll('.gift-row-check').forEach((cb) => { cb.checked = checked; });
                syncBulkUi();
            } else if (e.target.classList.contains('gift-row-check')) {
                const val = e.target.value;
                const checked = e.target.checked;
                document.querySelectorAll(`.gift-row-check[value="${val}"]`).forEach((cb) => { cb.checked = checked; });
                syncBulkUi();
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                if (selectAll) selectAll.checked = false;
                document.querySelectorAll('.gift-row-check').forEach((cb) => { cb.checked = false; });
                syncBulkUi();
            });
        }

        document.querySelectorAll('[data-bulk-op]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const ids = getSelectedIds();
                if (!ids.length) return;
                const op = btn.getAttribute('data-bulk-op');

                if (op === 'delete') {
                    openDeleteModal(ids, `آیا از حذف ${fa(ids.length)} قلم انتخاب‌شده اطمینان دارید؟`);
                    return;
                }

                const fd = new FormData();
                fd.append('action', 'bulk');
                fd.append('operation', op);
                ids.forEach((id) => fd.append('ids[]', id));

                try {
                    const res = await postAction(fd);
                    if (res.ok) {
                        toast('عملیات گروهی انجام شد.');
                        window.location.reload();
                    } else {
                        toast(res.error || 'خطا در عملیات گروهی.', 'error');
                    }
                } catch {
                    toast('خطای ارتباط با سرور.', 'error');
                }
            });
        });
    }

    // =========================================================================
    // 4. Reordering (Desktop Drag & Drop + Mobile Touch Buttons)
    // =========================================================================
    function initDragAndDrop() {
        const tbody = document.getElementById('giftTableBody');
        if (!tbody) return;

        tbody.addEventListener('dragstart', (e) => {
            const row = e.target.closest('tr[draggable="true"]');
            if (!row) return;
            draggedRow = row;
            row.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
        });

        tbody.addEventListener('dragend', () => {
            if (draggedRow) draggedRow.classList.remove('is-dragging');
            draggedRow = null;
            tbody.querySelectorAll('tr').forEach((r) => r.classList.remove('drag-over-top', 'drag-over-bottom'));
        });

        tbody.addEventListener('dragover', (e) => {
            e.preventDefault();
            const target = e.target.closest('tr[draggable="true"]');
            if (!target || target === draggedRow) return;
            const rect = target.getBoundingClientRect();
            target.classList.remove('drag-over-top', 'drag-over-bottom');
            target.classList.add(e.clientY < rect.top + rect.height / 2 ? 'drag-over-top' : 'drag-over-bottom');
        });

        tbody.addEventListener('drop', async (e) => {
            e.preventDefault();
            const target = e.target.closest('tr[draggable="true"]');
            if (!target || !draggedRow || target === draggedRow) return;
            const rect = target.getBoundingClientRect();
            tbody.insertBefore(draggedRow, e.clientY < rect.top + rect.height / 2 ? target : target.nextSibling);
            tbody.querySelectorAll('tr').forEach((r) => r.classList.remove('drag-over-top', 'drag-over-bottom'));

            const ids = Array.from(tbody.querySelectorAll('tr[data-id]')).map((r) => parseInt(r.getAttribute('data-id'), 10));
            await persistOrder(ids);
        });
    }

    async function moveMobileCard(id, dir) {
        const list = document.getElementById('giftMobileList');
        const card = document.getElementById('mcard-' + id);
        if (!list || !card) return;

        if (dir === 'up' && card.previousElementSibling) {
            list.insertBefore(card, card.previousElementSibling);
        } else if (dir === 'down' && card.nextElementSibling) {
            list.insertBefore(card.nextElementSibling, card);
        } else {
            return;
        }

        const ids = Array.from(list.querySelectorAll('.gift-m-card[data-id]')).map((c) => parseInt(c.getAttribute('data-id'), 10));
        await persistOrder(ids);
    }

    async function persistOrder(ids) {
        const fd = new FormData();
        fd.append('action', 'reorder');
        ids.forEach((id) => fd.append('order[]', id));
        try {
            const res = await postAction(fd);
            if (res.ok) toast('ترتیب نمایش در سبد خرید ذخیره شد.');
            else toast(res.error || 'خطا در ذخیره ترتیب.', 'error');
        } catch {
            toast('خطای شبکه در ذخیره ترتیب.', 'error');
        }
    }

    // =========================================================================
    // 5. Inline Quick Stock Popover
    // =========================================================================
    function initStockPopover() {
        const popover = document.getElementById('giftStockPopover');
        const input = document.getElementById('stockPopoverInput');
        const title = document.getElementById('stockPopoverTitle');
        const saveBtn = document.getElementById('stockPopoverSaveBtn');

        const closePopover = () => {
            if (popover) popover.hidden = true;
            currentPopoverItemId = null;
        };

        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-stock-btn]');
            if (btn) {
                e.stopPropagation();
                const id = parseInt(btn.getAttribute('data-stock-btn'), 10);
                const item = giftItemsMap[id];
                if (!item || !popover || !input) return;

                currentPopoverItemId = id;
                title.textContent = 'موجودی: ' + item.name;
                input.value = item.stock;
                popover.hidden = false;

                if (window.innerWidth > 640) {
                    const rect = btn.getBoundingClientRect();
                    let left = rect.left + rect.width / 2 - 124;
                    left = Math.max(12, Math.min(window.innerWidth - 260, left));
                    popover.style.left = left + 'px';
                    popover.style.top = (rect.bottom + 8) + 'px';
                }
                setTimeout(() => { input.focus(); input.select(); }, 30);
                return;
            }

            if (popover && !popover.hidden && !popover.contains(e.target)) {
                closePopover();
            }
        });

        document.querySelectorAll('[data-stock-step]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const delta = parseInt(btn.getAttribute('data-stock-step'), 10);
                input.value = Math.max(0, (parseInt(input.value, 10) || 0) + delta);
            });
        });

        document.getElementById('stockPopoverCloseBtn')?.addEventListener('click', closePopover);
        document.getElementById('stockPopoverCancelBtn')?.addEventListener('click', closePopover);

        const saveStock = async () => {
            if (!currentPopoverItemId) return;
            const newStock = parseInt(input.value, 10);
            if (isNaN(newStock) || newStock < 0) {
                toast('مقدار موجودی نامعتبر است.', 'error');
                return;
            }

            saveBtn.disabled = true;
            const fd = new FormData();
            fd.append('action', 'quick_stock');
            fd.append('id', currentPopoverItemId);
            fd.append('stock', newStock);

            try {
                const res = await postAction(fd);
                if (res.ok) {
                    if (giftItemsMap[currentPopoverItemId]) giftItemsMap[currentPopoverItemId].stock = newStock;
                    const cls = 'gift-stock-pill ' + (newStock === 0 ? 'is-out' : (newStock <= 5 ? 'is-low' : 'is-ok'));
                    const label = newStock === 0 ? 'ناموجود' : fa(newStock);
                    document.querySelectorAll(`[data-stock-btn="${currentPopoverItemId}"]`).forEach((pill) => {
                        pill.className = cls;
                        pill.textContent = label;
                    });
                    toast('موجودی انبار به‌روزرسانی شد.');
                    closePopover();
                } else {
                    toast(res.error || 'خطا در ثبت موجودی.', 'error');
                }
            } catch {
                toast('خطای ارتباط با سرور.', 'error');
            } finally {
                saveBtn.disabled = false;
            }
        };

        saveBtn?.addEventListener('click', saveStock);
        document.addEventListener('keydown', (e) => {
            if (popover && !popover.hidden) {
                if (e.key === 'Escape') closePopover();
                if (e.key === 'Enter') { e.preventDefault(); saveStock(); }
            }
        });
    }

    // =========================================================================
    // 6. Studio Drawer, Margin Gauge & Live Customer Simulator
    // =========================================================================
    function initStudioDrawer() {
        ['studioNameInput', 'studioTaglineInput', 'studioBadgeInput', 'studioCostPrice', 'studioPostOrderPrice', 'studioMinCartTotal', 'studioStock'].forEach((id) => {
            document.getElementById(id)?.addEventListener('input', () => {
                calculateStudioMargin();
                syncLiveCustomerPreview();
            });
        });

        document.getElementById('studioIsPostOrderable')?.addEventListener('change', (e) => {
            togglePostOrderFields(e.target.checked);
        });

        document.querySelectorAll('[data-badge-chip]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const inp = document.getElementById('studioBadgeInput');
                if (inp) {
                    inp.value = btn.getAttribute('data-badge-chip') || '';
                    syncLiveCustomerPreview();
                }
            });
        });

        document.getElementById('studioImageInput')?.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = (ev) => {
                    const img = document.getElementById('studioPreviewImg');
                    const sim = document.getElementById('simThumb');
                    const wrap = document.getElementById('studioCurrentImgWrap');
                    if (img) img.src = ev.target.result;
                    if (sim) sim.src = ev.target.result;
                    if (wrap) wrap.hidden = false;
                };
                reader.readAsDataURL(this.files[0]);
            }
        });

        // Mobile Drawer Tabs
        document.querySelectorAll('[data-drawer-tab]').forEach((tab) => {
            tab.addEventListener('click', () => {
                const target = tab.getAttribute('data-drawer-tab');
                document.querySelectorAll('[data-drawer-tab]').forEach((t) => t.classList.toggle('is-active', t === tab));
                document.querySelectorAll('[data-drawer-pane]').forEach((p) => {
                    p.classList.toggle('is-active', p.getAttribute('data-drawer-pane') === target);
                });
            });
        });

        // Simulator State Toggles
        document.querySelectorAll('[data-sim-state]').forEach((btn) => {
            btn.addEventListener('click', () => {
                simState = btn.getAttribute('data-sim-state') || 'normal';
                document.querySelectorAll('[data-sim-state]').forEach((b) => b.classList.toggle('is-active', b === btn));
                syncLiveCustomerPreview();
            });
        });

        calculateStudioMargin();
        syncLiveCustomerPreview();
    }

    function openStudioForEdit(id) {
        const item = giftItemsMap[id];
        if (!item) return;

        document.getElementById('studioTitleText').textContent = 'ویرایش: ' + item.name;
        const badge = document.getElementById('studioModeBadge');
        if (badge) { badge.textContent = 'حالت ویرایش'; badge.setAttribute('data-tone', 'amber'); }
        document.getElementById('studioSubmitText').textContent = 'ذخیره تغییرات قلم';

        document.getElementById('studioItemId').value = item.id;
        document.getElementById('studioSortOrder').value = item.sort_order || 0;
        document.getElementById('studioNameInput').value = item.name;
        document.getElementById('studioTaglineInput').value = item.tagline || '';
        document.getElementById('studioBadgeInput').value = item.badge_text || '';
        document.getElementById('studioPreviewImg').src = item.image_url;
        document.getElementById('studioCurrentImgWrap').hidden = !item.image_url || item.image_url.includes('placeholder-sock');
        document.getElementById('studioIsGiftable').checked = item.is_giftable === 1;
        document.getElementById('studioIsPostOrderable').checked = item.is_post_orderable === 1;
        document.getElementById('studioCostPrice').value = item.cost_price ? Number(item.cost_price).toLocaleString('en-US') : '';
        document.getElementById('studioPostOrderPrice').value = item.post_order_price ? Number(item.post_order_price).toLocaleString('en-US') : '';
        document.getElementById('studioMinCartTotal').value = item.min_cart_total ? Number(item.min_cart_total).toLocaleString('en-US') : '';
        document.getElementById('studioStock').value = item.stock;
        document.getElementById('studioIsActive').checked = item.is_active === 1;

        refreshPriceInputs();
        togglePostOrderFields(item.is_post_orderable === 1);
        AB.modal.open('giftStudioDrawer');
    }

    function resetStudioToCreate() {
        document.getElementById('studioTitleText').textContent = 'افزودن قلم هدیه یا جانبی';
        const badge = document.getElementById('studioModeBadge');
        if (badge) { badge.textContent = 'قلم جدید'; badge.setAttribute('data-tone', 'brand'); }
        document.getElementById('studioSubmitText').textContent = 'ثبت قلم جدید';

        document.getElementById('studioItemId').value = '0';
        document.getElementById('studioSortOrder').value = '0';
        document.getElementById('studioNameInput').value = '';
        document.getElementById('studioTaglineInput').value = '';
        document.getElementById('studioBadgeInput').value = '';
        document.getElementById('studioPreviewImg').src = '/assets/img/placeholder-sock.svg';
        document.getElementById('studioCurrentImgWrap').hidden = true;
        document.getElementById('studioImageInput').value = '';
        document.getElementById('studioIsGiftable').checked = true;
        document.getElementById('studioIsPostOrderable').checked = false;
        document.getElementById('studioCostPrice').value = '';
        document.getElementById('studioPostOrderPrice').value = '';
        document.getElementById('studioMinCartTotal').value = '';
        document.getElementById('studioStock').value = '0';
        document.getElementById('studioIsActive').checked = true;

        refreshPriceInputs();
        togglePostOrderFields(false);
    }

    function refreshPriceInputs() {
        if (window.AB && AB.priceInput) {
            ['studioCostPrice', 'studioPostOrderPrice', 'studioMinCartTotal'].forEach((id) => {
                AB.priceInput.refresh(document.getElementById(id));
            });
        }
    }

    function togglePostOrderFields(enabled) {
        document.getElementById('studioPostOrderPriceGroup')?.classList.toggle('is-disabled', !enabled);
        document.getElementById('studioMinCartGroup')?.classList.toggle('is-disabled', !enabled);
        const sim = document.getElementById('customerSimulationSection');
        if (sim) sim.hidden = !enabled;
        calculateStudioMargin();
        syncLiveCustomerPreview();
    }

    function calculateStudioMargin() {
        const isPost = document.getElementById('studioIsPostOrderable')?.checked;
        const costRaw = document.getElementById('studioCostPrice')?.value.replace(/\D/g, '') || '';
        const saleRaw = document.getElementById('studioPostOrderPrice')?.value.replace(/\D/g, '') || '';
        const profitEl = document.getElementById('studioUnitProfit');
        const marginEl = document.getElementById('studioMarginPercent');
        const barEl = document.getElementById('studioMarginBar');
        if (!profitEl || !marginEl) return;

        if (!isPost || !costRaw || !saleRaw || parseInt(saleRaw, 10) <= 0) {
            profitEl.textContent = '—';
            marginEl.textContent = '—';
            marginEl.className = 'gift-margin-pill';
            if (barEl) barEl.style.width = '0%';
            return;
        }

        const cost = parseInt(costRaw, 10);
        const sale = parseInt(saleRaw, 10);
        const profit = sale - cost;
        const pct = Math.round((profit / sale) * 100);

        profitEl.textContent = fmtPrice(profit);
        marginEl.textContent = fa(pct) + '٪';
        marginEl.className = 'gift-margin-pill ' + (pct >= 40 ? 'is-high' : (pct >= 20 ? 'is-mid' : 'is-low'));

        if (barEl) {
            barEl.style.width = Math.max(0, Math.min(100, pct)) + '%';
            barEl.style.background = pct >= 40 ? 'var(--success)' : (pct >= 20 ? 'var(--warning)' : 'var(--danger)');
        }
    }

    function syncLiveCustomerPreview() {
        const name = document.getElementById('studioNameInput')?.value.trim() || 'عنوان قلم کالا';
        const tagline = document.getElementById('studioTaglineInput')?.value.trim() || '';
        const badge = document.getElementById('studioBadgeInput')?.value.trim() || '';
        const saleRaw = document.getElementById('studioPostOrderPrice')?.value.replace(/\D/g, '') || '';
        const minCartRaw = document.getElementById('studioMinCartTotal')?.value.replace(/\D/g, '') || '';
        const src = document.getElementById('studioPreviewImg')?.src || '/assets/img/placeholder-sock.svg';

        document.getElementById('simTitle').textContent = name;
        document.getElementById('simThumb').src = src;

        const tagEl = document.getElementById('simTagline');
        tagEl.textContent = tagline;
        tagEl.hidden = tagline === '';

        const badgeEl = document.getElementById('simBadge');
        badgeEl.textContent = badge;
        badgeEl.hidden = badge === '';

        document.getElementById('simPrice').textContent = saleRaw ? fmtPrice(parseInt(saleRaw, 10)) : '—';

        const card = document.getElementById('simCartCard');
        const condEl = document.getElementById('simCondition');
        const btnEl = document.getElementById('simActionBtn');

        card.classList.toggle('is-out', simState === 'out');
        if (simState === 'threshold') {
            const minVal = minCartRaw ? parseInt(minCartRaw, 10) : 200000;
            condEl.textContent = 'فعال برای سبد بالای ' + fmtPrice(minVal);
            condEl.hidden = false;
            btnEl.textContent = '+ افزودن به سبد';
        } else if (simState === 'out') {
            condEl.hidden = true;
            btnEl.textContent = 'ناموجود';
        } else {
            condEl.hidden = true;
            btnEl.textContent = '+ افزودن به سبد';
        }
    }
})();

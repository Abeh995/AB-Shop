/**
 * Admin Bulk Pricing Workstation Client-Side Engine (ABKit v2)
 * Instant client-side filtering/sorting, per-item manual overrides,
 * live margin guards, mobile bottom-sheet, and operation undo modal.
 */
document.addEventListener('DOMContentLoaded', () => {
    const fmt = (window.AB && window.AB.fmt) ? window.AB.fmt : null;
    const fa = v => (fmt ? fmt.faDigits(v) : String(v));
    const parseNum = v => parseFloat(fmt ? fmt.parseDigits(v, true) : String(v).replace(/,/g, '')) || 0;
    const formatNum = n => fa(Math.round(n).toLocaleString('en-US'));

    // Formula controls
    const targetBtns = document.querySelectorAll('.pricing-target-btn');
    const methodBtns = document.querySelectorAll('.pricing-method-btn');
    const clearDiscountBtn = document.getElementById('pricingClearDiscountBtn');
    const valueGroup = document.getElementById('pricingValueGroup');
    const roundingGroup = document.getElementById('pricingRoundingGroup');
    const applyToVariantsRow = document.getElementById('pricingApplyVariantsRow');
    const valueInput = document.getElementById('pricingValueInput');
    const unitLabel = document.getElementById('pricingUnitLabel');
    const quickChips = document.querySelectorAll('.pricing-chip');
    const roundingSelect = document.getElementById('pricingRoundingSelect');
    const customRoundingWrap = document.getElementById('pricingCustomRoundingWrap');
    const customRoundingInput = document.getElementById('pricingCustomRoundingInput');
    const applyToVariantsCheck = document.getElementById('pricingApplyVariants');
    const reasonInput = document.getElementById('pricingReasonInput');

    // Impact & CTA
    const impactSelectedCount = document.getElementById('impactSelectedCount');
    const impactAvgDelta = document.getElementById('impactAvgDelta');
    const impactAlertBox = document.getElementById('impactAlertBox');
    const impactAlertCount = document.getElementById('impactAlertCount');
    const healthFill = document.getElementById('pricingHealthFill');
    const openModalBtn = document.getElementById('openPricingModalBtn');
    const dockSelectedCount = document.getElementById('dockSelectedCount');
    const dockFormulaSummary = document.getElementById('dockFormulaSummary');
    const dockSubmitBtn = document.getElementById('dockSubmitBtn');

    // Filter controls
    const searchInput = document.getElementById('pricingSearchInput');
    const categoryFilter = document.getElementById('pricingCategoryFilter');
    const brandFilter = document.getElementById('pricingBrandFilter');
    const costFilter = document.getElementById('pricingCostFilter');
    const stockFilter = document.getElementById('pricingStockFilter');
    const discountFilter = document.getElementById('pricingDiscountFilter');
    const sortSelect = document.getElementById('pricingSortSelect');
    const resetFiltersBtn = document.getElementById('presetResetFilters');
    const visibleCatalogCount = document.getElementById('visibleCatalogCount');
    const emptyFilterEl = document.getElementById('pricingEmptyFilter');

    // Matrix elements
    const tableBody = document.getElementById('pricingTableBody');
    const mobileCardsWrap = document.getElementById('pricingMobileCards');
    const masterCheckbox = document.getElementById('pricingMasterCheckbox');
    const selectionCounterBadge = document.getElementById('selectionCounterBadge');
    const desktopRows = Array.from(document.querySelectorAll('.pricing-item-row'));
    const mobileCards = Array.from(document.querySelectorAll('.pricing-m-card'));

    // Mobile sheet
    const formulaSheet = document.getElementById('pricingFormulaSheet');
    const sheetBackdrop = document.getElementById('pricingSheetBackdrop');
    const openSheetBtn = document.getElementById('pricingOpenSheetBtn');
    const closeSheetBtn = document.getElementById('pricingSheetCloseBtn');

    // State
    let currentTarget = 'sale_price';
    let currentMethod = 'percentage';
    let negativeMarginCount = 0;
    let invalidDiscountCount = 0;
    const selectedIds = new Set();
    const overrides = new Map(); // pid -> manual price

    // Undo buttons (History Tab)
    document.querySelectorAll('.pricing-undo-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const opId = btn.dataset.undoOpId;
            const label = btn.dataset.undoLabel || '';
            const count = btn.dataset.undoCount || '0';
            const idInput = document.getElementById('undoOpIdInput');
            const summary = document.getElementById('undoOpSummary');
            if (idInput) idInput.value = opId;
            if (summary) summary.textContent = `#${fa(opId)} (${label} — ${fa(count)} کالا)`;
            if (window.AB && AB.modal) AB.modal.open('pricingUndoModal');
        });
    });

    if (!desktopRows.length && !mobileCards.length) return;

    function getRoundingStep() {
        if (!roundingSelect) return 0;
        if (roundingSelect.value === 'custom') {
            return Math.max(0, parseInt(parseNum(customRoundingInput?.value || '0'), 10) || 0);
        }
        return Math.max(0, parseInt(roundingSelect.value, 10) || 0);
    }

    function getFormulaSummaryText() {
        if (currentTarget === 'discount_price' && currentMethod === 'clear_discount') {
            return 'پاک کردن تخفیف';
        }
        const rawVal = valueInput ? parseNum(valueInput.value) : 0;
        if (currentTarget === 'discount_price') {
            if (currentMethod === 'percentage') return `${fa(rawVal)}٪ تخفیف`;
            if (currentMethod === 'direct_value') return `= ${formatNum(rawVal)} تومان`;
            return `-${formatNum(rawVal)} تومان`;
        }
        const sign = rawVal > 0 ? '+' : '';
        if (currentMethod === 'percentage') return `${sign}${fa(rawVal)}٪`;
        if (currentMethod === 'direct_value') return `= ${formatNum(rawVal)} تومان`;
        return `${sign}${formatNum(rawVal)} تومان`;
    }

    function computeRowPrice(basePrice, pid) {
        if (overrides.has(pid)) {
            return overrides.get(pid);
        }
        if (currentTarget === 'discount_price' && currentMethod === 'clear_discount') {
            return null;
        }
        const rawVal = valueInput ? parseNum(valueInput.value) : 0;
        const roundingStep = getRoundingStep();
        let newVal = basePrice;

        if (currentTarget === 'discount_price') {
            if (currentMethod === 'percentage') {
                newVal = Math.round(basePrice * (1 - rawVal / 100));
            } else if (currentMethod === 'direct_value') {
                newVal = Math.round(rawVal);
            } else {
                newVal = Math.round(basePrice - rawVal);
            }
            if (roundingStep > 0 && newVal > 0) {
                newVal = Math.round(newVal / roundingStep) * roundingStep;
            }
            return newVal;
        }

        if (currentMethod === 'percentage') {
            newVal = Math.round(basePrice * (1 + rawVal / 100));
        } else if (currentMethod === 'direct_value') {
            newVal = Math.round(rawVal);
        } else {
            newVal = Math.round(basePrice + rawVal);
        }
        newVal = Math.max(0, newVal);

        if (roundingStep > 0 && newVal > 0) {
            newVal = Math.max(0, Math.round(newVal / roundingStep) * roundingStep);
        }
        return newVal;
    }

    function updateItemUI(el, pid, salePrice, costPrice, currentDiscount) {
        const base = currentTarget === 'cost_price' ? costPrice : salePrice;
        const newVal = computeRowPrice(base, pid);
        const compareBase = currentTarget === 'discount_price'
            ? (currentDiscount > 0 ? currentDiscount : salePrice)
            : base;
        const delta = newVal === null
            ? (currentDiscount > 0 ? -currentDiscount : 0)
            : (newVal - compareBase);
        const isSelected = selectedIds.has(pid);
        const hasOverride = overrides.has(pid);

        el.classList.toggle('is-selected', isSelected);

        const check = el.querySelector('.pricing-row-check, .pricing-m-check');
        if (check) check.checked = isSelected;

        const propNum = el.querySelector('.pricing-prop-num');
        const unitSm = el.querySelector('.pricing-unit-sm');
        if (propNum) {
            propNum.textContent = newVal === null ? 'بدون تخفیف' : formatNum(newVal);
        }
        if (unitSm) {
            unitSm.hidden = newVal === null;
        }

        const ovBadge = el.querySelector('.pricing-override-badge');
        if (ovBadge) ovBadge.hidden = !hasOverride;

        const deltaTag = el.querySelector('.pricing-delta-tag');
        if (deltaTag) {
            if (newVal === null) {
                deltaTag.textContent = currentDiscount > 0 ? formatNum(-currentDiscount) : 'حذف';
                deltaTag.className = 'pricing-delta-tag down ab-num';
            } else if (delta > 0) {
                deltaTag.textContent = '+' + formatNum(delta);
                deltaTag.className = 'pricing-delta-tag up ab-num';
            } else if (delta < 0) {
                deltaTag.textContent = formatNum(delta);
                deltaTag.className = 'pricing-delta-tag down ab-num';
            } else {
                deltaTag.textContent = '۰';
                deltaTag.className = 'pricing-delta-tag neutral ab-num';
            }
        }

        let isInvalid = false;
        let isNeg = false;
        if (currentTarget === 'discount_price') {
            if (newVal !== null && (newVal < 0 || newVal > salePrice)) {
                isInvalid = true;
            } else if (newVal !== null && costPrice > 0 && newVal < costPrice) {
                isNeg = true;
            }
        } else {
            if (currentTarget === 'sale_price' && costPrice > 0 && newVal < costPrice) isNeg = true;
            if (currentTarget === 'cost_price' && salePrice > 0 && newVal > salePrice) isNeg = true;
        }

        el.classList.toggle('is-negative-margin', isNeg || isInvalid);
        const alertBox = el.querySelector('.pricing-row-alert');
        if (alertBox) {
            if (isInvalid) {
                alertBox.innerHTML = `<span class="pricing-negative-badge">نامعتبر (${newVal < 0 ? 'منفی' : 'بیشتر از قیمت اصلی'})</span>`;
            } else if (isNeg) {
                alertBox.innerHTML = `<span class="pricing-negative-badge">زیان‌ده (${formatNum(Math.abs(newVal - costPrice))} تومان)</span>`;
            } else {
                alertBox.innerHTML = '';
            }
        }

        return { delta, isNeg, isInvalid, isSelected };
    }

    function recalculate() {
        negativeMarginCount = 0;
        invalidDiscountCount = 0;
        let totalDelta = 0;
        let selCount = 0;

        desktopRows.forEach(row => {
            const pid = parseInt(row.dataset.id, 10);
            const sale = parseInt(row.dataset.price, 10) || 0;
            const cost = parseInt(row.dataset.cost, 10) || 0;
            const disc = parseInt(row.dataset.discount, 10) || 0;
            const res = updateItemUI(row, pid, sale, cost, disc);
            if (res.isSelected) {
                selCount++;
                totalDelta += res.delta;
                if (res.isNeg) negativeMarginCount++;
                if (res.isInvalid) invalidDiscountCount++;
            }
        });

        mobileCards.forEach(card => {
            const pid = parseInt(card.dataset.id, 10);
            const sale = parseInt(card.dataset.price, 10) || 0;
            const cost = parseInt(card.dataset.cost, 10) || 0;
            const disc = parseInt(card.dataset.discount, 10) || 0;
            updateItemUI(card, pid, sale, cost, disc);
        });

        const countText = `${fa(selCount)} کالا`;
        if (impactSelectedCount) impactSelectedCount.textContent = countText;
        if (dockSelectedCount) dockSelectedCount.textContent = countText;
        if (selectionCounterBadge) selectionCounterBadge.textContent = `${fa(selCount)} کالا انتخاب‌شده`;
        if (dockFormulaSummary) dockFormulaSummary.textContent = getFormulaSummaryText();

        if (impactAvgDelta) {
            const avg = selCount > 0 ? Math.round(totalDelta / selCount) : 0;
            const prefix = avg > 0 ? '+' : '';
            impactAvgDelta.textContent = `${prefix}${formatNum(avg)} تومان`;
        }

        if (healthFill) {
            const pct = selCount > 0 ? Math.max(0, Math.round(((selCount - negativeMarginCount) / selCount) * 100)) : 100;
            healthFill.style.width = `${pct}%`;
        }

        if (impactAlertBox) {
            impactAlertBox.hidden = negativeMarginCount === 0;
            if (impactAlertCount) impactAlertCount.textContent = fa(negativeMarginCount);
        }

        const disabled = selCount === 0;
        if (openModalBtn) openModalBtn.disabled = disabled;
        if (dockSubmitBtn) dockSubmitBtn.disabled = disabled;
    }

    // Instant Client-Side Filtering & Sorting
    function applyFiltersAndSort() {
        const q = fmt ? fmt.normalizeText(searchInput?.value || '') : (searchInput?.value || '').trim().toLowerCase();
        const cat = categoryFilter?.value || '';
        const brand = brandFilter?.value || '';
        const costSt = costFilter?.value || '';
        const stockSt = stockFilter?.value || '';
        const discSt = discountFilter?.value || '';
        const sortBy = sortSelect?.value || 'name_asc';

        const hasActiveFilter = Boolean(q || cat || brand || costSt || stockSt || discSt);
        if (resetFiltersBtn) resetFiltersBtn.hidden = !hasActiveFilter;

        const matches = el => {
            if (q && !(el.dataset.search || '').includes(q)) return false;
            if (cat && el.dataset.category !== cat) return false;
            if (brand && el.dataset.brand !== brand) return false;
            const cost = parseInt(el.dataset.cost, 10) || 0;
            if (costSt === 'has_cost' && cost <= 0) return false;
            if (costSt === 'missing' && cost > 0) return false;
            const stock = parseInt(el.dataset.stock, 10) || 0;
            if (stockSt === 'in_stock' && stock <= 0) return false;
            if (stockSt === 'out_of_stock' && stock > 0) return false;
            const disc = parseInt(el.dataset.discount, 10) || 0;
            if (discSt === 'has_discount' && disc <= 0) return false;
            if (discSt === 'no_discount' && disc > 0) return false;
            return true;
        };

        const comparator = (a, b) => {
            const pA = parseInt(a.dataset.price, 10) || 0;
            const pB = parseInt(b.dataset.price, 10) || 0;
            const mA = a.dataset.margin === '' ? -999 : parseFloat(a.dataset.margin);
            const mB = b.dataset.margin === '' ? -999 : parseFloat(b.dataset.margin);
            if (sortBy === 'price_desc') return pB - pA;
            if (sortBy === 'price_asc') return pA - pB;
            if (sortBy === 'margin_asc') return mA - mB;
            if (sortBy === 'margin_desc') return mB - mA;
            return (a.dataset.name || '').localeCompare(b.dataset.name || '', 'fa');
        };

        let visibleCount = 0;
        desktopRows.sort(comparator).forEach(row => {
            const ok = matches(row);
            row.hidden = !ok;
            if (ok) visibleCount++;
            if (tableBody) tableBody.appendChild(row);
        });

        mobileCards.sort(comparator).forEach(card => {
            const ok = matches(card);
            card.hidden = !ok;
            if (mobileCardsWrap) mobileCardsWrap.appendChild(card);
        });

        if (visibleCatalogCount) visibleCatalogCount.textContent = fa(visibleCount);
        if (emptyFilterEl) emptyFilterEl.hidden = visibleCount > 0;
        syncMasterCheckbox();
    }

    function syncMasterCheckbox() {
        if (!masterCheckbox) return;
        const visibleRows = desktopRows.filter(r => !r.hidden);
        const checkedVisible = visibleRows.filter(r => selectedIds.has(parseInt(r.dataset.id, 10)));
        masterCheckbox.checked = visibleRows.length > 0 && checkedVisible.length === visibleRows.length;
        masterCheckbox.indeterminate = checkedVisible.length > 0 && checkedVisible.length < visibleRows.length;
    }

    // Filter listeners
    [searchInput, categoryFilter, brandFilter, costFilter, stockFilter, discountFilter, sortSelect].forEach(el => {
        if (!el) return;
        el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', applyFiltersAndSort);
    });

    resetFiltersBtn?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (categoryFilter) categoryFilter.value = '';
        if (brandFilter) brandFilter.value = '';
        if (costFilter) costFilter.value = '';
        if (stockFilter) stockFilter.value = '';
        if (discountFilter) discountFilter.value = '';
        if (sortSelect) sortSelect.value = 'name_asc';
        applyFiltersAndSort();
    });

    // Selection listeners
    masterCheckbox?.addEventListener('change', () => {
        desktopRows.filter(r => !r.hidden).forEach(r => {
            const pid = parseInt(r.dataset.id, 10);
            if (masterCheckbox.checked) selectedIds.add(pid);
            else selectedIds.delete(pid);
        });
        recalculate();
    });

    desktopRows.forEach(row => {
        const pid = parseInt(row.dataset.id, 10);
        row.querySelector('.pricing-row-check')?.addEventListener('change', e => {
            if (e.target.checked) selectedIds.add(pid);
            else selectedIds.delete(pid);
            syncMasterCheckbox();
            recalculate();
        });

        // Desktop Per-Item Override
        const propBtn = row.querySelector('.pricing-prop-btn');
        const editor = row.querySelector('.pricing-override-editor');
        const ovInput = row.querySelector('.pricing-override-input');
        const ovReset = row.querySelector('.pricing-override-reset');

        propBtn?.addEventListener('click', () => {
            const base = currentTarget === 'cost_price' ? (parseInt(row.dataset.cost, 10) || 0) : (parseInt(row.dataset.price, 10) || 0);
            propBtn.hidden = true;
            if (editor) editor.hidden = false;
            if (ovInput) {
                ovInput.value = computeRowPrice(base, pid);
                ovInput.focus();
                ovInput.select();
            }
            selectedIds.add(pid);
            syncMasterCheckbox();
            recalculate();
        });

        ovInput?.addEventListener('input', () => {
            const val = Math.max(0, Math.round(parseNum(ovInput.value)));
            overrides.set(pid, val);
            selectedIds.add(pid);
            recalculate();
        });

        ovReset?.addEventListener('click', () => {
            overrides.delete(pid);
            if (editor) editor.hidden = true;
            if (propBtn) propBtn.hidden = false;
            recalculate();
        });
    });

    mobileCards.forEach(card => {
        const pid = parseInt(card.dataset.id, 10);
        const check = card.querySelector('.pricing-m-check');
        const mPropBtn = card.querySelector('.pricing-m-prop-btn');
        const mOvRow = card.querySelector('.pricing-m-override-row');
        const mOvInput = card.querySelector('.pricing-m-override-input');
        const mOvReset = card.querySelector('.pricing-m-override-reset');

        check?.addEventListener('change', () => {
            if (check.checked) selectedIds.add(pid);
            else selectedIds.delete(pid);
            syncMasterCheckbox();
            recalculate();
        });

        card.addEventListener('click', e => {
            if (e.target.closest('button, input, label')) return;
            if (selectedIds.has(pid)) selectedIds.delete(pid);
            else selectedIds.add(pid);
            syncMasterCheckbox();
            recalculate();
        });

        mPropBtn?.addEventListener('click', e => {
            e.stopPropagation();
            const base = currentTarget === 'cost_price' ? (parseInt(card.dataset.cost, 10) || 0) : (parseInt(card.dataset.price, 10) || 0);
            if (mOvRow) mOvRow.hidden = false;
            if (mOvInput) {
                mOvInput.value = computeRowPrice(base, pid);
                mOvInput.focus();
            }
            selectedIds.add(pid);
            recalculate();
        });

        mOvInput?.addEventListener('input', () => {
            overrides.set(pid, Math.max(0, Math.round(parseNum(mOvInput.value))));
            selectedIds.add(pid);
            recalculate();
        });

        mOvReset?.addEventListener('click', e => {
            e.stopPropagation();
            overrides.delete(pid);
            if (mOvRow) mOvRow.hidden = true;
            recalculate();
        });
    });

    // Presets
    document.getElementById('presetSelectAll')?.addEventListener('click', () => {
        desktopRows.filter(r => !r.hidden).forEach(r => selectedIds.add(parseInt(r.dataset.id, 10)));
        syncMasterCheckbox();
        recalculate();
    });

    document.getElementById('presetSelectNoCost')?.addEventListener('click', () => {
        selectedIds.clear();
        desktopRows.filter(r => !r.hidden && (parseInt(r.dataset.cost, 10) || 0) === 0)
            .forEach(r => selectedIds.add(parseInt(r.dataset.id, 10)));
        syncMasterCheckbox();
        recalculate();
    });

    document.getElementById('presetClearSelection')?.addEventListener('click', () => {
        selectedIds.clear();
        syncMasterCheckbox();
        recalculate();
    });

    function syncFormulaControls() {
        const isDiscount = currentTarget === 'discount_price';
        if (clearDiscountBtn) clearDiscountBtn.hidden = !isDiscount;
        if (!isDiscount && currentMethod === 'clear_discount') {
            currentMethod = 'percentage';
            methodBtns.forEach(b => b.classList.toggle('is-active', b.dataset.method === 'percentage'));
            if (unitLabel) unitLabel.textContent = '٪';
        }
        const isClear = isDiscount && currentMethod === 'clear_discount';
        if (valueGroup) valueGroup.hidden = isClear;
        if (roundingGroup) roundingGroup.hidden = isClear;
        if (applyToVariantsCheck) {
            applyToVariantsCheck.disabled = isDiscount;
            if (isDiscount) applyToVariantsCheck.checked = false;
        }
        if (applyToVariantsRow) applyToVariantsRow.classList.toggle('is-disabled', isDiscount);
    }

    // Formula controls
    targetBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            targetBtns.forEach(b => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            currentTarget = btn.dataset.target;
            syncFormulaControls();
            recalculate();
        });
    });

    methodBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            methodBtns.forEach(b => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            currentMethod = btn.dataset.method;
            if (unitLabel) unitLabel.textContent = currentMethod === 'percentage' ? '٪' : 'تومان';
            syncFormulaControls();
            recalculate();
        });
    });

    quickChips.forEach(chip => {
        chip.addEventListener('click', () => {
            quickChips.forEach(c => c.classList.remove('is-active'));
            chip.classList.add('is-active');
            methodBtns.forEach(b => b.classList.toggle('is-active', b.dataset.method === 'percentage'));
            currentMethod = 'percentage';
            if (unitLabel) unitLabel.textContent = '٪';
            if (valueInput) valueInput.value = chip.dataset.val.replace('%', '');
            recalculate();
        });
    });

    valueInput?.addEventListener('input', () => {
        quickChips.forEach(c => c.classList.remove('is-active'));
        recalculate();
    });

    roundingSelect?.addEventListener('change', () => {
        if (customRoundingWrap) customRoundingWrap.hidden = roundingSelect.value !== 'custom';
        recalculate();
    });
    customRoundingInput?.addEventListener('input', recalculate);

    // Mobile Bottom-Sheet
    function toggleSheet(open) {
        formulaSheet?.classList.toggle('is-open', open);
        sheetBackdrop?.classList.toggle('is-open', open);
        if (sheetBackdrop) sheetBackdrop.hidden = !open;
    }
    openSheetBtn?.addEventListener('click', () => toggleSheet(true));
    closeSheetBtn?.addEventListener('click', () => toggleSheet(false));
    sheetBackdrop?.addEventListener('click', () => toggleSheet(false));

    // Confirmation Modal
    function openConfirmModal() {
        if (selectedIds.size === 0) return;
        if (invalidDiscountCount > 0) {
            if (window.AB && AB.toast) AB.toast('برخی کالاهای انتخاب‌شده دارای قیمت فروش ویژه نامعتبر (منفی یا بیشتر از قیمت اصلی) هستند.', 'warning');
            return;
        }
        toggleSheet(false);
        const statCount = document.getElementById('modalStatCount');
        const statTarget = document.getElementById('modalStatTarget');
        const statFormula = document.getElementById('modalStatFormula');
        const dangerBox = document.getElementById('modalDangerBox');
        const dangerCount = document.getElementById('modalDangerCount');
        const allowNegCheck = document.getElementById('modalAllowNegativeCheck');

        if (statCount) statCount.textContent = `${fa(selectedIds.size)} محصول`;
        if (statTarget) {
            statTarget.textContent = currentTarget === 'cost_price'
                ? 'بهای تمام‌شده'
                : (currentTarget === 'discount_price' ? 'قیمت فروش ویژه (تخفیف‌دار)' : 'قیمت فروش به مشتری');
        }
        if (statFormula) {
            const ovCount = Array.from(selectedIds).filter(id => overrides.has(id)).length;
            statFormula.textContent = getFormulaSummaryText() + (ovCount > 0 ? ` (+ ${fa(ovCount)} قیمت دستی)` : '');
        }
        if (dangerBox) dangerBox.hidden = negativeMarginCount === 0;
        if (dangerCount) dangerCount.textContent = fa(negativeMarginCount);
        if (allowNegCheck) allowNegCheck.checked = false;

        if (window.AB && AB.modal) AB.modal.open('pricingConfirmModal');
    }

    openModalBtn?.addEventListener('click', openConfirmModal);
    dockSubmitBtn?.addEventListener('click', openConfirmModal);

    document.getElementById('pricingModalConfirmBtn')?.addEventListener('click', () => {
        const allowNegCheck = document.getElementById('modalAllowNegativeCheck');
        if (negativeMarginCount > 0 && !allowNegCheck?.checked) {
            if (window.AB && AB.toast) AB.toast('لطفاً تاییدیه فروش زیر قیمت خرید را تیک بزنید.', 'warning');
            return;
        }

        document.getElementById('formField').value = currentTarget;
        document.getElementById('formMethod').value = currentMethod;
        document.getElementById('formValue').value = parseNum(valueInput?.value || '0');
        document.getElementById('formRoundingStep').value = getRoundingStep();
        document.getElementById('formApplyVariants').value = applyToVariantsCheck?.checked ? '1' : '0';
        document.getElementById('formAllowNegative').value = allowNegCheck?.checked ? '1' : '0';
        document.getElementById('formReason').value = reasonInput?.value.trim() || '';

        const activeOverrides = {};
        selectedIds.forEach(id => {
            if (overrides.has(id)) activeOverrides[id] = overrides.get(id);
        });
        document.getElementById('formOverridesJson').value = JSON.stringify(activeOverrides);

        const idsContainer = document.getElementById('hiddenProductIdsContainer');
        idsContainer.innerHTML = '';
        selectedIds.forEach(id => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'product_ids[]';
            inp.value = String(id);
            idsContainer.appendChild(inp);
        });

        document.getElementById('bulkPricingForm')?.submit();
    });

    // Initial render
    applyFiltersAndSort();
    recalculate();
});

/**
 * Admin Box Builder Workstation JS (assets/js/admin-boxes.js)
 * Handles dynamic slot builder, pricing mode field visibility,
 * dependent rule_value / default_variant_id selectors, and edit modal hydration.
 */
(function () {
    'use strict';

    var dataEl = document.getElementById('ab-boxes-catalog-data');
    var catalog = { categories: [], tags: [], products: [], editSlots: [] };
    if (dataEl) {
        try {
            catalog = JSON.parse(dataEl.textContent || '{}');
        } catch (e) {
            catalog = { categories: [], tags: [], products: [], editSlots: [] };
        }
    }

    var modal = document.getElementById('boxModal');
    var modalTitle = document.getElementById('boxModalTitle');
    var form = document.getElementById('boxTemplateForm');
    var idInput = document.getElementById('boxIdInput');
    var titleInput = document.getElementById('boxTitleInput');
    var slugInput = document.getElementById('boxSlugInput');
    var subtitleInput = document.getElementById('boxSubtitleInput');
    var badgeInput = document.getElementById('boxBadgeInput');
    var slotCountInput = document.getElementById('boxSlotCountInput');
    var sortOrderInput = document.getElementById('boxSortOrderInput');
    var allowRepeatsInput = document.getElementById('boxAllowRepeatsInput');
    var allowGiftNoteInput = document.getElementById('boxAllowGiftNoteInput');
    var isActiveInput = document.getElementById('boxIsActiveInput');
    var pricingModeSelect = document.getElementById('boxPricingModeSelect');
    var pricingValueGroup = document.getElementById('boxPricingValueGroup');
    var pricingValueLabel = document.getElementById('boxPricingValueLabel');
    var pricingValueInput = document.getElementById('boxPricingValueInput');
    var giftWrapPriceInput = document.getElementById('boxGiftWrapPriceInput');
    var slotsContainer = document.getElementById('boxSlotsContainer');

    if (!form || !slotsContainer) {
        return;
    }

    var esc = (window.AB && window.AB.fmt && window.AB.fmt.esc)
        ? window.AB.fmt.esc
        : function (s) { return String(s == null ? '' : s); };
    var toFa = (window.AB && window.AB.fmt && window.AB.fmt.faDigits)
        ? window.AB.fmt.faDigits
        : function (s) { return String(s); };

    function updatePricingUI() {
        if (!pricingModeSelect || !pricingValueGroup || !pricingValueLabel) {
            return;
        }
        var mode = pricingModeSelect.value;
        if (mode === 'sum') {
            pricingValueGroup.classList.add('ab-is-hidden');
            return;
        }
        pricingValueGroup.classList.remove('ab-is-hidden');
        if (mode === 'percent_discount') {
            pricingValueLabel.textContent = 'درصد تخفیف (۰ تا ۱۰۰)';
            pricingValueInput.max = '100';
        } else if (mode === 'fixed_discount') {
            pricingValueLabel.textContent = 'مبلغ تخفیف (تومان)';
            pricingValueInput.removeAttribute('max');
        } else {
            pricingValueLabel.textContent = 'قیمت ثابت کل باکس (تومان)';
            pricingValueInput.removeAttribute('max');
        }
    }

    function buildRuleValueOptions(ruleType, selectedVal) {
        var html = '<option value="">انتخاب کنید...</option>';
        var list = [];
        if (ruleType === 'category') {
            list = catalog.categories || [];
        } else if (ruleType === 'tag') {
            list = catalog.tags || [];
        } else if (ruleType === 'product') {
            list = catalog.products || [];
        }
        for (var i = 0; i < list.length; i++) {
            var item = list[i];
            var val = String(item.id);
            var sel = String(selectedVal) === val ? ' selected' : '';
            html += '<option value="' + esc(val) + '"' + sel + '>' + esc(item.name) + '</option>';
        }
        return html;
    }

    function buildProductOptions(selectedId) {
        var html = '<option value="">بدون پیش‌فرض</option>';
        var products = catalog.products || [];
        for (var i = 0; i < products.length; i++) {
            var p = products[i];
            var sel = String(selectedId) === String(p.id) ? ' selected' : '';
            html += '<option value="' + esc(p.id) + '"' + sel + '>' + esc(p.name) + '</option>';
        }
        return html;
    }

    function buildVariantOptions(productId, selectedVariantId) {
        var products = catalog.products || [];
        var variants = [];
        for (var i = 0; i < products.length; i++) {
            if (String(products[i].id) === String(productId)) {
                variants = products[i].variants || [];
                break;
            }
        }
        if (!variants.length) {
            return '<option value="">بدون تنوع</option>';
        }
        var html = '<option value="">انتخاب تنوع...</option>';
        for (var j = 0; j < variants.length; j++) {
            var v = variants[j];
            var sel = String(selectedVariantId) === String(v.id) ? ' selected' : '';
            var label = v.label || ('تنوع #' + v.id);
            html += '<option value="' + esc(v.id) + '"' + sel + '>' + esc(label) + ' (موجودی: ' + toFa(v.stock) + ')</option>';
        }
        return html;
    }

    function collectCurrentSlotValues() {
        var rows = slotsContainer.querySelectorAll('.ab-box-slot-row');
        var data = [];
        rows.forEach(function (row) {
            data.push({
                label: (row.querySelector('[data-slot-field="label"]') || {}).value || '',
                rule_type: (row.querySelector('[data-slot-field="rule_type"]') || {}).value || 'any',
                rule_value: (row.querySelector('[data-slot-field="rule_value"]') || {}).value || '',
                default_product_id: (row.querySelector('[data-slot-field="default_product_id"]') || {}).value || '',
                default_variant_id: (row.querySelector('[data-slot-field="default_variant_id"]') || {}).value || '',
                is_locked: ((row.querySelector('[data-slot-field="is_locked"]') || {}).checked) ? 1 : 0
            });
        });
        return data;
    }

    function renderSlots(count, presetSlots) {
        var n = Math.max(1, Math.min(12, parseInt(count, 10) || 4));
        var current = presetSlots || collectCurrentSlotValues();
        var html = '';

        for (var i = 1; i <= n; i++) {
            var s = current[i - 1] || {};
            var label = s.label || ('جفت ' + toFa(i));
            var ruleType = s.rule_type || 'any';
            var ruleValue = s.rule_value || '';
            var defProd = s.default_product_id || '';
            var defVar = s.default_variant_id || '';
            var isLocked = Number(s.is_locked) === 1;
            var hideRuleVal = ruleType === 'any' ? ' ab-is-hidden' : '';

            html += '<div class="ab-box-slot-row" data-slot-index="' + i + '">'
                + '<div class="ab-box-slot-row__head">'
                + '<span>اسلات شماره ' + toFa(i) + '</span>'
                + '<label class="ab-check">'
                + '<input type="checkbox" data-slot-field="is_locked" name="slots[' + i + '][is_locked]" value="1"' + (isLocked ? ' checked' : '') + '>'
                + '<span>اسلات اجباری / قفل‌شده</span>'
                + '</label>'
                + '</div>'
                + '<div class="ab-box-slot-row__grid">'
                + '<div class="ab-field">'
                + '<label class="ab-field__label">عنوان اسلات</label>'
                + '<input class="ab-input" type="text" data-slot-field="label" name="slots[' + i + '][label]" value="' + esc(label) + '" required>'
                + '</div>'
                + '<div class="ab-field">'
                + '<label class="ab-field__label">نوع محدودیت</label>'
                + '<select class="ab-select" data-slot-field="rule_type" name="slots[' + i + '][rule_type]">'
                + '<option value="any"' + (ruleType === 'any' ? ' selected' : '') + '>همه محصولات</option>'
                + '<option value="category"' + (ruleType === 'category' ? ' selected' : '') + '>دسته‌بندی خاص</option>'
                + '<option value="tag"' + (ruleType === 'tag' ? ' selected' : '') + '>برچسب خاص</option>'
                + '<option value="product"' + (ruleType === 'product' ? ' selected' : '') + '>محصول مشخص</option>'
                + '</select>'
                + '</div>'
                + '<div class="ab-field' + hideRuleVal + '" data-rule-value-wrap>'
                + '<label class="ab-field__label">مقدار قانون</label>'
                + '<select class="ab-select" data-slot-field="rule_value" name="slots[' + i + '][rule_value]">'
                + buildRuleValueOptions(ruleType, ruleValue)
                + '</select>'
                + '</div>'
                + '<div class="ab-field">'
                + '<label class="ab-field__label">محصول پیش‌فرض</label>'
                + '<select class="ab-select" data-slot-field="default_product_id" name="slots[' + i + '][default_product_id]">'
                + buildProductOptions(defProd)
                + '</select>'
                + '</div>'
                + '<div class="ab-field">'
                + '<label class="ab-field__label">تنوع پیش‌فرض</label>'
                + '<select class="ab-select" data-slot-field="default_variant_id" name="slots[' + i + '][default_variant_id]">'
                + buildVariantOptions(defProd, defVar)
                + '</select>'
                + '</div>'
                + '</div>'
                + '</div>';
        }

        slotsContainer.innerHTML = html;
    }

    function openModal() {
        if (!modal) {
            return;
        }
        if (typeof modal.showModal === 'function' && !modal.open) {
            modal.showModal();
        } else {
            modal.setAttribute('open', 'open');
        }
    }

    function hydrateForm(tpl) {
        var d = tpl || {};
        if (modalTitle) {
            modalTitle.textContent = d.id ? 'ویرایش قالب باکس' : 'تعریف قالب باکس جدید';
        }
        idInput.value = d.id || 0;
        titleInput.value = d.title || '';
        slugInput.value = d.slug || '';
        subtitleInput.value = d.subtitle || '';
        badgeInput.value = d.badge_text || '';
        slotCountInput.value = d.slot_count || 4;
        sortOrderInput.value = d.sort_order != null ? d.sort_order : 0;
        allowRepeatsInput.checked = d.allow_repeats == null ? true : Number(d.allow_repeats) === 1;
        allowGiftNoteInput.checked = d.allow_gift_note == null ? true : Number(d.allow_gift_note) === 1;
        isActiveInput.checked = d.is_active == null ? true : Number(d.is_active) === 1;
        pricingModeSelect.value = d.pricing_mode || 'sum';
        pricingValueInput.value = d.pricing_value != null ? d.pricing_value : 0;
        giftWrapPriceInput.value = d.gift_wrap_price != null ? d.gift_wrap_price : 0;

        updatePricingUI();
        renderSlots(slotCountInput.value, d.slots || []);
    }

    if (pricingModeSelect) {
        pricingModeSelect.addEventListener('change', updatePricingUI);
    }

    if (slotCountInput) {
        slotCountInput.addEventListener('change', function () {
            renderSlots(slotCountInput.value, null);
        });
    }

    slotsContainer.addEventListener('change', function (e) {
        var target = e.target;
        var row = target.closest('.ab-box-slot-row');
        if (!row) {
            return;
        }
        var field = target.getAttribute('data-slot-field');
        if (field === 'rule_type') {
            var wrap = row.querySelector('[data-rule-value-wrap]');
            var valSelect = row.querySelector('[data-slot-field="rule_value"]');
            if (target.value === 'any') {
                if (wrap) wrap.classList.add('ab-is-hidden');
                if (valSelect) valSelect.innerHTML = '<option value="">انتخاب کنید...</option>';
            } else {
                if (wrap) wrap.classList.remove('ab-is-hidden');
                if (valSelect) valSelect.innerHTML = buildRuleValueOptions(target.value, '');
            }
        } else if (field === 'default_product_id') {
            var varSelect = row.querySelector('[data-slot-field="default_variant_id"]');
            if (varSelect) {
                varSelect.innerHTML = buildVariantOptions(target.value, '');
            }
        }
    });

    document.addEventListener('click', function (e) {
        var newBtn = e.target.closest('[data-new-box]');
        if (newBtn) {
            hydrateForm(null);
            openModal();
            return;
        }
        var editBtn = e.target.closest('[data-edit-box]');
        if (editBtn) {
            try {
                var payload = JSON.parse(editBtn.getAttribute('data-edit-box') || '{}');
                hydrateForm(payload);
                openModal();
            } catch (err) {
                /* ignore malformed payload */
            }
        }
    });

    document.addEventListener('submit', function (e) {
        var confirmMsg = e.target && e.target.getAttribute('data-confirm');
        if (confirmMsg && !window.confirm(confirmMsg)) {
            e.preventDefault();
        }
    });

    // Initial render for page load (supports ?edit=ID or default 4 slots)
    updatePricingUI();
    renderSlots(slotCountInput.value, (catalog.editSlots && catalog.editSlots.length) ? catalog.editSlots : []);
})();

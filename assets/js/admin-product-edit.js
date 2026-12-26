/**
 * Admin Product Edit Script (assets/js/admin-product-edit.js)
 * Handles dynamic variant row creation, global pricing toggle,
 * live profit margin calculation, tag tokenizer initialization,
 * and Gemini Vision AI product SEO/GEO assistant.
 */
(function () {
    'use strict';

    var tagTokenizerInstance = null;
    var isProgrammaticAiApply = false;

    function initVariantManagement() {
        var addBtn = document.getElementById('addVariantRow');
        var tbody = document.getElementById('variantRows');
        var hasVariantsToggle = document.getElementById('hasVariantsToggle');
        var useGlobalEl = document.getElementById('useGlobalVariantStrategy');
        var stockField = document.getElementById('stockField');
        var stockWrap = document.getElementById('stockFieldWrap');
        var variantSection = document.getElementById('variantSection');

        function syncGlobalVariantStrategy() {
            if (!useGlobalEl) return;
            var useGlobal = useGlobalEl.checked;
            var hasVariants = hasVariantsToggle ? hasVariantsToggle.checked : false;
            useGlobalEl.disabled = !hasVariants;
            document.querySelectorAll('.variant-default-radio').forEach(function (radio) {
                radio.disabled = useGlobal || !hasVariants;
                if (radio.closest('td')) {
                    radio.closest('td').style.opacity = (useGlobal || !hasVariants) ? '0.35' : '1';
                }
            });
        }

        function syncVariantToggle() {
            if (!hasVariantsToggle) return;
            var hasVariants = hasVariantsToggle.checked;
            if (stockField) stockField.disabled = hasVariants;
            if (stockWrap) stockWrap.style.opacity = hasVariants ? '0.5' : '1';
            if (variantSection) {
                variantSection.style.opacity = hasVariants ? '1' : '0.5';
                variantSection.style.pointerEvents = hasVariants ? 'auto' : 'none';
            }
            document.querySelectorAll('.variant-input').forEach(function (el) { el.disabled = !hasVariants; });
            syncGlobalVariantStrategy();
        }

        if (addBtn && tbody) {
            addBtn.addEventListener('click', function () {
                var nextIdx = tbody.querySelectorAll('.variant-item-row').length;
                var useGlobal = useGlobalEl ? useGlobalEl.checked : true;
                var tr = document.createElement('tr');
                tr.className = 'variant-item-row';
                tr.style.cssText = 'border-bottom: 1px solid var(--color-border);';
                tr.innerHTML = '<input type="hidden" name="variant_id[]" value="">' +
                    '<td style="padding: 8px;"><input class="form-control variant-input" type="text" name="variant_size[]" placeholder="سایز"></td>' +
                    '<td style="padding: 8px;"><input class="form-control variant-input" type="text" name="variant_color[]" placeholder="رنگ"></td>' +
                    '<td style="padding: 8px;"><input class="form-control variant-input" type="number" name="variant_stock[]" placeholder="۰"></td>' +
                    '<td style="padding: 8px;"><input class="form-control variant-input" type="text" inputmode="numeric" dir="ltr" name="variant_cost_price[]" placeholder="پیش‌فرض" data-ab-price-input></td>' +
                    '<td style="padding: 8px; text-align: center;"><label style="cursor: pointer; display: inline-flex; align-items: center; justify-content: center; width: 100%; height: 100%; margin: 0;"><input type="radio" class="variant-default-radio" name="default_variant_index" value="' + nextIdx + '" ' + (useGlobal ? 'disabled' : '') + '></label></td>' +
                    '<td style="padding: 8px; text-align: center;"><button type="button" class="btn btn-sm btn-outline" onclick="this.closest(\'tr\').remove()" style="color: var(--color-danger); padding: 4px 8px;">✕</button></td>';
                tbody.appendChild(tr);
                syncGlobalVariantStrategy();
            });
        }

        if (useGlobalEl) {
            useGlobalEl.addEventListener('change', syncGlobalVariantStrategy);
        }

        if (hasVariantsToggle) {
            hasVariantsToggle.addEventListener('change', syncVariantToggle);
            syncVariantToggle();
        }
    }

    function initProfitMarginCalculator() {
        var priceInput = document.getElementById('priceInput');
        var discountInput = document.getElementById('discountPriceInput');
        var costInput = document.getElementById('costPriceInput');
        var unitProfitEl = document.getElementById('unitProfitDisplay');
        var marginEl = document.getElementById('marginPercentageDisplay');

        if (!priceInput || !costInput || !unitProfitEl || !marginEl) return;

        function calculateLiveMargin() {
            var priceStr = priceInput.value.replace(/\D/g, '');
            var discountStr = discountInput ? discountInput.value.replace(/\D/g, '') : '';
            var costStr = costInput.value.replace(/\D/g, '');

            var price = parseInt(priceStr, 10) || 0;
            var discount = parseInt(discountStr, 10) || 0;
            var cost = parseInt(costStr, 10) || 0;

            var effectiveSellingPrice = (discount > 0 && discount < price) ? discount : price;

            if (effectiveSellingPrice > 0 && cost > 0) {
                var profit = effectiveSellingPrice - cost;
                var marginPct = (profit / effectiveSellingPrice) * 100;

                unitProfitEl.innerText = profit.toLocaleString('fa-IR') + ' تومان';
                unitProfitEl.style.color = profit >= 0 ? 'var(--color-success)' : 'var(--color-danger)';

                marginEl.innerText = marginPct.toFixed(1).replace('.', '٫') + '٪';
                marginEl.style.color = marginPct >= 0 ? 'var(--color-success)' : 'var(--color-danger)';
            } else {
                unitProfitEl.innerText = '—';
                unitProfitEl.style.color = 'var(--color-text)';
                marginEl.innerText = '—';
                marginEl.style.color = 'var(--color-text)';
            }
        }

        priceInput.addEventListener('input', calculateLiveMargin);
        if (discountInput) discountInput.addEventListener('input', calculateLiveMargin);
        costInput.addEventListener('input', calculateLiveMargin);
        calculateLiveMargin();
    }

    function initTagTokenizer() {
        var tagContainer = document.getElementById('tagTokenizer');
        if (!tagContainer || !window.AB || !window.AB.autocomplete) return;

        var dataEl = document.getElementById('productEditTagData');
        var tagData = { allTags: [], selectedTagIds: [] };
        if (dataEl) {
            try {
                tagData = JSON.parse(dataEl.textContent || '{}');
            } catch (e) {
                console.error('Failed to parse productEditTagData', e);
            }
        }

        var allCatalogTags = tagData.allTags || [];
        var initialSelectedIds = tagData.selectedTagIds || [];
        var tagMap = {};
        allCatalogTags.forEach(function (t) { tagMap[t.id] = t.name; });

        var initialItems = [];
        initialSelectedIds.forEach(function (id) {
            if (tagMap[id]) initialItems.push({ id: id, name: tagMap[id] });
        });

        var instance = AB.autocomplete.init(tagContainer, {
            provider: 'tags',
            multiple: true,
            allowNew: true,
            inputName: 'tag_ids[]',
            newInputName: 'new_tags'
        });

        if (instance) {
            tagTokenizerInstance = instance;
            instance.setItems(initialItems);

            // Quick chip binding
            var popularWrap = document.getElementById('tagPopularChips');
            if (popularWrap) {
                popularWrap.addEventListener('click', function (e) {
                    var chip = e.target.closest('.tag-quick-chip');
                    if (!chip) return;
                    var cId = parseInt(chip.getAttribute('data-id'), 10);
                    var cName = chip.getAttribute('data-name');
                    var current = instance.getItems();
                    var exists = current.some(function (it) { return it.id === cId; });
                    if (exists) {
                        var idx = current.findIndex(function (it) { return it.id === cId; });
                        instance.removeItem('existing', idx);
                    } else {
                        instance.addItem({ id: cId, name: cName });
                    }
                });

                tagContainer.addEventListener('ab:autocomplete:change', function (e) {
                    var selected = e.detail.selected || [];
                    popularWrap.querySelectorAll('.tag-quick-chip').forEach(function (chip) {
                        var cId = parseInt(chip.getAttribute('data-id'), 10);
                        chip.classList.toggle('selected', selected.some(function (s) { return s.id === cId; }));
                    });
                });
            }
        }
    }

    function initGeminiProductAssistant(getTagTokenizer) {
        var panel = document.getElementById('geminiAssistantPanel');
        var suggestBtn = document.getElementById('geminiSuggestBtn');
        var modalEl = document.getElementById('aiSuggestionModal');
        if (!panel || !suggestBtn || !modalEl || !window.AB) return;

        var productId = parseInt(panel.getAttribute('data-product-id') || '0', 10) || 0;
        var coverCard = document.getElementById('productCoverCard');
        var coverInput = document.querySelector('input[name="image"]');
        var nameInput = document.getElementById('productNameInput');
        var catSelect = document.querySelector('select[name="category_id"]');
        var descInput = document.querySelector('textarea[name="description"]');
        var genderSelect = document.querySelector('select[name="gender"]');
        var cuffSelect = document.querySelector('select[name="cuff_height"]');
        var patternSelect = document.querySelector('select[name="pattern"]');
        var seoTitleInput = document.getElementById('seoTitleInput');
        var slugInput = document.getElementById('productSlugInput');
        var seoDescInput = document.getElementById('seoDescInput');
        var hintInput = document.getElementById('aiAdminHintInput');
        var priceInput = document.querySelector('input[name="price"]');
        var brandInput = document.querySelector('input[name="brand"]');
        var mpnInput = document.querySelector('input[name="mpn"]');
        var gtinInput = document.querySelector('input[name="gtin"]');
        var labelFileInput = document.getElementById('aiLabelImageInput');
        var labelClearBtn = document.getElementById('aiLabelImageClearBtn');

        if (labelFileInput && labelClearBtn) {
            labelFileInput.addEventListener('change', function () {
                labelClearBtn.hidden = !(labelFileInput.files && labelFileInput.files.length > 0);
            });
            labelClearBtn.addEventListener('click', function () {
                labelFileInput.value = '';
                labelClearBtn.hidden = true;
            });
        }

        var anchorImageEl = document.getElementById('aiAnchorImage');
        var anchorNameEl = document.getElementById('aiAnchorName');
        var anchorCatEl = document.getElementById('aiAnchorCategory');
        var anchorCottonEl = document.getElementById('aiAnchorCotton');

        var notesEl = document.getElementById('aiModalNotes');
        var listEl = document.getElementById('aiSuggestionList');
        var countBadgeEl = document.getElementById('aiSelectedCountBadge');
        var selectSmartBtn = document.getElementById('aiSelectSmartBtn');
        var selectAllBtn = document.getElementById('aiSelectAllBtn');
        var deselectAllBtn = document.getElementById('aiDeselectAllBtn');
        var applyBtn = document.getElementById('aiApplySuggestionsBtn');

        var GENDER_LABELS = {
            unisex: 'مشترک / همگانی (Unisex)',
            men: 'مردانه (Men)',
            women: 'زنانه (Women)',
            kids: 'کودک و بچگانه (Kids)'
        };
        var CUFF_LABELS = {
            crew: 'ساق‌دار (Crew)',
            ankle: 'مچی (Ankle)',
            'no-show': 'کالج / بدون ساق (No-show)',
            quarter: 'نیم‌ساق (Quarter)',
            'knee-high': 'بالای زانو (Knee-high)',
            tights: 'جوراب شلواری (Tights)'
        };
        var PATTERN_LABELS = {
            solid: 'ساده / تک‌رنگ (Solid)',
            striped: 'راه‌راه (Striped)',
            graphic: 'گرافیکی / تایپوگرافی (Graphic)',
            novelty: 'فانتزی و کارتونی (Novelty)',
            geometric: 'هندسی و لوزی (Geometric)',
            floral: 'گل‌دار و بوته‌جقه (Floral)',
            plaid: 'چهارخانه و شطرنجی (Plaid)'
        };
        var SPEC_FIELDS = [
            { key: 'درصد پنبه', id: 'specCotton', label: 'درصد پنبه / الیاف' },
            { key: 'ارتفاع ساق', id: 'specHeight', label: 'ارتفاع ساق جوراب' },
            { key: 'فصل و ضخامت', id: 'specSeason', label: 'ضخامت و فصل مناسب' },
            { key: 'کاربرد', id: 'specUsage', label: 'کاربرد و استایل' },
            { key: 'نوع دوخت پنجه', id: 'specToe', label: 'نوع دوخت و پنجه‌گیری' },
            { key: 'دستور شستشو', id: 'specWash', label: 'دستور شستشو و نگهداری' }
        ];
        var CONFIDENCE_META = {
            high: { label: 'اطمینان بالا', state: 'success' },
            medium: { label: 'اطمینان متوسط', state: 'warning' },
            low: { label: 'پیشنهاد احتمالی', state: 'danger' }
        };

        var cottonInput = document.getElementById('specCotton');

        // Track manual user edits on fields that have server-rendered defaults on new products
        var trackedDefaultEls = [genderSelect, cuffSelect, patternSelect];
        SPEC_FIELDS.forEach(function (sf) {
            var el = document.getElementById(sf.id);
            if (el) trackedDefaultEls.push(el);
        });
        trackedDefaultEls.forEach(function (el) {
            if (!el) return;
            var markTouched = function () {
                if (!isProgrammaticAiApply) {
                    el.dataset.userTouched = '1';
                }
            };
            el.addEventListener('input', markTouched);
            el.addEventListener('change', markTouched);
        });

        var setPillState = function (pillEl, isReady) {
            if (!pillEl) return;
            pillEl.classList.toggle('is-ready', Boolean(isReady));
            pillEl.classList.toggle('is-missing', !isReady);
        };

        var updateAnchors = function () {
            var hasFile = Boolean(coverInput && coverInput.files && coverInput.files.length > 0);
            var hasSaved = Boolean(coverCard && coverCard.getAttribute('data-has-saved-image') === '1');
            setPillState(anchorImageEl, hasFile || hasSaved);
            setPillState(anchorNameEl, Boolean(nameInput && nameInput.value.trim() !== ''));
            setPillState(anchorCatEl, Boolean(catSelect && catSelect.value.trim() !== '' && catSelect.value.trim() !== '0'));
            setPillState(anchorCottonEl, Boolean(cottonInput && cottonInput.value.trim() !== ''));
        };

        if (coverInput) {
            coverInput.addEventListener('change', updateAnchors);
            coverInput.addEventListener('aio:synced', updateAnchors);
        }
        if (nameInput) nameInput.addEventListener('input', updateAnchors);
        if (catSelect) catSelect.addEventListener('change', updateAnchors);
        if (cottonInput) {
            cottonInput.addEventListener('input', updateAnchors);
            cottonInput.addEventListener('change', updateAnchors);
        }
        updateAnchors();

        var getExistingTagNames = function () {
            var tk = getTagTokenizer ? getTagTokenizer() : null;
            if (!tk) return [];
            var names = [];
            (tk.getItems() || []).forEach(function (item) {
                if (item && item.name) names.push(String(item.name).trim());
            });
            (tk.getNewItems() || []).forEach(function (name) {
                if (name) names.push(String(name).trim());
            });
            return names.filter(Boolean);
        };

        var isFieldSmartDefault = function (el, isDefaultBearingField) {
            if (!el) return true;
            var val = (el.value || '').trim();
            if (val === '') return true;
            if (isDefaultBearingField && productId === 0 && el.dataset.userTouched !== '1') {
                return true;
            }
            return false;
        };

        var updateSelectedCount = function () {
            if (!listEl || !countBadgeEl) return;
            var allBoxes = listEl.querySelectorAll('.ai-row-checkbox');
            var checkedBoxes = listEl.querySelectorAll('.ai-row-checkbox:checked');
            var total = allBoxes.length;
            var selected = checkedBoxes.length;
            countBadgeEl.textContent = AB.fmt.faDigits(selected) + ' مورد از ' + AB.fmt.faDigits(total) + ' مورد انتخاب‌شده';
            countBadgeEl.setAttribute('data-state', selected > 0 ? 'primary' : 'muted');
        };

        var buildConfidenceBadgeHtml = function (level) {
            var meta = CONFIDENCE_META[level] || CONFIDENCE_META.medium;
            return '<span class="ab-badge" data-state="' + meta.state + '">' + AB.fmt.esc(meta.label) + '</span>';
        };

        var buildSelectOptionsHtml = function (optionsMap, selectedVal) {
            var html = '';
            Object.keys(optionsMap).forEach(function (code) {
                var sel = code === selectedVal ? ' selected' : '';
                html += '<option value="' + AB.fmt.esc(code) + '"' + sel + '>' + AB.fmt.esc(optionsMap[code]) + '</option>';
            });
            return html;
        };

        var renderFieldRowHtml = function (cfg) {
            var smartAttr = cfg.smartDefault ? '1' : '0';
            var checkedAttr = cfg.smartDefault ? ' checked' : '';
            var overwriteBadge = cfg.hasCurrentValue
                ? '<span class="ab-badge" data-state="muted">دارای مقدار فعلی (جایگزینی اختیاری)</span>'
                : '<span class="ab-badge" data-state="info">فیلد خالی</span>';

            var currentHtml = cfg.currentDisplay
                ? '<div class="ai-val-box' + (cfg.dir === 'ltr' ? ' is-ltr' : '') + '">' + AB.fmt.esc(cfg.currentDisplay) + '</div>'
                : '<div class="ai-val-box is-empty">خالی / ثبت‌نشده</div>';

            var editorHtml = '';
            if (cfg.type === 'textarea') {
                editorHtml = '<textarea class="form-control form-control-sm ai-sug-editor" rows="3">' + AB.fmt.esc(cfg.suggestedValue) + '</textarea>';
            } else if (cfg.type === 'select') {
                editorHtml = '<select class="form-control form-control-sm ai-sug-editor">' + buildSelectOptionsHtml(cfg.optionsMap, cfg.suggestedValue) + '</select>';
            } else {
                var dirAttr = cfg.dir === 'ltr' ? ' dir="ltr"' : '';
                editorHtml = '<input type="text" class="form-control form-control-sm ai-sug-editor"' + dirAttr + ' value="' + AB.fmt.esc(cfg.suggestedValue) + '">';
            }

            return '<div class="ai-suggestion-row' + (cfg.smartDefault ? ' is-checked' : '') + '" data-field-key="' + AB.fmt.esc(cfg.key) + '" data-field-kind="' + AB.fmt.esc(cfg.kind) + '" data-smart-default="' + smartAttr + '">' +
                '<div class="ai-sug-row-head">' +
                    '<label class="ai-sug-check-label">' +
                        '<input type="checkbox" class="ai-row-checkbox"' + checkedAttr + '>' +
                        '<span class="ai-sug-field-title">' + AB.fmt.esc(cfg.label) + '</span>' +
                    '</label>' +
                    '<div class="ai-sug-badges">' +
                        buildConfidenceBadgeHtml(cfg.confidence) +
                        overwriteBadge +
                    '</div>' +
                '</div>' +
                '<div class="ai-sug-compare-grid">' +
                    '<div class="ai-sug-col">' +
                        '<span class="ai-sug-col-label">مقدار فعلی فرم</span>' +
                        currentHtml +
                    '</div>' +
                    '<div class="ai-sug-col">' +
                        '<span class="ai-sug-col-label">پیشنهاد Gemini (قابل ویرایش پیش از اعمال)</span>' +
                        editorHtml +
                    '</div>' +
                '</div>' +
            '</div>';
        };

        var renderTagsRowHtml = function (suggestions, confidenceLevel) {
            var currentTags = getExistingTagNames();
            var matchedTags = Array.isArray(suggestions.matched_tags) ? suggestions.matched_tags : [];
            var newTags = Array.isArray(suggestions.new_tags) ? suggestions.new_tags : [];
            if (matchedTags.length === 0 && newTags.length === 0 && Array.isArray(suggestions.tags)) {
                newTags = suggestions.tags.slice();
            }

            var hasSuggestions = matchedTags.length > 0 || newTags.length > 0;
            var smartDefault = currentTags.length === 0 && hasSuggestions;
            var overwriteBadge = currentTags.length > 0
                ? '<span class="ab-badge" data-state="muted">دارای مقدار فعلی (ادغام یا جایگزینی اختیاری)</span>'
                : '<span class="ab-badge" data-state="info">فیلد خالی</span>';

            var currentHtml = currentTags.length > 0
                ? '<div class="ai-tag-pills-wrap">' + currentTags.map(function (t) {
                    return '<span class="ab-badge" data-state="muted">' + AB.fmt.esc(t) + '</span>';
                }).join('') + '</div>'
                : '<div class="ai-val-box is-empty">بدون برچسب</div>';

            var suggestedPillsHtml = '';
            matchedTags.forEach(function (t) {
                if (!t || !t.id || !t.name) return;
                suggestedPillsHtml += '<label class="ai-tag-pill is-matched">' +
                    '<input type="checkbox" class="ai-tag-item-cb" data-tag-kind="existing" data-tag-id="' + AB.fmt.esc(String(t.id)) + '" data-tag-name="' + AB.fmt.esc(t.name) + '" checked>' +
                    '<span>' + AB.fmt.esc(t.name) + '</span>' +
                    '<span class="ai-tag-kind">کاتالوگ</span>' +
                '</label>';
            });
            newTags.forEach(function (tName) {
                if (!tName) return;
                suggestedPillsHtml += '<label class="ai-tag-pill is-new">' +
                    '<input type="checkbox" class="ai-tag-item-cb" data-tag-kind="new" data-tag-name="' + AB.fmt.esc(String(tName)) + '" checked>' +
                    '<span>' + AB.fmt.esc(String(tName)) + '</span>' +
                    '<span class="ai-tag-kind">جدید</span>' +
                '</label>';
            });
            if (!suggestedPillsHtml) {
                suggestedPillsHtml = '<div class="ai-val-box is-empty">برچسبی پیشنهاد نشد</div>';
            }

            return '<div class="ai-suggestion-row' + (smartDefault ? ' is-checked' : '') + '" data-field-key="tags" data-field-kind="tags" data-smart-default="' + (smartDefault ? '1' : '0') + '">' +
                '<div class="ai-sug-row-head">' +
                    '<label class="ai-sug-check-label">' +
                        '<input type="checkbox" class="ai-row-checkbox"' + (smartDefault ? ' checked' : '') + '>' +
                        '<span class="ai-sug-field-title">برچسب‌ها و تگ‌های سئو</span>' +
                    '</label>' +
                    '<div class="ai-sug-badges">' +
                        buildConfidenceBadgeHtml(confidenceLevel) +
                        overwriteBadge +
                    '</div>' +
                '</div>' +
                '<div class="ai-sug-compare-grid">' +
                    '<div class="ai-sug-col">' +
                        '<span class="ai-sug-col-label">برچسب‌های فعلی فرم</span>' +
                        currentHtml +
                    '</div>' +
                    '<div class="ai-sug-col">' +
                        '<span class="ai-sug-col-label">برچسب‌های پیشنهادی Gemini</span>' +
                        '<div class="ai-tag-pills-wrap">' + suggestedPillsHtml + '</div>' +
                        '<div class="ai-tags-mode-wrap">' +
                            '<select class="form-control form-control-sm ai-tags-mode-select">' +
                                '<option value="merge" selected>ادغام با برچسب‌های فعلی (بدون حذف تگ‌های دستی)</option>' +
                                '<option value="replace">جایگزینی کامل برچسب‌های فعلی</option>' +
                            '</select>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>';
        };

        var renderSuggestionModal = function (suggestions) {
            if (!listEl) return;
            var conf = suggestions.confidence || {};
            var specsConf = suggestions.specs_confidence || {};

            if (notesEl) {
                var notes = (suggestions.overall_notes || '').trim();
                if (notes !== '') {
                    notesEl.innerHTML = '<div class="ab-alert__content"><p class="ab-alert__message"><strong>یادداشت تحلیل Gemini:</strong> ' + AB.fmt.esc(notes) + '</p></div>';
                    notesEl.hidden = false;
                } else {
                    notesEl.hidden = true;
                    notesEl.innerHTML = '';
                }
            }

            var rows = [];
            var pushTextOrArea = function (key, label, type, el, sugVal, confLevel, dir) {
                var curVal = el ? (el.value || '').trim() : '';
                var suggested = String(sugVal || '').trim();
                var smart = isFieldSmartDefault(el, false) && suggested !== '';
                rows.push(renderFieldRowHtml({
                    key: key,
                    kind: 'field',
                    label: label,
                    type: type,
                    dir: dir || 'rtl',
                    currentDisplay: curVal,
                    hasCurrentValue: curVal !== '',
                    suggestedValue: suggested,
                    confidence: confLevel,
                    smartDefault: smart
                }));
            };

            var pushSelect = function (key, label, el, sugVal, optionsMap, confLevel) {
                var curCode = el ? (el.value || '').trim() : '';
                var curLabel = optionsMap[curCode] || curCode;
                var suggested = String(sugVal || '').trim();
                var smart = isFieldSmartDefault(el, true) && suggested !== '';
                rows.push(renderFieldRowHtml({
                    key: key,
                    kind: 'field',
                    label: label,
                    type: 'select',
                    optionsMap: optionsMap,
                    currentDisplay: curLabel,
                    hasCurrentValue: !isFieldSmartDefault(el, true),
                    suggestedValue: suggested,
                    confidence: confLevel,
                    smartDefault: smart
                }));
            };

            pushTextOrArea('name', 'نام محصول', 'text', nameInput, suggestions.name, conf.identity || 'medium');
            pushTextOrArea('description', 'توضیحات محصول', 'textarea', descInput, suggestions.description, conf.identity || 'medium');
            pushSelect('gender', 'جنسیت هدف', genderSelect, suggestions.gender, GENDER_LABELS, conf.specs || 'medium');
            pushSelect('cuff_height', 'ارتفاع ساق', cuffSelect, suggestions.cuff_height, CUFF_LABELS, conf.specs || 'medium');
            pushSelect('pattern', 'طرح ظاهری', patternSelect, suggestions.pattern, PATTERN_LABELS, conf.specs || 'medium');
            pushTextOrArea('seo_title', 'عنوان سئو', 'text', seoTitleInput, suggestions.seo_title, conf.seo || 'medium');
            pushTextOrArea('slug', 'نامک انگلیسی', 'text', slugInput, suggestions.slug, conf.seo || 'medium', 'ltr');
            pushTextOrArea('seo_description', 'توضیحات متا', 'textarea', seoDescInput, suggestions.seo_description, conf.seo || 'medium');
            if (suggestions.brand && String(suggestions.brand).trim() !== '') {
                pushTextOrArea('brand', 'برند / کارگاه تولیدی (از لیبل)', 'text', brandInput, suggestions.brand, 'high');
            }
            if (suggestions.gtin && String(suggestions.gtin).trim() !== '') {
                pushTextOrArea('gtin', 'بارکد بین‌المللی GTIN (از لیبل)', 'text', gtinInput, suggestions.gtin, 'high', 'ltr');
            }

            var sugSpecs = suggestions.material_specs || {};
            SPEC_FIELDS.forEach(function (sf) {
                var el = document.getElementById(sf.id);
                var curVal = el ? (el.value || '').trim() : '';
                var sugVal = String(sugSpecs[sf.key] || '').trim();
                var smart = isFieldSmartDefault(el, true) && sugVal !== '';
                rows.push(renderFieldRowHtml({
                    key: sf.key,
                    kind: 'spec',
                    label: 'مشخصات فنی: ' + sf.label,
                    type: 'text',
                    currentDisplay: curVal,
                    hasCurrentValue: !isFieldSmartDefault(el, true),
                    suggestedValue: sugVal,
                    confidence: specsConf[sf.key] || conf.specs || 'low',
                    smartDefault: smart
                }));
            });

            rows.push(renderTagsRowHtml(suggestions, conf.tags || 'medium'));

            listEl.innerHTML = rows.join('');
            updateSelectedCount();
        };

        if (listEl) {
            listEl.addEventListener('change', function (e) {
                var cb = e.target.closest('.ai-row-checkbox');
                if (cb) {
                    var row = cb.closest('.ai-suggestion-row');
                    if (row) row.classList.toggle('is-checked', cb.checked);
                    updateSelectedCount();
                }
            });
        }

        if (selectSmartBtn) {
            selectSmartBtn.addEventListener('click', function () {
                if (!listEl) return;
                listEl.querySelectorAll('.ai-suggestion-row').forEach(function (row) {
                    var cb = row.querySelector('.ai-row-checkbox');
                    if (!cb) return;
                    cb.checked = row.getAttribute('data-smart-default') === '1';
                    row.classList.toggle('is-checked', cb.checked);
                });
                updateSelectedCount();
            });
        }

        if (selectAllBtn) {
            selectAllBtn.addEventListener('click', function () {
                if (!listEl) return;
                listEl.querySelectorAll('.ai-suggestion-row').forEach(function (row) {
                    var cb = row.querySelector('.ai-row-checkbox');
                    if (!cb) return;
                    cb.checked = true;
                    row.classList.add('is-checked');
                });
                updateSelectedCount();
            });
        }

        if (deselectAllBtn) {
            deselectAllBtn.addEventListener('click', function () {
                if (!listEl) return;
                listEl.querySelectorAll('.ai-suggestion-row').forEach(function (row) {
                    var cb = row.querySelector('.ai-row-checkbox');
                    if (!cb) return;
                    cb.checked = false;
                    row.classList.remove('is-checked');
                });
                updateSelectedCount();
            });
        }

        if (applyBtn) {
            applyBtn.addEventListener('click', function () {
                if (!listEl) return;
                var checkedRows = listEl.querySelectorAll('.ai-suggestion-row .ai-row-checkbox:checked');
                if (checkedRows.length === 0) {
                    AB.toast('هیچ موردی برای اعمال انتخاب نشده است.', 'warning');
                    return;
                }

                var fieldMap = {
                    name: nameInput,
                    description: descInput,
                    gender: genderSelect,
                    cuff_height: cuffSelect,
                    pattern: patternSelect,
                    seo_title: seoTitleInput,
                    slug: slugInput,
                    seo_description: seoDescInput,
                    brand: brandInput,
                    gtin: gtinInput
                };
                var specTargetMap = {};
                SPEC_FIELDS.forEach(function (sf) {
                    specTargetMap[sf.key] = document.getElementById(sf.id);
                });

                var appliedCount = 0;
                isProgrammaticAiApply = true;
                try {
                    checkedRows.forEach(function (cb) {
                        var row = cb.closest('.ai-suggestion-row');
                        if (!row) return;
                        var key = row.getAttribute('data-field-key') || '';
                        var kind = row.getAttribute('data-field-kind') || '';

                        if (kind === 'tags') {
                            var tk = getTagTokenizer ? getTagTokenizer() : null;
                            if (!tk) return;
                            var modeSelect = row.querySelector('.ai-tags-mode-select');
                            var mode = modeSelect ? modeSelect.value : 'merge';

                            var selectedMatched = [];
                            var selectedNew = [];
                            row.querySelectorAll('.ai-tag-item-cb:checked').forEach(function (tcb) {
                                var tKind = tcb.getAttribute('data-tag-kind');
                                var tName = (tcb.getAttribute('data-tag-name') || '').trim();
                                var tId = parseInt(tcb.getAttribute('data-tag-id') || '0', 10);
                                if (tKind === 'existing' && tId > 0 && tName) {
                                    selectedMatched.push({ id: tId, name: tName });
                                } else if (tName) {
                                    selectedNew.push(tName);
                                }
                            });

                            if (mode === 'replace') {
                                tk.setItems(selectedMatched);
                                tk.setNewItems(selectedNew);
                            } else {
                                var mergedExisting = (tk.getItems() || []).slice();
                                var mergedNew = (tk.getNewItems() || []).slice();
                                var seenIds = {};
                                var seenNames = {};

                                mergedExisting.forEach(function (it) {
                                    if (it && it.id) seenIds[String(it.id)] = true;
                                    if (it && it.name) seenNames[String(it.name).trim().toLowerCase()] = true;
                                });
                                mergedNew.forEach(function (n) {
                                    if (n) seenNames[String(n).trim().toLowerCase()] = true;
                                });

                                selectedMatched.forEach(function (it) {
                                    var norm = it.name.toLowerCase();
                                    if (!seenIds[String(it.id)] && !seenNames[norm]) {
                                        seenIds[String(it.id)] = true;
                                        seenNames[norm] = true;
                                        mergedExisting.push(it);
                                    }
                                });
                                selectedNew.forEach(function (n) {
                                    var norm = n.toLowerCase();
                                    if (!seenNames[norm]) {
                                        seenNames[norm] = true;
                                        mergedNew.push(n);
                                    }
                                });

                                tk.setItems(mergedExisting);
                                tk.setNewItems(mergedNew);
                            }
                            appliedCount++;
                            return;
                        }

                        var editor = row.querySelector('.ai-sug-editor');
                        if (!editor) return;
                        var newVal = editor.value;
                        var targetEl = kind === 'spec' ? specTargetMap[key] : fieldMap[key];
                        if (!targetEl) return;

                        targetEl.value = newVal;
                        targetEl.dispatchEvent(new Event('input', { bubbles: true }));
                        targetEl.dispatchEvent(new Event('change', { bubbles: true }));
                        appliedCount++;
                    });
                } finally {
                    isProgrammaticAiApply = false;
                }

                updateAnchors();
                AB.modal.close('aiSuggestionModal');
                AB.toast(
                    AB.fmt.faDigits(appliedCount) + ' مورد از پیشنهادهای Gemini روی فرم اعمال شد. برای ثبت نهایی، دکمه ذخیره محصول را بزنید.',
                    'success'
                );
            });
        }

        suggestBtn.addEventListener('click', function () {
            var file = (coverInput && coverInput.files && coverInput.files.length > 0) ? coverInput.files[0] : null;
            var hasSaved = Boolean(coverCard && coverCard.getAttribute('data-has-saved-image') === '1');
            if (!file && !hasSaved) {
                AB.toast('لطفاً ابتدا تصویر شاخص محصول را انتخاب کنید.', 'warning');
                if (coverCard) {
                    coverCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            }

            var specsPayload = {};
            SPEC_FIELDS.forEach(function (sf) {
                var el = document.getElementById(sf.id);
                specsPayload[sf.key] = el ? el.value.trim() : '';
            });

            var fd = new FormData();
            fd.append('action', 'suggest');
            fd.append('product_id', String(productId));
            fd.append('name', nameInput ? nameInput.value.trim() : '');
            fd.append('category_id', catSelect ? catSelect.value : '');
            fd.append('admin_hint', hintInput ? hintInput.value.trim() : '');
            fd.append('description', descInput ? descInput.value.trim() : '');
            fd.append('gender', genderSelect ? genderSelect.value : '');
            fd.append('cuff_height', cuffSelect ? cuffSelect.value : '');
            fd.append('pattern', patternSelect ? patternSelect.value : '');
            fd.append('seo_title', seoTitleInput ? seoTitleInput.value.trim() : '');
            fd.append('slug', slugInput ? slugInput.value.trim() : '');
            fd.append('seo_description', seoDescInput ? seoDescInput.value.trim() : '');
            fd.append('price', priceInput ? (window.AB && AB.fmt ? AB.fmt.parseDigits(priceInput.value) : priceInput.value.replace(/\D/g, '')) : '');
            fd.append('brand', brandInput ? brandInput.value.trim() : '');
            fd.append('mpn', mpnInput ? mpnInput.value.trim() : '');
            fd.append('gtin', gtinInput ? gtinInput.value.trim() : '');
            fd.append('material_specs', JSON.stringify(specsPayload));
            fd.append('existing_tags', JSON.stringify(getExistingTagNames()));
            if (file) {
                fd.append('image', file, file.name || 'product.webp');
            }
            if (labelFileInput && labelFileInput.files && labelFileInput.files.length > 0) {
                var labelFile = labelFileInput.files[0];
                fd.append('label_image', labelFile, labelFile.name || 'label.webp');
            }

            var suggestStatusEl = document.getElementById('geminiSuggestStatus');
            var setSuggestStatus = function (state, headline, meta) {
                if (!suggestStatusEl) return;
                suggestStatusEl.setAttribute('data-state', state);
                var html = '<strong>' + AB.fmt.esc(headline) + '</strong>';
                if (meta) {
                    html += '<div class="gemini-test-meta">' + meta + '</div>';
                }
                suggestStatusEl.innerHTML = html;
                suggestStatusEl.hidden = false;
            };

            suggestBtn.setAttribute('aria-busy', 'true');
            suggestBtn.disabled = true;
            var startedAt = Date.now();
            var updateSuggestTicker = function () {
                var sec = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
                setSuggestStatus('info', 'در حال استعلام DoH و تحلیل تصویر محصول با Gemini...', 'سپری‌شده: ' + AB.fmt.faDigits(sec) + ' ثانیه · حداکثر انتظار ۵۰ ثانیه');
            };
            updateSuggestTicker();
            var ticker = setInterval(updateSuggestTicker, 1000);

            AB.api.post('/ajax/admin_ai_gemini.php', fd, { timeoutMs: 50000 })
                .then(function (res) {
                    clearInterval(ticker);
                    if (!res || !res.ok || !res.suggestions) {
                        var errMsg = (res && res.error) ? res.error : 'دریافت پیشنهاد از سرویس Gemini ناموفق بود.';
                        setSuggestStatus('error', errMsg, '');
                        AB.toast(errMsg, 'error');
                        return;
                    }
                    setSuggestStatus('success', 'پیشنهادهای هوشمند آماده بررسی هستند.', '');
                    renderSuggestionModal(res.suggestions);
                    AB.modal.open('aiSuggestionModal', suggestBtn);
                })
                .catch(function (err) {
                    clearInterval(ticker);
                    var msg = 'خطا در برقراری ارتباط با سرور Gemini' + (err && err.message ? ' (' + err.message + ')' : '.');
                    setSuggestStatus('error', msg, '');
                    AB.toast(msg, 'error');
                })
                .finally(function () {
                    clearInterval(ticker);
                    suggestBtn.removeAttribute('aria-busy');
                    suggestBtn.disabled = false;
                });
        });
    }

    var initBrandPicker = function () {
        var input = document.getElementById('brandNameInput');
        var chips = document.querySelectorAll('[data-ab-brand-chip]');
        if (!input || !chips.length) return;

        var syncActive = function () {
            var val = (input.value || '').trim();
            chips.forEach(function (chip) {
                chip.classList.toggle('is-active', chip.getAttribute('data-ab-brand-chip') === val);
            });
        };

        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                input.value = chip.getAttribute('data-ab-brand-chip') || '';
                syncActive();
                input.focus();
            });
        });

        input.addEventListener('input', syncActive);
    };

    var initMediaPickerIntegration = function () {
        var coverCard = document.getElementById('productCoverCard');
        var coverInput = document.querySelector('input[name="image"]');
        var existingRefInput = document.getElementById('existingImagePath');
        var coverPreviewWrap = document.getElementById('productCoverPreviewWrap');
        var coverPreviewImg = document.getElementById('productCoverPreview');
        var coverPlaceholder = document.getElementById('productCoverPlaceholder');
        var coverClearBtn = document.getElementById('productCoverClearBtn');
        var coverPickerBtn = document.getElementById('productCoverPickerBtn');
        var initialCoverSrc = coverPreviewImg ? (coverPreviewImg.getAttribute('data-initial-src') || '') : '';
        var initialHasSaved = coverCard ? (coverCard.getAttribute('data-has-saved-image') === '1') : false;

        var showCoverPreview = function (src, hasImage) {
            if (coverPreviewWrap && coverPreviewImg) {
                if (src) {
                    coverPreviewImg.src = src;
                    coverPreviewWrap.hidden = false;
                } else {
                    coverPreviewImg.src = '';
                    coverPreviewWrap.hidden = true;
                }
            }
            if (coverPlaceholder) {
                coverPlaceholder.hidden = Boolean(src);
            }
            if (coverCard) {
                coverCard.setAttribute('data-has-saved-image', hasImage ? '1' : '0');
            }
            if (coverInput) {
                coverInput.dispatchEvent(new Event('aio:synced', { bubbles: true }));
            }
        };

        var currentObjectUrl = null;
        var revokeObjectUrl = function () {
            if (currentObjectUrl) {
                URL.revokeObjectURL(currentObjectUrl);
                currentObjectUrl = null;
            }
        };

        if (coverPickerBtn && existingRefInput) {
            coverPickerBtn.addEventListener('ab:media-picked', function (e) {
                var asset = (e.detail && e.detail.asset) ? e.detail.asset : e.detail;
                if (!asset || !asset.relative_path) return;
                revokeObjectUrl();
                if (coverInput) coverInput.value = '';
                existingRefInput.value = asset.relative_path;
                showCoverPreview(asset.url || '', true);
                if (coverClearBtn) coverClearBtn.hidden = false;
            });
        }

        if (coverInput) {
            coverInput.addEventListener('change', function () {
                if (coverInput.files && coverInput.files.length > 0) {
                    if (existingRefInput) existingRefInput.value = '';
                    revokeObjectUrl();
                    currentObjectUrl = URL.createObjectURL(coverInput.files[0]);
                    showCoverPreview(currentObjectUrl, true);
                    if (coverClearBtn) coverClearBtn.hidden = false;
                } else if (!existingRefInput || existingRefInput.value === '') {
                    revokeObjectUrl();
                    showCoverPreview(initialCoverSrc, initialHasSaved);
                    if (coverClearBtn) coverClearBtn.hidden = true;
                }
            });
        }

        if (coverClearBtn) {
            coverClearBtn.addEventListener('click', function () {
                revokeObjectUrl();
                if (existingRefInput) existingRefInput.value = '';
                if (coverInput) coverInput.value = '';
                showCoverPreview(initialCoverSrc, initialHasSaved);
                coverClearBtn.hidden = true;
            });
        }

        // Multi-select gallery picker preview chips + hidden inputs sync
        var galleryPickerBtn = document.getElementById('productGalleryPickerBtn');
        var galleryInputsWrap = document.getElementById('pickedGalleryInputs');
        var galleryPreviewWrap = document.getElementById('pickedGalleryPreview');
        var pickedGalleryItems = []; // [{ relative_path, url, filename }]

        var renderPickedGallery = function () {
            if (!galleryInputsWrap || !galleryPreviewWrap) return;

            galleryInputsWrap.innerHTML = pickedGalleryItems.map(function (item) {
                return '<input type="hidden" name="existing_gallery_paths[]" value="' + AB.fmt.esc(item.relative_path) + '">';
            }).join('');

            if (pickedGalleryItems.length === 0) {
                galleryPreviewWrap.innerHTML = '';
                galleryPreviewWrap.hidden = true;
                return;
            }

            galleryPreviewWrap.hidden = false;
            galleryPreviewWrap.innerHTML = pickedGalleryItems.map(function (item, idx) {
                return '<div class="pe-picked-gallery__item" style="border: 1px solid var(--color-border); border-radius: 8px; padding: 4px; background: #fff; text-align: center;">' +
                    '<img src="' + AB.fmt.esc(item.url) + '" alt="' + AB.fmt.esc(item.filename) + '" style="width: 100%; height: 70px; object-fit: cover; border-radius: 6px; display: block; margin-bottom: 4px;">' +
                    '<button type="button" class="ab-btn ab-btn--sm ab-btn--outline pe-picked-gallery__remove" data-remove-idx="' + idx + '" style="width:100%;font-size:0.72rem;padding:2px 6px;color:var(--color-danger);">حذف</button>' +
                '</div>';
            }).join('');
        };

        if (galleryPickerBtn && galleryInputsWrap && galleryPreviewWrap) {
            galleryPickerBtn.addEventListener('ab:media-picked', function (e) {
                var list = (e.detail && Array.isArray(e.detail.assets)) ? e.detail.assets : (e.detail ? [e.detail] : []);
                var existingSet = {};
                pickedGalleryItems.forEach(function (it) { existingSet[it.relative_path] = true; });
                list.forEach(function (asset) {
                    if (!asset || !asset.relative_path || existingSet[asset.relative_path]) return;
                    pickedGalleryItems.push({
                        relative_path: asset.relative_path,
                        url: asset.url || '',
                        filename: asset.filename || ''
                    });
                    existingSet[asset.relative_path] = true;
                });
                renderPickedGallery();
            });

            galleryPreviewWrap.addEventListener('click', function (e) {
                var btn = e.target.closest('.pe-picked-gallery__remove');
                if (!btn) return;
                var idx = parseInt(btn.getAttribute('data-remove-idx') || '-1', 10);
                if (idx >= 0 && idx < pickedGalleryItems.length) {
                    pickedGalleryItems.splice(idx, 1);
                    renderPickedGallery();
                }
            });
        }
    };

    var bootProductEdit = function () {
        initVariantManagement();
        initProfitMarginCalculator();
        initTagTokenizer();
        initBrandPicker();
        initMediaPickerIntegration();
        initGeminiProductAssistant(function () {
            return tagTokenizerInstance;
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootProductEdit);
    } else {
        bootProductEdit();
    }
})();

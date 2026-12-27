/**
 * AB-Socks Box Builder Studio Behavior (assets/js/client/box-builder.js)
 * Registered via ABClient.behavior.register for PJAX-safe lifecycle.
 */
(function (window, document) {
  'use strict';

  if (!window.ABClient || !window.ABClient.behavior) return;

  window.ABClient.behavior.register('box-builder', '[data-ab-box-builder]', function (root) {
    const rawCfg = root.getAttribute('data-box-builder-config');
    if (!rawCfg) return;

    let cfg;
    try {
      cfg = JSON.parse(rawCfg);
    } catch (e) {
      return;
    }

    const templates = Array.isArray(cfg.templates) ? cfg.templates : [];
    const catalog = Array.isArray(cfg.catalog) ? cfg.catalog : [];
    if (!templates.length) return;

    const productMap = new Map();
    catalog.forEach(function (p) {
      productMap.set(Number(p.id), p);
    });

    const PAGE_SIZE = 16;

    const state = {
      templateId: Number(cfg.activeTemplateId || templates[0].id),
      selections: {}, // slot_index -> { product_id, variant_id }
      giftWrap: false,
      giftNote: '',
      activeCat: 'all',
      searchQuery: '',
      visibleLimit: PAGE_SIZE,
      selectedVariants: {}, // product_id -> variant_id
      submitting: false
    };

    // Initialize default variant selection per product in catalog
    catalog.forEach(function (p) {
      const pid = Number(p.id);
      const variants = p.variants || [];
      if (variants.length) {
        const def = variants.find(function (v) { return Number(v.stock) > 0; }) || variants[0];
        if (def) state.selectedVariants[pid] = Number(def.id);
      }
    });

    function getActiveTemplate() {
      return templates.find(function (t) { return Number(t.id) === state.templateId; }) || templates[0];
    }

    function initTemplateSlots() {
      const tpl = getActiveTemplate();
      state.selections = {};
      (tpl.slots || []).forEach(function (slot) {
        if (slot.is_locked && slot.default_product_id) {
          state.selections[slot.slot_index] = {
            product_id: Number(slot.default_product_id),
            variant_id: slot.default_variant_id ? Number(slot.default_variant_id) : null
          };
        }
      });
    }

    function isProductAllowedForSlot(product, slot) {
      const ruleType = slot.rule_type || 'any';
      const ruleVal = String(slot.rule_value || '').trim();
      if (ruleType === 'any' || !ruleVal) return true;

      const tokens = ruleVal.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
      if (ruleType === 'category') {
        return tokens.indexOf(String(product.category_id)) !== -1;
      }
      if (ruleType === 'product') {
        return tokens.indexOf(String(product.id)) !== -1;
      }
      if (ruleType === 'tag') {
        return (product.tags || []).some(function (t) {
          return tokens.indexOf(String(t.id)) !== -1 || tokens.indexOf(String(t.slug)) !== -1;
        });
      }
      return true;
    }

    function getItemPrice(product, variantId) {
      if (product.has_variants && variantId) {
        const v = (product.variants || []).find(function (item) { return Number(item.id) === Number(variantId); });
        if (v) return Number(v.price || product.effective_price);
      }
      return Number(product.effective_price || 0);
    }

    function getUnitStock(product, variantId) {
      if (product.has_variants && variantId) {
        const v = (product.variants || []).find(function (item) { return Number(item.id) === Number(variantId); });
        return v ? Number(v.stock || 0) : 0;
      }
      return Number(product.total_stock || 0);
    }

    function countUsedUnits(productId, variantId) {
      let used = 0;
      Object.keys(state.selections).forEach(function (idx) {
        const sel = state.selections[idx];
        if (!sel) return;
        if (Number(sel.product_id) === Number(productId) && Number(sel.variant_id || 0) === Number(variantId || 0)) {
          used++;
        }
      });
      return used;
    }

    function computePricing() {
      const tpl = getActiveTemplate();
      const slots = tpl.slots || [];
      let filledCount = 0;
      let itemsSubtotal = 0;

      slots.forEach(function (slot) {
        const sel = state.selections[slot.slot_index];
        if (!sel || !sel.product_id) return;
        const prod = productMap.get(Number(sel.product_id));
        if (!prod) return;
        filledCount++;
        itemsSubtotal += getItemPrice(prod, sel.variant_id);
      });

      let unitBoxPrice = itemsSubtotal;
      let discountAmount = 0;
      const mode = tpl.pricing_mode || 'sum';
      const val = Number(tpl.pricing_value || 0);

      if (filledCount === slots.length && slots.length > 0) {
        if (mode === 'fixed') {
          unitBoxPrice = Math.max(0, val);
          discountAmount = Math.max(0, itemsSubtotal - unitBoxPrice);
        } else if (mode === 'percent_discount') {
          const pct = Math.min(100, Math.max(0, val));
          discountAmount = Math.round((itemsSubtotal * pct) / 100);
          unitBoxPrice = Math.max(0, itemsSubtotal - discountAmount);
        } else if (mode === 'fixed_discount') {
          discountAmount = Math.min(itemsSubtotal, Math.max(0, val));
          unitBoxPrice = Math.max(0, itemsSubtotal - discountAmount);
        }
      }

      const giftWrapCost = state.giftWrap ? Math.max(0, Number(tpl.gift_wrap_price || 0)) : 0;
      const finalPrice = unitBoxPrice + giftWrapCost;

      return {
        totalSlots: slots.length,
        filledCount: filledCount,
        isComplete: filledCount === slots.length && slots.length > 0,
        itemsSubtotal: itemsSubtotal,
        discountAmount: discountAmount,
        giftWrapCost: giftWrapCost,
        finalPrice: finalPrice
      };
    }

    function renderSlotHtml(slot) {
      const sel = state.selections[slot.slot_index];
      const prod = sel ? productMap.get(Number(sel.product_id)) : null;
      if (!prod) {
        return '<div class="box-slot" data-slot-index="' + slot.slot_index + '">' +
          '<span class="box-slot__empty-label">' + window.ABClient.fmt.esc(slot.label) + '</span>' +
          '</div>';
      }

      let varLabel = '';
      if (prod.has_variants && sel.variant_id) {
        const v = (prod.variants || []).find(function (item) { return Number(item.id) === Number(sel.variant_id); });
        if (v) varLabel = v.label;
      }

      const cls = 'box-slot is-filled' + (slot.is_locked ? ' is-locked' : '');
      const actionHtml = slot.is_locked
        ? '<span class="box-slot__lock">ثابت</span>'
        : '<button type="button" class="box-slot__remove" data-box-remove-slot="' + slot.slot_index + '" aria-label="حذف از جایگاه">×</button>';

      const cachedThumb = (window.ABClient.imageBatch && prod.image_batch_key)
        ? window.ABClient.imageBatch.getCached(prod.image_batch_key)
        : '';
      const slotThumbSrc = cachedThumb || prod.image_url;

      return '<div class="' + cls + '" data-slot-index="' + slot.slot_index + '">' +
        '<img src="' + window.ABClient.fmt.esc(slotThumbSrc) + '" alt="" class="box-slot__thumb" loading="lazy" decoding="async" width="44" height="44">' +
        '<div class="box-slot__meta">' +
          '<span class="box-slot__name">' + window.ABClient.fmt.esc(prod.name) + '</span>' +
          (varLabel ? '<span class="box-slot__var">' + window.ABClient.fmt.esc(varLabel) + '</span>' : '') +
        '</div>' +
        actionHtml +
      '</div>';
    }

    function renderUI() {
      const tpl = getActiveTemplate();
      const pricing = computePricing();
      const fmt = window.ABClient.fmt;
      const pct = pricing.totalSlots > 0 ? Math.round((pricing.filledCount / pricing.totalSlots) * 100) : 0;

      // Hero & template pills
      const subEl = root.querySelector('[data-box-hero-subtitle]');
      if (subEl && tpl.subtitle) subEl.textContent = tpl.subtitle;
      const badgeEl = root.querySelector('[data-box-hero-badge]');
      if (badgeEl) {
        badgeEl.textContent = tpl.badge_text || '';
        badgeEl.hidden = !tpl.badge_text;
      }

      root.querySelectorAll('[data-box-tpl-btn]').forEach(function (btn) {
        const active = Number(btn.getAttribute('data-box-tpl-btn')) === Number(tpl.id);
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
      });

      // Desktop & Mobile titles
      const dTitle = root.querySelector('[data-box-tray-title]');
      if (dTitle) dTitle.textContent = tpl.title;
      const mTitle = root.querySelector('[data-box-sheet-title]');
      if (mTitle) mTitle.textContent = tpl.title;

      // Progress
      const progText = fmt.toFaDigits(pricing.filledCount) + ' از ' + fmt.toFaDigits(pricing.totalSlots) + ' جفت';
      const dProg = root.querySelector('[data-box-progress-text]');
      if (dProg) dProg.textContent = progText;
      const mProg = root.querySelector('[data-box-mobile-progress]');
      if (mProg) mProg.textContent = progText;

      const fillEl = root.querySelector('[data-box-progress-fill]');
      if (fillEl) fillEl.style.setProperty('--box-pct', pct + '%');

      // Free shipping seal
      const dSeal = root.querySelector('[data-box-seal]');
      if (dSeal) dSeal.hidden = !pricing.isComplete;
      const mSeal = root.querySelector('[data-box-seal-mobile]');
      if (mSeal) mSeal.hidden = !pricing.isComplete;

      // Slots HTML
      const slotsHtml = (tpl.slots || []).map(renderSlotHtml).join('');
      const dSlots = root.querySelector('[data-box-slots-desktop]');
      if (dSlots) dSlots.innerHTML = slotsHtml;
      const mSlots = root.querySelector('[data-box-slots-mobile]');
      if (mSlots) mSlots.innerHTML = slotsHtml;

      // Mobile dots
      const mDots = root.querySelector('[data-box-mobile-dots]');
      if (mDots) {
        mDots.innerHTML = (tpl.slots || []).map(function (s) {
          const filled = !!state.selections[s.slot_index];
          return '<span class="box-mobile-dot' + (filled ? ' is-filled' : '') + '"></span>';
        }).join('');
      }

      // Gift wrap & note visibility
      const wrapPriceText = Number(tpl.gift_wrap_price || 0) > 0 ? fmt.price(tpl.gift_wrap_price) : 'رایگان';
      const dWrapPrice = root.querySelector('[data-box-gift-wrap-price]');
      if (dWrapPrice) dWrapPrice.textContent = wrapPriceText;
      const mWrapPrice = root.querySelector('[data-box-gift-wrap-price-mobile]');
      if (mWrapPrice) mWrapPrice.textContent = wrapPriceText;

      const dNoteRow = root.querySelector('[data-box-gift-note-row]');
      if (dNoteRow) dNoteRow.hidden = !tpl.allow_gift_note;
      const mNoteRow = root.querySelector('[data-box-gift-note-row-mobile]');
      if (mNoteRow) mNoteRow.hidden = !tpl.allow_gift_note;

      // Pricing summary
      const setTxt = function (sel, val) {
        const el = root.querySelector(sel);
        if (el) el.textContent = val;
      };
      setTxt('[data-box-items-subtotal]', fmt.price(pricing.itemsSubtotal));
      setTxt('[data-box-discount-amount]', fmt.price(pricing.discountAmount));
      setTxt('[data-box-discount-amount-mobile]', fmt.price(pricing.discountAmount));
      setTxt('[data-box-gift-price-val]', fmt.price(pricing.giftWrapCost));
      setTxt('[data-box-final-price]', fmt.price(pricing.finalPrice));
      setTxt('[data-box-final-price-mobile]', fmt.price(pricing.finalPrice));
      setTxt('[data-box-mobile-price]', fmt.price(pricing.finalPrice));

      const dDiscRow = root.querySelector('[data-box-discount-row]');
      if (dDiscRow) dDiscRow.hidden = pricing.discountAmount <= 0;
      const mDiscRow = root.querySelector('[data-box-discount-row-mobile]');
      if (mDiscRow) mDiscRow.hidden = pricing.discountAmount <= 0;
      const dGiftRow = root.querySelector('[data-box-gift-price-row]');
      if (dGiftRow) dGiftRow.hidden = !state.giftWrap || pricing.giftWrapCost <= 0;

      // Submit buttons
      [root.querySelector('[data-box-submit]'), root.querySelector('[data-box-submit-mobile]')].forEach(function (btn) {
        if (!btn) return;
        btn.disabled = !pricing.isComplete || state.submitting;
        btn.textContent = state.submitting ? 'در حال افزودن...' : 'افزودن باکس به سبد خرید';
      });
    }

    function renderCardHtml(prod) {
      const fmt = window.ABClient.fmt;
      const pid = Number(prod.id);
      const variants = prod.variants || [];
      let selectedVid = state.selectedVariants[pid] || null;
      if (!selectedVid && variants.length) {
        const def = variants.find(function (v) { return Number(v.stock) > 0; }) || variants[0];
        if (def) {
          selectedVid = Number(def.id);
          state.selectedVariants[pid] = selectedVid;
        }
      }
      const activeVar = variants.find(function (v) { return Number(v.id) === Number(selectedVid); }) || null;
      const displayPrice = activeVar ? Number(activeVar.price || prod.effective_price) : Number(prod.effective_price || 0);

      const batchKey = String(prod.image_batch_key || '');
      const cached = (window.ABClient.imageBatch && batchKey) ? window.ABClient.imageBatch.getCached(batchKey) : '';
      const imgTag = (batchKey && !cached)
        ? '<img src="/assets/img/placeholder-sock.svg" data-ab-batch-src="' + fmt.esc(batchKey) + '" data-ab-batch-fallback="' + fmt.esc(prod.image_url) + '" alt="' + fmt.esc(prod.name) + '" loading="lazy" decoding="async" width="180" height="180">'
        : '<img src="' + fmt.esc(cached || prod.image_url) + '" alt="' + fmt.esc(prod.name) + '" loading="lazy" decoding="async" width="180" height="180">';

      let variantsHtml = '';
      if (variants.length) {
        variantsHtml = '<div class="box-sock-card__variants" role="group" aria-label="انتخاب سایز یا رنگ">' +
          variants.map(function (v) {
            const vid = Number(v.id);
            const vStock = Number(v.stock || 0);
            const isSel = Number(selectedVid) === vid;
            const cls = 'box-var-pill' + (isSel ? ' is-selected' : '') + (vStock <= 0 ? ' is-out' : '');
            return '<button type="button" class="' + cls + '" data-box-var-btn="' + vid + '" data-var-price="' + Number(v.price || prod.effective_price) + '"' + (vStock <= 0 ? ' disabled' : '') + '>' + fmt.esc(v.label) + '</button>';
          }).join('') +
        '</div>';
      }

      return '<article class="box-sock-card" data-box-card="' + pid + '" data-cat-id="' + Number(prod.category_id || 0) + '">' +
        '<div class="box-sock-card__media">' + imgTag + '</div>' +
        '<div class="box-sock-card__body">' +
          '<span class="box-sock-card__cat">' + fmt.esc(prod.category_name || 'جوراب') + '</span>' +
          '<h2 class="box-sock-card__name">' + fmt.esc(prod.name) + '</h2>' +
          '<div class="box-sock-card__price" data-box-card-price>' + fmt.price(displayPrice) + '</div>' +
          variantsHtml +
          '<button type="button" class="c-btn c-btn--primary c-btn--sm c-btn--block box-sock-card__add" data-box-add="' + pid + '">+ افزودن به باکس</button>' +
        '</div>' +
      '</article>';
    }

    function getFilteredCatalog() {
      const q = window.ABClient.fmt.normalize(state.searchQuery);
      return catalog.filter(function (prod) {
        const matchCat = state.activeCat === 'all' || String(prod.category_id || '') === String(state.activeCat);
        const matchQuery = !q || window.ABClient.fmt.normalize(prod.name).indexOf(q) !== -1;
        return matchCat && matchQuery;
      });
    }

    function filterShelf(resetLimit) {
      if (resetLimit) {
        state.visibleLimit = PAGE_SIZE;
      }
      const grid = root.querySelector('[data-box-shelf-grid]');
      const matched = getFilteredCatalog();
      const slice = matched.slice(0, state.visibleLimit);
      const remaining = Math.max(0, matched.length - slice.length);

      if (grid) {
        grid.innerHTML = slice.map(renderCardHtml).join('');
        if (window.ABClient.imageBatch) {
          window.ABClient.imageBatch.scan(grid);
        }
      }

      const moreWrap = root.querySelector('[data-box-load-more-wrap]');
      const moreBtn = root.querySelector('[data-box-load-more]');
      if (moreWrap && moreBtn) {
        moreWrap.hidden = remaining <= 0;
        if (remaining > 0) {
          moreBtn.textContent = 'نمایش جوراب‌های بیشتر (' + window.ABClient.fmt.toFaDigits(remaining) + ' مورد دیگر)';
        }
      }

      const emptyEl = root.querySelector('[data-box-empty-filter]');
      if (emptyEl) emptyEl.hidden = matched.length > 0;
    }

    function addProductToBox(productId) {
      const tpl = getActiveTemplate();
      const prod = productMap.get(Number(productId));
      if (!prod) return;

      let variantId = null;
      if (prod.has_variants) {
        variantId = state.selectedVariants[prod.id] || null;
        if (!variantId) {
          window.ABClient.toast.show('لطفاً ابتدا سایز یا رنگ جوراب را انتخاب کنید.', 'warning');
          return;
        }
      }

      if (!tpl.allow_repeats) {
        const alreadyInBox = Object.keys(state.selections).some(function (idx) {
          return Number(state.selections[idx].product_id) === Number(prod.id);
        });
        if (alreadyInBox) {
          window.ABClient.toast.show('در این باکس امکان انتخاب محصول تکراری وجود ندارد.', 'warning');
          return;
        }
      }

      const maxStock = getUnitStock(prod, variantId);
      const used = countUsedUnits(prod.id, variantId);
      if (used + 1 > maxStock) {
        window.ABClient.toast.show('موجودی این جوراب کافی نیست.', 'error');
        return;
      }

      const targetSlot = (tpl.slots || []).find(function (slot) {
        return !slot.is_locked && !state.selections[slot.slot_index] && isProductAllowedForSlot(prod, slot);
      });

      if (!targetSlot) {
        const hasEmptySlot = (tpl.slots || []).some(function (slot) {
          return !slot.is_locked && !state.selections[slot.slot_index];
        });
        window.ABClient.toast.show(
          hasEmptySlot
            ? 'این جوراب با قانون جایگاه‌های باقی‌مانده مطابقت ندارد.'
            : 'تمام جایگاه‌های باکس پر شده‌اند.',
          'warning'
        );
        return;
      }

      state.selections[targetSlot.slot_index] = {
        product_id: Number(prod.id),
        variant_id: variantId ? Number(variantId) : null
      };
      renderUI();
    }

    function submitBox() {
      if (state.submitting) return;
      const tpl = getActiveTemplate();
      const pricing = computePricing();
      if (!pricing.isComplete) {
        window.ABClient.toast.show('لطفاً تمام جایگاه‌های باکس را پر کنید.', 'warning');
        return;
      }

      state.submitting = true;
      renderUI();

      const slotsPayload = (tpl.slots || []).map(function (slot) {
        const sel = state.selections[slot.slot_index] || {};
        return {
          slot_index: slot.slot_index,
          product_id: sel.product_id || 0,
          variant_id: sel.variant_id || null
        };
      });

      window.ABClient.api.post('/ajax/box_add.php', {
        template_id: tpl.id,
        slots: JSON.stringify(slotsPayload),
        gift_wrap: state.giftWrap ? '1' : '0',
        gift_note: tpl.allow_gift_note ? state.giftNote : '',
        qty: '1'
      }).then(function (res) {
        state.submitting = false;
        if (!res || !res.ok) {
          window.ABClient.toast.show((res && res.message) || 'خطا در افزودن باکس.', 'error');
          renderUI();
          return;
        }

        window.ABClient.toast.show(res.message || 'باکس به سبد خرید اضافه شد.', 'success');
        window.ABClient.events.emit('cart:updated', {
          cartCount: res.cartCount,
          freeShipping: res.free_shipping || null,
          source: 'box-builder'
        });

        const sheet = root.querySelector('[data-box-sheet]');
        if (sheet && sheet.open) sheet.close();

        initTemplateSlots();
        state.giftWrap = false;
        state.giftNote = '';
        syncGiftInputs();
        renderUI();
      }).catch(function () {
        state.submitting = false;
        window.ABClient.toast.show('خطا در ارتباط با سرور.', 'error');
        renderUI();
      });
    }

    function syncGiftInputs() {
      const dw = root.querySelector('[data-box-gift-wrap]');
      const mw = root.querySelector('[data-box-gift-wrap-mobile]');
      const dn = root.querySelector('[data-box-gift-note]');
      const mn = root.querySelector('[data-box-gift-note-mobile]');
      if (dw) dw.checked = state.giftWrap;
      if (mw) mw.checked = state.giftWrap;
      if (dn) dn.value = state.giftNote;
      if (mn) mn.value = state.giftNote;
    }

    // Event delegation inside root
    root.addEventListener('click', function (e) {
      const tplBtn = e.target.closest('[data-box-tpl-btn]');
      if (tplBtn) {
        const nextId = Number(tplBtn.getAttribute('data-box-tpl-btn'));
        if (nextId && nextId !== state.templateId) {
          state.templateId = nextId;
          initTemplateSlots();
          renderUI();
          const tpl = getActiveTemplate();
          if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', '/box-builder?template=' + encodeURIComponent(tpl.slug));
          }
        }
        return;
      }

      const catBtn = e.target.closest('[data-box-cat]');
      if (catBtn) {
        state.activeCat = catBtn.getAttribute('data-box-cat') || 'all';
        root.querySelectorAll('[data-box-cat]').forEach(function (b) {
          const active = b === catBtn;
          b.classList.toggle('is-active', active);
          b.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        filterShelf(true);
        return;
      }

      if (e.target.closest('[data-box-load-more]')) {
        state.visibleLimit += PAGE_SIZE;
        filterShelf(false);
        return;
      }

      const varBtn = e.target.closest('[data-box-var-btn]');
      if (varBtn) {
        const card = varBtn.closest('[data-box-card]');
        if (!card) return;
        const pid = Number(card.getAttribute('data-box-card'));
        const vid = Number(varBtn.getAttribute('data-box-var-btn'));
        state.selectedVariants[pid] = vid;
        card.querySelectorAll('[data-box-var-btn]').forEach(function (b) {
          b.classList.toggle('is-selected', b === varBtn);
        });
        const priceEl = card.querySelector('[data-box-card-price]');
        const vPrice = Number(varBtn.getAttribute('data-var-price') || 0);
        if (priceEl && vPrice > 0) {
          priceEl.textContent = window.ABClient.fmt.price(vPrice);
        }
        return;
      }

      const addBtn = e.target.closest('[data-box-add]');
      if (addBtn) {
        addProductToBox(Number(addBtn.getAttribute('data-box-add')));
        return;
      }

      const remBtn = e.target.closest('[data-box-remove-slot]');
      if (remBtn) {
        const idx = Number(remBtn.getAttribute('data-box-remove-slot'));
        delete state.selections[idx];
        renderUI();
        return;
      }

      if (e.target.closest('[data-box-reset]')) {
        initTemplateSlots();
        renderUI();
        return;
      }

      if (e.target.closest('[data-box-submit]') || e.target.closest('[data-box-submit-mobile]')) {
        submitBox();
        return;
      }

      if (e.target.closest('[data-box-open-sheet]')) {
        const sheet = root.querySelector('[data-box-sheet]');
        if (sheet && typeof sheet.showModal === 'function') sheet.showModal();
        return;
      }

      if (e.target.closest('[data-box-close-sheet]')) {
        const sheet = root.querySelector('[data-box-sheet]');
        if (sheet && sheet.open) sheet.close();
      }
    });

    const searchInput = root.querySelector('[data-box-search]');
    if (searchInput) {
      searchInput.addEventListener('input', function () {
        state.searchQuery = searchInput.value || '';
        filterShelf(true);
      });
    }

    root.addEventListener('change', function (e) {
      if (e.target.matches('[data-box-gift-wrap], [data-box-gift-wrap-mobile]')) {
        state.giftWrap = !!e.target.checked;
        syncGiftInputs();
        renderUI();
      }
    });

    root.addEventListener('input', function (e) {
      if (e.target.matches('[data-box-gift-note], [data-box-gift-note-mobile]')) {
        state.giftNote = e.target.value || '';
        syncGiftInputs();
      }
    });

    initTemplateSlots();
    renderUI();
  });
})(window, document);

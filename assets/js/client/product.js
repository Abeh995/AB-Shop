/**
 * Storefront Product Detail Module (assets/js/client/product.js)
 * Declarative variant selector, swipe/thumb gallery, lightbox, sticky mobile buy bar, and add-to-cart feedback.
 */
(function (window, document) {
  'use strict';

  const ABClient = window.ABClient;
  if (!ABClient || !ABClient.behavior) return;

  // Behavior: Variant size/color radio selector
  ABClient.behavior.register('variant-selector', '[data-ab-variant-group], .variant-options', function (groupEl) {
    const selectedLabelEl = document.getElementById('selectedVariantLabel');
    const priceCurrentEl = document.getElementById('productPriceCurrent');
    const priceOldEl = document.getElementById('productPriceOld');
    const badgeDiscountEl = document.getElementById('productBadgeDiscount');
    const stageDiscountEl = document.getElementById('productStageDiscount');
    const stockInfoEl = document.getElementById('productStockInfo');
    const qtyInputEl = document.getElementById('productQtyInput');
    const addBtnEl = document.getElementById('addToCartBtn');

    groupEl.querySelectorAll('.variant-chip input[type="radio"]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        groupEl.querySelectorAll('.variant-chip').forEach(function (chip) {
          chip.classList.remove('selected');
        });
        if (!radio.checked) return;

        const parentChip = radio.closest('.variant-chip');
        if (parentChip) parentChip.classList.add('selected');

        const labelText = radio.getAttribute('data-label') || '';
        if (selectedLabelEl) {
          selectedLabelEl.textContent = labelText;
        }

        const formattedPrice = radio.getAttribute('data-price-formatted');
        if (priceCurrentEl && formattedPrice) {
          priceCurrentEl.textContent = formattedPrice;
        }

        const oldPriceFormatted = radio.getAttribute('data-old-price-formatted') || '';
        const discountPct = parseInt(radio.getAttribute('data-discount-percent') || '0', 10);
        if (priceOldEl) {
          priceOldEl.textContent = oldPriceFormatted;
          priceOldEl.hidden = !oldPriceFormatted || discountPct <= 0;
        }
        if (badgeDiscountEl) {
          badgeDiscountEl.textContent = discountPct > 0 ? (ABClient.fmt.toFaDigits(discountPct) + '%-') : '';
          badgeDiscountEl.hidden = discountPct <= 0;
        }
        if (stageDiscountEl) {
          stageDiscountEl.textContent = discountPct > 0 ? (ABClient.fmt.toFaDigits(discountPct) + '% تخفیف') : '';
          stageDiscountEl.hidden = discountPct <= 0;
        }

        const stock = parseInt(radio.getAttribute('data-stock') || '0', 10);
        if (stockInfoEl) {
          if (stock <= 0) {
            stockInfoEl.innerHTML = '<span class="pdp-stock-pill pdp-stock-pill--out">این گزینه در حال حاضر ناموجود است</span>';
          } else if (stock <= 5) {
            stockInfoEl.innerHTML = '<span class="pdp-stock-pill pdp-stock-pill--low">فقط ' + ABClient.fmt.toFaDigits(stock) + ' عدد باقی مانده</span>';
          } else {
            stockInfoEl.innerHTML = '<span class="pdp-stock-pill pdp-stock-pill--ok">موجود در انبار</span>';
          }
        }

        if (addBtnEl) {
          if (stock <= 0) {
            addBtnEl.disabled = true;
            addBtnEl.textContent = 'این گزینه ناموجود است';
          } else {
            addBtnEl.disabled = false;
            addBtnEl.textContent = 'افزودن به سبد خرید';
          }
        }

        if (qtyInputEl) {
          const newMax = Math.min(Math.max(1, stock), 20);
          qtyInputEl.setAttribute('max', String(newMax));
          const currentQty = parseInt(qtyInputEl.value, 10) || 1;
          if (currentQty > newMax) {
            qtyInputEl.value = String(newMax);
          }
        }

        ABClient.events.emit('variant:changed', {
          variantId: radio.value,
          stock: stock,
          priceFormatted: formattedPrice || '',
          label: labelText
        });
      });
    });
  });

  // Behavior: Swipeable + thumbnail-synced product gallery
  ABClient.behavior.register('product-gallery', '[data-ab-gallery]', function (galleryEl) {
    const track = galleryEl.querySelector('[data-ab-gallery-track]');
    const slides = Array.from(galleryEl.querySelectorAll('.pdp-slide'));
    const thumbs = Array.from(galleryEl.querySelectorAll('.pdp-thumb[data-slide-index]'));
    const dots = Array.from(galleryEl.querySelectorAll('.pdp-dot[data-slide-index]'));
    const counterEl = galleryEl.querySelector('[data-ab-gallery-counter]');
    if (!track || !slides.length) return;

    let activeIndex = 0;

    function setActive(index) {
      activeIndex = Math.max(0, Math.min(index, slides.length - 1));
      slides.forEach(function (slide, idx) {
        slide.classList.toggle('is-active', idx === activeIndex);
      });
      thumbs.forEach(function (thumb, idx) {
        thumb.classList.toggle('active', idx === activeIndex);
      });
      dots.forEach(function (dot, idx) {
        dot.classList.toggle('is-active', idx === activeIndex);
      });
      if (counterEl) {
        counterEl.textContent = ABClient.fmt.toFaDigits(activeIndex + 1) + ' / ' + ABClient.fmt.toFaDigits(slides.length);
      }
    }

    function goToSlide(index) {
      const target = slides[index];
      if (!target) return;
      track.scrollTo({ left: target.offsetLeft, behavior: 'smooth' });
      setActive(index);
    }

    thumbs.forEach(function (thumb) {
      thumb.addEventListener('click', function () {
        const idx = parseInt(thumb.getAttribute('data-slide-index') || '0', 10);
        goToSlide(idx);
      });
    });

    dots.forEach(function (dot) {
      dot.addEventListener('click', function () {
        const idx = parseInt(dot.getAttribute('data-slide-index') || '0', 10);
        goToSlide(idx);
      });
    });

    if (slides.length > 1 && 'IntersectionObserver' in window) {
      const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting && entry.intersectionRatio >= 0.6) {
            const idx = parseInt(entry.target.getAttribute('data-slide-index') || '0', 10);
            setActive(idx);
          }
        });
      }, { root: track, threshold: 0.6 });

      slides.forEach(function (slide) {
        observer.observe(slide);
      });
    }
  });

  // Behavior: Glass Lightbox for product images
  ABClient.behavior.register('product-lightbox', '[data-ab-lightbox]', function (lightboxEl) {
    const galleryEl = document.querySelector('[data-ab-gallery]');
    const openBtn = document.querySelector('[data-ab-lightbox-open]');
    const closeBtn = lightboxEl.querySelector('[data-ab-lightbox-close]');
    const prevBtn = lightboxEl.querySelector('[data-ab-lightbox-prev]');
    const nextBtn = lightboxEl.querySelector('[data-ab-lightbox-next]');
    const imgEl = lightboxEl.querySelector('[data-ab-lightbox-img]');
    const counterEl = lightboxEl.querySelector('[data-ab-lightbox-counter]');
    if (!galleryEl || !openBtn || !imgEl) return;

    const slideImgs = Array.from(galleryEl.querySelectorAll('.pdp-slide img'));
    if (!slideImgs.length) return;

    let currentIdx = 0;

    function render(idx) {
      currentIdx = (idx + slideImgs.length) % slideImgs.length;
      const source = slideImgs[currentIdx];
      imgEl.src = source.getAttribute('data-lightbox-src') || source.currentSrc || source.src;
      imgEl.alt = source.alt || '';
      if (counterEl) {
        counterEl.textContent = ABClient.fmt.toFaDigits(currentIdx + 1) + ' / ' + ABClient.fmt.toFaDigits(slideImgs.length);
      }
    }

    function openLightbox() {
      const activeSlide = galleryEl.querySelector('.pdp-slide.is-active');
      const idx = activeSlide ? parseInt(activeSlide.getAttribute('data-slide-index') || '0', 10) : 0;
      render(idx);
      lightboxEl.classList.add('is-open');
      lightboxEl.setAttribute('aria-hidden', 'false');
    }

    function closeLightbox() {
      lightboxEl.classList.remove('is-open');
      lightboxEl.setAttribute('aria-hidden', 'true');
    }

    openBtn.addEventListener('click', openLightbox);
    if (closeBtn) closeBtn.addEventListener('click', closeLightbox);
    if (prevBtn) prevBtn.addEventListener('click', function () { render(currentIdx - 1); });
    if (nextBtn) nextBtn.addEventListener('click', function () { render(currentIdx + 1); });

    lightboxEl.addEventListener('click', function (e) {
      if (e.target === lightboxEl) closeLightbox();
    });

    document.addEventListener('keydown', function onKey(e) {
      if (!document.body.contains(lightboxEl)) {
        document.removeEventListener('keydown', onKey);
        return;
      }
      if (!lightboxEl.classList.contains('is-open')) return;
      if (e.key === 'Escape') closeLightbox();
      if (e.key === 'ArrowRight' && prevBtn) render(currentIdx - 1);
      if (e.key === 'ArrowLeft' && nextBtn) render(currentIdx + 1);
    });
  });

  // Behavior: Sticky Mobile Buy Bar synced with main Add-to-Cart CTA
  ABClient.behavior.register('pdp-mobile-bar', '[data-ab-pdp-mobile-bar]', function (barEl) {
    const mainForm = document.getElementById('addToCartForm');
    const mainBtn = document.getElementById('addToCartBtn');
    const barBtn = document.getElementById('mobileBarCta');
    const barPrice = document.getElementById('mobileBarPrice');
    const barVariant = document.getElementById('mobileBarVariant');
    if (!mainForm || !mainBtn || !barBtn) return;

    barBtn.addEventListener('click', function () {
      if (barBtn.disabled) return;
      if (typeof mainForm.requestSubmit === 'function') {
        mainForm.requestSubmit();
      } else {
        mainBtn.click();
      }
    });

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          barEl.classList.toggle('is-visible', !entry.isIntersecting);
        });
      }, { threshold: 0.1 });
      observer.observe(mainBtn);
    }

    ABClient.events.on('variant:changed', function (detail) {
      if (!detail || !document.body.contains(barEl)) return;
      if (barPrice && detail.priceFormatted) barPrice.textContent = detail.priceFormatted;
      if (barVariant && detail.label) barVariant.textContent = detail.label;
      barBtn.disabled = detail.stock <= 0;
      barBtn.textContent = detail.stock <= 0 ? 'ناموجود' : 'افزودن به سبد';
    });
  });

  // Guarded module-level feedback listener prevents subscription accumulation across mounts
  const addFormStates = new WeakMap();
  ABClient.events.on('async-form:done', function (detail) {
    if (!detail || !detail.form) return;
    const state = addFormStates.get(detail.form);
    if (!state) return;

    window.clearTimeout(state.restoreTimer);
    if (detail.ok) {
      state.btn.textContent = 'به سبد اضافه شد ✓';
      state.restoreTimer = window.setTimeout(function () {
        state.btn.textContent = state.originalText;
      }, 1500);
    } else {
      state.btn.textContent = state.originalText;
    }
  });

  // Button label state feedback for product Add-to-Cart async form
  ABClient.behavior.register('product-add-feedback', '#addToCartForm[data-ab-async-form]', function (formEl) {
    const btn = formEl.querySelector('button[type="submit"]');
    if (!btn) return;

    const state = {
      btn: btn,
      originalText: btn.textContent,
      restoreTimer: null
    };
    addFormStates.set(formEl, state);

    formEl.addEventListener('submit', function () {
      const qtyInput = document.getElementById('productQtyInput');
      if (qtyInput) {
        const maxVal = parseInt(qtyInput.getAttribute('max') || '0', 10);
        const rawVal = parseInt(qtyInput.value || '1', 10);
        if (maxVal > 0 && rawVal > maxVal) {
          qtyInput.value = String(maxVal);
          if (ABClient.toast && typeof ABClient.toast.show === 'function') {
            ABClient.toast.show('حداکثر موجودی قابل سفارش ' + ABClient.fmt.toFaDigits(maxVal) + ' عدد است و تعداد تنظیم شد.', 'info');
          }
        }
      }
      window.clearTimeout(state.restoreTimer);
      state.originalText = btn.textContent;
      btn.textContent = 'در حال افزودن...';
    });
  });
})(window, document);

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

        const purchaseRowEl = document.getElementById('pdpPurchaseRow');
        const notifyBoxEl = document.getElementById('pdpNotifyBox');
        const altBoxEl = document.getElementById('pdpAltBox');
        const notifyBtnEl = document.getElementById('pdpNotifyBtn');
        const notifyTitleEl = document.getElementById('pdpNotifyTitle');
        const notifySocialEl = document.getElementById('pdpNotifySocial');

        if (purchaseRowEl) purchaseRowEl.hidden = stock <= 0;
        if (notifyBoxEl) notifyBoxEl.hidden = stock > 0;
        if (altBoxEl) altBoxEl.hidden = stock > 0;

        if (stock <= 0 && notifyBoxEl) {
          const isSubscribed = radio.getAttribute('data-subscribed') === '1';
          const waitlistCount = parseInt(radio.getAttribute('data-waitlist-count') || '0', 10);
          const socialMin = parseInt(notifyBoxEl.getAttribute('data-social-proof-min') || '3', 10);

          if (notifyTitleEl) {
            notifyTitleEl.textContent = 'گزینه «' + labelText + '» فعلاً ناموجود است';
          }
          if (notifyBtnEl) {
            notifyBtnEl.setAttribute('data-variant-id', radio.value);
            notifyBtnEl.setAttribute('data-subscribed', isSubscribed ? '1' : '0');
            notifyBtnEl.classList.toggle('c-btn--outline', isSubscribed);
            notifyBtnEl.classList.toggle('c-btn--primary', !isSubscribed);
            notifyBtnEl.classList.toggle('is-subscribed', isSubscribed);
            notifyBtnEl.textContent = isSubscribed ? 'در لیست انتظار هستید (لغو اطلاع‌رسانی)' : 'موجود شد خبرم کن';
          }
          if (notifySocialEl) {
            notifySocialEl.hidden = waitlistCount < socialMin;
            if (waitlistCount >= socialMin) {
              notifySocialEl.textContent = ABClient.fmt.toFaDigits(waitlistCount) + ' نفر منتظر موجود شدن هستند';
            }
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
    const progressEl = galleryEl.parentElement ? galleryEl.parentElement.querySelector('[data-ab-gallery-progress]') : null;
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
      if (progressEl && slides.length > 0) {
        progressEl.style.width = (((activeIndex + 1) / slides.length) * 100) + '%';
      }
      if (counterEl) {
        counterEl.textContent = ABClient.fmt.toFaDigits(activeIndex + 1) + ' / ' + ABClient.fmt.toFaDigits(slides.length);
      }
    }

    setActive(0);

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
    galleryEl.querySelectorAll('.pdp-slide img').forEach(function (slideImg) {
      slideImg.addEventListener('click', function () {
        if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
          openLightbox();
        }
      });
    });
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

  // Behavior: Group Siblings Thumbnail Swatch Label Preview
  ABClient.behavior.register('pdp-sibling-preview', '[data-ab-sibling-preview]', function (rootEl) {
    const labelEl = rootEl.querySelector('[data-ab-sibling-label]');
    if (!labelEl) return;
    const defaultLabel = labelEl.getAttribute('data-default-label') || labelEl.textContent || '';

    rootEl.addEventListener('pointerenter', function (e) {
      const swatch = e.target.closest('[data-sibling-name]');
      if (!swatch) return;
      labelEl.textContent = swatch.getAttribute('data-sibling-name') || defaultLabel;
    }, true);

    rootEl.addEventListener('pointerleave', function () {
      labelEl.textContent = defaultLabel;
    });

    rootEl.addEventListener('focusin', function (e) {
      const swatch = e.target.closest('[data-sibling-name]');
      if (!swatch) return;
      labelEl.textContent = swatch.getAttribute('data-sibling-name') || defaultLabel;
    });

    rootEl.addEventListener('focusout', function () {
      labelEl.textContent = defaultLabel;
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

    barEl.classList.remove('is-visible');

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
          const isPassedAbove = window.scrollY > 40 && !entry.isIntersecting && entry.boundingClientRect.bottom < 0;
          barEl.classList.toggle('is-visible', isPassedAbove);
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

  // Behavior: Desktop interactive lens zoom on click + mouse pan
  ABClient.behavior.register('product-zoom', '[data-ab-zoom-stage]', function (stageEl) {
    if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

    function updateOrigin(e) {
      const activeImg = stageEl.querySelector('.pdp-slide.is-active img');
      if (!activeImg) return;
      const rect = stageEl.getBoundingClientRect();
      const xPct = Math.max(0, Math.min(100, ((e.clientX - rect.left) / rect.width) * 100));
      const yPct = Math.max(0, Math.min(100, ((e.clientY - rect.top) / rect.height) * 100));
      activeImg.style.transformOrigin = xPct.toFixed(1) + '% ' + yPct.toFixed(1) + '%';
    }

    function resetZoom() {
      stageEl.classList.remove('is-zooming');
      stageEl.querySelectorAll('.pdp-slide img').forEach(function (img) {
        img.style.transformOrigin = '';
      });
    }

    stageEl.addEventListener('click', function (e) {
      if (e.target.closest('button, a')) return;
      const zooming = stageEl.classList.toggle('is-zooming');
      if (zooming) {
        updateOrigin(e);
      } else {
        resetZoom();
      }
    });

    stageEl.addEventListener('mousemove', function (e) {
      if (!stageEl.classList.contains('is-zooming')) return;
      updateOrigin(e);
    });

    stageEl.addEventListener('mouseleave', resetZoom);
  });

  // Behavior: Native share or clipboard copy fallback
  ABClient.behavior.register('product-share', '[data-ab-share]', function (btnEl) {
    btnEl.addEventListener('click', function () {
      const shareTitle = btnEl.getAttribute('data-share-title') || document.title;
      const shareUrl = window.location.href;
      if (navigator.share) {
        navigator.share({ title: shareTitle, url: shareUrl }).catch(function () {});
        return;
      }
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard.writeText(shareUrl).then(function () {
          if (ABClient.toast && typeof ABClient.toast.show === 'function') {
            ABClient.toast.show('لینک محصول در حافظه کپی شد.', 'success');
          }
        }).catch(function () {});
      }
    });
  });

  // Behavior: Desktop sliding tabs & Mobile accordions
  ABClient.behavior.register('pdp-tabs', '[data-ab-pdp-tabs]', function (rootEl) {
    const tabBtns = Array.from(rootEl.querySelectorAll('[data-pdp-tab]'));
    const panels = Array.from(rootEl.querySelectorAll('[data-pdp-panel]'));
    const accTriggers = Array.from(rootEl.querySelectorAll('[data-pdp-acc-trigger]'));
    if (!panels.length) return;

    function selectPdpKnowledgePanel(key) {
      tabBtns.forEach(function (btn) {
        const active = btn.getAttribute('data-pdp-tab') === key;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      panels.forEach(function (panel) {
        const active = panel.getAttribute('data-pdp-panel') === key;
        panel.classList.toggle('is-active', active);
      });
      accTriggers.forEach(function (trig) {
        const active = trig.getAttribute('data-pdp-acc-trigger') === key;
        trig.setAttribute('aria-expanded', active ? 'true' : 'false');
      });
    }

    tabBtns.forEach(function (btn, idx) {
      btn.addEventListener('click', function () {
        selectPdpKnowledgePanel(btn.getAttribute('data-pdp-tab'));
      });
      btn.addEventListener('keydown', function (e) {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
        e.preventDefault();
        const dir = e.key === 'ArrowLeft' ? 1 : -1;
        const nextBtn = tabBtns[(idx + dir + tabBtns.length) % tabBtns.length];
        if (nextBtn) {
          nextBtn.focus();
          selectPdpKnowledgePanel(nextBtn.getAttribute('data-pdp-tab'));
        }
      });
    });

    accTriggers.forEach(function (trig) {
      trig.addEventListener('click', function () {
        const key = trig.getAttribute('data-pdp-acc-trigger');
        const panel = panels.find(function (p) { return p.getAttribute('data-pdp-panel') === key; });
        if (!panel) return;
        const nextOpen = !panel.classList.contains('is-active');
        panel.classList.toggle('is-active', nextOpen);
        trig.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
      });
    });
  });

  // Behavior: Back-in-Stock Waitlist Subscription (one-click for logged-in customers)
  ABClient.behavior.register('stock-notify', '[data-ab-stock-notify]', function (boxEl) {
    const productId = boxEl.getAttribute('data-product-id') || '';
    const redirectUrl = boxEl.getAttribute('data-redirect') || window.location.pathname;
    const csrfToken = boxEl.getAttribute('data-csrf') || '';
    const socialEl = document.getElementById('pdpNotifySocial');
    const buttons = boxEl.querySelectorAll('#pdpNotifyBtn, #pdpNotifyAnyBtn');

    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.disabled) return;
        const isAnyBtn = btn.id === 'pdpNotifyAnyBtn';
        const variantId = btn.getAttribute('data-variant-id') || '';
        const currentlySubscribed = btn.getAttribute('data-subscribed') === '1';
        const action = currentlySubscribed ? 'unsubscribe' : 'subscribe';

        const prevText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'در حال ثبت...';

        const body = new URLSearchParams();
        body.set('csrf_token', csrfToken);
        body.set('product_id', productId);
        body.set('variant_id', variantId);
        body.set('action', action);
        body.set('redirect', redirectUrl);

        fetch('/ajax/stock_notify_toggle.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: body.toString()
        })
          .then(function (res) {
            return res.json().then(function (data) {
              return { status: res.status, data: data };
            });
          })
          .then(function (result) {
            const data = result.data || {};
            if (result.status === 401 && data.login_url) {
              window.location.href = data.login_url;
              return;
            }
            if (!data.ok) {
              if (ABClient.toast) ABClient.toast.show(data.message || 'خطا در ثبت درخواست.', 'error');
              btn.textContent = prevText;
              return;
            }

            const nowSub = !!data.subscribed;
            btn.setAttribute('data-subscribed', nowSub ? '1' : '0');
            btn.classList.toggle('is-subscribed', nowSub);

            if (isAnyBtn) {
              btn.textContent = nowSub
                ? 'در انتظار موجودی هر سایز/رنگی هستید (لغو)'
                : 'هر سایز یا رنگی موجود شد خبرم کن';
            } else {
              btn.classList.toggle('c-btn--outline', nowSub);
              btn.classList.toggle('c-btn--primary', !nowSub);
              btn.textContent = nowSub
                ? 'در لیست انتظار هستید (لغو اطلاع‌رسانی)'
                : 'موجود شد خبرم کن';

              if (variantId !== '') {
                const radio = document.querySelector('#variantOptions input[type="radio"][value="' + variantId + '"]');
                if (radio) {
                  radio.setAttribute('data-subscribed', nowSub ? '1' : '0');
                  radio.setAttribute('data-waitlist-count', String(data.target_count || 0));
                }
              }
            }

            if (socialEl && !isAnyBtn) {
              const cnt = parseInt(data.target_count || '0', 10);
              const min = parseInt(data.social_proof_min || boxEl.getAttribute('data-social-proof-min') || '3', 10);
              socialEl.hidden = cnt < min;
              if (cnt >= min) {
                socialEl.textContent = ABClient.fmt.toFaDigits(cnt) + ' نفر منتظر موجود شدن هستند';
              }
            }

            if (ABClient.toast && data.message) {
              ABClient.toast.show(data.message, 'success');
            }
          })
          .catch(function () {
            btn.textContent = prevText;
            if (ABClient.toast) ABClient.toast.show('خطای ارتباط با سرور.', 'error');
          })
          .finally(function () {
            btn.disabled = false;
          });
      });
    });
  });
})(window, document);

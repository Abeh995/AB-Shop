/**
 * AB-Socks Storefront Client Runtime (assets/js/ab-client.js)
 * Standalone Vanilla JS framework for customer storefront pages (zero admin leakage).
 * Exposes window.ABClient namespace with formatters, EventBus, API client, toasts,
 * clipboard helper, and WeakSet-guarded declarative behavior registry.
 */

(function (window, document) {
  'use strict';

  const ABClient = window.ABClient || {};

  // Breakpoints mirrored in assets/css/client-tokens.css (verified by tools/verify.php)
  ABClient.bp = { sm: 640, md: 860, lg: 1180 };

  // =========================================================================
  // 1. Formatters (ABClient.fmt)
  // =========================================================================
  ABClient.fmt = {
    toFaDigits: function (str) {
      if (str === null || str === undefined) return '';
      const fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
      return String(str).replace(/[0-9]/g, function (d) {
        return fa[Number(d)];
      });
    },

    price: function (amount, unit) {
      const label = unit === undefined ? 'تومان' : unit;
      if (amount === null || amount === undefined || amount === '' || isNaN(Number(amount))) {
        return '—';
      }
      const formatted = Number(amount).toLocaleString('en-US');
      const faFormatted = ABClient.fmt.toFaDigits(formatted);
      return label ? faFormatted + ' ' + label : faFormatted;
    },

    bytes: function (bytes) {
      if (!bytes || isNaN(bytes) || bytes <= 0) return '۰ بایت';
      const k = 1024;
      const sizes = ['بایت', 'کیلوبایت', 'مگابایت', 'گیگابایت', 'ترابایت'];
      const i = Math.floor(Math.log(bytes) / Math.log(k));
      const val = (bytes / Math.pow(k, i)).toFixed(i === 0 ? 0 : 1);
      return ABClient.fmt.toFaDigits(val) + ' ' + sizes[i];
    },

    esc: function (str) {
      if (str === null || str === undefined) return '';
      return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    },

    normalize: function (str) {
      if (!str) return '';
      return String(str)
        .toLowerCase()
        .trim()
        .replace(/[\u064B-\u065F\u0670]/g, '')
        .replace(/ي/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/ة/g, 'ه')
        .replace(/[۰-۹]/g, function (d) {
          return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
        })
        .replace(/[\s\-_]+/g, ' ');
    }
  };

  // =========================================================================
  // 2. Pub/Sub EventBus (ABClient.events)
  // =========================================================================
  const eventListeners = new Map();

  ABClient.events = {
    on: function (eventName, handler) {
      if (typeof handler !== 'function') return function () {};
      if (!eventListeners.has(eventName)) {
        eventListeners.set(eventName, new Set());
      }
      eventListeners.get(eventName).add(handler);
      return function () {
        ABClient.events.off(eventName, handler);
      };
    },

    off: function (eventName, handler) {
      const set = eventListeners.get(eventName);
      if (set) {
        set.delete(handler);
      }
    },

    emit: function (eventName, detail) {
      const set = eventListeners.get(eventName);
      if (!set) return;
      set.forEach(function (fn) {
        try {
          fn(detail);
        } catch (err) {
          if (window.console && console.error) {
            console.error('[ABClient.events]', eventName, err);
          }
        }
      });
    }
  };

  // =========================================================================
  // 3. Accessible Toast Notifications (ABClient.toast)
  // =========================================================================
  ABClient.toast = {
    show: function (message, type, duration) {
      if (!message) return;
      const toastType = type || 'info';
      const ttl = typeof duration === 'number' ? duration : 3500;

      let container = document.getElementById('abClientToastContainer');
      if (!container) {
        container = document.createElement('div');
        container.id = 'abClientToastContainer';
        container.className = 'c-toast-container';
        container.setAttribute('aria-live', 'polite');
        container.setAttribute('aria-atomic', 'false');
        document.body.appendChild(container);
      }

      const item = document.createElement('div');
      item.className = 'c-toast c-toast--' + toastType;
      item.setAttribute('role', 'status');
      item.textContent = String(message);
      container.appendChild(item);

      const dismiss = function () {
        if (!item.parentNode) return;
        const reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reducedMotion) {
          item.remove();
          return;
        }
        item.classList.add('is-hiding');
        window.setTimeout(function () {
          if (item.parentNode) item.remove();
        }, 180);
      };

      item.addEventListener('click', dismiss);
      if (ttl > 0) {
        window.setTimeout(dismiss, ttl);
      }
    }
  };

  // =========================================================================
  // 4. CSRF-Aware API Client (ABClient.api)
  // =========================================================================
  ABClient.api = {
    csrfToken: function () {
      const meta = document.querySelector('meta[name="csrf-token"]');
      if (meta && meta.content) return meta.content;
      const input = document.querySelector('input[name="csrf_token"]');
      return input ? input.value : '';
    },

    get: function (url, opts) {
      const options = opts || {};
      return fetch(url, {
        method: 'GET',
        credentials: 'same-origin',
        signal: options.signal,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      }).then(function (res) {
        return res.json();
      });
    },

    post: function (url, payload, opts) {
      const options = opts || {};
      const token = ABClient.api.csrfToken();
      let body;

      if (payload instanceof FormData) {
        body = payload;
        if (token && !body.has('csrf_token')) {
          body.append('csrf_token', token);
        }
      } else if (payload instanceof URLSearchParams) {
        body = payload;
        if (token && !body.has('csrf_token')) {
          body.append('csrf_token', token);
        }
      } else {
        body = new URLSearchParams();
        if (payload && typeof payload === 'object') {
          Object.keys(payload).forEach(function (key) {
            if (payload[key] !== undefined && payload[key] !== null) {
              body.append(key, String(payload[key]));
            }
          });
        }
        if (token && !body.has('csrf_token')) {
          body.append('csrf_token', token);
        }
      }

      return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        signal: options.signal,
        body: body,
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Accept': 'application/json'
        }
      }).then(function (res) {
        return res.text().then(function (raw) {
          try {
            return JSON.parse(raw);
          } catch (e) {
            return {
              ok: false,
              message: res.ok ? 'پاسخ نامعتبر از سرور دریافت شد.' : 'خطا در ارتباط با سرور.'
            };
          }
        });
      });
    }
  };

  // =========================================================================
  // 5. Clipboard Utility (ABClient.clipboard)
  // =========================================================================
  ABClient.clipboard = {
    copy: function (text) {
      const value = text === null || text === undefined ? '' : String(text);
      if (!value) return Promise.resolve(false);

      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        return navigator.clipboard.writeText(value).then(function () {
          return true;
        }).catch(function () {
          return legacyCopy(value);
        });
      }
      return Promise.resolve(legacyCopy(value));
    }
  };

  const legacyCopy = function (value) {
    try {
      const textarea = document.createElement('textarea');
      textarea.value = value;
      textarea.setAttribute('readonly', '');
      textarea.style.position = 'fixed';
      textarea.style.opacity = '0';
      document.body.appendChild(textarea);
      textarea.select();
      const copied = document.execCommand('copy');
      textarea.remove();
      return Boolean(copied);
    } catch (e) {
      return false;
    }
  };

  // =========================================================================
  // 6. Declarative Behavior Registry (ABClient.behavior)
  // =========================================================================
  const behaviorRegistry = [];

  ABClient.behavior = {
    register: function (name, selector, setupFn) {
      if (!name || !selector || typeof setupFn !== 'function') return;
      const entry = {
        name: name,
        selector: selector,
        setup: setupFn,
        mounted: new WeakSet()
      };
      behaviorRegistry.push(entry);

      if (document.readyState !== 'loading') {
        mountSingleEntry(entry, document);
      }
    },

    mount: function (root) {
      const scope = root && typeof root.querySelectorAll === 'function' ? root : document;
      behaviorRegistry.forEach(function (entry) {
        mountSingleEntry(entry, scope);
      });
    }
  };

  const mountSingleEntry = function (entry, scope) {
    if (scope !== document && typeof scope.matches === 'function' && scope.matches(entry.selector)) {
      if (!entry.mounted.has(scope)) {
        entry.mounted.add(scope);
        entry.setup(scope);
      }
    }
    scope.querySelectorAll(entry.selector).forEach(function (el) {
      if (entry.mounted.has(el)) return;
      entry.mounted.add(el);
      entry.setup(el);
    });
  };

  // =========================================================================
  // 7. Global Declarative Storefront Behaviors
  // =========================================================================

  // Sync cart badges globally whenever cart:updated fires
  ABClient.events.on('cart:updated', function (detail) {
    const count = detail && typeof detail.cartCount !== 'undefined' ? Number(detail.cartCount) : null;
    if (count === null || isNaN(count)) return;

    const headerCounter = document.getElementById('cartCount');
    if (headerCounter) {
      headerCounter.textContent = String(count);
      headerCounter.hidden = count <= 0;
    }

    const dockBadge = document.getElementById('dockCartBadge');
    if (dockBadge) {
      dockBadge.textContent = ABClient.fmt.toFaDigits(count);
      dockBadge.hidden = count <= 0;
      dockBadge.classList.toggle('has-items', count > 0);
    }

    const desktopBadge = document.getElementById('desktopCartBadge');
    if (desktopBadge) {
      desktopBadge.textContent = ABClient.fmt.toFaDigits(count);
      desktopBadge.hidden = count <= 0;
      desktopBadge.classList.toggle('has-items', count > 0);
    }

    const cartCountPill = document.querySelector('[data-ab-cart-count-pill], .c-cart-count-pill');
    if (cartCountPill) {
      if (count <= 0) {
        cartCountPill.hidden = true;
      } else {
        cartCountPill.textContent = ABClient.fmt.toFaDigits(count) + ' کالا';
        cartCountPill.hidden = false;
      }
    }

    const fs = detail && detail.freeShipping ? detail.freeShipping : null;
    if (fs && fs.bar_enabled) {
      const bars = document.querySelectorAll('[data-ab-free-shipping-bar]');
      bars.forEach(function (bar) {
        const isFree = !!fs.is_free;
        const cur = Number(fs.current_units || 0);
        const target = Math.max(1, Number(fs.target_units || 4));
        const rem = Math.max(0, Number(fs.remaining_units || 0));
        const pct = Math.max(0, Math.min(100, Number(fs.percent || 0)));

        bar.classList.toggle('is-unlocked', isFree);
        bar.classList.toggle('is-partial', !isFree && cur > 0);
        bar.classList.toggle('is-empty', !isFree && cur === 0);
        bar.style.setProperty('--fs-pct', pct + '%');

        const track = bar.querySelector('[data-fs-track]');
        if (track) track.setAttribute('aria-valuenow', String(pct));

        const textEl = bar.querySelector('[data-fs-text]');
        if (textEl) {
          if (isFree) {
            textEl.textContent = 'ارسال رایگان برای کل سفارش شما فعال شد! از اینجا به بعد هر چی اضافه کنی بدون هزینه ارسال میاد';
          } else if (cur > 0) {
            textEl.textContent = ABClient.fmt.toFaDigits(cur) + ' از ' + ABClient.fmt.toFaDigits(target) + ' جفت تا ارسال رایگان (فقط ' + ABClient.fmt.toFaDigits(rem) + ' جفت دیگر یا ساخت باکس!)';
          } else {
            textEl.textContent = 'با ساخت باکس ' + ABClient.fmt.toFaDigits(target) + ' جفتی یا خرید ' + ABClient.fmt.toFaDigits(target) + ' جفت جوراب، ارسال رایگان بگیرید';
          }
        }

        const cta = bar.querySelector('[data-fs-cta]');
        if (cta) cta.hidden = isFree;
      });
    }
  });

  // Behavior 1: Mobile Nav Drawer
  ABClient.behavior.register('nav-drawer', '[data-ab-nav-toggle]', function (toggleBtn) {
    const targetSelector = toggleBtn.getAttribute('data-ab-nav-toggle') || '#mainNav';
    const navEl = document.querySelector(targetSelector) || document.getElementById('mainNav');
    if (!navEl) return;

    const setOpen = function (open) {
      navEl.classList.toggle('open', open);
      toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    toggleBtn.addEventListener('click', function () {
      setOpen(!navEl.classList.contains('open'));
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && navEl.classList.contains('open')) {
        setOpen(false);
        toggleBtn.focus();
      }
    });
  });

  // Behavior 2: Live Header Search Panel & Autocomplete (supports mobile panel + desktop hub dropdown)
  ABClient.behavior.register('live-search', '[data-ab-live-search]', function (formEl) {
    const panelEl = formEl.closest('#searchBarPanel');
    const toggleBtns = panelEl ? Array.from(document.querySelectorAll('[data-ab-search-toggle]')) : [];
    const inputEl = formEl.querySelector('[data-ab-search-input], #searchBarInput, input[type="search"]');
    const spinnerEl = formEl.querySelector('[data-ab-search-spinner], #searchSpinner');
    const clearBtn = formEl.querySelector('[data-ab-search-clear], #searchClearBtn');
    const suggestionsEl = formEl.querySelector('[data-ab-search-suggestions], #searchSuggestions');
    if (!inputEl || !suggestionsEl) return;

    const liveEnabled = formEl.getAttribute('data-live-enabled') !== '0';
    const minChars = parseInt(formEl.getAttribute('data-min-chars') || '2', 10);
    let debounceTimer = null;
    let abortCtrl = null;
    const cache = {};
    let activeIdx = -1;

    if (clearBtn) {
      clearBtn.hidden = inputEl.value.length === 0;
    }

    const hideSuggestions = function () {
      suggestionsEl.hidden = true;
      inputEl.setAttribute('aria-expanded', 'false');
      activeIdx = -1;
    };

    const togglePanel = function (forceState, scrollTop) {
      if (!panelEl) return;
      const next = typeof forceState === 'boolean' ? forceState : !panelEl.classList.contains('open');
      panelEl.classList.toggle('open', next);
      toggleBtns.forEach(function (btn) {
        btn.setAttribute('aria-expanded', next ? 'true' : 'false');
      });
      if (next) {
        if (scrollTop) window.scrollTo({ top: 0, behavior: 'smooth' });
        inputEl.focus();
      } else {
        hideSuggestions();
      }
    };

    if (panelEl) {
      toggleBtns.forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          if (btn.tagName === 'A') e.preventDefault();
          togglePanel();
        });
      });

      document.querySelectorAll('[data-ab-dock-search]').forEach(function (dockSearchLink) {
        dockSearchLink.addEventListener('click', function (e) {
          if (window.location.pathname === '/search') {
            e.preventDefault();
            const hubInput = document.getElementById('searchHubInput');
            if (hubInput) {
              hubInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
              window.setTimeout(function () { hubInput.focus({ preventScroll: true }); }, 160);
            } else {
              togglePanel(true, true);
            }
          }
        });
      });

      ABClient.events.on('search:toggle', function (opts) {
        togglePanel(opts && opts.open, Boolean(opts && opts.scrollTop));
      });
    }

    const highlight = function (text, query) {
      const raw = String(text === null || text === undefined ? '' : text);
      const qRaw = String(query === null || query === undefined ? '' : query).trim();
      if (!qRaw) return ABClient.fmt.esc(raw);
      const escapedPattern = qRaw.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      const parts = raw.split(new RegExp('(' + escapedPattern + ')', 'gi'));
      let out = '';
      for (let i = 0; i < parts.length; i++) {
        const part = parts[i];
        if (!part) continue;
        out += (i % 2 === 1) ? ('<mark>' + ABClient.fmt.esc(part) + '</mark>') : ABClient.fmt.esc(part);
      }
      return out;
    };

    const renderList = function (data, query) {
      const esc = ABClient.fmt.esc;
      let html = '';
      const hasCats = Array.isArray(data.categories) && data.categories.length > 0;
      const hasProds = Array.isArray(data.results) && data.results.length > 0;

      if (!hasCats && !hasProds) {
        html = '<div class="search-empty">محصولی مطابق با «<strong>' + esc(query) + '</strong>» یافت نشد.</div>';
      } else {
        if (hasCats) {
          html += '<div class="search-suggest-cats"><span class="search-suggest-cat-label">دسته‌بندی‌ها:</span>';
          data.categories.forEach(function (cat) {
            html += '<a href="' + esc(cat.url) + '" class="search-suggest-cat-pill search-nav-item" role="option">' + esc(cat.name) + '</a>';
          });
          html += '</div>';
        }
        if (hasProds) {
          data.results.forEach(function (prod) {
            const stockBadge = prod.in_stock ? '' : '<span class="search-suggest-stockout">ناموجود</span>';
            const oldPrice = prod.old_price_formatted ? '<div class="search-suggest-oldprice">' + esc(prod.old_price_formatted) + '</div>' : '';
            html += '<a href="' + esc(prod.url) + '" class="search-suggest-item search-nav-item" role="option">';
            html += '<img src="' + esc(prod.image) + '" alt="' + esc(prod.name) + '" class="search-suggest-thumb" width="48" height="48" loading="lazy">';
            html += '<div class="search-suggest-info">';
            html += '<div class="search-suggest-title">' + highlight(prod.name, query) + '</div>';
            html += '<div class="search-suggest-meta"><span class="search-suggest-cat">' + esc(prod.category_name) + '</span>';
            if (prod.discount_percent > 0) {
              html += '<span class="c-badge c-badge--discount">' + ABClient.fmt.toFaDigits(prod.discount_percent) + '%-</span>';
            }
            html += '</div></div>';
            html += '<div class="search-suggest-pricing"><div class="search-suggest-price">' + esc(prod.price_formatted) + '</div>' + oldPrice + stockBadge + '</div>';
            html += '</a>';
          });
        }
        html += '<a href="/search?q=' + encodeURIComponent(query) + '" class="search-view-all search-nav-item" role="option">مشاهده همه نتایج (' + ABClient.fmt.toFaDigits(data.total) + ' محصول) ←</a>';
      }

      suggestionsEl.innerHTML = html;
      suggestionsEl.hidden = false;
      inputEl.setAttribute('aria-expanded', 'true');
      activeIdx = -1;
    };

    const runQuery = function (val) {
      if (!liveEnabled) return;
      const q = val.trim();
      if (q.length < minChars) {
        if (abortCtrl) abortCtrl.abort();
        if (spinnerEl) spinnerEl.hidden = true;
        hideSuggestions();
        return;
      }

      if (cache[q]) {
        if (spinnerEl) spinnerEl.hidden = true;
        renderList(cache[q], q);
        return;
      }

      if (spinnerEl) spinnerEl.hidden = false;
      if (abortCtrl) abortCtrl.abort();
      abortCtrl = new AbortController();

      ABClient.api.get('/ajax/search_suggest.php?q=' + encodeURIComponent(q), { signal: abortCtrl.signal })
        .then(function (data) {
          if (spinnerEl) spinnerEl.hidden = true;
          if (data && data.ok) {
            cache[q] = data;
            if (inputEl.value.trim() === q) {
              renderList(data, q);
            }
          }
        })
        .catch(function (err) {
          if (!err || err.name !== 'AbortError') {
            if (spinnerEl) spinnerEl.hidden = true;
          }
        });
    };

    inputEl.addEventListener('input', function () {
      const val = inputEl.value;
      if (clearBtn) clearBtn.hidden = val.length === 0;
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(function () {
        runQuery(val);
      }, 250);
    });

    inputEl.addEventListener('focus', function () {
      const val = inputEl.value.trim();
      if (val.length >= minChars && suggestionsEl.hidden) {
        runQuery(val);
      }
    });

    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        inputEl.value = '';
        clearBtn.hidden = true;
        hideSuggestions();
        inputEl.focus();
      });
    }

    inputEl.addEventListener('keydown', function (e) {
      const items = suggestionsEl.querySelectorAll('.search-nav-item');
      if (!items.length || suggestionsEl.hidden) return;
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIdx = (activeIdx + 1) % items.length;
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = (activeIdx - 1 + items.length) % items.length;
      } else if (e.key === 'Enter' && activeIdx >= 0 && items[activeIdx]) {
        e.preventDefault();
        window.location.href = items[activeIdx].getAttribute('href');
        return;
      } else if (e.key === 'Escape') {
        e.stopPropagation();
        hideSuggestions();
        return;
      } else {
        return;
      }

      items.forEach(function (el, idx) {
        const active = idx === activeIdx;
        el.classList.toggle('is-active', active);
        if (active) {
          el.setAttribute('aria-selected', 'true');
          el.scrollIntoView({ block: 'nearest' });
        } else {
          el.removeAttribute('aria-selected');
        }
      });
    });

    document.addEventListener('click', function (e) {
      if (!formEl.contains(e.target)) {
        hideSuggestions();
      }
      if (panelEl && panelEl.classList.contains('open')) {
        const clickedToggle = toggleBtns.some(function (btn) {
          return btn.contains(e.target);
        });
        if (!panelEl.contains(e.target) && !clickedToggle) {
          togglePanel(false);
        }
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && panelEl && panelEl.classList.contains('open') && suggestionsEl.hidden) {
        togglePanel(false);
      }
    });
  });

  // Global "/" shortcut to focus search input (hub input on /search, or header quick-search elsewhere)
  document.addEventListener('keydown', function (e) {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
    const target = e.target;
    if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)) {
      return;
    }
    const hubInput = document.querySelector('[data-ab-hub-input]');
    if (hubInput) {
      e.preventDefault();
      hubInput.focus();
      return;
    }
    const desktopDropdown = document.querySelector('.desktop-hub-dropdown--search');
    const desktopInput = desktopDropdown ? desktopDropdown.querySelector('[data-ab-search-input]') : null;
    if (desktopDropdown && desktopInput && window.matchMedia && window.matchMedia('(min-width: 861px)').matches) {
      e.preventDefault();
      desktopDropdown.classList.remove('is-dismissed');
      desktopDropdown.classList.add('is-open');
      const link = desktopDropdown.querySelector('[data-ab-desktop-search-link]');
      if (link) link.setAttribute('aria-expanded', 'true');
      desktopInput.focus();
      return;
    }
    const mobileToggle = document.querySelector('[data-ab-search-toggle]');
    const mobilePanel = document.getElementById('searchBarPanel');
    if (mobileToggle && mobilePanel && !mobilePanel.classList.contains('open')) {
      e.preventDefault();
      mobileToggle.click();
    }
  });

  // Shared helper for continuous liquid-drop positioning in mobile & desktop docks
  const createLiquidDropController = function (dockEl, dropSelector, itemSelector) {
    const drop = dockEl.querySelector(dropSelector);
    const items = Array.from(dockEl.querySelectorAll(itemSelector));
    if (!drop || !items.length) return null;

    const prefersReducedMotion = Boolean(
      window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
    const canWaapi = typeof drop.animate === 'function';
    let currentIndex = -1;
    let currentTargetItem = null;
    let lastLeft = null;
    let lastWidth = null;
    let activeAnim = null;
    let resizeTimer = null;

    const cancelActiveAnim = function () {
      if (activeAnim) {
        try { activeAnim.cancel(); } catch (err) {}
        activeAnim = null;
      }
    };

    const setGeometry = function (left, width) {
      drop.style.transform = 'translate3d(' + left + 'px, 0, 0) scale(1, 1)';
      drop.style.width = width + 'px';
      lastLeft = left;
      lastWidth = width;
    };

    const moveTo = function (targetItem, animateElastic) {
      if (!targetItem) return;
      const dockRect = dockEl.getBoundingClientRect();
      const targetRect = targetItem.getBoundingClientRect();
      if (!dockRect.width || !targetRect.width) return;

      const offsetLeft = targetRect.left - dockRect.left;
      const targetWidth = targetRect.width;
      const targetIndex = parseInt(targetItem.getAttribute('data-index') || '0', 10);

      // Avoid snapping/restarting an in-flight animation when re-syncing the same target
      if (
        currentTargetItem === targetItem &&
        lastLeft !== null &&
        lastWidth !== null &&
        Math.abs(offsetLeft - lastLeft) < 1 &&
        Math.abs(targetWidth - lastWidth) < 1
      ) {
        return;
      }

      const prevDistance = currentIndex >= 0 ? (targetIndex - currentIndex) : 0;
      const shouldAnimate = Boolean(animateElastic && !prefersReducedMotion && lastLeft !== null);

      if (shouldAnimate && canWaapi) {
        // Sample the live visual geometry before canceling so mid-flight retargets stay continuous
        const dropRect = drop.getBoundingClientRect();
        const fromLeft = dropRect.width ? (dropRect.left - dockRect.left) : lastLeft;
        const fromWidth = dropRect.width ? dropRect.width : lastWidth;

        cancelActiveAnim();
        drop.classList.remove('is-instant');
        drop.classList.add('is-ready');

        const travel = Math.abs(offsetLeft - fromLeft);
        const midStretch = travel > 4 ? Math.min(1 + Math.abs(prevDistance || 1) * 0.1 + travel * 0.0007, 1.24) : 1;
        const midSqueezeY = 1 / Math.sqrt(midStretch);
        const midLeft = fromLeft + (offsetLeft - fromLeft) * 0.56;
        const midWidth = fromWidth + (targetWidth - fromWidth) * 0.62;
        const duration = Math.min(440, Math.max(280, 260 + Math.round(travel * 0.35)));

        // Persist end geometry immediately for layout queries / interrupted retargets
        setGeometry(offsetLeft, targetWidth);
        currentIndex = targetIndex;
        currentTargetItem = targetItem;

        try {
          activeAnim = drop.animate([
            { transform: 'translate3d(' + fromLeft + 'px, 0, 0) scale(1, 1)', width: fromWidth + 'px', offset: 0 },
            { transform: 'translate3d(' + midLeft + 'px, 0, 0) scaleX(' + midStretch.toFixed(3) + ') scaleY(' + midSqueezeY.toFixed(3) + ')', width: midWidth + 'px', offset: 0.38 },
            { transform: 'translate3d(' + offsetLeft + 'px, 0, 0) scale(1, 1)', width: targetWidth + 'px', offset: 1 }
          ], {
            duration: duration,
            easing: 'cubic-bezier(0.32, 1.28, 0.48, 1)',
            fill: 'none'
          });
          activeAnim.onfinish = function () { activeAnim = null; };
          activeAnim.oncancel = function () { activeAnim = null; };
        } catch (err) {
          activeAnim = null;
        }
        return;
      }

      cancelActiveAnim();
      if (shouldAnimate) {
        drop.classList.remove('is-instant');
        drop.classList.add('is-ready');
        setGeometry(offsetLeft, targetWidth);
      } else {
        drop.classList.add('is-instant');
        setGeometry(offsetLeft, targetWidth);
        void drop.offsetWidth;
        drop.classList.remove('is-instant');
        drop.classList.add('is-ready');
      }

      currentIndex = targetIndex;
      currentTargetItem = targetItem;
    };

    const syncActive = function (animateElastic) {
      const activeItem = items.find(function (el) {
        return el.classList.contains('active');
      }) || items[0];
      if (activeItem) moveTo(activeItem, Boolean(animateElastic));
    };

    syncActive(false);
    window.setTimeout(function () { syncActive(false); }, 50);
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () { syncActive(false); });
    }
    window.addEventListener('resize', function () {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(function () {
        lastLeft = null;
        lastWidth = null;
        syncActive(false);
      }, 100);
    });

    return { items: items, moveTo: moveTo, syncActive: syncActive };
  };

  // Shared interactive liquid-drop glide controller for both mobile & desktop docks
  const bindLiquidDock = function (dockEl, itemSelector) {
    const controller = createLiquidDropController(dockEl, '.liquid-drop', itemSelector);
    if (!controller) return;

    const dragState = {
      pointerId: null,
      startItem: null,
      currentItem: null,
      movedAcross: false
    };
    const suppressClick = {
      item: null,
      until: 0
    };

    const getOpenDropdownTrigger = function () {
      const openDrop = dockEl.querySelector('[data-ab-hub-dropdown].is-open, [data-ab-hub-dropdown]:focus-within');
      return openDrop ? openDrop.querySelector(itemSelector) : null;
    };

    const syncHeldOrActive = function () {
      const heldTrigger = getOpenDropdownTrigger();
      if (heldTrigger) {
        controller.moveTo(heldTrigger, true);
      } else {
        controller.syncActive(true);
      }
    };

    const isSamePageTarget = function (item) {
      if (!item) return true;
      if (item.tagName === 'BUTTON') return true;
      if (item.hasAttribute('data-ab-dock-search') && window.location.pathname === '/search') return true;
      if (item.hasAttribute('data-ab-desktop-search-link')) return true;
      if (item.hasAttribute('data-ab-auth-trigger')) return true;
      const wrapper = item.closest('[data-ab-hub-dropdown]');
      if (wrapper && wrapper.getAttribute('data-ab-hub-dropdown') === 'hover-pin') return true;
      if (item.tagName === 'A' && item.href) {
        try {
          const u = new URL(item.href, window.location.origin);
          return u.pathname === window.location.pathname && u.search === window.location.search;
        } catch (err) {
          return false;
        }
      }
      return false;
    };

    const isNonNavTrigger = function (item) {
      if (!item) return false;
      if (item.hasAttribute('data-ab-auth-trigger')) return true;
      if (item.tagName === 'BUTTON') return true;
      if (item.hasAttribute('data-ab-desktop-search-link')) return true;
      const wrapper = item.closest('[data-ab-hub-dropdown]');
      if (wrapper && wrapper.getAttribute('data-ab-hub-dropdown') === 'hover-pin') return true;
      return false;
    };

    const resetDragState = function () {
      dragState.pointerId = null;
      dragState.startItem = null;
      dragState.currentItem = null;
      dragState.movedAcross = false;
    };

    dockEl.addEventListener('dragstart', function (e) {
      e.preventDefault();
    });

    dockEl.addEventListener('click', function (e) {
      const clickedItem = e.target.closest(itemSelector);
      if (
        clickedItem &&
        suppressClick.item === clickedItem &&
        Date.now() < suppressClick.until
      ) {
        e.preventDefault();
        e.stopPropagation();
        suppressClick.item = null;
        suppressClick.until = 0;
      }
    }, true);

    controller.items.forEach(function (item) {
      item.addEventListener('mouseenter', function () {
        if (dragState.pointerId === null) {
          controller.moveTo(item, true);
        }
      });
      item.addEventListener('focus', function () {
        if (dragState.pointerId === null) {
          controller.moveTo(item, true);
        }
      });
      item.addEventListener('pointerdown', function (e) {
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        // Keep the active droplet anchored when tapping modal/dropdown-only triggers
        if (isNonNavTrigger(item)) {
          item.classList.add('is-pressing');
          window.setTimeout(function () { item.classList.remove('is-pressing'); }, 180);
          return;
        }
        dragState.pointerId = e.pointerId;
        dragState.startItem = item;
        dragState.currentItem = item;
        dragState.movedAcross = false;
        controller.moveTo(item, true);
      });
    });

    window.addEventListener('pointermove', function (e) {
      if (dragState.pointerId === null || e.pointerId !== dragState.pointerId) return;
      const hitEl = document.elementFromPoint(e.clientX, e.clientY);
      const hitItem = hitEl && dockEl.contains(hitEl) ? hitEl.closest(itemSelector) : null;
      if (hitItem && dockEl.contains(hitItem)) {
        if (hitItem !== dragState.currentItem) {
          dragState.currentItem = hitItem;
          if (hitItem !== dragState.startItem) {
            dragState.movedAcross = true;
          }
          controller.moveTo(hitItem, true);
        }
      } else if (dragState.currentItem !== null) {
        dragState.currentItem = null;
        syncHeldOrActive();
      }
    });

    window.addEventListener('pointerup', function (e) {
      if (dragState.pointerId === null || e.pointerId !== dragState.pointerId) return;
      const startItem = dragState.startItem;
      const movedAcross = dragState.movedAcross;
      resetDragState();

      const hitEl = document.elementFromPoint(e.clientX, e.clientY);
      const endItem = hitEl && dockEl.contains(hitEl) ? hitEl.closest(itemSelector) : null;

      if (!endItem) {
        syncHeldOrActive();
        return;
      }

      const shouldSynthesizeClick =
        endItem !== startItem || (movedAcross && e.pointerType !== 'mouse');

      if (shouldSynthesizeClick) {
        endItem.click();
        suppressClick.item = endItem;
        suppressClick.until = Date.now() + 80;
      }

      if (isSamePageTarget(endItem)) {
        window.setTimeout(syncHeldOrActive, 220);
      }
    });

    window.addEventListener('pointercancel', function (e) {
      if (dragState.pointerId === null || e.pointerId !== dragState.pointerId) return;
      resetDragState();
      syncHeldOrActive();
    });

    dockEl.addEventListener('mouseleave', function () {
      if (dragState.pointerId === null) {
        syncHeldOrActive();
      }
    });

    dockEl.addEventListener('focusout', function (e) {
      if (!e.relatedTarget || !dockEl.contains(e.relatedTarget)) {
        syncHeldOrActive();
      }
    });

    ABClient.events.on('dock:sync', function () {
      syncHeldOrActive();
    });
  };

  // Behavior 3: 5-Hub Liquid Glass Dock (Mobile)
  ABClient.behavior.register('liquid-dock', '[data-ab-dock]', function (dockEl) {
    bindLiquidDock(dockEl, '.dock-item');
  });

  // Behavior 3b: 6-Hub Liquid Glass Dock (Desktop)
  ABClient.behavior.register('desktop-dock', '[data-ab-desktop-dock]', function (dockEl) {
    bindLiquidDock(dockEl, '.desktop-dock-item');
  });

  // Behavior 3c: Desktop Header Hub Dropdowns (Categories, Search & More)
  ABClient.behavior.register('hub-dropdown', '[data-ab-hub-dropdown]', function (wrapper) {
    const trigger = wrapper.querySelector('.desktop-dock-item');
    const mode = wrapper.getAttribute('data-ab-hub-dropdown') || 'hover';
    if (!trigger) return;

    const clearSiblingExpanded = function () {
      document.querySelectorAll('[data-ab-hub-dropdown]').forEach(function (other) {
        if (other === wrapper) return;
        other.classList.remove('is-open');
        const otherTrigger = other.querySelector('.desktop-dock-item');
        if (otherTrigger) otherTrigger.setAttribute('aria-expanded', 'false');
      });
    };

    const setOpen = function (open) {
      wrapper.classList.remove('is-dismissed');
      if (open) {
        clearSiblingExpanded();
      }
      wrapper.classList.toggle('is-open', open);
      trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      ABClient.events.emit('dock:sync');
    };

    let dismissLockUntil = 0;

    const dismissDropdown = function (blurFocus) {
      wrapper.classList.remove('is-open');
      wrapper.classList.add('is-dismissed');
      dismissLockUntil = Date.now() + 450;
      trigger.setAttribute('aria-expanded', 'false');
      if (blurFocus && wrapper.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
        document.activeElement.blur();
      }
    };

    if (mode === 'click' || trigger.tagName === 'BUTTON') {
      trigger.addEventListener('click', function (e) {
        e.preventDefault();
        setOpen(!wrapper.classList.contains('is-open'));
      });
    } else if (mode === 'hover-pin') {
      trigger.addEventListener('click', function (e) {
        e.preventDefault();
        setOpen(true);
      });
    } else if (mode === 'hover') {
      trigger.addEventListener('click', function () {
        dismissDropdown(true);
      });
    }

    wrapper.querySelectorAll('.desktop-hub-menu a[href]').forEach(function (menuLink) {
      menuLink.addEventListener('click', function () {
        dismissDropdown(true);
      });
    });

    wrapper.addEventListener('mouseenter', function () {
      if (Date.now() < dismissLockUntil || wrapper.classList.contains('is-dismissed')) return;
      clearSiblingExpanded();
      trigger.setAttribute('aria-expanded', 'true');
    });

    wrapper.addEventListener('mouseleave', function () {
      if (Date.now() < dismissLockUntil) return;
      wrapper.classList.remove('is-dismissed');
      if (!wrapper.classList.contains('is-open') && !wrapper.matches(':focus-within')) {
        trigger.setAttribute('aria-expanded', 'false');
      }
    });

    document.addEventListener('click', function (e) {
      if (wrapper.classList.contains('is-open') && !wrapper.contains(e.target)) {
        setOpen(false);
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && (wrapper.classList.contains('is-open') || wrapper.contains(document.activeElement))) {
        const hadFocusInside = wrapper.contains(document.activeElement);
        setOpen(false);
        wrapper.classList.add('is-dismissed');
        if (hadFocusInside) {
          trigger.focus();
        }
      }
    });
  });

  // Behavior 4: Declarative Clipboard Copy
  ABClient.behavior.register('copy-trigger', '[data-ab-copy]', function (btn) {
    btn.addEventListener('click', function () {
      if (btn.classList.contains('is-copied')) return;
      const currentHtml = btn.innerHTML;
      let text = btn.getAttribute('data-ab-copy') || '';
      if (!text) {
        const targetSel = btn.getAttribute('data-ab-copy-target');
        const targetEl = targetSel ? document.querySelector(targetSel) : null;
        text = targetEl ? targetEl.textContent.trim() : '';
      }
      if (!text) return;

      ABClient.clipboard.copy(text).then(function (ok) {
        if (!ok) {
          ABClient.toast.show('کپی خودکار انجام نشد.', 'error');
          return;
        }
        const feedback = btn.getAttribute('data-ab-copy-feedback') || 'کپی شد ✓';
        btn.classList.add('is-copied');
        btn.textContent = feedback;
        const toastMsg = btn.getAttribute('data-ab-copy-toast');
        if (toastMsg) ABClient.toast.show(toastMsg, 'success');
        window.setTimeout(function () {
          btn.classList.remove('is-copied');
          btn.innerHTML = currentHtml;
        }, 2000);
      });
    });
  });

  // Behavior 5: Quantity Stepper (buttons + manual numeric entry)
  ABClient.behavior.register('qty-stepper', '[data-ab-qty]', function (box) {
    const input = box.querySelector('input');
    const minusBtn = box.querySelector('[data-ab-qty-minus], .qty-minus, .c-qty__btn--minus');
    const plusBtn = box.querySelector('[data-ab-qty-plus], .qty-plus, .c-qty__btn--plus');
    if (!input) return;

    const autoSubmit = box.hasAttribute('data-ab-qty-auto');

    const submitParentForm = function () {
      if (!autoSubmit || !input.form) return;
      if (typeof input.form.requestSubmit === 'function') {
        input.form.requestSubmit();
      } else {
        input.form.submit();
      }
    };

    const clampValue = function () {
      const min = parseInt(input.getAttribute('min') || '1', 10);
      const max = parseInt(input.getAttribute('max') || '99', 10);
      const raw = parseInt(input.value, 10);
      const safe = Number.isNaN(raw) ? min : Math.max(min, Math.min(max, raw));
      input.value = String(safe);
      return safe;
    };

    const normalizeForServer = function () {
      const min = parseInt(input.getAttribute('min') || '1', 10);
      const raw = parseInt(input.value, 10);
      const safe = Number.isNaN(raw) || raw <= 0 ? min : raw;
      input.value = String(safe);
      return safe;
    };

    const updateQty = function (delta) {
      const min = parseInt(input.getAttribute('min') || '1', 10);
      const max = parseInt(input.getAttribute('max') || '99', 10);
      const current = parseInt(input.value, 10);
      const base = Number.isNaN(current) ? min : current;
      const next = Math.max(min, Math.min(max, base + delta));
      if (next === base) return;
      input.value = String(next);
      input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    input.addEventListener('change', function () {
      if (autoSubmit) {
        normalizeForServer();
      } else {
        clampValue();
      }
      submitParentForm();
    });

    if (minusBtn) {
      minusBtn.addEventListener('click', function () {
        updateQty(-1);
      });
    }
    if (plusBtn) {
      plusBtn.addEventListener('click', function () {
        updateQty(1);
      });
    }
  });

  // Behavior 6: Progressive Enhancement Async Form (HTML-over-the-Wire)
  ABClient.behavior.register('async-form', '[data-ab-async-form]', function (formEl) {
    formEl.addEventListener('submit', function (e) {
      e.preventDefault();
      if (formEl.dataset.abSubmitting === '1') return;
      formEl.dataset.abSubmitting = '1';

      const action = formEl.getAttribute('action') || window.location.href;
      const mode = formEl.getAttribute('data-ab-async-form') || 'default';
      const submitBtns = formEl.querySelectorAll('button[type="submit"], input[type="submit"]');
      const cartRoot = document.querySelector('[data-ab-cart-root]');

      let focusKey = null;
      if (cartRoot && cartRoot.contains(document.activeElement)) {
        const keyInput = formEl.querySelector('input[name="key"], input[name="box_uuid"]');
        if (keyInput) focusKey = { mode: mode, name: keyInput.getAttribute('name'), key: keyInput.value };
      }

      submitBtns.forEach(function (b) { b.disabled = true; });
      if (cartRoot) cartRoot.classList.add('is-busy');

      ABClient.api.post(action, new FormData(formEl))
        .then(function (data) {
          if (cartRoot) cartRoot.classList.remove('is-busy');

          if (data && typeof data.html === 'string' && cartRoot) {
            cartRoot.innerHTML = data.html;
            ABClient.behavior.mount(cartRoot);
            if (mode === 'coupon-apply' && !data.ok) {
              const couponDetails = cartRoot.querySelector('details.c-cart-coupon');
              if (couponDetails) {
                couponDetails.setAttribute('open', 'open');
                const errEl = document.createElement('p');
                errEl.className = 'c-text-xs c-mt-2 c-mb-0';
                errEl.setAttribute('role', 'alert');
                errEl.style.color = 'var(--color-danger, #b91c1c)';
                errEl.textContent = (data && data.message) || 'کد تخفیف نامعتبر است.';
                couponDetails.appendChild(errEl);
              }
            }
            if (focusKey) {
              const targetKeyInput = cartRoot.querySelector(
                'form[data-ab-async-form="' + focusKey.mode + '"] input[name="' + focusKey.name + '"][value="' + focusKey.key.replace(/"/g, '\\"') + '"]'
              );
              const focusForm = targetKeyInput ? targetKeyInput.closest('form') : null;
              const focusTarget = focusForm ? focusForm.querySelector('input[name="qty"], button[type="submit"]') : null;
              if (focusTarget) {
                focusTarget.focus({ preventScroll: true });
              }
            }
          } else if (mode === 'cart-update' && data && data.clamped) {
            const qtyInput = formEl.querySelector('input[name="qty"]');
            if (qtyInput) {
              const serverQty = typeof data.qty === 'number'
                ? data.qty
                : (typeof data.available_stock === 'number' ? Math.max(0, data.available_stock) : null);
              if (serverQty !== null) {
                qtyInput.value = String(serverQty);
              }
            }
          }

          if (data && typeof data.cartCount !== 'undefined') {
            ABClient.events.emit('cart:updated', {
              cartCount: data.cartCount,
              cartLineCount: typeof data.cartLineCount !== 'undefined' ? data.cartLineCount : undefined,
              freeShipping: data.freeShipping || data.free_shipping || null,
              source: mode
            });
          }

          if (data && data.ok) {
            if (data.message) {
              ABClient.toast.show(data.message, data.clamped ? 'warning' : 'success');
            } else if (mode === 'cart-add') {
              ABClient.toast.show('محصول به سبد خرید اضافه شد.', 'success');
            }
          } else {
            ABClient.toast.show((data && data.message) || 'عملیات انجام نشد.', 'error');
          }

          ABClient.events.emit('async-form:done', {
            ok: Boolean(data && data.ok),
            mode: mode,
            form: formEl,
            data: data
          });
        })
        .catch(function () {
          if (cartRoot) cartRoot.classList.remove('is-busy');
          ABClient.toast.show('ارتباط با سرور برقرار نشد.', 'error');
          ABClient.events.emit('async-form:done', {
            ok: false,
            mode: mode,
            form: formEl,
            data: null
          });
        })
        .finally(function () {
          delete formEl.dataset.abSubmitting;
          submitBtns.forEach(function (b) { b.disabled = false; });
        });
    });
  });

  // Behavior 7: RTL-Aware Product Carousels
  ABClient.behavior.register('carousel', '[data-ab-carousel], .carousel-wrap', function (wrap) {
    const track = wrap.querySelector('.carousel-track');
    if (!track) return;

    const isRtl = window.getComputedStyle(document.documentElement).direction === 'rtl';
    const sign = isRtl ? -1 : 1;
    const prevBtn = wrap.querySelector('.carousel-nav.prev');
    const nextBtn = wrap.querySelector('.carousel-nav.next');

    if (nextBtn) {
      nextBtn.addEventListener('click', function () {
        track.scrollBy({ left: sign * track.clientWidth, behavior: 'smooth' });
      });
    }
    if (prevBtn) {
      prevBtn.addEventListener('click', function () {
        track.scrollBy({ left: -sign * track.clientWidth, behavior: 'smooth' });
      });
    }
  });

  // Behavior 8: Auto-submit Form Controls on Change
  ABClient.behavior.register('auto-submit', '[data-ab-auto-submit], .cart-qty-input', function (control) {
    // Avoid double-submitting inputs already owned by qty-stepper autoSubmit
    if (control.closest('[data-ab-qty][data-ab-qty-auto]')) return;
    control.addEventListener('change', function () {
      const form = control.form || control.closest('form');
      if (!form) return;
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
  });

  // =========================================================================
  // 8. Hub Soft Navigation & Keep-Alive (PJAX + Detached DOM Cache + SWR)
  // =========================================================================
  ABClient.pjax = (function () {
    const DOCK_HUB_SELECTOR = '[data-ab-dock] .dock-item[href], [data-ab-desktop-dock] > .desktop-dock-item[href], [data-ab-desktop-dock] > .desktop-hub-dropdown > .desktop-dock-item[href]';
    const EXCLUDED_PREFIXES = ['/payment/', '/logout', '/admin'];
    const NON_PREFETCH_PREFIXES = ['/checkout', '/cart', '/account', '/login', '/signup', '/verify', '/logout', '/ajax/', '/payment/', '/admin'];
    const DYNAMIC_HUBS = { cart: true, account: true };
    const CATALOG_TTL_MS = 5 * 60 * 1000;
    const PREFETCH_TTL_MS = 60 * 1000;
    const MAX_PREFETCH = 12;

    const hubCache = new Map();
    const prefetchCache = new Map();
    const prefetchInflight = new Map();
    const initialRawHtmlMap = new WeakMap();
    let activeAbort = null;
    let activeNavKey = null;
    let bgAbort = null;
    let navSeq = 0;
    let hoverTimer = null;
    let lastPjaxPath = window.location.pathname;
    let progressEl = null;
    let progressTimer = null;
    let progressDelayTimer = null;
    let initialized = false;

    const normalizeUrlKey = function (urlObj) {
      return urlObj.origin + urlObj.pathname + urlObj.search;
    };

    const getProgressBar = function () {
      if (progressEl && document.body.contains(progressEl)) return progressEl;
      progressEl = document.createElement('div');
      progressEl.id = 'abPjaxProgress';
      progressEl.className = 'ab-pjax-progress';
      progressEl.setAttribute('aria-hidden', 'true');
      document.body.appendChild(progressEl);
      return progressEl;
    };

    // Delay progress bar & subtle dim by 120ms so fast/cached navigations never flash
    const startProgress = function () {
      window.clearTimeout(progressTimer);
      window.clearTimeout(progressDelayTimer);
      progressDelayTimer = window.setTimeout(function () {
        progressDelayTimer = null;
        const bar = getProgressBar();
        bar.classList.remove('is-done');
        void bar.offsetWidth;
        bar.classList.add('is-active');
        const mainEl = document.querySelector('main[data-ab-pjax-main], main');
        if (mainEl) mainEl.classList.add('is-pjax-loading');
      }, 120);
    };

    const finishProgress = function () {
      if (progressDelayTimer !== null) {
        window.clearTimeout(progressDelayTimer);
        progressDelayTimer = null;
      }
      const bar = progressEl;
      if (bar && bar.classList.contains('is-active')) {
        bar.classList.remove('is-active');
        bar.classList.add('is-done');
        progressTimer = window.setTimeout(function () {
          bar.classList.remove('is-done');
        }, 280);
      }
      const mainEl = document.querySelector('main[data-ab-pjax-main], main');
      if (mainEl) mainEl.classList.remove('is-pjax-loading');
    };

    const resolveHubMetaFromPath = function (pathname, includeDesktopMore) {
      const path = pathname || '/';
      let matched = null;

      if (path === '/' || path === '/index.php') {
        matched = 'home';
      } else if (path.indexOf('/categories') === 0 || path.indexOf('/category') === 0) {
        matched = 'categories';
      } else if (path.indexOf('/cart') === 0 || path.indexOf('/checkout') === 0) {
        matched = 'cart';
      } else if (path.indexOf('/search') === 0) {
        matched = 'search';
      } else if (
        path.indexOf('/account') === 0 ||
        path.indexOf('/login') === 0 ||
        path.indexOf('/signup') === 0 ||
        path.indexOf('/verify') === 0
      ) {
        matched = 'account';
      } else if (
        path.indexOf('/about') === 0 ||
        path.indexOf('/contact') === 0 ||
        path.indexOf('/terms') === 0 ||
        path.indexOf('/privacy') === 0
      ) {
        matched = 'more';
      }

      let hub = matched;
      const isSubRoute = matched === null;
      if (hub) {
        try { window.sessionStorage.setItem('ab_active_hub', hub); } catch (err) {}
      } else {
        try { hub = window.sessionStorage.getItem('ab_active_hub') || 'home'; } catch (err) { hub = 'home'; }
      }

      if (!includeDesktopMore && hub === 'more') return { hub: 'home', isSubRoute: isSubRoute };
      return { hub: hub, isSubRoute: isSubRoute };
    };

    const resolveHubFromPath = function (pathname, includeDesktopMore) {
      return resolveHubMetaFromPath(pathname, includeDesktopMore).hub;
    };

    const isDetailPath = function (pathname) {
      const path = pathname || '/';
      return (
        path.indexOf('/product/') === 0 ||
        path.indexOf('/account/order') === 0 ||
        path.indexOf('/checkout') === 0
      );
    };

    const resolveTransitionKind = function (fromPath, toPath, isPopstate) {
      const fromDetail = isDetailPath(fromPath);
      const toDetail = isDetailPath(toPath);
      if (!fromDetail && toDetail) return 'drill-in';
      if (fromDetail && !toDetail) return 'drill-out';

      const indexMap = { home: 0, categories: 1, cart: 2, search: 3, account: 4, more: 5 };
      const fromHub = resolveHubMetaFromPath(fromPath, true).hub;
      const toHub = resolveHubMetaFromPath(toPath, true).hub;
      if (fromHub !== toHub) {
        const fromIdx = Object.prototype.hasOwnProperty.call(indexMap, fromHub) ? indexMap[fromHub] : 0;
        const toIdx = Object.prototype.hasOwnProperty.call(indexMap, toHub) ? indexMap[toHub] : 0;
        return toIdx > fromIdx ? 'hub-forward' : 'hub-back';
      }
      if (isPopstate) return 'drill-out';
      return 'cross';
    };

    const getCurrentCartQty = function () {
      const badge = document.getElementById('dockCartBadge') || document.getElementById('desktopCartBadge');
      if (!badge || badge.hidden) return 0;
      const parsed = parseInt(ABClient.fmt.normalize(badge.textContent || '0'), 10);
      return Number.isNaN(parsed) ? 0 : parsed;
    };

    const getCurrentLoggedIn = function () {
      const accountLink = document.querySelector('#liquidDock .dock-item[data-index="4"], #desktopDock .desktop-dock-item[data-index="4"]');
      if (!accountLink) return false;
      const href = accountLink.getAttribute('href') || '';
      return href.indexOf('/account') === 0;
    };

    const closeDesktopDropdowns = function () {
      document.querySelectorAll('[data-ab-hub-dropdown]').forEach(function (wrapper) {
        const wasOpen = wrapper.classList.contains('is-open');
        const isHovered = wrapper.matches(':hover');
        wrapper.classList.remove('is-open');
        if (wasOpen || isHovered) {
          wrapper.classList.add('is-dismissed');
        }
        const trigger = wrapper.querySelector('.desktop-dock-item');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      });
    };

    const applyOptimisticDockState = function (pathname) {
      const mobileMeta = resolveHubMetaFromPath(pathname, false);
      const desktopMeta = resolveHubMetaFromPath(pathname, true);

      const mobileDock = document.getElementById('liquidDock');
      if (mobileDock) {
        mobileDock.classList.toggle('is-subroute', mobileMeta.isSubRoute);
        const indexMap = { home: '0', categories: '1', cart: '2', search: '3', account: '4' };
        const targetIdx = indexMap[mobileMeta.hub] || '0';
        mobileDock.querySelectorAll('.dock-item').forEach(function (item) {
          const isMatch = item.getAttribute('data-index') === targetIdx;
          item.classList.toggle('active', isMatch);
          if (isMatch && !mobileMeta.isSubRoute) item.setAttribute('aria-current', 'page');
          else item.removeAttribute('aria-current');
        });
      }

      const desktopDock = document.getElementById('desktopDock');
      if (desktopDock) {
        desktopDock.classList.toggle('is-subroute', desktopMeta.isSubRoute);
        const indexMap = { home: '0', categories: '1', cart: '2', search: '3', account: '4', more: '5' };
        const targetIdx = indexMap[desktopMeta.hub] || '0';
        desktopDock.querySelectorAll('.desktop-dock-item').forEach(function (item) {
          const isMatch = item.getAttribute('data-index') === targetIdx;
          item.classList.toggle('active', isMatch);
          if (isMatch && !desktopMeta.isSubRoute) item.setAttribute('aria-current', 'page');
          else item.removeAttribute('aria-current');
        });
      }

      ABClient.events.emit('dock:sync');
    };

    const syncDockFromDocument = function (nextDoc, targetPathname) {
      const mobileMeta = resolveHubMetaFromPath(targetPathname || window.location.pathname, false);
      const desktopMeta = resolveHubMetaFromPath(targetPathname || window.location.pathname, true);

      const syncNav = function (selector, itemSelector, isSubRoute) {
        const currentNav = document.querySelector(selector);
        const nextNav = nextDoc.querySelector(selector);
        if (!currentNav || !nextNav) return;

        currentNav.classList.toggle('is-subroute', isSubRoute);
        const currentItems = currentNav.querySelectorAll(itemSelector);
        const nextItems = nextNav.querySelectorAll(itemSelector);
        currentItems.forEach(function (curItem, idx) {
          const nxtItem = nextItems[idx];
          if (!nxtItem) return;
          curItem.classList.toggle('active', nxtItem.classList.contains('active'));
          if (nxtItem.hasAttribute('aria-current') && !isSubRoute) {
            curItem.setAttribute('aria-current', nxtItem.getAttribute('aria-current'));
          } else {
            curItem.removeAttribute('aria-current');
          }
          if (curItem.tagName === 'A' && nxtItem.tagName === 'A') {
            const nextHref = nxtItem.getAttribute('href');
            if (nextHref) curItem.setAttribute('href', nextHref);
          }
          const curLabel = curItem.querySelector('.dock-label, .desktop-dock-label');
          const nxtLabel = nxtItem.querySelector('.dock-label, .desktop-dock-label');
          if (curLabel && nxtLabel) curLabel.textContent = nxtLabel.textContent;
        });
      };

      syncNav('#liquidDock', '.dock-item', mobileMeta.isSubRoute);
      syncNav('#desktopDock', '.desktop-dock-item', desktopMeta.isSubRoute);

      const nextBadge = nextDoc.getElementById('dockCartBadge') || nextDoc.getElementById('desktopCartBadge');
      if (nextBadge) {
        const parsedQty = parseInt(ABClient.fmt.normalize(nextBadge.textContent || '0'), 10);
        if (!Number.isNaN(parsedQty)) {
          ABClient.events.emit('cart:updated', { cartCount: parsedQty, source: 'pjax' });
        }
      }

      ABClient.events.emit('dock:sync');
    };

    const normalizeAssetPath = function (rawUrl) {
      try {
        return new URL(rawUrl, window.location.origin).pathname;
      } catch (e) {
        return rawUrl;
      }
    };

    const ensureStylesheets = function (nextDoc) {
      const existing = new Set();
      document.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (el) {
        existing.add(normalizeAssetPath(el.getAttribute('href')));
      });

      const pending = [];
      nextDoc.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (el) {
        const href = el.getAttribute('href');
        const path = normalizeAssetPath(href);
        if (!href || existing.has(path)) return;
        existing.add(path);

        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;

        const p = new Promise(function (resolve) {
          let settled = false;
          const done = function () {
            if (settled) return;
            settled = true;
            resolve();
          };
          link.addEventListener('load', done, { once: true });
          link.addEventListener('error', done, { once: true });
          window.setTimeout(done, 1500);
        });
        pending.push(p);

        const themeStyle = document.getElementById('active-theme-vars');
        if (themeStyle && themeStyle.parentNode === document.head) {
          document.head.insertBefore(link, themeStyle);
        } else {
          document.head.appendChild(link);
        }
      });

      return Promise.all(pending);
    };

    const ensureScripts = function (nextDoc) {
      const existing = new Set();
      document.querySelectorAll('script[src]').forEach(function (el) {
        existing.add(normalizeAssetPath(el.getAttribute('src')));
      });

      const toLoad = [];
      nextDoc.querySelectorAll('script[src]').forEach(function (el) {
        const src = el.getAttribute('src');
        const path = normalizeAssetPath(src);
        if (!src || existing.has(path)) return;
        existing.add(path);
        toLoad.push(src);
      });

      return toLoad.reduce(function (chain, src) {
        return chain.then(function () {
          return new Promise(function (resolve) {
            const script = document.createElement('script');
            script.src = src;
            script.defer = true;
            let settled = false;
            const done = function () {
              if (settled) return;
              settled = true;
              resolve();
            };
            script.addEventListener('load', done, { once: true });
            script.addEventListener('error', done, { once: true });
            window.setTimeout(done, 3000);
            document.body.appendChild(script);
          });
        });
      }, Promise.resolve());
    };

    const syncHeadMeta = function (nextDoc) {
      if (nextDoc.title) document.title = nextDoc.title;

      const nextCsrf = nextDoc.querySelector('meta[name="csrf-token"]');
      const curCsrf = document.querySelector('meta[name="csrf-token"]');
      if (nextCsrf && curCsrf) {
        curCsrf.setAttribute('content', nextCsrf.getAttribute('content') || '');
      }

      const nextCanon = nextDoc.querySelector('link[rel="canonical"]');
      const curCanon = document.querySelector('link[rel="canonical"]');
      if (nextCanon && curCanon) {
        curCanon.setAttribute('href', nextCanon.getAttribute('href') || '');
      }

      const metaSelectors = [
        'meta[name="description"]',
        'meta[property="og:title"]',
        'meta[property="og:description"]',
        'meta[property="og:url"]',
        'meta[name="twitter:title"]',
        'meta[name="twitter:description"]'
      ];
      metaSelectors.forEach(function (sel) {
        const nxt = nextDoc.querySelector(sel);
        const cur = document.querySelector(sel);
        if (nxt && cur) {
          cur.setAttribute('content', nxt.getAttribute('content') || '');
        }
      });

      document.head.querySelectorAll('script[type="application/ld+json"]').forEach(function (el) {
        el.remove();
      });
      nextDoc.head.querySelectorAll('script[type="application/ld+json"]').forEach(function (el) {
        const clone = document.createElement('script');
        clone.type = 'application/ld+json';
        clone.textContent = el.textContent;
        document.head.appendChild(clone);
      });
    };

    const syncShellFromDocument = function (nextDoc) {
      const curFlash = document.getElementById('abFlashContainer');
      const nxtFlash = nextDoc.getElementById('abFlashContainer');
      if (curFlash && nxtFlash) {
        curFlash.innerHTML = nxtFlash.innerHTML;
      }

      const curAcc = document.querySelector('.site-header .account-link');
      const nxtAcc = nextDoc.querySelector('.site-header .account-link');
      if (curAcc && nxtAcc) {
        curAcc.outerHTML = nxtAcc.outerHTML;
      }

      const curAuthModal = document.querySelector('[data-ab-auth-modal]');
      const nxtAuthModal = nextDoc.querySelector('[data-ab-auth-modal]');
      if (!curAuthModal && nxtAuthModal) {
        const imported = document.importNode(nxtAuthModal, true);
        document.body.appendChild(imported);
        ABClient.behavior.mount(imported);
      } else if (curAuthModal && !nxtAuthModal) {
        curAuthModal.remove();
      }
    };

    const isEligibleUrl = function (url) {
      if (url.origin !== window.location.origin) return false;
      for (let i = 0; i < EXCLUDED_PREFIXES.length; i++) {
        if (url.pathname.indexOf(EXCLUDED_PREFIXES[i]) === 0) return false;
      }
      return true;
    };

    const isPrefetchEligible = function (url) {
      if (!isEligibleUrl(url)) return false;
      for (let i = 0; i < NON_PREFETCH_PREFIXES.length; i++) {
        if (url.pathname.indexOf(NON_PREFETCH_PREFIXES[i]) === 0) return false;
      }
      return true;
    };

    const consumePrefetch = function (href) {
      let key = href;
      try {
        key = normalizeUrlKey(new URL(href, window.location.origin));
      } catch (e) {}
      const entry = prefetchCache.get(key);
      if (!entry) return null;
      prefetchCache.delete(key);
      if ((Date.now() - entry.fetchedAt) > PREFETCH_TTL_MS) return null;
      return { html: entry.html, finalUrl: entry.finalUrl };
    };

    const prefetchUrl = function (href) {
      let parsed;
      try {
        parsed = new URL(href, window.location.origin);
      } catch (e) {
        return;
      }
      if (!isPrefetchEligible(parsed)) return;

      const key = normalizeUrlKey(parsed);
      if (activeNavKey === key) return;
      try {
        if (key === normalizeUrlKey(new URL(window.location.href))) return;
      } catch (e) {}

      const existing = prefetchCache.get(key);
      if (existing && (Date.now() - existing.fetchedAt) <= PREFETCH_TTL_MS) return;
      if (prefetchInflight.has(key)) return;

      const p = fetch(parsed.href, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
          'X-AB-Pjax': '1',
          'Purpose': 'prefetch',
          'Accept': 'text/html'
        }
      })
        .then(function (res) {
          const contentType = res.headers.get('content-type') || '';
          if (!res.ok || contentType.indexOf('text/html') === -1) return null;
          return res.text().then(function (html) {
            return { html: html, finalUrl: res.url || parsed.href };
          });
        })
        .then(function (payload) {
          if (!payload) return null;
          if (prefetchCache.size >= MAX_PREFETCH) {
            const oldestKey = prefetchCache.keys().next().value;
            if (oldestKey) prefetchCache.delete(oldestKey);
          }
          prefetchCache.set(key, {
            html: payload.html,
            finalUrl: payload.finalUrl,
            fetchedAt: Date.now()
          });
          return payload;
        })
        .catch(function () {
          return null;
        })
        .finally(function () {
          prefetchInflight.delete(key);
        });

      prefetchInflight.set(key, p);
    };

    const prefersReducedMotion = function () {
      return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    };

    const triggerFallbackEnter = function (curMain, navKind) {
      if (!curMain || prefersReducedMotion()) return;
      curMain.classList.remove('is-pjax-loading', 'is-pjax-entering');
      if (navKind) {
        document.documentElement.dataset.abNav = navKind;
      }
      void curMain.offsetWidth;
      curMain.classList.add('is-pjax-entering');
      window.setTimeout(function () {
        curMain.classList.remove('is-pjax-entering');
        if (document.documentElement.dataset.abNav === navKind) {
          delete document.documentElement.dataset.abNav;
        }
      }, 310);
    };

    const clearTouchActiveFocus = function (curMain) {
      if (!window.matchMedia || !window.matchMedia('(hover: none)').matches) return;
      const active = document.activeElement;
      if (active && curMain && curMain.contains(active) && typeof active.blur === 'function') {
        active.blur();
      }
    };

    const runWithViewTransition = function (updateDomFn, sourceCardImg, navKind) {
      if (typeof document.startViewTransition !== 'function' || prefersReducedMotion()) {
        updateDomFn(false);
        return Promise.resolve();
      }

      if (navKind) {
        document.documentElement.dataset.abNav = navKind;
      }

      const hasSourceImg = Boolean(sourceCardImg && document.body.contains(sourceCardImg));
      if (hasSourceImg) {
        sourceCardImg.style.viewTransitionName = 'ab-hero-product';
      }

      let vt;
      try {
        vt = document.startViewTransition(function () {
          if (hasSourceImg) {
            sourceCardImg.style.viewTransitionName = '';
          }
          updateDomFn(true);
          if (hasSourceImg) {
            const nextHero = document.getElementById('mainProductImage');
            if (nextHero) {
              nextHero.style.viewTransitionName = 'ab-hero-product';
            }
          }
        });
      } catch (err) {
        if (hasSourceImg) sourceCardImg.style.viewTransitionName = '';
        if (navKind && document.documentElement.dataset.abNav === navKind) {
          delete document.documentElement.dataset.abNav;
        }
        updateDomFn(false);
        return Promise.resolve();
      }

      if (vt && vt.finished) {
        vt.finished.finally(function () {
          const hero = document.getElementById('mainProductImage');
          if (hero) hero.style.viewTransitionName = '';
          if (navKind && document.documentElement.dataset.abNav === navKind) {
            delete document.documentElement.dataset.abNav;
          }
        });
      }

      return vt && vt.updateCallbackDone ? vt.updateCallbackDone : Promise.resolve();
    };

    // Snapshot metadata safely before fetch/VT; only detach live nodes inside the swap callback
    // so main.scrollHeight never collapses to 0 before View Transition captures the old frame.
    const captureCurrentHub = function (detachNodes) {
      const curMain = document.querySelector('main[data-ab-pjax-main], main');
      if (!curMain) return null;

      const hubKey = resolveHubFromPath(window.location.pathname, true);
      const scrollY = window.scrollY || 0;
      const carouselScrolls = Array.from(curMain.querySelectorAll('.carousel-track')).map(function (el, idx) {
        return { index: idx, left: el.scrollLeft };
      });

      const rawHtml = initialRawHtmlMap.get(curMain) || curMain.innerHTML.trim();
      const canonEl = document.querySelector('link[rel="canonical"]');
      const existing = hubCache.get(hubKey);

      let fragment = existing ? existing.fragment : null;
      if (detachNodes) {
        fragment = document.createDocumentFragment();
        while (curMain.firstChild) {
          fragment.appendChild(curMain.firstChild);
        }
      }

      const entry = {
        hubKey: hubKey,
        lastUrl: window.location.href,
        fragment: fragment,
        title: document.title,
        canonical: canonEl ? (canonEl.getAttribute('href') || '') : '',
        scrollY: scrollY,
        carouselScrolls: carouselScrolls,
        cartQty: getCurrentCartQty(),
        isLoggedIn: getCurrentLoggedIn(),
        cachedAt: existing ? existing.cachedAt : Date.now(),
        dirty: existing ? existing.dirty : false,
        rawMainHtml: rawHtml
      };
      hubCache.set(hubKey, entry);
      return entry;
    };

    const restoreScrollState = function (curMain, scrollY, carouselScrolls) {
      window.requestAnimationFrame(function () {
        window.scrollTo(0, typeof scrollY === 'number' ? scrollY : 0);
        if (Array.isArray(carouselScrolls) && carouselScrolls.length) {
          const tracks = curMain.querySelectorAll('.carousel-track');
          carouselScrolls.forEach(function (item) {
            if (tracks[item.index]) {
              tracks[item.index].scrollLeft = item.left;
            }
          });
        }
      });
    };

    const isCacheUsable = function (entry, targetUrl) {
      if (!entry || entry.dirty || !entry.fragment) return false;
      if (entry.lastUrl !== targetUrl) return false;
      if (entry.hubKey === 'cart' && entry.cartQty !== getCurrentCartQty()) return false;
      if (entry.hubKey === 'account' && entry.isLoggedIn !== getCurrentLoggedIn()) return false;
      return true;
    };

    const isUserTypingInMain = function (curMain) {
      const active = document.activeElement;
      if (!active || !curMain.contains(active)) return false;
      return /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName);
    };

    const revalidateInBackground = function (hubKey, targetUrl, expectedEntry) {
      if (bgAbort) bgAbort.abort();
      bgAbort = typeof AbortController === 'function' ? new AbortController() : null;
      const signal = bgAbort ? bgAbort.signal : undefined;

      fetch(targetUrl, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
          'X-AB-Pjax': '1',
          'Accept': 'text/html'
        },
        signal: signal
      })
        .then(function (res) {
          const contentType = res.headers.get('content-type') || '';
          if ((!res.ok && res.status !== 404) || contentType.indexOf('text/html') === -1) return null;
          return res.text().then(function (html) {
            return { html: html, finalUrl: res.url || targetUrl };
          });
        })
        .then(function (payload) {
          if (!payload) return;
          if (resolveHubFromPath(window.location.pathname, true) !== hubKey) return;

          const parser = new DOMParser();
          const nextDoc = parser.parseFromString(payload.html, 'text/html');
          const nextMain = nextDoc.querySelector('main[data-ab-pjax-main], main');
          const curMain = document.querySelector('main[data-ab-pjax-main], main');
          if (!nextMain || !curMain) return;

          const nextRawHtml = nextMain.innerHTML.trim();
          const hasChanged = payload.finalUrl !== expectedEntry.lastUrl || nextRawHtml !== expectedEntry.rawMainHtml;

          if (!hasChanged) {
            expectedEntry.cachedAt = Date.now();
            expectedEntry.dirty = false;
            return;
          }

          if (isUserTypingInMain(curMain)) {
            expectedEntry.dirty = true;
            return;
          }

          ensureStylesheets(nextDoc).then(function () {
            if (resolveHubFromPath(window.location.pathname, true) !== hubKey) return;
            const preservedScrollY = window.scrollY || 0;
            curMain.innerHTML = nextRawHtml;
            initialRawHtmlMap.set(curMain, nextRawHtml);
            syncHeadMeta(nextDoc);
            syncShellFromDocument(nextDoc);
            syncDockFromDocument(nextDoc);
            ensureScripts(nextDoc).then(function () {
              ABClient.behavior.mount(curMain);
              const authModal = document.querySelector('[data-ab-auth-modal]');
              if (authModal) ABClient.behavior.mount(authModal);
              window.scrollTo(0, preservedScrollY);

              expectedEntry.rawMainHtml = nextRawHtml;
              expectedEntry.lastUrl = payload.finalUrl;
              expectedEntry.title = document.title;
              expectedEntry.cartQty = getCurrentCartQty();
              expectedEntry.isLoggedIn = getCurrentLoggedIn();
              expectedEntry.cachedAt = Date.now();
              expectedEntry.dirty = false;
            });
          });
        })
        .catch(function () {
          // Silent background failure preserves the already-visible cached hub
        });
    };

    const restoreFromCache = function (entry, options) {
      const curMain = document.querySelector('main[data-ab-pjax-main], main');
      if (!curMain || !entry || !entry.fragment) return false;

      const targetParsed = new URL(entry.lastUrl, window.location.origin);

      if (!options.isPopstate && window.history && typeof window.history.pushState === 'function') {
        const prevState = Object.assign({}, window.history.state || {}, {
          abPjax: true,
          url: window.location.href,
          scrollY: window.scrollY || 0
        });
        window.history.replaceState(prevState, '', window.location.href);
        window.history.pushState(
          { abPjax: true, url: targetParsed.href, scrollY: 0 },
          '',
          targetParsed.href
        );
      }

      const navKind = resolveTransitionKind(lastPjaxPath, targetParsed.pathname, options.isPopstate);
      const fromHubKey = resolveHubFromPath(window.location.pathname, true);

      runWithViewTransition(function (usedViewTransition) {
        // Detach outgoing hub nodes inside the VT callback so the old snapshot stays full-height
        if (entry.hubKey !== fromHubKey) {
          captureCurrentHub(true);
        } else {
          while (curMain.firstChild) {
            curMain.removeChild(curMain.firstChild);
          }
        }
        curMain.appendChild(entry.fragment);
        initialRawHtmlMap.set(curMain, entry.rawMainHtml);
        if (!usedViewTransition) {
          triggerFallbackEnter(curMain, navKind);
        }

        const curFlash = document.getElementById('abFlashContainer');
        if (curFlash) curFlash.innerHTML = '';

        if (entry.title) document.title = entry.title;
        const curCanon = document.querySelector('link[rel="canonical"]');
        if (curCanon && entry.canonical) curCanon.setAttribute('href', entry.canonical);

        applyOptimisticDockState(targetParsed.pathname);
        lastPjaxPath = targetParsed.pathname;

        const targetScrollY = options.isPopstate && typeof options.restoreScrollY === 'number'
          ? options.restoreScrollY
          : entry.scrollY;
        restoreScrollState(curMain, targetScrollY, entry.carouselScrolls);
        clearTouchActiveFocus(curMain);
      }, options.sourceCardImg || null, navKind);

      ABClient.events.emit('pjax:complete', {
        url: targetParsed.href,
        pathname: targetParsed.pathname,
        isPopstate: Boolean(options.isPopstate),
        fromCache: true
      });

      const isExpired = (Date.now() - entry.cachedAt) > CATALOG_TTL_MS;
      if (DYNAMIC_HUBS[entry.hubKey] || isExpired) {
        revalidateInBackground(entry.hubKey, targetParsed.href, entry);
      }

      return true;
    };

    const applyHtmlPayload = function (payload, parsedTarget, options) {
      if (!payload) return null;
      const parser = new DOMParser();
      const nextDoc = parser.parseFromString(payload.html, 'text/html');
      const nextMain = nextDoc.querySelector('main[data-ab-pjax-main], main');
      const curMain = document.querySelector('main[data-ab-pjax-main], main');

      if (!nextMain || !curMain) {
        window.location.assign(payload.finalUrl);
        return null;
      }

      return ensureStylesheets(nextDoc).then(function () {
        const finalParsed = new URL(payload.finalUrl, window.location.origin);
        if (!isEligibleUrl(finalParsed)) {
          window.location.assign(payload.finalUrl);
          return null;
        }
        const finalHubKey = resolveHubFromPath(finalParsed.pathname, true);

        if (!options.isPopstate && window.history && typeof window.history.pushState === 'function') {
          const prevState = Object.assign({}, window.history.state || {}, {
            abPjax: true,
            url: window.location.href,
            scrollY: window.scrollY || 0
          });
          window.history.replaceState(prevState, '', window.location.href);
          window.history.pushState(
            { abPjax: true, url: finalParsed.href, scrollY: 0 },
            '',
            finalParsed.href
          );
        }

        const rawMainHtml = nextMain.innerHTML.trim();
        const navKind = resolveTransitionKind(lastPjaxPath, finalParsed.pathname, options.isPopstate);
        const fromHubKey = resolveHubFromPath(window.location.pathname, true);

        return runWithViewTransition(function (usedViewTransition) {
          if (finalHubKey !== fromHubKey) {
            captureCurrentHub(true);
          }
          curMain.innerHTML = rawMainHtml;
          initialRawHtmlMap.set(curMain, rawMainHtml);
          if (!usedViewTransition) {
            triggerFallbackEnter(curMain, navKind);
          } else {
            curMain.classList.remove('is-pjax-loading', 'is-pjax-entering');
          }

          syncHeadMeta(nextDoc);
          syncShellFromDocument(nextDoc);
          syncDockFromDocument(nextDoc, finalParsed.pathname);
          lastPjaxPath = finalParsed.pathname;

          if (options.isPopstate && typeof options.restoreScrollY === 'number') {
            window.scrollTo(0, options.restoreScrollY);
          } else if (finalParsed.hash) {
            const hashTarget = document.getElementById(finalParsed.hash.slice(1));
            if (hashTarget) hashTarget.scrollIntoView();
            else window.scrollTo(0, 0);
          } else {
            window.scrollTo(0, 0);
          }
          clearTouchActiveFocus(curMain);
        }, options.sourceCardImg || null, navKind).then(function () {
          const existing = hubCache.get(finalHubKey);
          if (existing) {
            existing.dirty = false;
            existing.cachedAt = Date.now();
            existing.lastUrl = finalParsed.href;
            existing.rawMainHtml = rawMainHtml;
          }

          return ensureScripts(nextDoc).then(function () {
            ABClient.behavior.mount(curMain);
            const authModal = document.querySelector('[data-ab-auth-modal]');
            if (authModal) ABClient.behavior.mount(authModal);

            ABClient.events.emit('pjax:complete', {
              url: finalParsed.href,
              pathname: finalParsed.pathname,
              isPopstate: Boolean(options.isPopstate),
              fromCache: Boolean(options.fromPrefetch)
            });
          });
        });
      });
    };

    const navigate = function (targetUrl, opts) {
      const options = opts || {};
      const parsedTarget = new URL(targetUrl, window.location.origin);
      if (!isEligibleUrl(parsedTarget)) {
        window.location.assign(parsedTarget.href);
        return Promise.resolve();
      }

      window.clearTimeout(hoverTimer);
      hoverTimer = null;

      if (activeAbort) activeAbort.abort();
      if (bgAbort) bgAbort.abort();
      activeNavKey = null;

      closeDesktopDropdowns();

      const targetKey = normalizeUrlKey(parsedTarget);
      const targetHubKey = resolveHubFromPath(parsedTarget.pathname, true);
      const currentHubKey = resolveHubFromPath(window.location.pathname, true);

      if (targetHubKey !== currentHubKey) {
        captureCurrentHub(false);
      }

      const cachedEntry = hubCache.get(targetHubKey);
      if (!options.forceNetwork && isCacheUsable(cachedEntry, parsedTarget.href)) {
        if (restoreFromCache(cachedEntry, options)) {
          return Promise.resolve();
        }
      }

      const mySeq = ++navSeq;
      const prefetched = !options.forceNetwork ? consumePrefetch(targetKey) : null;
      if (prefetched) {
        activeNavKey = targetKey;
        applyOptimisticDockState(parsedTarget.pathname);
        return applyHtmlPayload(prefetched, parsedTarget, Object.assign({}, options, { fromPrefetch: true }))
          .catch(function () {
            window.location.assign(parsedTarget.href);
          })
          .finally(function () {
            if (mySeq === navSeq) {
              activeNavKey = null;
            }
          });
      }

      const inflightPrefetch = !options.forceNetwork ? prefetchInflight.get(targetKey) : null;
      if (inflightPrefetch) {
        activeNavKey = targetKey;
        applyOptimisticDockState(parsedTarget.pathname);
        startProgress();
        return inflightPrefetch
          .then(function (payload) {
            if (mySeq !== navSeq) return null;
            if (payload) {
              prefetchCache.delete(targetKey);
              return applyHtmlPayload(payload, parsedTarget, Object.assign({}, options, { fromPrefetch: true }));
            }
            return navigate(parsedTarget.href, Object.assign({}, options, { forceNetwork: true }));
          })
          .catch(function () {
            if (mySeq === navSeq) {
              window.location.assign(parsedTarget.href);
            }
          })
          .finally(function () {
            if (mySeq === navSeq) {
              activeNavKey = null;
              finishProgress();
            }
          });
      }

      activeAbort = typeof AbortController === 'function' ? new AbortController() : null;
      activeNavKey = targetKey;
      const currentSignal = activeAbort ? activeAbort.signal : undefined;

      applyOptimisticDockState(parsedTarget.pathname);
      startProgress();

      return fetch(parsedTarget.href, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
          'X-AB-Pjax': '1',
          'Accept': 'text/html'
        },
        signal: currentSignal
      })
        .then(function (res) {
          const contentType = res.headers.get('content-type') || '';
          if ((!res.ok && res.status !== 404) || contentType.indexOf('text/html') === -1) {
            window.location.assign(res.url || parsedTarget.href);
            return null;
          }
          return res.text().then(function (html) {
            return { html: html, finalUrl: res.url || parsedTarget.href };
          });
        })
        .then(function (payload) {
          return applyHtmlPayload(payload, parsedTarget, options);
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') return;
          window.location.assign(parsedTarget.href);
        })
        .finally(function () {
          if (mySeq === navSeq) {
            activeNavKey = null;
            finishProgress();
          }
        });
    };

    const submitPjaxForm = function (form, actionUrl, submitter) {
      if (activeAbort) activeAbort.abort();
      activeAbort = typeof AbortController === 'function' ? new AbortController() : null;
      const currentSignal = activeAbort ? activeAbort.signal : undefined;

      const formData = new FormData(form);
      if (submitter && submitter.name) {
        formData.append(submitter.name, submitter.value || '');
      }

      const submitBtn = submitter || form.querySelector('button[type="submit"], input[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;
      startProgress();

      return fetch(actionUrl.href, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'X-AB-Pjax': '1',
          'Accept': 'text/html'
        },
        body: formData,
        signal: currentSignal
      })
        .then(function (res) {
          const finalUrl = res.url || actionUrl.href;
          let finalParsed;
          try {
            finalParsed = new URL(finalUrl, window.location.origin);
          } catch (e) {
            window.location.assign(finalUrl);
            return null;
          }
          const contentType = res.headers.get('content-type') || '';
          if (!isEligibleUrl(finalParsed) || (!res.ok && res.status !== 404 && res.status !== 422) || contentType.indexOf('text/html') === -1) {
            window.location.assign(finalUrl);
            return null;
          }
          return res.text().then(function (html) {
            return { html: html, finalUrl: finalUrl };
          });
        })
        .then(function (payload) {
          if (!payload) return null;
          prefetchCache.clear();
          hubCache.forEach(function (entry) { entry.dirty = true; });
          return applyHtmlPayload(payload, actionUrl, { isPopstate: false });
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') return;
          if (submitBtn) submitBtn.disabled = false;
          form.setAttribute('data-no-pjax', '1');
          form.submit();
        })
        .finally(function () {
          if (submitBtn) submitBtn.disabled = false;
          finishProgress();
        });
    };

    const init = function () {
      if (initialized) return;
      initialized = true;

      const initialMobileMeta = resolveHubMetaFromPath(window.location.pathname, false);
      const initialDesktopMeta = resolveHubMetaFromPath(window.location.pathname, true);
      const initMobileDock = document.getElementById('liquidDock');
      if (initMobileDock) initMobileDock.classList.toggle('is-subroute', initialMobileMeta.isSubRoute);
      const initDesktopDock = document.getElementById('desktopDock');
      if (initDesktopDock) initDesktopDock.classList.toggle('is-subroute', initialDesktopMeta.isSubRoute);

      const curMain = document.querySelector('main[data-ab-pjax-main], main');
      if (curMain) {
        initialRawHtmlMap.set(curMain, curMain.innerHTML.trim());
      }

      if (window.history && typeof window.history.replaceState === 'function') {
        const initialState = Object.assign({}, window.history.state || {}, {
          abPjax: true,
          url: window.location.href,
          scrollY: window.scrollY || 0
        });
        window.history.replaceState(initialState, '', window.location.href);
      }

      ABClient.events.on('cart:updated', function (detail) {
        if (detail && detail.source === 'pjax') return;
        prefetchCache.clear();
        const cartEntry = hubCache.get('cart');
        if (cartEntry) cartEntry.dirty = true;
      });

      ABClient.events.on('async-form:done', function (detail) {
        prefetchCache.clear();
        if (!detail || !detail.mode) return;
        if (detail.mode.indexOf('cart') !== -1) {
          const cartEntry = hubCache.get('cart');
          if (cartEntry) cartEntry.dirty = true;
        }
        if (detail.mode.indexOf('account') !== -1 || detail.mode.indexOf('auth') !== -1) {
          const accEntry = hubCache.get('account');
          if (accEntry) accEntry.dirty = true;
        }
      });

      ABClient.events.on('auth:changed', function () {
        prefetchCache.clear();
        hubCache.forEach(function (entry) { entry.dirty = true; });
      });

      ABClient.events.on('pjax:url-updated', function (detail) {
        if (detail && detail.url) {
          try {
            lastPjaxPath = new URL(detail.url, window.location.origin).pathname;
          } catch (e) {}
        }
      });

      document.addEventListener('pointerenter', function (e) {
        if (e.pointerType === 'touch') return;
        const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!link || link.hasAttribute('data-no-pjax') || link.hasAttribute('download')) return;
        const rawHref = link.getAttribute('href') || '';
        if (!rawHref || rawHref.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(rawHref)) return;

        window.clearTimeout(hoverTimer);
        hoverTimer = window.setTimeout(function () {
          prefetchUrl(link.href);
        }, 65);
      }, true);

      document.addEventListener('pointerleave', function (e) {
        if (e.target && e.target.closest && e.target.closest('a[href]')) {
          window.clearTimeout(hoverTimer);
        }
      }, true);

      document.addEventListener('touchstart', function (e) {
        const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!link || link.hasAttribute('data-no-pjax') || link.hasAttribute('download')) return;
        const rawHref = link.getAttribute('href') || '';
        if (!rawHref || rawHref.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(rawHref)) return;
        prefetchUrl(link.href);
      }, { passive: true });

      document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
          return;
        }
        const link = e.target.closest('a[href]');
        if (!link) return;
        if (
          link.hasAttribute('data-no-pjax') ||
          link.hasAttribute('data-ab-desktop-search-link') ||
          link.hasAttribute('data-ab-auth-trigger') ||
          link.hasAttribute('download') ||
          (link.getAttribute('target') && link.getAttribute('target') !== '_self')
        ) {
          return;
        }

        const rawHref = link.getAttribute('href') || '';
        if (!rawHref || rawHref.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(rawHref)) return;

        let rootUrl;
        try {
          rootUrl = new URL(link.href, window.location.origin);
        } catch (err) {
          return;
        }
        if (!isEligibleUrl(rootUrl)) return;

        e.preventDefault();

        const isTopLevelDockHub = Boolean(link.matches(DOCK_HUB_SELECTOR));
        const currentHubKey = resolveHubFromPath(window.location.pathname, true);
        const targetHubKey = resolveHubFromPath(rootUrl.pathname, true);

        if (isTopLevelDockHub) {
          if (targetHubKey === currentHubKey) {
            if (
              window.location.pathname === rootUrl.pathname &&
              window.location.search === rootUrl.search
            ) {
              closeDesktopDropdowns();
              window.scrollTo({ top: 0, behavior: 'smooth' });
              return;
            }
            // Active hub on a sub-route -> tap returns to hub root
            navigate(rootUrl.href, { isPopstate: false, forceNetwork: false });
            return;
          }

          // Switching to another hub -> restore lastUrl if cached & usable
          const cached = hubCache.get(targetHubKey);
          const resolvedHref = (cached && !cached.dirty && cached.lastUrl) ? cached.lastUrl : rootUrl.href;
          navigate(resolvedHref, { isPopstate: false });
          return;
        }

        if (
          rootUrl.pathname === window.location.pathname &&
          rootUrl.search === window.location.search &&
          !rootUrl.hash
        ) {
          closeDesktopDropdowns();
          window.scrollTo({ top: 0, behavior: 'smooth' });
          return;
        }

        const sourceCardImg = link.matches('.c-product-card')
          ? link.querySelector('.c-product-card__thumb img')
          : null;

        navigate(rootUrl.href, { isPopstate: false, sourceCardImg: sourceCardImg });
      });

      document.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        if (
          form.hasAttribute('data-no-pjax') ||
          form.hasAttribute('data-ab-async-form') ||
          form.hasAttribute('data-ab-search-form') ||
          form.hasAttribute('data-ab-auth-login-form') ||
          form.hasAttribute('data-ab-auth-signup-form') ||
          form.hasAttribute('data-ab-auth-verify-form') ||
          (form.getAttribute('target') && form.getAttribute('target') !== '_self') ||
          (form.getAttribute('enctype') || '').toLowerCase() === 'multipart/form-data'
        ) {
          return;
        }

        let actionUrl;
        try {
          actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
        } catch (err) {
          return;
        }
        if (!isEligibleUrl(actionUrl)) return;

        const method = (form.getAttribute('method') || 'get').toLowerCase();
        e.preventDefault();

        if (method === 'get') {
          const params = new URLSearchParams();
          const formData = new FormData(form);
          formData.forEach(function (val, key) {
            if (typeof val === 'string') params.append(key, val);
          });
          if (e.submitter && e.submitter.name) {
            params.append(e.submitter.name, e.submitter.value || '');
          }
          actionUrl.search = params.toString();
          navigate(actionUrl.href, { isPopstate: false, forceNetwork: true });
          return;
        }

        if (method === 'post') {
          submitPjaxForm(form, actionUrl, e.submitter || null);
        }
      });

      window.addEventListener('popstate', function (e) {
        if (
          window.location.pathname === '/search' &&
          lastPjaxPath === '/search' &&
          e.state &&
          e.state.searchUrl
        ) {
          return;
        }
        const restoreY = e.state && typeof e.state.scrollY === 'number' ? e.state.scrollY : 0;
        navigate(window.location.href, { isPopstate: true, restoreScrollY: restoreY });
      });
    };

    return {
      init: init,
      navigate: navigate,
      invalidate: function (hubKey) {
        prefetchCache.clear();
        if (hubKey) {
          const entry = hubCache.get(hubKey);
          if (entry) entry.dirty = true;
        } else {
          hubCache.forEach(function (entry) { entry.dirty = true; });
        }
      }
    };
  })();

  // Behavior: Storefront Footer Animated Background (Coordinate Grid + Neon Signature)
  ABClient.behavior.register('footer-bg', '[data-ab-footer-bg]', function (footerEl) {
    const nodesGroup = footerEl.querySelector('[data-ab-coord-nodes]');
    const bgStage = footerEl.querySelector('[data-ab-neon-bg]');
    const tip = footerEl.querySelector('[data-ab-pen-tip]');
    const p1 = footerEl.querySelector('#bgPenPath1');
    const p2 = footerEl.querySelector('#bgPenPath2');
    const c1 = footerEl.querySelector('#bgPenCore1');
    const c2 = footerEl.querySelector('#bgPenCore2');
    const s1 = footerEl.querySelector('#bgPenStitch1');
    const s2 = footerEl.querySelector('#bgPenStitch2');

    if (!nodesGroup || !bgStage || !tip || !p1 || !p2 || !c1 || !c2 || !s1 || !s2) {
      return;
    }

    const parsedStep = parseInt(footerEl.getAttribute('data-ab-grid-step') || '128', 10);
    const STEP = Number.isFinite(parsedStep) ? Math.max(48, Math.min(256, parsedStep)) : 128;
    const parsedScale = parseFloat(footerEl.getAttribute('data-ab-node-scale') || '1');
    const nodeScale = Number.isFinite(parsedScale) ? Math.max(0.5, Math.min(2.5, parsedScale)) : 1;
    const parsedFade = parseFloat(footerEl.getAttribute('data-ab-fade-base') || '6.5');
    const fadeBase = Number.isFinite(parsedFade) ? Math.max(1.5, Math.min(20, parsedFade)) : 6.5;
    const fadeSpread = fadeBase * (5.5 / 6.5);

    let lastCols = 0;
    let lastRows = 0;

    function buildCoordinateNodes() {
      const rect = footerEl.getBoundingClientRect();
      const cols = Math.ceil(rect.width / STEP) + 1;
      const rows = Math.ceil(rect.height / STEP) + 1;
      if (cols === lastCols && rows === lastRows) return;
      lastCols = cols;
      lastRows = rows;

      const frag = document.createDocumentFragment();
      const svgNS = 'http://www.w3.org/2000/svg';
      const s = nodeScale;
      const rStar = +(5.5 * s).toFixed(2);
      const hx = +(4.5 * s).toFixed(2);
      const hxInner = +(0.9 * s).toFixed(2);
      const hy1 = +(1.3 * s).toFixed(2);
      const hy2 = +(4.1 * s).toFixed(2);
      const hy3 = +(4.5 * s).toFixed(2);
      const hy4 = +(2.0 * s).toFixed(2);
      const hy5 = +(5.0 * s).toFixed(2);

      for (let r = 1; r < rows; r++) {
        for (let c = 1; c < cols; c++) {
          const cx = c * STEP;
          const cy = r * STEP;
          const path = document.createElementNS(svgNS, 'path');

          if ((r + c) % 2 === 0) {
            path.setAttribute(
              'd',
              `M ${cx} ${cy - rStar} Q ${cx} ${cy} ${cx - rStar} ${cy} Q ${cx} ${cy} ${cx} ${cy + rStar} Q ${cx} ${cy} ${cx + rStar} ${cy} Q ${cx} ${cy} ${cx} ${cy - rStar} Z`
            );
          } else {
            path.setAttribute(
              'd',
              `M ${cx + hx} ${cy - hy1} C ${cx + hx} ${cy - hy2}, ${cx + hxInner} ${cy - hy3}, ${cx} ${cy - hy4} C ${cx - hxInner} ${cy - hy3}, ${cx - hx} ${cy - hy2}, ${cx - hx} ${cy - hy1} C ${cx - hx} ${cy + hy4}, ${cx} ${cy + hy5}, ${cx} ${cy + hy5} C ${cx} ${cy + hy5}, ${cx + hx} ${cy + hy4}, ${cx + hx} ${cy - hy1} Z`
            );
          }

          const randDur = (fadeBase + Math.random() * fadeSpread).toFixed(2);
          const randDelay = (Math.random() * 6.0).toFixed(2);
          path.style.setProperty('--dur', `${randDur}s`);
          path.style.setProperty('--delay', `${randDelay}s`);
          path.classList.add('coord-node');
          frag.appendChild(path);
        }
      }

      nodesGroup.replaceChildren(frag);
    }

    buildCoordinateNodes();
    let resizeTimer = null;
    window.addEventListener('resize', function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(buildCoordinateNodes, 240);
    });

    const len1 = p1.getTotalLength();
    const len2 = p2.getTotalLength();
    const totalLen = len1 + len2;

    let rafId = null;
    let cycleTimer = null;
    let isVisible = false;

    const easeCalm = function (t) {
      return t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2;
    };

    function resetBgPen() {
      [p1, c1, s1].forEach(function (el) {
        el.style.strokeDasharray = `${len1}`;
        el.style.strokeDashoffset = `${len1}`;
      });
      [p2, c2, s2].forEach(function (el) {
        el.style.strokeDasharray = `${len2}`;
        el.style.strokeDashoffset = `${len2}`;
      });
      bgStage.classList.remove('drawn', 'drawing', 'neon-flicker', 'fading-out');
    }

    function triggerFadeOut() {
      if (bgStage.classList.contains('neon-flicker')) {
        bgStage.classList.remove('neon-flicker');
        void bgStage.offsetWidth;
      }
      bgStage.classList.remove('drawing');
      bgStage.classList.add('fading-out');
    }

    function runInfiniteSignatureLoop(drawDuration) {
      const duration = drawDuration || 4600;
      if (!isVisible) return;
      if (rafId) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      clearTimeout(cycleTimer);

      resetBgPen();

      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        [p1, c1, s1, p2, c2, s2].forEach(function (el) {
          el.style.strokeDashoffset = '0';
        });
        bgStage.classList.add('drawn');
        return;
      }

      bgStage.classList.add('drawing');
      const start = performance.now();

      function frame(now) {
        if (!isVisible) return;
        const progress = Math.min((now - start) / duration, 1);
        const dist = easeCalm(progress) * totalLen;

        if (dist <= len1) {
          const off1 = len1 - dist;
          [p1, c1, s1].forEach(function (el) {
            el.style.strokeDashoffset = off1;
          });
          const pt = p1.getPointAtLength(dist);
          tip.setAttribute('cx', pt.x.toFixed(1));
          tip.setAttribute('cy', pt.y.toFixed(1));
        } else {
          [p1, c1, s1].forEach(function (el) {
            el.style.strokeDashoffset = '0';
          });
          const d2 = Math.min(dist - len1, len2);
          const off2 = len2 - d2;
          [p2, c2, s2].forEach(function (el) {
            el.style.strokeDashoffset = off2;
          });
          const pt = p2.getPointAtLength(d2);
          tip.setAttribute('cx', pt.x.toFixed(1));
          tip.setAttribute('cy', pt.y.toFixed(1));
        }

        if (progress < 1) {
          rafId = requestAnimationFrame(frame);
        } else {
          bgStage.classList.remove('drawing');
          bgStage.classList.add('drawn', 'neon-flicker');
          rafId = null;

          cycleTimer = setTimeout(function () {
            if (!isVisible) return;
            triggerFadeOut();

            cycleTimer = setTimeout(function () {
              if (isVisible) runInfiniteSignatureLoop(duration);
            }, 2800);
          }, 3900);
        }
      }

      rafId = requestAnimationFrame(frame);
    }

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(
        function (entries) {
          entries.forEach(function (entry) {
            if (entry.isIntersecting) {
              footerEl.classList.add('is-in-view');
              if (!isVisible) {
                isVisible = true;
                runInfiniteSignatureLoop();
              }
            } else {
              footerEl.classList.remove('is-in-view');
              isVisible = false;
              if (rafId) {
                cancelAnimationFrame(rafId);
                rafId = null;
              }
              clearTimeout(cycleTimer);
              if (bgStage.classList.contains('drawing') || bgStage.classList.contains('drawn')) {
                triggerFadeOut();
              }
            }
          });
        },
        { threshold: 0.15 }
      );
      observer.observe(footerEl);
    } else {
      footerEl.classList.add('is-in-view');
      isVisible = true;
      runInfiniteSignatureLoop();
    }
  });

  window.ABClient = ABClient;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      ABClient.behavior.mount(document);
      ABClient.pjax.init();
    });
  } else {
    ABClient.behavior.mount(document);
    ABClient.pjax.init();
  }
})(window, document);

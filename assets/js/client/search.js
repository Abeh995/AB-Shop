/**
 * AB-Socks Storefront Search & Discovery Hub Module (assets/js/client/search.js)
 *
 * Handles progressive-enhancement HTML-over-the-Wire filtering, live hub search,
 * URL synchronization (history.replaceState / popstate), Mobile Filter Tray,
 * and localStorage recent search history.
 */
(function (window, document) {
  'use strict';

  const STORAGE_KEY = 'ab_recent_searches';
  const MAX_RECENT = 6;
  let activeAbort = null;
  let typingTimer = null;
  let priceTimer = null;

  const readRecentSearches = function () {
    try {
      const raw = window.localStorage.getItem(STORAGE_KEY);
      const parsed = raw ? JSON.parse(raw) : [];
      return Array.isArray(parsed) ? parsed.filter(function (item) {
        return typeof item === 'string' && item.trim() !== '';
      }) : [];
    } catch (e) {
      return [];
    }
  };

  const writeRecentSearches = function (items) {
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify(items.slice(0, MAX_RECENT)));
    } catch (e) {
      // Ignore storage quota/privacy mode failures
    }
  };

  const saveRecentSearch = function (query) {
    const clean = String(query || '').trim();
    if (clean.length < 2) return;
    const norm = window.ABClient && ABClient.fmt ? ABClient.fmt.normalize(clean) : clean.toLowerCase();
    const list = readRecentSearches().filter(function (existing) {
      const exNorm = window.ABClient && ABClient.fmt ? ABClient.fmt.normalize(existing) : existing.toLowerCase();
      return exNorm !== norm;
    });
    list.unshift(clean);
    writeRecentSearches(list);
  };

  const removeRecentSearch = function (query) {
    const norm = window.ABClient && ABClient.fmt ? ABClient.fmt.normalize(query) : String(query || '').toLowerCase();
    const next = readRecentSearches().filter(function (existing) {
      const exNorm = window.ABClient && ABClient.fmt ? ABClient.fmt.normalize(existing) : existing.toLowerCase();
      return exNorm !== norm;
    });
    writeRecentSearches(next);
  };

  const renderRecentSearches = function (root, onSelectQuery) {
    const section = root.querySelector('[data-ab-recent-section]');
    const listEl = root.querySelector('[data-ab-recent-list]');
    if (!section || !listEl) return;

    const items = readRecentSearches();
    if (!items.length) {
      section.hidden = true;
      listEl.innerHTML = '';
      return;
    }

    const esc = window.ABClient && ABClient.fmt && typeof ABClient.fmt.esc === 'function'
      ? ABClient.fmt.esc
      : function (s) {
          return String(s).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
          });
        };
    listEl.innerHTML = items.map(function (term) {
      return '<span class="search-recent-chip-wrap">' +
        '<button type="button" class="search-recent-chip-btn" data-ab-recent-term="' + esc(term) + '">' + esc(term) + '</button>' +
        '<button type="button" class="search-recent-chip-remove" data-ab-recent-delete="' + esc(term) + '" aria-label="حذف ' + esc(term) + '">✕</button>' +
        '</span>';
    }).join('');
    section.hidden = false;

    listEl.querySelectorAll('[data-ab-recent-term]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        onSelectQuery(btn.getAttribute('data-ab-recent-term') || '');
      });
    });

    listEl.querySelectorAll('[data-ab-recent-delete]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        removeRecentSearch(btn.getAttribute('data-ab-recent-delete') || '');
        renderRecentSearches(root, onSelectQuery);
      });
    });
  };

  const buildQueryFromForm = function (formEl) {
    const params = new URLSearchParams();
    const formData = new FormData(formEl);
    formData.forEach(function (value, key) {
      const str = String(value || '').trim();
      if (str !== '') {
        params.set(key, str);
      }
    });
    return params;
  };

  const setTrayOpen = function (root, open) {
    const panel = root.querySelector('[data-ab-filter-panel]');
    const backdrop = root.querySelector('[data-ab-filter-tray-close].search-filter-backdrop');
    const trigger = root.querySelector('[data-ab-filter-tray-open]');
    if (!panel) return;
    panel.classList.toggle('is-open', open);
    if (backdrop) backdrop.hidden = !open;
    if (trigger) trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.body.style.overflow = open ? 'hidden' : '';
  };

  const mountSearchWorkspace = function (root) {
    const formEl = root.querySelector('[data-ab-search-form]');
    if (!formEl) return;

    const inputEl = formEl.querySelector('[data-ab-hub-input]');
    const spinnerEl = formEl.querySelector('[data-ab-hub-spinner]');
    const clearBtn = formEl.querySelector('[data-ab-hub-clear]');
    const headingEl = document.querySelector('.search-hub-header .hub-title');

    const syncHeading = function (queryText) {
      if (!headingEl) return;
      headingEl.textContent = queryText ? ('نتایج جستجو برای «' + queryText + '»') : 'جستجو و کشف محصولات';
    };

    const fetchWorkspace = function (queryString, opts) {
      const options = opts || {};
      const qs = queryString ? ('?' + queryString.replace(/^\?/, '')) : '';
      const ajaxUrl = '/ajax/search_results.php' + qs;

      if (activeAbort) activeAbort.abort();
      activeAbort = new AbortController();

      root.classList.add('is-busy');
      if (spinnerEl) spinnerEl.hidden = false;

      const preserveFocus = options.preserveFocus && document.activeElement === inputEl;
      const selStart = preserveFocus ? inputEl.selectionStart : null;
      const selEnd = preserveFocus ? inputEl.selectionEnd : null;

      window.ABClient.api.get(ajaxUrl, { signal: activeAbort.signal })
        .then(function (data) {
          root.classList.remove('is-busy');
          if (!data || !data.ok || typeof data.html !== 'string') return;

          if (data.query) {
            saveRecentSearch(data.query);
          }

          setTrayOpen(root, false);
          root.innerHTML = data.html;
          if (window.ABClient && ABClient.behavior) {
            ABClient.behavior.mount(root);
          }
          mountSearchWorkspace(root);
          syncHeading(data.query || '');

          if (!options.skipHistory && window.history) {
            const nextUrl = data.url || '/search';
            if (options.pushHistory) {
              window.history.pushState({ searchUrl: nextUrl }, '', nextUrl);
            } else {
              window.history.replaceState({ searchUrl: nextUrl }, '', nextUrl);
            }
            if (window.ABClient && ABClient.events) {
              ABClient.events.emit('pjax:url-updated', { url: nextUrl });
            }
          }

          if (preserveFocus) {
            const nextInput = root.querySelector('[data-ab-hub-input]');
            if (nextInput) {
              nextInput.focus({ preventScroll: true });
              if (selStart !== null && selEnd !== null && typeof nextInput.setSelectionRange === 'function') {
                try {
                  nextInput.setSelectionRange(selStart, selEnd);
                } catch (err) {
                  // Ignore selection range errors on search inputs
                }
              }
            }
          } else if (options.scrollToResults) {
            const resultsEl = root.querySelector('.search-results-region') || root;
            resultsEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        })
        .catch(function (err) {
          if (!err || err.name !== 'AbortError') {
            root.classList.remove('is-busy');
            if (spinnerEl) spinnerEl.hidden = true;
          }
        });
    };

    const submitViaAjax = function (opts) {
      const params = buildQueryFromForm(formEl);
      fetchWorkspace(params.toString(), opts);
    };

    renderRecentSearches(root, function (term) {
      if (inputEl) {
        inputEl.value = term;
      }
      submitViaAjax({ pushHistory: true, scrollToResults: true });
    });

    const recentClearBtn = root.querySelector('[data-ab-recent-clear]');
    if (recentClearBtn) {
      recentClearBtn.addEventListener('click', function () {
        writeRecentSearches([]);
        renderRecentSearches(root, function () {});
      });
    }

    if (inputEl) {
      if (inputEl.value.trim().length >= 2) {
        saveRecentSearch(inputEl.value.trim());
      }
      inputEl.addEventListener('input', function () {
        if (clearBtn) clearBtn.hidden = inputEl.value.length === 0;
        window.clearTimeout(typingTimer);
        typingTimer = window.setTimeout(function () {
          submitViaAjax({ preserveFocus: true });
        }, 320);
      });
    }

    if (clearBtn && inputEl) {
      clearBtn.addEventListener('click', function () {
        inputEl.value = '';
        clearBtn.hidden = true;
        submitViaAjax({ preserveFocus: true });
      });
    }

    formEl.addEventListener('submit', function (e) {
      e.preventDefault();
      window.clearTimeout(typingTimer);
      window.clearTimeout(priceTimer);
      submitViaAjax({ pushHistory: true, scrollToResults: true });
    });

    root.querySelectorAll('[data-ab-filter-control]').forEach(function (ctrl) {
      ctrl.addEventListener('change', function () {
        submitViaAjax({ pushHistory: true });
      });
    });

    root.querySelectorAll('[data-ab-filter-price]').forEach(function (priceInput) {
      priceInput.addEventListener('input', function () {
        window.clearTimeout(priceTimer);
        priceTimer = window.setTimeout(function () {
          submitViaAjax({ preserveFocus: false });
        }, 450);
      });
    });

    root.querySelectorAll('[data-ab-price-preset]').forEach(function (presetBtn) {
      presetBtn.addEventListener('click', function () {
        const minInput = root.querySelector('#searchMinPrice');
        const maxInput = root.querySelector('#searchMaxPrice');
        if (!minInput || !maxInput) return;
        const isAlreadySelected = presetBtn.classList.contains('is-selected');
        minInput.value = isAlreadySelected ? '' : (presetBtn.getAttribute('data-min') || '');
        maxInput.value = isAlreadySelected ? '' : (presetBtn.getAttribute('data-max') || '');
        submitViaAjax({ pushHistory: true });
      });
    });

    const quickSortEl = root.querySelector('[data-ab-quick-sort]');
    if (quickSortEl) {
      quickSortEl.addEventListener('change', function () {
        const mainSort = root.querySelector('#searchFilterSort');
        if (mainSort) {
          mainSort.value = quickSortEl.value;
        }
        submitViaAjax({ pushHistory: true });
      });
    }

    formEl.querySelectorAll('[data-ab-quick-toggle]').forEach(function (quickBox) {
      quickBox.addEventListener('change', function () {
        const targetName = quickBox.getAttribute('data-ab-quick-toggle');
        const mainBox = root.querySelector('input[name="' + targetName + '"]');
        if (mainBox) {
          mainBox.checked = quickBox.checked;
        }
        submitViaAjax({ pushHistory: true });
      });
    });

    root.querySelectorAll('[data-ab-filter-tray-open]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        setTrayOpen(root, true);
      });
    });

    root.querySelectorAll('[data-ab-filter-tray-close]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        setTrayOpen(root, false);
      });
    });

    root.querySelectorAll('[data-ab-remove-filter], [data-ab-filter-reset], [data-ab-search-tag], [data-ab-search-category], .c-pagination__item').forEach(function (link) {
      link.addEventListener('click', function (e) {
        const href = link.getAttribute('href');
        if (!href) return;
        e.preventDefault();
        const url = new URL(href, window.location.origin);
        fetchWorkspace(url.searchParams.toString(), {
          pushHistory: true,
          scrollToResults: link.classList.contains('c-pagination__item')
        });
      });
    });
  };

  let activeSearchRoot = null;
  let globalListenersBound = false;

  const bindGlobalSearchListeners = function () {
    if (globalListenersBound) return;
    globalListenersBound = true;

    document.addEventListener('keydown', function (e) {
      if (!activeSearchRoot || !document.body.contains(activeSearchRoot)) return;
      if (e.key === 'Escape') {
        const panel = activeSearchRoot.querySelector('[data-ab-filter-panel].is-open');
        if (panel) setTrayOpen(activeSearchRoot, false);
      }
    });

    window.addEventListener('popstate', function (e) {
      if (!activeSearchRoot || !document.body.contains(activeSearchRoot)) return;
      if (window.location.pathname !== '/search') return;
      if (e.state && e.state.abPjax && !(e.state.searchUrl)) return;

      const params = new URLSearchParams(window.location.search);
      window.ABClient.api.get('/ajax/search_results.php' + (params.toString() ? '?' + params.toString() : ''))
        .then(function (data) {
          if (!data || !data.ok || typeof data.html !== 'string') return;
          if (!activeSearchRoot || !document.body.contains(activeSearchRoot)) return;
          setTrayOpen(activeSearchRoot, false);
          activeSearchRoot.innerHTML = data.html;
          if (window.ABClient && ABClient.behavior) {
            ABClient.behavior.mount(activeSearchRoot);
          }
          mountSearchWorkspace(activeSearchRoot);
        })
        .catch(function () {
          window.location.reload();
        });
    });
  };

  const setupSearchWorkspace = function (root) {
    if (!root) return;
    activeSearchRoot = root;
    mountSearchWorkspace(root);
    bindGlobalSearchListeners();
  };

  if (window.ABClient && window.ABClient.behavior) {
    window.ABClient.behavior.register('search-workspace', '[data-ab-search-root]', setupSearchWorkspace);
  } else {
    const fallbackInit = function () {
      setupSearchWorkspace(document.querySelector('[data-ab-search-root]'));
    };
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fallbackInit);
    } else {
      fallbackInit();
    }
  }
})(window, document);

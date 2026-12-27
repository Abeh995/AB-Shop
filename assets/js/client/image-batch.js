/**
 * AB-Socks Batched Thumbnail Loader (assets/js/client/image-batch.js)
 *
 * Groups visible thumbnail images carrying [data-ab-batch-src] into single
 * /img-batch.php?f=... requests (max 12 per batch) to prevent PHP-FPM
 * exhaustion and firewall rate-limiting on shared hosting.
 * Registered via ABClient.behavior.register for PJAX-safe lifecycle.
 */
(function (window, document) {
  'use strict';

  if (!window.ABClient || !window.ABClient.behavior) return;

  const BATCH_SIZE = 12;
  const FLUSH_DELAY_MS = 40;
  const FALLBACK_CONCURRENCY = 2;
  const CACHE_MAX = 200;

  const dataUriCache = new Map();
  const pendingTargets = new Map(); // batchKey -> Set<HTMLImageElement>
  let flushTimer = null;
  let inFlightBatches = 0;

  function cacheSet(key, uri) {
    if (dataUriCache.size >= CACHE_MAX) {
      const oldest = dataUriCache.keys().next().value;
      if (oldest !== undefined) dataUriCache.delete(oldest);
    }
    dataUriCache.set(key, uri);
  }

  function applyImage(img, src) {
    if (!img || !src) return;
    img.src = src;
    img.removeAttribute('data-ab-batch-src');
    img.setAttribute('data-ab-batch-loaded', '1');
  }

  function fallbackLoadQueue(items) {
    let idx = 0;
    let active = 0;

    function next() {
      while (active < FALLBACK_CONCURRENCY && idx < items.length) {
        const entry = items[idx++];
        const fallbackUrl = entry.img.getAttribute('data-ab-batch-fallback') || ('/uploads/' + entry.key);
        active++;
        entry.img.addEventListener('load', done, { once: true });
        entry.img.addEventListener('error', done, { once: true });
        applyImage(entry.img, fallbackUrl);
      }
    }

    function done() {
      active--;
      next();
    }

    next();
  }

  function flushQueue() {
    flushTimer = null;
    if (!pendingTargets.size) return;

    const allKeys = Array.from(pendingTargets.keys());
    const sliceKeys = allKeys.slice(0, BATCH_SIZE);
    const batchTargets = new Map();

    sliceKeys.forEach(function (key) {
      batchTargets.set(key, pendingTargets.get(key));
      pendingTargets.delete(key);
    });

    if (pendingTargets.size) {
      scheduleFlush(120);
    }

    const query = encodeURIComponent(sliceKeys.join(','));
    inFlightBatches++;

    fetch('/img-batch.php?f=' + query, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (res) {
        if (!res.ok) throw new Error('Batch HTTP ' + res.status);
        return res.json();
      })
      .then(function (payload) {
        const map = (payload && payload.ok && payload.images) ? payload.images : {};
        const missed = [];

        batchTargets.forEach(function (imgSet, key) {
          const uri = map[key];
          if (uri) {
            cacheSet(key, uri);
            imgSet.forEach(function (img) {
              applyImage(img, uri);
            });
          } else {
            imgSet.forEach(function (img) {
              missed.push({ key: key, img: img });
            });
          }
        });

        if (missed.length) {
          fallbackLoadQueue(missed);
        }
      })
      .catch(function () {
        const missed = [];
        batchTargets.forEach(function (imgSet, key) {
          imgSet.forEach(function (img) {
            missed.push({ key: key, img: img });
          });
        });
        fallbackLoadQueue(missed);
      })
      .finally(function () {
        inFlightBatches = Math.max(0, inFlightBatches - 1);
      });
  }

  function scheduleFlush(delay) {
    if (flushTimer !== null) return;
    flushTimer = window.setTimeout(flushQueue, typeof delay === 'number' ? delay : FLUSH_DELAY_MS);
  }

  function enqueueImage(img) {
    const key = (img.getAttribute('data-ab-batch-src') || '').trim();
    if (!key) return;

    if (dataUriCache.has(key)) {
      applyImage(img, dataUriCache.get(key));
      return;
    }

    if (!pendingTargets.has(key)) {
      pendingTargets.set(key, new Set());
    }
    pendingTargets.get(key).add(img);
    scheduleFlush(inFlightBatches > 0 ? 120 : FLUSH_DELAY_MS);
  }

  // Expose helper for dynamic DOM insertions (e.g. Box Builder load-more / filters)
  window.ABClient.imageBatch = {
    scan: function (container) {
      const root = container || document;
      const imgs = root.querySelectorAll('img[data-ab-batch-src]');
      if (!imgs.length) return;

      if (!('IntersectionObserver' in window)) {
        imgs.forEach(enqueueImage);
        return;
      }

      const io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            io.unobserve(entry.target);
            enqueueImage(entry.target);
          }
        });
      }, { rootMargin: '240px 0px' });

      imgs.forEach(function (img) {
        const key = (img.getAttribute('data-ab-batch-src') || '').trim();
        if (key && dataUriCache.has(key)) {
          applyImage(img, dataUriCache.get(key));
        } else {
          io.observe(img);
        }
      });
    },
    getCached: function (key) {
      return key ? (dataUriCache.get(key) || '') : '';
    }
  };

  window.ABClient.behavior.register('image-batch', 'img[data-ab-batch-src]', function (img) {
    if (!('IntersectionObserver' in window)) {
      enqueueImage(img);
      return;
    }

    const key = (img.getAttribute('data-ab-batch-src') || '').trim();
    if (key && dataUriCache.has(key)) {
      applyImage(img, dataUriCache.get(key));
      return;
    }

    const io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          io.unobserve(entry.target);
          enqueueImage(entry.target);
        }
      });
    }, { rootMargin: '240px 0px' });

    io.observe(img);
  });
})(window, document);

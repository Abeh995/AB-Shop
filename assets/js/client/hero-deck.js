/**
 * Interactive Hero Card Deck — PJAX-safe storefront behavior.
 * Desktop (>=861px): 3D left-fanned stack with click/drag/arrow/keyboard nav and pointer tilt.
 * Mobile/Tablet (<861px): 3D Center Fan stack with horizontal touch swipe (pan-y safe),
 *   side-card tap, and a one-time subtle peek nudge affordance.
 */
(function () {
  'use strict';

  if (!window.ABClient || !window.ABClient.behavior) {
    return;
  }

  window.ABClient.behavior.register('hero-deck', '[data-ab-hero-deck]', function (root) {
    var track = root.querySelector('[data-deck-track]');
    var cards = Array.prototype.slice.call(root.querySelectorAll('[data-deck-card]'));
    var dots = Array.prototype.slice.call(root.querySelectorAll('[data-deck-dot]'));
    var prevBtn = root.querySelector('[data-deck-prev]');
    var nextBtn = root.querySelector('[data-deck-next]');

    if (!track || cards.length < 2) {
      return;
    }

    var total = cards.length;
    var activeIndex = 0;
    var desktopMq = window.matchMedia('(min-width: 861px)');
    var finePointerMq = window.matchMedia('(hover: hover) and (pointer: fine)');
    var reducedMotionMq = window.matchMedia('(prefers-reduced-motion: reduce)');
    var rafId = 0;

    var isPointerDown = false;
    var isHorizontalDrag = false;
    var hasDragged = false;
    var dragStartX = 0;
    var dragStartY = 0;
    var dragDeltaX = 0;
    var dragPointerId = null;
    var DRAG_INTENT_THRESHOLD = 8;
    var DRAG_FLIP_DESKTOP = 60;
    var DRAG_FLIP_MOBILE = 45;

    function cancelNudge() {
      track.classList.remove('has-nudge');
    }

    function resetDrag() {
      track.classList.remove('is-dragging');
      cards.forEach(function (card) {
        card.style.setProperty('--drag-x', '0px');
        card.style.setProperty('--drag-rot', '0deg');
      });
    }

    function resetTilt() {
      cards.forEach(function (card) {
        card.style.setProperty('--tilt-x', '0deg');
        card.style.setProperty('--tilt-y', '0deg');
      });
    }

    function computePos(cardIndex) {
      var offset = (cardIndex - activeIndex + total) % total;
      if (offset === 0) return '0';
      if (offset === 1) return '1';
      if (offset === total - 1 && total >= 3) return '-1';
      if (offset === 2) return '2';
      return 'rest';
    }

    function updateState(nextIndex) {
      activeIndex = ((nextIndex % total) + total) % total;

      cards.forEach(function (card, i) {
        var pos = computePos(i);
        card.setAttribute('data-pos', pos);
        if (pos !== '0') {
          card.style.setProperty('--tilt-x', '0deg');
          card.style.setProperty('--tilt-y', '0deg');
          card.style.setProperty('--drag-x', '0px');
          card.style.setProperty('--drag-rot', '0deg');
        }
      });

      dots.forEach(function (dot, i) {
        var isCurrent = i === activeIndex;
        dot.classList.toggle('is-active', isCurrent);
        dot.setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
      });
    }

    function step(delta) {
      cancelNudge();
      updateState(activeIndex + delta);
    }

    if (prevBtn) {
      prevBtn.addEventListener('click', function () {
        step(-1);
      });
    }

    if (nextBtn) {
      nextBtn.addEventListener('click', function () {
        step(1);
      });
    }

    dots.forEach(function (dot) {
      dot.addEventListener('click', function () {
        var idx = parseInt(dot.getAttribute('data-deck-dot') || '0', 10);
        if (!isNaN(idx)) {
          cancelNudge();
          updateState(idx);
        }
      });
    });

    // Prevent native HTML5 link/image drag ghosting.
    track.addEventListener('dragstart', function (e) {
      e.preventDefault();
    });

    // Suppress navigation right after a horizontal drag; bring peeking cards forward on click/tap.
    cards.forEach(function (card, idx) {
      card.addEventListener('click', function (e) {
        if (hasDragged) {
          e.preventDefault();
          hasDragged = false;
          return;
        }
        if (card.getAttribute('data-pos') !== '0') {
          e.preventDefault();
          cancelNudge();
          updateState(idx);
        }
      });
    });

    // Unified horizontal drag/swipe (mouse on desktop, touch with pan-y lock on mobile).
    track.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'mouse' && e.button !== 0) {
        return;
      }
      var frontCard = cards[activeIndex];
      if (!frontCard || !frontCard.contains(e.target)) {
        return;
      }
      isPointerDown = true;
      isHorizontalDrag = false;
      hasDragged = false;
      dragStartX = e.clientX;
      dragStartY = e.clientY;
      dragDeltaX = 0;
      dragPointerId = e.pointerId;
      resetTilt();
      cancelNudge();
    });

    function endDrag(e) {
      if (!isPointerDown || (dragPointerId !== null && e.pointerId !== dragPointerId)) {
        return;
      }
      var wasHorizontal = isHorizontalDrag;
      var dx = dragDeltaX;
      var pid = dragPointerId;
      isPointerDown = false;
      isHorizontalDrag = false;
      dragPointerId = null;
      dragDeltaX = 0;

      if (typeof track.releasePointerCapture === 'function' && pid !== null) {
        try {
          if (track.hasPointerCapture(pid)) {
            track.releasePointerCapture(pid);
          }
        } catch (err) {
          // Ignore release failures.
        }
      }

      resetDrag();
      var threshold = desktopMq.matches ? DRAG_FLIP_DESKTOP : DRAG_FLIP_MOBILE;
      if (wasHorizontal && Math.abs(dx) >= threshold) {
        step(dx > 0 ? 1 : -1);
      }
      if (hasDragged) {
        setTimeout(function () {
          hasDragged = false;
        }, 0);
      }
    }

    track.addEventListener('pointerup', endDrag);
    track.addEventListener('pointercancel', endDrag);

    // RTL-aware keyboard navigation when the carousel region is focused.
    root.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') {
        e.preventDefault();
        step(1);
      } else if (e.key === 'ArrowRight') {
        e.preventDefault();
        step(-1);
      }
    });

    // Pointer move: 1:1 horizontal drag offset (desktop & mobile) or subtle 3D tilt (desktop idle).
    track.addEventListener('pointermove', function (e) {
      var frontCard = cards[activeIndex];
      if (!frontCard) {
        return;
      }

      if (isPointerDown && (dragPointerId === null || e.pointerId === dragPointerId)) {
        var dx = e.clientX - dragStartX;
        var dy = e.clientY - dragStartY;

        if (!isHorizontalDrag) {
          if (Math.abs(dy) > DRAG_INTENT_THRESHOLD && Math.abs(dy) > Math.abs(dx)) {
            // Vertical scroll intent: release drag tracking cleanly so page scroll wins.
            isPointerDown = false;
            dragPointerId = null;
            return;
          }
          if (Math.abs(dx) > DRAG_INTENT_THRESHOLD && Math.abs(dx) >= Math.abs(dy)) {
            isHorizontalDrag = true;
            hasDragged = true;
            track.classList.add('is-dragging');
            if (typeof track.setPointerCapture === 'function') {
              try {
                track.setPointerCapture(e.pointerId);
              } catch (err) {
                // Ignore if browser rejects capture for synthetic events.
              }
            }
          } else {
            return;
          }
        }

        dragDeltaX = dx;
        var factor = desktopMq.matches ? 0.9 : 0.82;
        var offsetX = dx * factor;
        var rotDeg = Math.max(-10, Math.min(10, dx * 0.045));
        frontCard.style.setProperty('--drag-x', offsetX.toFixed(1) + 'px');
        frontCard.style.setProperty('--drag-rot', rotDeg.toFixed(2) + 'deg');
        return;
      }

      if (!desktopMq.matches || !finePointerMq.matches || reducedMotionMq.matches) {
        return;
      }
      if (rafId) {
        cancelAnimationFrame(rafId);
      }
      rafId = requestAnimationFrame(function () {
        var rect = frontCard.getBoundingClientRect();
        if (!rect.width || !rect.height) {
          return;
        }
        var px = (e.clientX - rect.left) / rect.width - 0.5;
        var py = (e.clientY - rect.top) / rect.height - 0.5;
        var tiltX = Math.max(-5, Math.min(5, -py * 8));
        var tiltY = Math.max(-5, Math.min(5, px * 8));
        frontCard.style.setProperty('--tilt-x', tiltX.toFixed(2) + 'deg');
        frontCard.style.setProperty('--tilt-y', tiltY.toFixed(2) + 'deg');
      });
    });

    track.addEventListener('pointerleave', function () {
      if (!isPointerDown) {
        resetTilt();
      }
    });

    // Trigger one-time subtle peek nudge on mobile/tablet when reduced motion is off.
    if (!desktopMq.matches && !reducedMotionMq.matches) {
      track.classList.add('has-nudge');
      track.addEventListener('animationend', cancelNudge, { once: true });
    }

    updateState(0);
  });
})();

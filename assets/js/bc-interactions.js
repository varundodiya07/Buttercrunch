/* ============================================================
   ButterCrunch — Micro-Interactions, Cart Flight, PDP & Auth Motion
   ============================================================ */
(function () {
  'use strict';

  var isFinePointer = typeof window.matchMedia === 'function' &&
    window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  function canFullMotion() {
    return !window.bcMotion || window.bcMotion.isFull();
  }

  /* ── 1. Subtle 3D Product Card Tilt (Desktop Fine Pointer) ── */
  function initCardTilt() {
    if (!isFinePointer) return;
    var activeCard = null;

    document.addEventListener('mousemove', function (e) {
      if (!canFullMotion()) return;
      var card = e.target.closest('.bc-card, .bc-bundle-card, .bc-offer-card');
      if (card !== activeCard) {
        if (activeCard) {
          activeCard.classList.remove('is-tilting');
          activeCard.style.removeProperty('--bc-rx');
          activeCard.style.removeProperty('--bc-ry');
        }
        activeCard = card;
      }
      if (!activeCard) return;

      activeCard.classList.add('bc-tilt-ready', 'is-tilting');
      var rect = activeCard.getBoundingClientRect();
      var x = (e.clientX - rect.left) / Math.max(1, rect.width);
      var y = (e.clientY - rect.top) / Math.max(1, rect.height);
      var rx = (0.5 - y) * 6;
      var ry = (x - 0.5) * 6;
      activeCard.style.setProperty('--bc-rx', rx.toFixed(2) + 'deg');
      activeCard.style.setProperty('--bc-ry', ry.toFixed(2) + 'deg');
    }, { passive: true });

    document.addEventListener('mouseleave', function () {
      if (activeCard) {
        activeCard.classList.remove('is-tilting');
        activeCard = null;
      }
    });
  }

  /* ── 2. Flying Product Image to Bag (after backend success) ── */
  function findVisibleBagTarget() {
    var candidates = [
      document.querySelector('.bc-bag-btn'),
      document.querySelector('.bc-mobile-dock [data-bs-target="#bcMiniCartDrawer"]'),
      document.querySelector('.bc-bag-count')
    ];
    for (var i = 0; i < candidates.length; i++) {
      var el = candidates[i];
      if (!el) continue;
      var r = el.getBoundingClientRect();
      if (r.width > 0 && r.height > 0) return el;
    }
    return null;
  }

  function findSourceImage(sourceEl) {
    if (!sourceEl) return null;
    var container = sourceEl.closest('.bc-card, .bc-bundle-card, #bcQuickViewModal, #pdpMainStage, .bc-tray-hero');
    if (container) {
      var activeTrayImg = container.querySelector('.bc-tray-slot.is-active .bc-tray-cookie img');
      if (activeTrayImg) return activeTrayImg;
      var img = container.querySelector('img');
      if (img) return img;
    }
    return document.querySelector('#mainMediaImg') || document.querySelector('.bc-tray-slot.is-active .bc-tray-cookie img');
  }

  function flyToCart(sourceEl) {
    var bag = findVisibleBagTarget();
    if (bag) {
      bag.classList.remove('bc-bag-bump');
      void bag.offsetWidth;
      bag.classList.add('bc-bag-bump');
    }

    if (!canFullMotion()) return;

    var img = findSourceImage(sourceEl);
    if (!img || !bag) {
      if (bag && typeof window.bcBurstParticles === 'function') {
        var bRect = bag.getBoundingClientRect();
        window.bcBurstParticles(bRect.left + bRect.width / 2, bRect.top + bRect.height / 2, 10);
      }
      return;
    }

    var from = img.getBoundingClientRect();
    var to = bag.getBoundingClientRect();
    if (from.width <= 0 || to.width <= 0) return;

    var flyer = document.createElement('img');
    flyer.src = img.currentSrc || img.src;
    flyer.className = 'bc-fly-item';
    flyer.alt = '';
    var size = Math.min(72, Math.max(40, from.width * 0.45));
    flyer.style.width = size + 'px';
    flyer.style.height = size + 'px';
    flyer.style.left = (from.left + from.width / 2 - size / 2) + 'px';
    flyer.style.top = (from.top + from.height / 2 - size / 2) + 'px';
    document.body.appendChild(flyer);

    var dx = (to.left + to.width / 2) - (from.left + from.width / 2);
    var dy = (to.top + to.height / 2) - (from.top + from.height / 2);

    if (typeof flyer.animate === 'function') {
      var anim = flyer.animate([
        { transform: 'translate3d(0, 0, 0) scale(1) rotate(0deg)', opacity: 0.95 },
        { transform: 'translate3d(' + (dx * 0.45) + 'px, ' + (dy * 0.45 - 48) + 'px, 0) scale(0.75) rotate(12deg)', opacity: 0.9 },
        { transform: 'translate3d(' + dx + 'px, ' + dy + 'px, 0) scale(0.24) rotate(24deg)', opacity: 0.15 }
      ], {
        duration: 560,
        easing: 'cubic-bezier(0.22, 1, 0.36, 1)'
      });
      anim.onfinish = function () {
        if (flyer.parentNode) flyer.parentNode.removeChild(flyer);
        if (typeof window.bcBurstParticles === 'function') {
          window.bcBurstParticles(to.left + to.width / 2, to.top + to.height / 2, 10);
        }
      };
    } else {
      if (flyer.parentNode) flyer.parentNode.removeChild(flyer);
    }
  }

  /* ── 3. Wishlist Heart Pop ────────────────────────────────── */
  function wishlistPop(btnEl, added) {
    if (!btnEl) return;
    btnEl.classList.remove('bc-heart-pop');
    void btnEl.offsetWidth;
    btnEl.classList.add('bc-heart-pop');

    if (added && canFullMotion() && typeof window.bcBurstParticles === 'function') {
      var rect = btnEl.getBoundingClientRect();
      window.bcBurstParticles(rect.left + rect.width / 2, rect.top + rect.height / 2, 8);
    }
  }

  /* ── 4. PDP Smooth Pointer Zoom (without breaking click/crack) ─ */
  function initPdpZoom() {
    var stage = document.getElementById('pdpMainStage');
    var img = document.getElementById('mainMediaImg');
    if (!stage || !img || !isFinePointer) return;

    stage.addEventListener('mousemove', function (e) {
      if (!canFullMotion()) return;
      var rect = stage.getBoundingClientRect();
      var px = ((e.clientX - rect.left) / Math.max(1, rect.width)) * 100;
      var py = ((e.clientY - rect.top) / Math.max(1, rect.height)) * 100;
      img.style.transformOrigin = px.toFixed(1) + '% ' + py.toFixed(1) + '%';
      img.style.transform = 'scale(1.12)';
    }, { passive: true });

    stage.addEventListener('mouseleave', function () {
      img.style.transform = '';
      img.style.transformOrigin = 'center center';
    });
  }

  /* ── 5. Account KPI Counter Animation ─────────────────────── */
  function initKpiCounters() {
    var nodes = document.querySelectorAll('[data-bc-count]');
    if (!nodes.length || typeof IntersectionObserver === 'undefined') return;

    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        io.unobserve(el);
        var target = parseFloat(el.getAttribute('data-bc-count') || '0');
        var prefix = el.getAttribute('data-bc-prefix') || '';
        var suffix = el.getAttribute('data-bc-suffix') || '';
        if (!canFullMotion() || target <= 0) {
          el.textContent = prefix + target.toLocaleString('en-IN') + suffix;
          return;
        }
        var start = performance.now();
        var duration = 700;
        function step(now) {
          var p = Math.min(1, (now - start) / duration);
          var eased = 1 - Math.pow(1 - p, 3);
          var val = Math.round(target * eased);
          el.textContent = prefix + val.toLocaleString('en-IN') + suffix;
          if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
      });
    }, { threshold: 0.25 });

    nodes.forEach(function (n) { io.observe(n); });
  }

  /* ── 6. Auth Form Validation Shake ────────────────────────── */
  function initAuthMotion() {
    document.addEventListener('invalid', function (e) {
      var form = e.target && e.target.closest('form');
      if (!form) return;
      form.classList.remove('bc-form-shake');
      void form.offsetWidth;
      form.classList.add('bc-form-shake');
    }, true);
  }

  /* ── 7. Public Event Hooks ────────────────────────────────── */
  window.bcMotionEvents = {
    onCartAdded: flyToCart,
    onWishlistToggled: wishlistPop,
    onQuickViewOpen: function () {
      window.dispatchEvent(new CustomEvent('bc:quickview-open'));
    },
    onQuickViewClose: function () {
      window.dispatchEvent(new CustomEvent('bc:quickview-close'));
    }
  };

  function boot() {
    initCardTilt();
    initPdpZoom();
    initKpiCounters();
    initAuthMotion();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();

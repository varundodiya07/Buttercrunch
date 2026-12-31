/* ============================================================
   ButterCrunch — Centralized Motion Controller (GSAP + Native)
   Manages motion preferences, entry curtain, scroll progress,
   ScrollTrigger reveals, and header compact behavior.
   ============================================================ */
(function () {
  'use strict';

  var STORAGE_KEY = 'bc_motion_mode'; // 'full' | 'reduced' | 'off'
  var SESSION_CURTAIN_KEY = 'bc_entry_curtain_seen';

  function getSystemReduced() {
    return typeof window.matchMedia === 'function' &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function getStoredPreference() {
    try {
      var val = localStorage.getItem(STORAGE_KEY);
      if (val === 'full' || val === 'reduced' || val === 'off') return val;
    } catch (e) {}
    return getSystemReduced() ? 'reduced' : 'full';
  }

  var currentMode = getStoredPreference();
  document.documentElement.setAttribute('data-bc-motion', currentMode);

  function setMode(mode) {
    if (mode !== 'full' && mode !== 'reduced' && mode !== 'off') return;
    currentMode = mode;
    document.documentElement.setAttribute('data-bc-motion', mode);
    try {
      localStorage.setItem(STORAGE_KEY, mode);
    } catch (e) {}
    syncModeButtons();
    window.dispatchEvent(new CustomEvent('bc:motion-change', { detail: { mode: mode } }));
  }

  function cycleMode() {
    var order = ['full', 'reduced', 'off'];
    var next = order[(order.indexOf(currentMode) + 1) % order.length];
    setMode(next);
    if (typeof window.bcToast === 'function') {
      var labels = { full: 'Full Motion', reduced: 'Reduced Motion', off: 'Motion Off' };
      window.bcToast('Animation mode: ' + labels[next], 'info');
    }
  }

  function syncModeButtons() {
    var labels = { full: 'Motion: Full', reduced: 'Motion: Reduced', off: 'Motion: Off' };
    document.querySelectorAll('[data-bc-motion-toggle]').forEach(function (btn) {
      var span = btn.querySelector('[data-bc-motion-label]');
      if (span) span.textContent = labels[currentMode] || labels.full;
      btn.setAttribute('aria-label', 'Animation preference (' + (labels[currentMode] || 'Full') + '). Click to change.');
    });
  }

  /* ── 1. First-Visit Entry Curtain (max ~0.95s, once per session) ─ */
  function initEntryCurtain() {
    if (currentMode !== 'full') return;
    var isHome = !!document.getElementById('hero-tray');
    if (!isHome) return;

    try {
      if (sessionStorage.getItem(SESSION_CURTAIN_KEY) === '1') return;
      sessionStorage.setItem(SESSION_CURTAIN_KEY, '1');
    } catch (e) {
      return;
    }

    var curtain = document.createElement('div');
    curtain.className = 'bc-entry-curtain';
    curtain.setAttribute('aria-hidden', 'true');
    curtain.innerHTML =
      '<div class="bc-entry-curtain__inner">' +
        '<div class="bc-entry-curtain__badge"><i class="fas fa-cookie-bite"></i></div>' +
        '<h2 class="bc-entry-curtain__title">ButterCrunch</h2>' +
        '<div class="bc-entry-curtain__line"></div>' +
      '</div>';

    document.body.appendChild(curtain);

    setTimeout(function () {
      curtain.classList.add('is-leaving');
      setTimeout(function () {
        if (curtain.parentNode) curtain.parentNode.removeChild(curtain);
      }, 500);
    }, 520);
  }

  /* ── 2. Top Scroll Progress & Compact Header ──────────────── */
  function initScrollChrome() {
    var bar = document.createElement('div');
    bar.className = 'bc-scroll-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);

    var header = document.querySelector('.bc-header');
    var ticking = false;

    function update() {
      ticking = false;
      if (currentMode === 'off') {
        bar.classList.remove('is-visible');
        return;
      }
      var scrollTop = window.scrollY || document.documentElement.scrollTop || 0;
      var docHeight = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
      var ratio = Math.min(1, Math.max(0, scrollTop / docHeight));

      bar.style.transform = 'scaleX(' + ratio.toFixed(4) + ')';
      bar.classList.toggle('is-visible', scrollTop > 40);

      if (header) {
        header.classList.toggle('is-scrolled', scrollTop > 32);
      }
    }

    window.addEventListener('scroll', function () {
      if (!ticking) {
        ticking = true;
        requestAnimationFrame(update);
      }
    }, { passive: true });
    update();
  }

  /* ── 3. GSAP + ScrollTrigger Safe Section & Card Reveals ──── */
  function initGsapReveals() {
    if (currentMode !== 'full') return;
    if (typeof window.gsap === 'undefined') return;

    var gsap = window.gsap;
    if (typeof window.ScrollTrigger !== 'undefined') {
      gsap.registerPlugin(window.ScrollTrigger);
    }

    // Subtle hero entrance (never leaves content stuck at opacity 0)
    var heroCopy = document.querySelector('.bc-tray-copy');
    if (heroCopy) {
      gsap.from(heroCopy.children, {
        y: 18,
        opacity: 0,
        duration: 0.65,
        stagger: 0.08,
        ease: 'power3.out',
        clearProps: 'opacity,transform'
      });
    }

    if (typeof window.ScrollTrigger === 'undefined') return;

    var mm = gsap.matchMedia();
    mm.add('(prefers-reduced-motion: no-preference)', function () {
      // Staggered product card grids
      document.querySelectorAll('.bc-product-grid, .bc-bundle-grid, .bc-offers-grid').forEach(function (grid) {
        var items = grid.querySelectorAll('.bc-card, .bc-bundle-card, .bc-offer-card');
        if (!items.length) return;
        gsap.from(items, {
          y: 26,
          opacity: 0,
          duration: 0.58,
          stagger: 0.07,
          ease: 'power2.out',
          clearProps: 'opacity,transform',
          scrollTrigger: {
            trigger: grid,
            start: 'top 88%',
            once: true
          }
        });
      });

      // Section headers
      document.querySelectorAll('.bc-section-head, .bc-footer-inner').forEach(function (el) {
        gsap.from(el, {
          y: 20,
          opacity: 0,
          duration: 0.55,
          ease: 'power2.out',
          clearProps: 'opacity,transform',
          scrollTrigger: {
            trigger: el,
            start: 'top 90%',
            once: true
          }
        });
      });
    });

    // Refresh ScrollTrigger once fonts/images finish settling
    window.addEventListener('load', function () {
      if (window.ScrollTrigger) window.ScrollTrigger.refresh();
    });
  }

  /* ── 4. Bind Footer / Drawer Motion Preference Buttons ────── */
  function bindMotionToggles() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-bc-motion-toggle]');
      if (!btn) return;
      e.preventDefault();
      cycleMode();
    });
    syncModeButtons();
  }

  /* ── 5. Public API ────────────────────────────────────────── */
  window.bcMotion = {
    getMode: function () { return currentMode; },
    setMode: setMode,
    cycleMode: cycleMode,
    isFull: function () { return currentMode === 'full'; },
    isReduced: function () { return currentMode === 'reduced'; },
    isOff: function () { return currentMode === 'off'; }
  };

  function boot() {
    initEntryCurtain();
    initScrollChrome();
    bindMotionToggles();
    initGsapReveals();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();

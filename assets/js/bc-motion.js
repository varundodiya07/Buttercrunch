/* ============================================================
   ButterCrunch — Centralized Motion Engine (v2.0)
   Manages 3-tier quality profiles (high | balanced | performance),
   accessibility modes (full | reduced | off), lifecycle registry,
   FPS auto-degradation guard, entry curtain, scroll progress,
   and GSAP ScrollTrigger reveals.
   ============================================================ */
(function () {
  'use strict';

  var STORAGE_KEY = 'bc_motion_mode'; // 'full' | 'reduced' | 'off'
  var SESSION_CURTAIN_KEY = 'bc_entry_curtain_seen';
  var cleanups = new Map();
  var booted = false;

  function getSystemReduced() {
    return typeof window.matchMedia === 'function' &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  function detectQualityProfile() {
    if (getSystemReduced()) return 'performance';
    var saveData = navigator.connection && navigator.connection.saveData;
    if (saveData) return 'performance';

    var cores = navigator.hardwareConcurrency || 4;
    var mem = navigator.deviceMemory || 4;
    if (cores <= 2 || mem <= 2) return 'performance';
    if (cores <= 4 || mem <= 4) return 'balanced';
    return 'high';
  }

  function getStoredPreference() {
    try {
      var val = localStorage.getItem(STORAGE_KEY);
      if (val === 'full' || val === 'reduced' || val === 'off') return val;
    } catch (e) {}
    return getSystemReduced() ? 'reduced' : 'full';
  }

  var currentMode = getStoredPreference();
  var qualityProfile = currentMode === 'full' ? detectQualityProfile() : 'performance';

  document.documentElement.setAttribute('data-bc-motion', currentMode);
  document.documentElement.setAttribute('data-bc-quality', qualityProfile);

  function setQuality(q) {
    if (q !== 'high' && q !== 'balanced' && q !== 'performance') return;
    if (qualityProfile === q) return;
    qualityProfile = q;
    document.documentElement.setAttribute('data-bc-quality', q);
    window.dispatchEvent(new CustomEvent('bc:quality-change', { detail: { quality: q } }));
  }

  function setMode(mode) {
    if (mode !== 'full' && mode !== 'reduced' && mode !== 'off') return;
    currentMode = mode;
    document.documentElement.setAttribute('data-bc-motion', mode);
    if (mode === 'full') {
      setQuality(detectQualityProfile());
    } else {
      setQuality('performance');
    }
    try {
      localStorage.setItem(STORAGE_KEY, mode);
    } catch (e) {}
    syncModeButtons();
    window.dispatchEvent(new CustomEvent('bc:motion-change', {
      detail: { mode: mode, quality: qualityProfile }
    }));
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

  /* ── 1. Lifecycle Registry & Cleanup ──────────────────────── */
  function register(id, cleanupFn) {
    if (!id || typeof cleanupFn !== 'function') return;
    if (cleanups.has(id)) {
      try { cleanups.get(id)(); } catch (e) {}
    }
    cleanups.set(id, cleanupFn);
  }

  function destroyAll() {
    cleanups.forEach(function (fn) {
      try { fn(); } catch (e) {}
    });
    cleanups.clear();
  }

  /* ── 2. Lightweight One-Time FPS Guard (step down if <30fps) ─ */
  function initFpsGuard() {
    if (currentMode !== 'full' || qualityProfile === 'performance') return;
    var frames = 0;
    var start = performance.now();
    var timerId = null;

    function sample() {
      if (document.hidden) return;
      frames++;
      var elapsed = performance.now() - start;
      if (elapsed < 1400) {
        timerId = requestAnimationFrame(sample);
        return;
      }
      var fps = (frames * 1000) / Math.max(1, elapsed);
      if (fps < 30 && qualityProfile === 'high') {
        setQuality('balanced');
      } else if (fps < 22 && qualityProfile === 'balanced') {
        setQuality('performance');
      }
    }

    timerId = requestAnimationFrame(sample);
    register('fps-guard', function () {
      if (timerId) cancelAnimationFrame(timerId);
    });
  }

  /* ── 3. First-Visit Entry Curtain (max ~0.95s, once per session) ─ */
  function initEntryCurtain() {
    if (currentMode !== 'full') return;
    if (!document.getElementById('hero-tray')) return;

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
      }, 460);
    }, 500);
  }

  /* ── 4. Top Scroll Progress & Compact Header ──────────────── */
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
      if (header) header.classList.toggle('is-scrolled', scrollTop > 32);
    }

    function onScroll() {
      if (!ticking) {
        ticking = true;
        requestAnimationFrame(update);
      }
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    register('scroll-chrome', function () {
      window.removeEventListener('scroll', onScroll);
    });
    update();
  }

  /* ── 5. GSAP + ScrollTrigger Reveals ──────────────────────── */
  function initGsapReveals() {
    if (currentMode !== 'full') return;
    if (typeof window.gsap === 'undefined') return;

    var gsap = window.gsap;
    if (typeof window.ScrollTrigger !== 'undefined') {
      gsap.registerPlugin(window.ScrollTrigger);
    }

    var heroCopy = document.querySelector('.bc-tray-copy');
    if (heroCopy) {
      gsap.from(heroCopy.children, {
        y: 18,
        opacity: 0,
        duration: 0.6,
        stagger: 0.07,
        ease: 'power3.out',
        clearProps: 'opacity,transform'
      });
    }

    if (typeof window.ScrollTrigger === 'undefined') return;

    var mm = gsap.matchMedia();
    mm.add('(prefers-reduced-motion: no-preference)', function () {
      document.querySelectorAll('.bc-product-grid, .bc-bundle-grid, .bc-offers-grid').forEach(function (grid) {
        var items = grid.querySelectorAll('.bc-card, .bc-bundle-card, .bc-offer-card');
        if (!items.length) return;
        gsap.from(items, {
          y: 24,
          opacity: 0,
          duration: 0.54,
          stagger: 0.06,
          ease: 'power2.out',
          clearProps: 'opacity,transform',
          scrollTrigger: {
            trigger: grid,
            start: 'top 88%',
            once: true
          }
        });
      });

      document.querySelectorAll('.bc-section-head, .bc-footer-inner').forEach(function (el) {
        gsap.from(el, {
          y: 18,
          opacity: 0,
          duration: 0.52,
          ease: 'power2.out',
          clearProps: 'opacity,transform',
          scrollTrigger: {
            trigger: el,
            start: 'top 90%',
            once: true
          }
        });
      });

      // SVG chocolate ribbon path draw on scroll
      document.querySelectorAll('.bc-jelly-svg path').forEach(function (path) {
        if (typeof path.getTotalLength !== 'function') return;
        var len = path.getTotalLength();
        if (!len || len < 20) return;
        path.style.strokeDasharray = String(len);
        path.style.strokeDashoffset = String(len);
        gsap.to(path, {
          strokeDashoffset: 0,
          duration: 1.1,
          ease: 'power2.out',
          scrollTrigger: {
            trigger: path.closest('svg') || path,
            start: 'top 88%',
            once: true
          }
        });
      });
    });

    window.addEventListener('load', function () {
      if (window.ScrollTrigger) window.ScrollTrigger.refresh();
    });

    register('gsap-mm', function () {
      mm.revert();
    });
  }

  /* ── 6. Motion Toggle Binding ─────────────────────────────── */
  function bindMotionToggles() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-bc-motion-toggle]');
      if (!btn) return;
      e.preventDefault();
      cycleMode();
    });
    syncModeButtons();
  }

  /* ── 7. Public API ────────────────────────────────────────── */
  window.bcMotion = {
    getMode: function () { return currentMode; },
    getQuality: function () { return qualityProfile; },
    setMode: setMode,
    setQuality: setQuality,
    cycleMode: cycleMode,
    isFull: function () { return currentMode === 'full'; },
    isReduced: function () { return currentMode === 'reduced'; },
    isOff: function () { return currentMode === 'off'; },
    register: register,
    destroyAll: destroyAll
  };

  function boot() {
    if (booted) return;
    booted = true;
    initEntryCurtain();
    initScrollChrome();
    bindMotionToggles();
    initGsapReveals();
    initFpsGuard();
    window.addEventListener('pagehide', destroyAll);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();

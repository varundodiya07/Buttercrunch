/* ============================================================
   ButterCrunch — Custom Interactive Cursor (Desktop Fine Pointer)
   ============================================================ */
(function () {
  'use strict';

  var isFinePointer = typeof window.matchMedia === 'function' &&
    window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  if (!isFinePointer) return;

  var dot = null;
  var ring = null;
  var label = null;
  var rafId = null;
  var active = false;
  var isVisible = false;

  var targetX = -100;
  var targetY = -100;
  var ringX = -100;
  var ringY = -100;
  var prevX = -100;
  var prevY = -100;
  var magneticEl = null;

  function canRun() {
    return !window.bcMotion || window.bcMotion.isFull();
  }

  function createElements() {
    if (dot && ring) return;
    dot = document.createElement('div');
    dot.className = 'bc-cursor-dot';
    dot.setAttribute('aria-hidden', 'true');

    ring = document.createElement('div');
    ring.className = 'bc-cursor-ring';
    ring.setAttribute('aria-hidden', 'true');

    label = document.createElement('span');
    label.className = 'bc-cursor-label';
    ring.appendChild(label);

    document.body.appendChild(dot);
    document.body.appendChild(ring);
  }

  function setHoverState(target) {
    if (!ring || !dot || !label) return;
    ring.classList.remove('is-pointer', 'is-view', 'is-drag', 'is-play', 'is-hidden');
    dot.classList.remove('is-hidden');
    label.textContent = '';

    if (!target || target === document || target === window) return;

    // Preserve native text cursor inside inputs
    if (target.closest('input, textarea, select, [contenteditable="true"], iframe')) {
      ring.classList.add('is-hidden');
      dot.classList.add('is-hidden');
      return;
    }

    if (target.closest('video, .bc-oven-media, [data-video-trigger]')) {
      ring.classList.add('is-play');
      label.textContent = 'PLAY';
      return;
    }

    if (target.closest('.bc-tray-wheel, [data-draggable]')) {
      ring.classList.add('is-drag');
      label.textContent = 'DRAG';
      return;
    }

    if (target.closest('.bc-card-media, .bc-bundle-media, .bc-reel-card, .bc-tray-cookie, #pdpMainStage')) {
      ring.classList.add('is-view');
      label.textContent = 'VIEW';
      return;
    }

    if (target.closest('a, button, .bc-btn, [role="button"], .bc-tray-dot')) {
      ring.classList.add('is-pointer');
    }
  }

  function resetMagnetic() {
    if (magneticEl) {
      magneticEl.style.transform = '';
      magneticEl = null;
    }
  }

  function tick() {
    rafId = null;
    if (!active || !isVisible) return;

    var dx = targetX - ringX;
    var dy = targetY - ringY;
    ringX += dx * 0.18;
    ringY += dy * 0.18;

    var vx = targetX - prevX;
    var vy = targetY - prevY;
    prevX = targetX;
    prevY = targetY;

    var speed = Math.min(28, Math.hypot(vx, vy));
    var stretch = 1 + speed * 0.008;
    var angle = speed > 1.2 ? Math.atan2(vy, vx) * (180 / Math.PI) : 0;

    dot.style.transform = 'translate3d(' + targetX + 'px,' + targetY + 'px,0)';
    if (speed > 1.2 && !ring.classList.contains('is-view') && !ring.classList.contains('is-drag') && !ring.classList.contains('is-play')) {
      ring.style.transform = 'translate3d(' + ringX + 'px,' + ringY + 'px,0) rotate(' + angle.toFixed(1) + 'deg) scale(' + stretch.toFixed(3) + ',' + (1 / Math.sqrt(stretch)).toFixed(3) + ')';
    } else {
      ring.style.transform = 'translate3d(' + ringX + 'px,' + ringY + 'px,0)';
    }

    if (Math.abs(dx) > 0.25 || Math.abs(dy) > 0.25 || speed > 0.2) {
      rafId = requestAnimationFrame(tick);
    }
  }

  function ensureRaf() {
    if (!rafId && active && isVisible) {
      rafId = requestAnimationFrame(tick);
    }
  }

  function onMouseMove(e) {
    if (!active) return;
    targetX = e.clientX;
    targetY = e.clientY;
    if (!isVisible) {
      isVisible = true;
      ringX = targetX;
      ringY = targetY;
      prevX = targetX;
      prevY = targetY;
      dot.classList.add('is-active');
      ring.classList.add('is-active');
    }

    // Subtle magnetic pull on primary CTA buttons
    var mag = e.target.closest('.bc-btn-primary, .bc-tray-btn, .bc-card-quickadd');
    if (mag !== magneticEl) {
      resetMagnetic();
      magneticEl = mag;
    }
    if (magneticEl) {
      var rect = magneticEl.getBoundingClientRect();
      var ox = ((e.clientX - (rect.left + rect.width / 2)) / rect.width) * 7;
      var oy = ((e.clientY - (rect.top + rect.height / 2)) / rect.height) * 5;
      magneticEl.style.transform = 'translate3d(' + ox.toFixed(1) + 'px,' + oy.toFixed(1) + 'px,0)';
    }

    setHoverState(e.target);
    ensureRaf();
  }

  function onMouseDown(e) {
    if (!active || !isVisible) return;
    ring.classList.add('is-down');
    if (e.target.closest('input, textarea, select')) return;

    var ripple = document.createElement('div');
    ripple.className = 'bc-cursor-ripple';
    ripple.style.left = e.clientX + 'px';
    ripple.style.top = e.clientY + 'px';
    document.body.appendChild(ripple);
    setTimeout(function () {
      if (ripple.parentNode) ripple.parentNode.removeChild(ripple);
    }, 550);

    if (typeof window.bcBurstParticles === 'function') {
      window.bcBurstParticles(e.clientX, e.clientY, 5);
    }
  }

  function onMouseUp() {
    if (ring) ring.classList.remove('is-down');
  }

  function onMouseLeave() {
    isVisible = false;
    resetMagnetic();
    if (dot) dot.classList.remove('is-active');
    if (ring) ring.classList.remove('is-active');
  }

  function enable() {
    if (active || !canRun()) return;
    createElements();
    active = true;
    document.documentElement.classList.add('bc-custom-cursor');
    document.addEventListener('mousemove', onMouseMove, { passive: true });
    document.addEventListener('mousedown', onMouseDown, { passive: true });
    document.addEventListener('mouseup', onMouseUp, { passive: true });
    document.addEventListener('mouseleave', onMouseLeave);
  }

  function disable() {
    active = false;
    isVisible = false;
    resetMagnetic();
    if (rafId) {
      cancelAnimationFrame(rafId);
      rafId = null;
    }
    document.documentElement.classList.remove('bc-custom-cursor');
    if (dot) dot.classList.remove('is-active');
    if (ring) ring.classList.remove('is-active');
    document.removeEventListener('mousemove', onMouseMove);
    document.removeEventListener('mousedown', onMouseDown);
    document.removeEventListener('mouseup', onMouseUp);
    document.removeEventListener('mouseleave', onMouseLeave);
  }

  window.addEventListener('bc:motion-change', function (e) {
    if (e.detail && e.detail.mode === 'full') enable();
    else disable();
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', enable);
  } else {
    enable();
  }
})();

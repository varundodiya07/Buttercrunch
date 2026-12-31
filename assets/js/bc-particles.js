/* ============================================================
   ButterCrunch — Branded Canvas Particle System
   Cookie crumbs, chocolate specks, golden butter dust & sparkles.
   Adapts to bcMotion quality profile (high / balanced / performance).
   DPR-capped, auto-pauses when hidden, disabled on checkout.
   ============================================================ */
(function () {
  'use strict';

  var canvas = null;
  var ctx = null;
  var particles = [];
  var rafId = null;
  var width = 0;
  var height = 0;
  var dpr = 1;
  var isCheckout = /checkout\.php/i.test(window.location.pathname || '');
  var isHomepage = false;

  var COLORS = ['#F4B942', '#D9912E', '#B96B32', '#5A3222', '#FFE49E'];

  function getQuality() {
    return window.bcMotion ? window.bcMotion.getQuality() : 'high';
  }

  function canRun() {
    if (isCheckout) return false;
    if (window.bcMotion && !window.bcMotion.isFull()) return false;
    return getQuality() !== 'performance';
  }

  function resize() {
    if (!canvas) return;
    dpr = Math.min(window.devicePixelRatio || 1, 2);
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = Math.floor(width * dpr);
    canvas.height = Math.floor(height * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  }

  function createAmbientParticle() {
    var kindRoll = Math.random();
    return {
      ambient: true,
      kind: kindRoll < 0.25 ? 'sparkle' : (kindRoll < 0.6 ? 'crumb' : 'dust'),
      x: Math.random() * width,
      y: Math.random() * height,
      vx: (Math.random() - 0.5) * 0.28,
      vy: -0.18 - Math.random() * 0.35,
      size: 1.8 + Math.random() * 3.0,
      alpha: 0.22 + Math.random() * 0.36,
      color: COLORS[Math.floor(Math.random() * COLORS.length)],
      rot: Math.random() * Math.PI * 2,
      vRot: (Math.random() - 0.5) * 0.03,
      life: 1,
      decay: 0
    };
  }

  function seedAmbient() {
    if (!isHomepage || !canRun()) return;
    var q = getQuality();
    var targetCount = q === 'high'
      ? (width < 768 ? 8 : 24)
      : (width < 768 ? 4 : 10);
    var existingAmbient = particles.filter(function (p) { return p.ambient; }).length;
    for (var i = existingAmbient; i < targetCount; i++) {
      particles.push(createAmbientParticle());
    }
  }

  function burst(x, y, count) {
    if (!canRun()) return;
    ensureCanvas();
    var amount = Math.min(16, Math.max(3, count || 8));
    for (var i = 0; i < amount; i++) {
      var angle = (Math.PI * 2 * i) / amount + (Math.random() - 0.5) * 0.45;
      var speed = 1.6 + Math.random() * 3.0;
      particles.push({
        ambient: false,
        kind: i % 3 === 0 ? 'sparkle' : 'crumb',
        x: x,
        y: y,
        vx: Math.cos(angle) * speed,
        vy: Math.sin(angle) * speed - 0.9,
        size: 2.2 + Math.random() * 3.0,
        alpha: 0.92,
        color: COLORS[Math.floor(Math.random() * COLORS.length)],
        rot: Math.random() * Math.PI * 2,
        vRot: (Math.random() - 0.5) * 0.14,
        life: 1,
        decay: 0.022 + Math.random() * 0.015
      });
    }
    startLoop();
  }

  function drawParticle(p) {
    ctx.save();
    ctx.globalAlpha = Math.max(0, p.alpha * p.life);
    ctx.translate(p.x, p.y);
    ctx.rotate(p.rot);
    ctx.fillStyle = p.color;

    if (p.kind === 'sparkle') {
      var s = p.size * 1.35;
      ctx.beginPath();
      ctx.moveTo(0, -s);
      ctx.quadraticCurveTo(0, 0, s, 0);
      ctx.quadraticCurveTo(0, 0, 0, s);
      ctx.quadraticCurveTo(0, 0, -s, 0);
      ctx.quadraticCurveTo(0, 0, 0, -s);
      ctx.fill();
    } else if (p.kind === 'crumb') {
      ctx.beginPath();
      ctx.roundRect ? ctx.roundRect(-p.size * 0.6, -p.size * 0.45, p.size * 1.2, p.size * 0.9, 1.5)
                    : ctx.fillRect(-p.size * 0.6, -p.size * 0.45, p.size * 1.2, p.size * 0.9);
      ctx.fill();
    } else {
      ctx.beginPath();
      ctx.arc(0, 0, p.size * 0.55, 0, Math.PI * 2);
      ctx.fill();
    }
    ctx.restore();
  }

  function frame() {
    rafId = null;
    if (document.hidden || !canRun()) return;
    if (!particles.length) {
      if (ctx) ctx.clearRect(0, 0, width, height);
      return;
    }

    ctx.clearRect(0, 0, width, height);

    for (var i = particles.length - 1; i >= 0; i--) {
      var p = particles[i];
      p.x += p.vx;
      p.y += p.vy;
      p.rot += p.vRot;

      if (p.ambient) {
        if (p.y < -12) {
          p.y = height + 10;
          p.x = Math.random() * width;
        }
        if (p.x < -12) p.x = width + 10;
        if (p.x > width + 12) p.x = -10;
      } else {
        p.vy += 0.09;
        p.vx *= 0.985;
        p.life -= p.decay;
        if (p.life <= 0) {
          particles.splice(i, 1);
          continue;
        }
      }

      drawParticle(p);
    }

    if (particles.length > 0) {
      rafId = requestAnimationFrame(frame);
    }
  }

  function startLoop() {
    if (!rafId && !document.hidden && canRun() && particles.length > 0) {
      rafId = requestAnimationFrame(frame);
    }
  }

  function stopLoop() {
    if (rafId) {
      cancelAnimationFrame(rafId);
      rafId = null;
    }
    if (ctx) ctx.clearRect(0, 0, width, height);
  }

  function destroy() {
    particles = [];
    stopLoop();
    window.removeEventListener('resize', resize);
    if (canvas && canvas.parentNode) {
      canvas.parentNode.removeChild(canvas);
      canvas = null;
      ctx = null;
    }
  }

  function ensureCanvas() {
    if (canvas) return;
    canvas = document.createElement('canvas');
    canvas.className = 'bc-particles-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    ctx = canvas.getContext('2d');
    document.body.appendChild(canvas);
    resize();
    window.addEventListener('resize', resize, { passive: true });
    if (window.bcMotion && typeof window.bcMotion.register === 'function') {
      window.bcMotion.register('particles', destroy);
    }
  }

  function init() {
    isHomepage = !!document.getElementById('hero-tray');
    if (!canRun()) {
      particles = [];
      stopLoop();
      return;
    }
    ensureCanvas();
    if (isHomepage) {
      seedAmbient();
      startLoop();
    }
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) stopLoop();
    else if (canRun() && particles.length) startLoop();
  });

  window.addEventListener('bc:motion-change', init);
  window.addEventListener('bc:quality-change', init);

  window.bcBurstParticles = burst;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

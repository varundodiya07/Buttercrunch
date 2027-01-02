/* ==========================================================================
   ButterCrunch Interactive Stage Controller (v6.0)
   Zero-dependency responsive DOM/CSS/SVG motion engine.
   Fixed: zero ResizeObserver loop warnings + fluid mobile/tablet geometry.
   ========================================================================== */
(() => {
  'use strict';

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const clamp = (v, min, max) => Math.max(min, Math.min(max, v));
  const easeInOut = (t) => (t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2);

  /* -----------------------------------------------------
     1. HERO ROTATING COOKIE TRAY (Responsive Radius & Orientation)
     ----------------------------------------------------- */
  function initHeroTray() {
    const hero = document.getElementById('hero-tray');
    if (!hero) return;
    const wheel = hero.querySelector('.bc-tray-wheel');
    const slots = [...hero.querySelectorAll('.bc-tray-slot')];
    const dots = [...hero.querySelectorAll('.bc-tray-dot')];
    const dataNode = document.getElementById('bcTrayData');
    if (!wheel || !slots.length || !dataNode) return;

    let items = [];
    try { items = JSON.parse(dataNode.textContent || '[]'); } catch { return; }
    if (!items.length) return;

    const n = slots.length;
    const step = 360 / n;
    let current = 0;
    let angle = 0;
    let burstTimer = null;

    const idxEl = hero.querySelector('[data-tray-index]');
    const catEl = hero.querySelector('[data-tray-cat]');
    const titleEl = hero.querySelector('[data-tray-title]');
    const descEl = hero.querySelector('[data-tray-desc]');
    const priceEl = hero.querySelector('[data-tray-price]');
    const viewBtn = hero.querySelector('[data-tray-view]');
    const addBtn = hero.querySelector('[data-tray-add]');

    function positionSlots(rotDeg) {
      const wheelW = wheel.clientWidth || 320;
      const isStacked = window.innerWidth <= 1060;
      const slotSize = Math.round(clamp(wheelW * 0.21, 56, 122));
      wheel.style.setProperty('--slot-size', slotSize + 'px');
      const radius = wheelW * 0.34;
      const focusBase = isStacked ? -90 : 180;

      slots.forEach((slot, i) => {
        const theta = (i * step + focusBase) * (Math.PI / 180);
        const x = Math.cos(theta) * radius;
        const y = Math.sin(theta) * radius;
        slot.style.transform = `translate(${x.toFixed(1)}px, ${y.toFixed(1)}px) rotate(${(-rotDeg).toFixed(2)}deg)`;
        slot.classList.toggle('is-active', i === current);
      });
    }

    function triggerSwap(el) {
      if (!el) return;
      el.classList.remove('is-swapping');
      void el.offsetWidth;
      el.classList.add('is-swapping');
    }

    function syncCopy(i) {
      const p = items[i];
      if (!p) return;
      if (idxEl) idxEl.textContent = `${String(i + 1).padStart(2, '0')} / ${String(n).padStart(2, '0')}`;
      if (catEl) { catEl.textContent = p.category || 'SIGNATURE BATCH'; triggerSwap(catEl); }
      if (titleEl) {
        const words = String(p.name || '').trim().split(/\s+/);
        const mid = Math.ceil(words.length / 2);
        const l1 = words.slice(0, mid).join(' ');
        const l2 = words.slice(mid).join(' ');
        titleEl.innerHTML = l2 ? `${escHtml(l1)}<span>${escHtml(l2)}</span>` : escHtml(l1);
        triggerSwap(titleEl);
      }
      if (descEl) { descEl.textContent = p.short_desc || 'Handcrafted with pure creamery butter and rich couverture chocolate.'; triggerSwap(descEl); }
      if (priceEl) { priceEl.textContent = (window.bcFormatINR ? window.bcFormatINR(p.price) : `₹${Number(p.price || 0).toFixed(2)}`); triggerSwap(priceEl); }
      if (viewBtn) viewBtn.dataset.pid = p.id;
      if (addBtn) addBtn.dataset.pid = p.id;
      dots.forEach((d, k) => {
        d.classList.toggle('is-active', k === i);
        d.classList.remove('is-progressing');
        if (k === i) {
          void d.offsetWidth;
          d.classList.add('is-progressing');
        }
      });
    }

    function goTo(i) {
      current = ((i % n) + n) % n;
      angle = -current * step;
      wheel.style.transform = `rotate(${angle}deg)`;
      positionSlots(angle);
      syncCopy(current);
      wheel.classList.remove('is-burst');
      resetAutoTimer();
    }

    /* Autoplay Controller (6s cadence, full pause rules) */
    const AUTO_MS = 6000;
    const playBtn = hero.querySelector('[data-tray-play]');
    let userPaused = false;
    let isHovering = false;
    let isFocused = false;
    let isQuickViewOpen = false;
    let isInView = true;
    let autoTimer = null;

    function motionAllowsAuto() {
      if (reducedMotion) return false;
      if (window.bcMotion && !window.bcMotion.isFull()) return false;
      return true;
    }

    function canAutoAdvance() {
      return n > 1 && !userPaused && !isHovering && !isFocused && !isQuickViewOpen && isInView && !document.hidden && motionAllowsAuto();
    }

    function updatePlayUi() {
      if (playBtn) {
        playBtn.setAttribute('aria-pressed', String(userPaused));
        playBtn.setAttribute('aria-label', userPaused ? 'Resume auto-rotation' : 'Pause auto-rotation');
        const ic = playBtn.querySelector('i');
        if (ic) ic.className = userPaused ? 'fas fa-play' : 'fas fa-pause';
      }
      dots.forEach((d, k) => {
        d.classList.toggle('is-progressing', k === current && canAutoAdvance());
      });
    }

    function resetAutoTimer() {
      clearInterval(autoTimer);
      autoTimer = null;
      updatePlayUi();
      if (canAutoAdvance()) {
        autoTimer = setInterval(() => {
          if (canAutoAdvance()) goTo(current + 1);
        }, AUTO_MS);
      }
    }

    playBtn?.addEventListener('click', () => {
      userPaused = !userPaused;
      resetAutoTimer();
    });

    hero.addEventListener('mouseenter', () => { isHovering = true; resetAutoTimer(); });
    hero.addEventListener('mouseleave', () => { isHovering = false; hero.style.setProperty('--mx', '0px'); hero.style.setProperty('--my', '0px'); resetAutoTimer(); });
    hero.addEventListener('focusin', () => { isFocused = true; resetAutoTimer(); });
    hero.addEventListener('focusout', (e) => {
      if (!hero.contains(e.relatedTarget)) { isFocused = false; resetAutoTimer(); }
    });
    hero.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft') { e.preventDefault(); goTo(current - 1); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); goTo(current + 1); }
    });

    // Subtle pointer parallax via CSS variables (keeps slot rotation intact)
    if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
      hero.addEventListener('mousemove', (e) => {
        if (!motionAllowsAuto()) return;
        const rect = hero.getBoundingClientRect();
        const nx = ((e.clientX - rect.left) / Math.max(1, rect.width) - 0.5) * 14;
        const ny = ((e.clientY - rect.top) / Math.max(1, rect.height) - 0.5) * 10;
        hero.style.setProperty('--mx', nx.toFixed(1) + 'px');
        hero.style.setProperty('--my', ny.toFixed(1) + 'px');
      }, { passive: true });
    }

    document.addEventListener('visibilitychange', resetAutoTimer);
    window.addEventListener('bc:quickview-open', () => { isQuickViewOpen = true; resetAutoTimer(); });
    window.addEventListener('bc:quickview-close', () => { isQuickViewOpen = false; resetAutoTimer(); });
    window.addEventListener('bc:motion-change', resetAutoTimer);

    if (typeof IntersectionObserver !== 'undefined') {
      new IntersectionObserver((entries) => {
        entries.forEach((en) => {
          isInView = en.isIntersecting;
          resetAutoTimer();
        });
      }, { threshold: 0.15 }).observe(hero);
    }

    slots.forEach((slot, i) => {
      slot.querySelector('button')?.addEventListener('click', () => goTo(i));
      const img = slot.querySelector('img[data-hires]');
      if (img && img.dataset.hires && img.dataset.hires !== img.src) {
        const hi = new Image();
        hi.src = img.dataset.hires;
        const swap = () => { img.src = hi.src; };
        if (hi.decode) hi.decode().then(swap).catch(() => {});
        else hi.onload = swap;
      }
    });

    hero.querySelector('[data-tray-prev]')?.addEventListener('click', () => goTo(current - 1));
    hero.querySelector('[data-tray-next]')?.addEventListener('click', () => goTo(current + 1));
    dots.forEach((d, k) => d.addEventListener('click', () => goTo(k)));

    viewBtn?.addEventListener('click', () => {
      wheel.classList.add('is-burst');
      clearTimeout(burstTimer);
      burstTimer = setTimeout(() => {
        wheel.classList.remove('is-burst');
        const pid = viewBtn.dataset.pid;
        if (pid) window.location.href = `product-details.php?id=${encodeURIComponent(pid)}`;
      }, reducedMotion ? 0 : 600);
    });

    addBtn?.addEventListener('click', () => {
      const pid = Number(addBtn.dataset.pid || 0);
      if (pid && typeof window.bcAddToCart === 'function') window.bcAddToCart(pid, 1, 0, addBtn);
    });

    let wheelRaf = 0;
    const onResize = () => {
      cancelAnimationFrame(wheelRaf);
      wheelRaf = requestAnimationFrame(() => positionSlots(angle));
    };
    new ResizeObserver(onResize).observe(wheel);
    window.addEventListener('resize', onResize, { passive: true });
    goTo(0);
  }

  /* -----------------------------------------------------
     2. BUILD YOUR COOKIE BOX
     ----------------------------------------------------- */
  function initBoxBuilder() {
    const sec = document.getElementById('build-box');
    if (!sec) return;
    const tray = sec.querySelector('#bcBoxTray');
    const emptyMsg = sec.querySelector('#bcBoxEmpty');
    const tabs = [...sec.querySelectorAll('.bc-box-tab')];
    const rows = [...sec.querySelectorAll('.bc-box-row')];
    const receiptBody = sec.querySelector('#bcBoxReceiptBody');
    const totalEl = sec.querySelector('#bcBoxTotal');
    const countEl = sec.querySelector('#bcBoxItemCount');
    const clearBtn = sec.querySelector('#bcBoxClearBtn');
    const checkoutBtn = sec.querySelector('#bcBoxCheckoutBtn');
    if (!tray || !receiptBody) return;

    const spots = [
      [50, 22], [75, 36], [76, 65], [50, 78],
      [24, 65], [25, 36], [50, 50], [38, 44], [62, 56]
    ];
    const box = new Map();
    const sizeBtns = [...sec.querySelectorAll('.bc-plate-size-btn')];
    const fmtINR = (v) => (window.bcFormatINR ? window.bcFormatINR(v) : `₹${Number(v || 0).toFixed(2)}`);
    let plateCapacity = 4;
    let plateLabel = 'Classic Box';

    function flyItemToPlate(sourceImg) {
      if (!sourceImg || reducedMotion || (window.bcMotion && window.bcMotion.isOff())) return;
      const from = sourceImg.getBoundingClientRect();
      const to = tray.getBoundingClientRect();
      if (from.width <= 0 || to.width <= 0) return;

      const flyer = document.createElement('img');
      flyer.src = sourceImg.currentSrc || sourceImg.src;
      flyer.className = 'bc-fly-item';
      flyer.alt = '';
      const sz = 46;
      flyer.style.width = sz + 'px';
      flyer.style.height = sz + 'px';
      flyer.style.left = (from.left + from.width / 2 - sz / 2) + 'px';
      flyer.style.top = (from.top + from.height / 2 - sz / 2) + 'px';
      document.body.appendChild(flyer);

      const dx = (to.left + to.width / 2) - (from.left + from.width / 2);
      const dy = (to.top + to.height / 2) - (from.top + from.height / 2);
      if (typeof flyer.animate === 'function') {
        const anim = flyer.animate([
          { transform: 'translate3d(0,0,0) scale(1)', opacity: 0.95 },
          { transform: `translate3d(${dx * 0.5}px,${dy * 0.5 - 32}px,0) scale(0.92)`, opacity: 0.95 },
          { transform: `translate3d(${dx}px,${dy}px,0) scale(0.75)`, opacity: 0.15 }
        ], { duration: 460, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' });
        anim.onfinish = () => flyer.remove();
      } else {
        flyer.remove();
      }
    }

    function renderBox() {
      tray.querySelectorAll('.bc-box-spot').forEach(n => n.remove());
      let total = 0, count = 0;
      const lines = [];

      box.forEach((item) => {
        total += item.price * item.qty;
        count += item.qty;
        const [sx, sy] = spots[item.spotIdx % spots.length];
        const spot = document.createElement('div');
        spot.className = 'bc-box-spot';
        spot.style.left = sx + '%';
        spot.style.top = sy + '%';
        spot.innerHTML = `<img src="${escHtml(item.img)}" alt="${escHtml(item.name)}" onerror="this.src='assets/placeholder.svg'">${item.qty > 1 ? `<span class="bc-spot-qty">×${item.qty}</span>` : ''}`;
        tray.appendChild(spot);

        lines.push(`
          <div class="bc-receipt-line">
            <span class="text-truncate" style="min-width:0;flex:1;">${item.qty}× ${escHtml(item.name)}</span>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
              <span>${fmtINR(item.price * item.qty)}</span>
              <button type="button" class="bc-receipt-minus" data-box-dec="${item.id}" aria-label="Remove one">−</button>
            </div>
          </div>`);
      });

      if (emptyMsg) emptyMsg.style.display = count ? 'none' : 'grid';
      receiptBody.innerHTML = lines.length ? lines.join('') : '<p class="small text-muted m-0 py-2">Tap + on any cookie to place it inside your box.</p>';
      if (totalEl) totalEl.textContent = fmtINR(total);
      if (countEl) countEl.textContent = `${plateLabel.toUpperCase()} · ${count} / ${plateCapacity}`;
      if (checkoutBtn) checkoutBtn.disabled = count === 0;
    }

    sizeBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        sizeBtns.forEach(b => b.classList.remove('is-active'));
        btn.classList.add('is-active');
        plateCapacity = Number(btn.dataset.plateSize || 4);
        plateLabel = btn.dataset.plateLabel || 'Half';
        renderBox();
      });
    });

    tabs.forEach(tab => {
      tab.addEventListener('click', () => {
        tabs.forEach(t => t.classList.remove('is-active'));
        tab.classList.add('is-active');
        const cat = tab.dataset.boxTab || '';
        const kw = tab.dataset.boxKw || '';
        const kwList = kw ? kw.split(',') : [];
        let matched = 0;
        rows.forEach(r => {
          let show = false;
          if (cat === 'all') show = true;
          else if (kwList.length) {
            const name = (r.dataset.name || '').toLowerCase();
            show = kwList.some(k => name.includes(k));
          } else {
            show = r.dataset.boxCat === cat;
          }
          if (show) matched++;
          r.style.display = show ? 'flex' : 'none';
        });
        // If custom tab has no keyword matches in DB yet, keep all real items visible cleanly
        if (kwList.length && matched === 0) {
          rows.forEach(r => { r.style.display = 'flex'; });
        }
      });
    });

    rows.forEach(row => {
      row.querySelector('.bc-box-add-btn')?.addEventListener('click', () => {
        let currentCount = 0;
        box.forEach(it => { currentCount += it.qty; });
        if (currentCount >= plateCapacity) {
          if (typeof window.bcToast === 'function') {
            window.bcToast(`${plateLabel} holds ${plateCapacity} cookies. Switch to a larger box or remove one.`, 'error');
          }
          return;
        }
        const id = Number(row.dataset.id);
        const name = row.dataset.name || 'Cookie';
        const price = Number(row.dataset.price || 0);
        const img = row.dataset.img || 'assets/placeholder.svg';
        flyItemToPlate(row.querySelector('img'));
        const existing = box.get(id);
        if (existing) existing.qty += 1;
        else box.set(id, { id, name, price, img, qty: 1, spotIdx: box.size });
        renderBox();
      });
    });

    receiptBody.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-box-dec]');
      if (!btn) return;
      const id = Number(btn.dataset.boxDec);
      const item = box.get(id);
      if (!item) return;
      if (item.qty > 1) item.qty -= 1;
      else box.delete(id);
      renderBox();
    });

    clearBtn?.addEventListener('click', () => { box.clear(); renderBox(); });

    function flyKraftBoxToBag() {
      const bag = document.querySelector('.bc-bag-btn, .bc-dynamic-island, .bc-bag-count');
      if (!bag || reducedMotion) return Promise.resolve();
      const from = tray.getBoundingClientRect();
      const to = bag.getBoundingClientRect();
      if (from.width <= 0 || to.width <= 0) return Promise.resolve();

      const k = document.createElement('div');
      k.className = 'bc-fly-kraft';
      k.innerHTML = '<i class="fas fa-box"></i>';
      k.style.width = '54px';
      k.style.height = '54px';
      k.style.left = (from.left + from.width / 2 - 27) + 'px';
      k.style.top = (from.top + from.height / 2 - 27) + 'px';
      document.body.appendChild(k);

      const dx = (to.left + to.width / 2) - (from.left + from.width / 2);
      const dy = (to.top + to.height / 2) - (from.top + from.height / 2);
      return new Promise((resolve) => {
        if (typeof k.animate === 'function') {
          const anim = k.animate([
            { transform: 'translate3d(0,0,0) scale(1)', opacity: 1 },
            { transform: `translate3d(${dx * 0.5}px,${dy * 0.5 - 40}px,0) scale(0.8)`, opacity: 0.95 },
            { transform: `translate3d(${dx}px,${dy}px,0) scale(0.3)`, opacity: 0.15 }
          ], { duration: 540, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' });
          anim.onfinish = () => {
            k.remove();
            bag.classList.remove('bc-bag-bump');
            void bag.offsetWidth;
            bag.classList.add('bc-bag-bump');
            resolve();
          };
        } else {
          k.remove();
          resolve();
        }
      });
    }

    checkoutBtn?.addEventListener('click', async () => {
      if (!box.size) return;
      checkoutBtn.disabled = true;
      const orig = checkoutBtn.innerHTML;
      checkoutBtn.textContent = 'PACKING IN KRAFT BOX…';

      const kraft = document.createElement('div');
      kraft.className = 'bc-kraft-pack';
      kraft.innerHTML = '<div class="bc-kraft-pack__lid"></div><span class="bc-kraft-pack__label">Packing in a kraft box…</span>';
      tray.appendChild(kraft);

      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      try {
        for (const item of box.values()) {
          const fd = new FormData();
          fd.append('action', 'add_to_cart');
          fd.append('product_id', String(item.id));
          fd.append('quantity', String(item.qty));
          fd.append('csrf_token', csrf);
          await fetch('ajax-handler.php', { method: 'POST', body: fd });
        }
        await new Promise(r => setTimeout(r, reducedMotion ? 0 : 620));
        kraft.remove();
        await flyKraftBoxToBag();
        if (typeof window.bcRefreshMiniCart === 'function') await window.bcRefreshMiniCart();
        if (typeof window.bcToast === 'function') window.bcToast('Added to bag — Packed in kraft box');
        checkoutBtn.textContent = 'ADDED TO BAG ✓';
        setTimeout(() => {
          window.location.href = 'checkout.php';
        }, 480);
      } catch {
        kraft.remove();
        checkoutBtn.disabled = false;
        checkoutBtn.innerHTML = orig;
      }
    });

    renderBox();
  }

  /* -----------------------------------------------------
     3. LAZY VIDEOS
     ----------------------------------------------------- */
  function initLazyVideos() {
    const vids = [...document.querySelectorAll('video[data-src]')];
    if (!vids.length) return;
    const loadObs = new IntersectionObserver((entries) => {
      entries.forEach(en => {
        if (!en.isIntersecting) return;
        const v = en.target;
        if (!v.src && v.dataset.src) {
          v.src = v.dataset.src;
          v.load();
        }
        loadObs.unobserve(v);
      });
    }, { rootMargin: '600px 0px' });

    const playObs = new IntersectionObserver((entries) => {
      entries.forEach(en => {
        const v = en.target;
        if (en.isIntersecting && en.intersectionRatio >= 0.15 && !document.hidden) v.play().catch(() => {});
        else v.pause();
      });
    }, { threshold: [0, 0.15] });

    vids.forEach(v => { loadObs.observe(v); playObs.observe(v); });
  }

  /* -----------------------------------------------------
     4. INSIDE OUR BAKERY STRIPS (Desktop Hover + Mobile Tap Priority)
     ----------------------------------------------------- */
  function initBakeryStrips() {
    const strips = [...document.querySelectorAll('.bc-strip')];
    if (!strips.length) return;
    let tapLockY = null;

    function openStrip(target) {
      strips.forEach(s => {
        const on = s === target;
        s.classList.toggle('is-open', on);
        s.setAttribute('aria-expanded', String(on));
      });
    }

    strips.forEach(s => {
      s.addEventListener('mouseenter', () => {
        if (window.innerWidth > 768) openStrip(s);
      });
      s.addEventListener('click', () => {
        openStrip(s);
        if (window.innerWidth <= 768) tapLockY = window.scrollY;
      });
    });

    window.addEventListener('scroll', () => {
      if (window.innerWidth > 768) return;
      if (tapLockY !== null) {
        if (Math.abs(window.scrollY - tapLockY) < window.innerHeight * 0.33) return;
        tapLockY = null;
      }
      const targetY = window.innerHeight * 0.55;
      for (const s of strips) {
        const r = s.getBoundingClientRect();
        if (r.top <= targetY && r.bottom >= targetY) {
          if (!s.classList.contains('is-open')) openStrip(s);
          break;
        }
      }
    }, { passive: true });
  }

  /* -----------------------------------------------------
     5. COOKIE DROP REEL + JELLY SVG RIBBON
     ----------------------------------------------------- */
  function initCookieReel() {
    const sec = document.getElementById('cookie-reel');
    if (!sec) return;
    const track = sec.querySelector('.bc-reel-track');
    const cards = [...sec.querySelectorAll('.bc-reel-card')];
    const barFill = sec.querySelector('.bc-reel-bar > i');
    const progTxt = sec.querySelector('[data-reel-progress]');
    const typeEl = sec.querySelector('.bc-type-word');
    const ribbonPath = sec.querySelector('#bcJellyPath');
    const ribbonTextPath = sec.querySelector('#bcJellyTextPath');

    if (typeEl && !reducedMotion) {
      const words = ['WILDLY', 'RIDICULOUSLY', 'DANGEROUSLY'];
      let wi = 0, ci = words[0].length, del = true;
      setInterval(() => {
        const w = words[wi];
        ci += del ? -1 : 1;
        typeEl.textContent = w.slice(0, Math.max(1, ci));
        if (del && ci <= 1) { del = false; wi = (wi + 1) % words.length; }
        else if (!del && ci >= words[wi].length) { del = true; }
      }, 170);
    }

    if (!track || !cards.length) return;
    let reelTop = 0, reelSpan = 1, maxX = 0, curX = 0, lastProgressPct = -1, lastIdx = -1;
    let pointerX = -999, pointerY = -999, ribbonVisible = false, tOffset = 0, measRaf = 0;

    function measure() {
      const vh = window.innerHeight;
      const vw = window.innerWidth;
      if (reducedMotion || vw <= 768) {
        sec.style.height = '';
        track.style.transform = '';
        cards.forEach(c => c.style.removeProperty('--vel-tilt'));
        maxX = 0;
        return;
      }
      maxX = Math.max(0, track.scrollWidth - vw + vw * 0.08);
      const hold = Math.round(vh * 0.25);
      const totalH = vh + maxX + hold * 2;
      sec.style.height = totalH + 'px';
      reelTop = sec.offsetTop;
      reelSpan = totalH - vh;
    }

    function scheduleMeasure() {
      cancelAnimationFrame(measRaf);
      measRaf = requestAnimationFrame(measure);
    }

    if (ribbonPath) {
      const obs = new IntersectionObserver((en) => { ribbonVisible = en[0].isIntersecting; });
      obs.observe(sec);
      sec.addEventListener('pointermove', (e) => {
        const r = sec.getBoundingClientRect();
        pointerX = ((e.clientX - r.left) / Math.max(1, r.width)) * 1200;
        pointerY = e.clientY - r.top;
      }, { passive: true });
      sec.addEventListener('pointerleave', () => { pointerX = -999; });
    }

    function frame() {
      if (!reducedMotion && window.innerWidth > 768 && maxX > 0) {
        const hold = window.innerHeight * 0.25;
        const raw = (window.scrollY - reelTop - hold) / Math.max(1, reelSpan - 2 * hold);
        const p = clamp(raw, 0, 1);
        const targetX = -p * maxX;
        const diff = targetX - curX;
        if (Math.abs(diff) > 0.2) {
          curX += diff * 0.1;
          track.style.transform = `translate3d(${curX.toFixed(1)}px, 0, 0)`;
          const wobble = clamp(diff * 0.025, -4, 4);
          cards.forEach(c => c.style.setProperty('--vel-tilt', `${wobble.toFixed(2)}deg`));
        }
        const pct = Math.round(p * 100);
        if (pct !== lastProgressPct && barFill) {
          lastProgressPct = pct;
          barFill.style.width = pct + '%';
        }
        const idx = clamp(Math.floor(p * cards.length), 0, cards.length - 1);
        if (idx !== lastIdx && progTxt) {
          lastIdx = idx;
          progTxt.textContent = `${String(idx + 1).padStart(2, '0')} / ${String(cards.length).padStart(2, '0')}`;
        }
      }

      if (ribbonPath && ribbonVisible && !reducedMotion && !document.hidden) {
        tOffset += 0.025;
        const pts = [];
        for (let x = 0; x <= 1200; x += 150) {
          let y = 34 + Math.sin(x * 0.008 + tOffset) * 10;
          if (pointerX > 0) {
            const dist = Math.abs(x - pointerX);
            if (dist < 220) y += (1 - dist / 220) * (pointerY < 100 ? -12 : 12);
          }
          pts.push(`${x},${y.toFixed(1)}`);
        }
        let d = `M ${pts[0]}`;
        for (let i = 1; i < pts.length; i++) {
          const [px, py] = pts[i - 1].split(',').map(Number);
          const [cx, cy] = pts[i].split(',').map(Number);
          const mx = (px + cx) / 2;
          d += ` Q ${px},${py} ${mx},${((py + cy) / 2).toFixed(1)}`;
        }
        d += ` T 1200,34`;
        ribbonPath.setAttribute('d', d);
        if (ribbonTextPath) {
          const off = -((tOffset * 28) % 400);
          ribbonTextPath.setAttribute('startOffset', `${off.toFixed(1)}px`);
        }
      }
      requestAnimationFrame(frame);
    }

    window.addEventListener('resize', scheduleMeasure, { passive: true });
    window.addEventListener('orientationchange', scheduleMeasure, { passive: true });
    measure();
    requestAnimationFrame(frame);
  }

  /* -----------------------------------------------------
     6. OFFERS POSTER SLIDER
     ----------------------------------------------------- */
  function initOffersSlider() {
    const stage = document.querySelector('.bc-offers-stage');
    if (!stage) return;
    const track = stage.querySelector('.bc-offers-track');
    const slides = [...stage.querySelectorAll('.bc-offer-slide')];
    const dots = [...stage.querySelectorAll('.bc-offer-dot')];
    if (!track || slides.length < 2) return;

    let cur = 0;
    const go = (i) => {
      cur = ((i % slides.length) + slides.length) % slides.length;
      track.style.transform = `translateX(-${cur * 100}%)`;
      dots.forEach((d, k) => d.classList.toggle('is-active', k === cur));
    };
    stage.querySelector('.bc-offer-arrow.is-prev')?.addEventListener('click', () => go(cur - 1));
    stage.querySelector('.bc-offer-arrow.is-next')?.addEventListener('click', () => go(cur + 1));
    dots.forEach((d, k) => d.addEventListener('click', () => go(k)));

    let sx = 0;
    stage.addEventListener('touchstart', (e) => { sx = e.changedTouches[0].screenX; }, { passive: true });
    stage.addEventListener('touchend', (e) => {
      const dx = e.changedTouches[0].screenX - sx;
      if (Math.abs(dx) > 45) go(dx < 0 ? cur + 1 : cur - 1);
    }, { passive: true });
  }

  /* -----------------------------------------------------
     7. THE COOKIE BOOK (3D Desktop Scroll / Mobile Single-Page Swipe Reader)
     ----------------------------------------------------- */
  function initCookieBook() {
    const sec = document.getElementById('cookie-book');
    if (!sec) return;
    const stage = sec.querySelector('.bc-book-stage');
    const leaves = [...sec.querySelectorAll('.bc-book-leaf')];
    const chips = [...sec.querySelectorAll('.bc-book-chip')];
    const prevBtn = sec.querySelector('.bc-book-prev');
    const nextBtn = sec.querySelector('.bc-book-next');
    const pageLabel = sec.querySelector('[data-book-page]');
    if (!leaves.length) return;

    const pageCount = leaves.length;
    let secTop = 0, secSpan = 1, p = 0, lastP = -1, mobileIdx = 0, measRaf = 0;

    function isMobileMode() { return window.innerWidth <= 768; }

    function showMobileLeaf(idx) {
      mobileIdx = ((idx % pageCount) + pageCount) % pageCount;
      leaves.forEach((leaf, i) => {
        leaf.classList.toggle('is-mobile-active', i === mobileIdx);
        leaf.style.transform = '';
        leaf.style.zIndex = '';
      });
      chips.forEach((c, k) => c.classList.toggle('is-active', k === mobileIdx));
      if (pageLabel) pageLabel.textContent = `${mobileIdx + 1} / ${pageCount}`;
    }

    function measure() {
      const vh = window.innerHeight;
      if (reducedMotion || isMobileMode()) {
        sec.style.height = '';
        showMobileLeaf(mobileIdx);
        return;
      }
      leaves.forEach(l => l.classList.remove('is-mobile-active'));
      const totalH = Math.round(vh * (1 + pageCount * 0.72));
      sec.style.height = totalH + 'px';
      secTop = sec.offsetTop;
      secSpan = Math.max(1, totalH - vh);
      updateBook(p);
    }

    function scheduleMeasure() {
      cancelAnimationFrame(measRaf);
      measRaf = requestAnimationFrame(measure);
    }

    function updateBook(val) {
      if (isMobileMode()) return;
      leaves.forEach((leaf, i) => {
        const t = easeInOut(clamp((val - i - 0.1) / 0.8, 0, 1));
        if (t === 0 || t === 1) {
          leaf.style.transform = `rotateY(${t === 1 ? -180 : 0}deg)`;
          leaf.style.zIndex = String(t === 1 ? i + 1 : pageCount - i);
        } else {
          const lift = Math.sin(Math.PI * t) * 18;
          leaf.style.transform = `rotateY(${(-180 * t).toFixed(2)}deg) translateZ(${lift.toFixed(1)}px)`;
          leaf.style.zIndex = String(pageCount + 10);
        }
      });
      const activeChapter = clamp(Math.round(val), 0, chips.length - 1);
      chips.forEach((c, k) => c.classList.toggle('is-active', k === activeChapter));
    }

    function frame() {
      if (!reducedMotion && !isMobileMode() && secSpan > 0) {
        const target = clamp((window.scrollY - secTop) / secSpan, 0, 1) * pageCount;
        p += (target - p) * 0.09;
        if (Math.abs(p - lastP) > 0.001) {
          lastP = p;
          updateBook(p);
        }
      }
      requestAnimationFrame(frame);
    }

    chips.forEach((chip, k) => {
      chip.addEventListener('click', () => {
        if (isMobileMode() || reducedMotion) { showMobileLeaf(k); return; }
        const targetScroll = secTop + (k / pageCount) * secSpan + 4;
        window.scrollTo({ top: targetScroll, behavior: 'smooth' });
      });
    });

    prevBtn?.addEventListener('click', () => showMobileLeaf(mobileIdx - 1));
    nextBtn?.addEventListener('click', () => showMobileLeaf(mobileIdx + 1));

    if (stage) {
      let bx = 0;
      stage.addEventListener('touchstart', (e) => { bx = e.changedTouches[0].screenX; }, { passive: true });
      stage.addEventListener('touchend', (e) => {
        if (!isMobileMode()) return;
        const dx = e.changedTouches[0].screenX - bx;
        if (Math.abs(dx) > 40) showMobileLeaf(dx < 0 ? mobileIdx + 1 : mobileIdx - 1);
      }, { passive: true });
    }

    window.addEventListener('resize', scheduleMeasure, { passive: true });
    window.addEventListener('orientationchange', scheduleMeasure, { passive: true });
    measure();
    requestAnimationFrame(frame);
  }

  /* -----------------------------------------------------
     8. DOUGH & BAKE WIPE COMPARISON
     ----------------------------------------------------- */
  function initDoughWipe() {
    const box = document.getElementById('bcWipeBox');
    if (!box) return;
    const leftLayer = box.querySelector('.bc-wipe-left');
    const divider = box.querySelector('.bc-wipe-divider');
    const handle = box.querySelector('.bc-wipe-handle');
    if (!leftLayer || !divider) return;

    let pct = 50, manual = false, dragging = false, sweepT = 0;

    function setPos(v) {
      pct = clamp(v, 5, 95);
      leftLayer.style.clipPath = `inset(0 ${(100 - pct).toFixed(1)}% 0 0)`;
      divider.style.left = pct.toFixed(1) + '%';
      handle?.setAttribute('aria-valuenow', String(Math.round(pct)));
    }

    function updateFromClientX(cx) {
      const r = box.getBoundingClientRect();
      setPos(((cx - r.left) / Math.max(1, r.width)) * 100);
    }

    box.addEventListener('pointerdown', (e) => {
      manual = true;
      dragging = true;
      updateFromClientX(e.clientX);
      box.setPointerCapture?.(e.pointerId);
    });
    box.addEventListener('pointermove', (e) => { if (dragging) updateFromClientX(e.clientX); });
    const stopDrag = () => { dragging = false; };
    box.addEventListener('pointerup', stopDrag);
    box.addEventListener('pointercancel', stopDrag);

    handle?.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft') { manual = true; setPos(pct - 5); }
      else if (e.key === 'ArrowRight') { manual = true; setPos(pct + 5); }
    });

    if (!reducedMotion) {
      (function sweep() {
        if (!manual && !document.hidden) {
          sweepT += 0.02;
          setPos(50 + Math.sin(sweepT) * 28);
        }
        if (!manual) requestAnimationFrame(sweep);
      })();
    }
  }

  /* -----------------------------------------------------
     9. EVERY COOKIE HAS A MOOD MARQUEE
     ----------------------------------------------------- */
  function initMoodMarquee() {
    const marquee = document.querySelector('.bc-mood-marquee');
    if (!marquee) return;
    const cards = [...marquee.querySelectorAll('.bc-mood-card')];
    cards.forEach(card => {
      card.addEventListener('click', () => {
        const wasOpen = card.classList.contains('is-open');
        cards.forEach(c => c.classList.remove('is-open'));
        if (!wasOpen) {
          card.classList.add('is-open');
          marquee.classList.add('is-paused');
        } else {
          marquee.classList.remove('is-paused');
        }
      });
    });
    marquee.addEventListener('mouseenter', () => marquee.classList.add('is-paused'));
    marquee.addEventListener('mouseleave', () => {
      if (!marquee.querySelector('.bc-mood-card.is-open')) marquee.classList.remove('is-paused');
    });
  }

  function escHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
  }

  document.addEventListener('DOMContentLoaded', () => {
    initHeroTray();
    initBoxBuilder();
    initLazyVideos();
    initBakeryStrips();
    initCookieReel();
    initOffersSlider();
    initCookieBook();
    initDoughWipe();
    initMoodMarquee();
  });
})();

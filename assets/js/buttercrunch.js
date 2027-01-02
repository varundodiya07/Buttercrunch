/**
 * ButterCrunch Interactive Storefront Engine (v2.0)
 */
(() => {
  'use strict';

  const CURRENCY = '₹';
  window.bcFormatINR = (val) => CURRENCY + Number(val || 0).toFixed(2);
  const CSRF = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  function esc(str) {
    return String(str ?? '').replace(/[&<>"']/g, ch => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[ch]));
  }

  function highlight(text, q) {
    const safe = esc(text);
    if (!q) return safe;
    const re = new RegExp(`(${q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
    return safe.replace(re, '<mark class="bc-hl">$1</mark>');
  }

  /* =====================================================
     1. TOAST NOTIFICATIONS (with optional Undo action)
     ===================================================== */
  window.bcToast = function (message, type = 'success', undoCallback = null) {
    let container = document.getElementById('toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'toast-container';
      document.body.appendChild(container);
    }
    const toast = document.createElement('div');
    toast.className = `bc-toast ${type === 'error' ? 'is-error' : ''}`;
    toast.setAttribute('role', 'status');
    toast.innerHTML = `
      <i class="fas ${type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'} text-warning"></i>
      <span style="flex:1">${esc(message)}</span>
      ${undoCallback ? '<button type="button" class="bc-btn bc-btn-gold bc-btn-sm" style="padding:4px 10px;font-size:12px;">Undo</button>' : ''}
      <button type="button" aria-label="Dismiss" style="background:none;border:0;color:#fff;font-size:16px;padding:0 4px;">×</button>
    `;
    const btns = toast.querySelectorAll('button');
    if (undoCallback && btns[0]) {
      btns[0].onclick = () => { undoCallback(); toast.remove(); };
      btns[1].onclick = () => toast.remove();
    } else if (btns[0]) {
      btns[0].onclick = () => toast.remove();
    }
    container.appendChild(toast);
    setTimeout(() => toast.remove(), undoCallback ? 5500 : 3500);
  };
  window.showToast = window.bcToast;

  /* =====================================================
     2. THEME SWITCHER (Light & Dark Mode)
     ===================================================== */
  function initTheme() {
    const btn = document.getElementById('bcThemeBtn');
    const drawerBtn = document.getElementById('bcDrawerThemeBtn');
    const apply = (dark) => {
      document.body.classList.toggle('bc-dark', dark);
      document.body.classList.toggle('cocoa', dark);
      if (btn) {
        btn.setAttribute('aria-pressed', String(dark));
        btn.innerHTML = dark ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
        btn.title = dark ? 'Switch to Light Mode' : 'Switch to Dark Mode';
      }
      if (drawerBtn) {
        drawerBtn.innerHTML = dark ? '<i class="fas fa-sun"></i> Switch to Light Mode' : '<i class="fas fa-moon"></i> Switch to Dark Mode';
      }
    };
    let saved = false;
    try { saved = localStorage.getItem('shopMode') === 'dark'; } catch {}
    apply(saved);
    const toggle = () => {
      const next = !document.body.classList.contains('bc-dark');
      apply(next);
      try { localStorage.setItem('shopMode', next ? 'dark' : 'light'); } catch {}
    };
    btn?.addEventListener('click', toggle);
    drawerBtn?.addEventListener('click', toggle);
  }

  /* =====================================================
     3. HEADER DROPDOWNS, MOBILE DRAWER & MEGA MENU
     ===================================================== */
  function initNavigation() {
    document.querySelectorAll('[data-pop-toggle]').forEach(trigger => {
      trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        const wrap = trigger.closest('.bc-pop-wrap');
        const wasOpen = wrap.classList.contains('is-open');
        document.querySelectorAll('.bc-pop-wrap.is-open').forEach(w => w.classList.remove('is-open'));
        if (!wasOpen) wrap.classList.add('is-open');
      });
    });

    document.addEventListener('click', (e) => {
      if (!e.target.closest('.bc-pop-wrap')) {
        document.querySelectorAll('.bc-pop-wrap.is-open').forEach(w => w.classList.remove('is-open'));
      }
    });

    // Mobile drawer
    const burger = document.getElementById('bcBurgerBtn');
    const mobileDrawer = document.getElementById('bcMobileDrawer');
    const backdrop = document.getElementById('bcDrawerBackdrop');

    window.bcCloseDrawers = () => {
      document.querySelectorAll('.bc-drawer.is-open').forEach(d => d.classList.remove('is-open'));
      if (backdrop) backdrop.classList.remove('is-open');
      document.body.style.overflow = '';
    };

    if (burger && mobileDrawer) {
      burger.addEventListener('click', () => {
        window.bcCloseDrawers();
        mobileDrawer.classList.add('is-open');
        if (backdrop) backdrop.classList.add('is-open');
        document.body.style.overflow = 'hidden';
      });
    }
    if (backdrop) {
      backdrop.addEventListener('click', window.bcCloseDrawers);
    }
    document.querySelectorAll('[data-close-drawer]').forEach(b => b.addEventListener('click', window.bcCloseDrawers));

    // Mobile expandable search toggle + outside/Escape dismiss
    const mobSearchBtn = document.getElementById('bcMobileSearchBtn');
    const searchBox = document.getElementById('bcSearchBox');
    const searchInput = document.getElementById('ajax-search');
    if (mobSearchBtn && searchBox) {
      mobSearchBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const open = searchBox.classList.toggle('is-open');
        mobSearchBtn.setAttribute('aria-expanded', String(open));
        if (open) searchInput?.focus();
      });
      document.addEventListener('click', (e) => {
        if (searchBox.classList.contains('is-open') && !e.target.closest('#bcSearchBox') && !e.target.closest('#bcMobileSearchBtn')) {
          searchBox.classList.remove('is-open');
          mobSearchBtn.setAttribute('aria-expanded', 'false');
        }
      });
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        window.bcCloseDrawers();
        searchBox?.classList.remove('is-open');
        mobSearchBtn?.setAttribute('aria-expanded', 'false');
        document.querySelectorAll('.bc-pop-wrap.is-open').forEach(w => w.classList.remove('is-open'));
      }
    });

    // Backdrop dismiss for <dialog class="bc-modal">
    document.querySelectorAll('dialog.bc-modal').forEach(dlg => {
      dlg.addEventListener('click', (e) => {
        const rect = dlg.getBoundingClientRect();
        if (e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom) {
          dlg.close();
        }
      });
    });

    if (document.getElementById('pdpStickyBar')) {
      document.body.classList.add('has-pdp-sticky');
    }

    // Mark notifications as read
    const notifBtn = document.getElementById('bcNotifToggle');
    if (notifBtn) {
      notifBtn.addEventListener('click', () => {
        const badge = notifBtn.querySelector('.bc-count-pill');
        if (badge) {
          fetch('ajax-handler.php?action=mark_notifications_read', { method: 'POST', headers:{'X-CSRF-Token':CSRF()} })
            .then(() => badge.remove())
            .catch(() => {});
        }
      });
    }
  }

  /* =====================================================
     4. LIVE AJAX SEARCH + RECENT + TRENDING + TYPO + VOICE
     ===================================================== */
  function getRecentSearches() {
    try {
      const list = JSON.parse(localStorage.getItem('bc_recent_searches') || '[]');
      return Array.isArray(list) ? list : [];
    } catch { return []; }
  }

  function saveRecentSearch(q) {
    if (!q || q.length < 2) return;
    try {
      const list = [q, ...getRecentSearches().filter(x => x.toLowerCase() !== q.toLowerCase())].slice(0, 6);
      localStorage.setItem('bc_recent_searches', JSON.stringify(list));
    } catch {}
  }

  function initSearch() {
    const input = document.getElementById('ajax-search');
    const dropdown = document.getElementById('search-results');
    if (!input || !dropdown) return;

    let timer = null;
    let ctrl = null;
    let trendingCache = null;

    async function showEmptySuggestions() {
      const recent = getRecentSearches();
      if (!trendingCache) {
        try {
          const r = await fetch('ajax-handler.php?action=search_suggestions');
          const d = await r.json();
          trendingCache = d.trending || [];
        } catch { trendingCache = []; }
      }
      if (!recent.length && !trendingCache.length) {
        dropdown.style.display = 'none';
        return;
      }
      let html = '';
      if (recent.length) {
        html += `<div class="bc-sd-section">
          <div class="bc-sd-title"><span>Recent Searches</span><button type="button" id="bcClearRecentSearch" style="background:none;border:0;color:inherit;font-size:11px;text-decoration:underline;">Clear</button></div>
          <div class="bc-sd-chips">${recent.map(r => `<button type="button" class="bc-sd-chip" data-sq="${esc(r)}"><i class="far fa-clock me-1"></i>${esc(r)}</button>`).join('')}</div>
        </div>`;
      }
      if (trendingCache.length) {
        html += `<div class="bc-sd-section">
          <div class="bc-sd-title"><span>Trending Right Now</span></div>
          <div class="bc-sd-chips">${trendingCache.map(t => `<button type="button" class="bc-sd-chip" data-sq="${esc(t)}"><i class="fas fa-fire text-warning me-1"></i>${esc(t)}</button>`).join('')}</div>
        </div>`;
      }
      dropdown.innerHTML = html;
      dropdown.style.display = 'block';
      dropdown.querySelectorAll('[data-sq]').forEach(btn => {
        btn.onclick = () => {
          input.value = btn.dataset.sq;
          runSearch(btn.dataset.sq);
        };
      });
      const clr = document.getElementById('bcClearRecentSearch');
      if (clr) {
        clr.onclick = (e) => {
          e.stopPropagation();
          try { localStorage.removeItem('bc_recent_searches'); } catch {}
          showEmptySuggestions();
        };
      }
    }

    async function runSearch(query) {
      if (ctrl) ctrl.abort();
      ctrl = new AbortController();
      dropdown.innerHTML = '<div class="p-3 text-center small text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Searching bakery…</div>';
      dropdown.style.display = 'block';

      try {
        const res = await fetch(`ajax-handler.php?action=search_products&q=${encodeURIComponent(query)}`, { signal: ctrl.signal });
        const data = await res.json();
        if (input.value.trim() !== query) return;

        const items = data.results || [];
        let html = '';
        if (data.did_you_mean) {
          html += `<div class="bc-sd-section small">Did you mean: <button type="button" class="bc-sd-chip" id="bcDymBtn"><strong>${esc(data.did_you_mean)}</strong></button></div>`;
        }
        if (items.length) {
          saveRecentSearch(query);
          html += items.map((p, i) => `
            <a href="product-details.php?id=${encodeURIComponent(p.id)}" class="bc-sd-item" data-idx="${i}">
              <img src="${esc(p.image_url || ('uploads/' + p.image))}" alt="${esc(p.name)}" onerror="this.src='assets/placeholder.svg'">
              <div class="bc-sd-meta">
                <div class="bc-sd-name">${highlight(p.name, query)}</div>
                <div class="d-flex gap-2 align-items-center">
                  <span class="bc-sd-price">${CURRENCY}${parseFloat(p.final_price || p.price).toFixed(2)}</span>
                  <small class="text-muted">${esc(p.category || '')} · ${esc(p.weight || '')}</small>
                </div>
              </div>
              <i class="fas fa-chevron-right small text-muted"></i>
            </a>
          `).join('');
          html += `<a href="products.php?search=${encodeURIComponent(query)}" class="bc-sd-item justify-content-center fw-bold small" style="color:var(--bc-caramel);">View all results for "${esc(query)}" →</a>`;
        } else {
          html += `<div class="p-4 text-center small text-muted"><i class="fas fa-cookie-bite fs-4 mb-2 d-block text-warning"></i>No cookies matched "<strong>${esc(query)}</strong>".</div>`;
        }
        dropdown.innerHTML = html;
        dropdown.style.display = 'block';
        const dym = document.getElementById('bcDymBtn');
        if (dym) dym.onclick = () => { input.value = data.did_you_mean; runSearch(data.did_you_mean); };
      } catch (err) {
        if (err.name !== 'AbortError') dropdown.style.display = 'none';
      }
    }

    input.addEventListener('focus', () => {
      if (!input.value.trim()) showEmptySuggestions();
      else if (dropdown.innerHTML.trim()) dropdown.style.display = 'block';
    });

    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (!q) { showEmptySuggestions(); return; }
      timer = setTimeout(() => runSearch(q), 180);
    });

    input.addEventListener('keydown', (e) => {
      if (dropdown.style.display === 'none') return;
      const items = [...dropdown.querySelectorAll('.bc-sd-item')];
      if (!items.length) return;
      let idx = items.findIndex(el => el.classList.contains('is-focused'));
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        idx = idx < items.length - 1 ? idx + 1 : 0;
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        idx = idx > 0 ? idx - 1 : items.length - 1;
      } else if (e.key === 'Enter' && idx >= 0) {
        e.preventDefault();
        items[idx].click();
        return;
      } else if (e.key === 'Escape') {
        dropdown.style.display = 'none';
        return;
      } else { return; }
      items.forEach((el, i) => el.classList.toggle('is-focused', i === idx));
      items[idx]?.scrollIntoView({ block: 'nearest' });
    });

    document.addEventListener('click', (e) => {
      if (!e.target.closest('.bc-search-box')) dropdown.style.display = 'none';
    });

    // Voice search
    const voiceBtn = document.getElementById('bcVoiceBtn');
    const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (voiceBtn) {
      if (!SpeechRec) {
        voiceBtn.style.display = 'none';
      } else {
        voiceBtn.addEventListener('click', () => {
          const rec = new SpeechRec();
          rec.lang = 'en-IN';
          voiceBtn.classList.add('is-listening');
          rec.onresult = (ev) => {
            const spoken = ev.results?.[0]?.[0]?.transcript || '';
            if (spoken) {
              input.value = spoken;
              runSearch(spoken);
            }
          };
          rec.onend = () => voiceBtn.classList.remove('is-listening');
          rec.onerror = () => { voiceBtn.classList.remove('is-listening'); window.bcToast('Voice search unavailable.', 'error'); };
          rec.start();
        });
      }
    }
  }

  /* =====================================================
     5. SLIDE-OUT MINI CART & GLOBAL CART ACTIONS
     ===================================================== */
  window.bcOpenMiniCart = async function () {
    const drawer = document.getElementById('bcMiniCartDrawer');
    const backdrop = document.getElementById('bcDrawerBackdrop');
    if (!drawer) { location.href = 'cart.php'; return; }
    window.bcCloseDrawers();
    drawer.classList.add('is-open');
    if (backdrop) backdrop.classList.add('is-open');
    document.body.style.overflow = 'hidden';
    await window.bcRefreshMiniCart();
  };

  window.bcRefreshMiniCart = async function () {
    const body = document.getElementById('bcMiniCartBody');
    const foot = document.getElementById('bcMiniCartFoot');
    if (!body) return;
    body.innerHTML = '<div class="bc-skeleton" style="height:76px;margin-bottom:10px;"></div><div class="bc-skeleton" style="height:76px;"></div>';
    try {
      const res = await fetch('ajax-handler.php?action=get_mini_cart');
      const data = await res.json();
      document.querySelectorAll('.cart-count-badge, .bc-bag-count').forEach(el => { el.textContent = data.total_count ?? 0; });

      const items = data.items || [];
      if (!items.length) {
        body.innerHTML = `<div class="bc-empty-state"><i class="fas fa-cookie-bite"></i><p>Your bakery bag is empty.</p><a href="products.php" class="bc-btn bc-btn-primary bc-btn-sm">Browse Cookies</a></div>`;
        if (foot) foot.innerHTML = '';
        return;
      }

      const rem = parseFloat(data.remaining_for_free || 0);
      const pct = parseInt(data.free_progress || 0, 10);
      let html = `<div class="mb-3 p-3 rounded-3" style="background:var(--bc-surface-alt);border:1px solid var(--bc-border);">
        <div class="small fw-semibold">${rem > 0 ? `Add <strong>${window.bcFormatINR(rem)}</strong> more for <strong>FREE delivery</strong>` : '<span class="text-success"><i class="fas fa-circle-check me-1"></i>Unlocked FREE standard delivery!</span>'}</div>
        <div class="bc-progress-track"><div class="bc-progress-fill" style="width:${pct}%"></div></div>
      </div>`;

      html += items.map(it => `
        <div class="bc-mini-item">
          <img src="${esc(it.image_url)}" alt="${esc(it.name)}" onerror="this.src='assets/placeholder.svg'">
          <div style="flex:1;min-width:0;">
            <a href="product-details.php?id=${it.id}" class="fw-bold small d-block text-truncate">${esc(it.name)}</a>
            <small class="text-muted">${esc(it.variant_label || it.weight)} · ${CURRENCY}${parseFloat(it.price).toFixed(2)}</small>
            <div class="d-flex align-items-center justify-content-between mt-2">
              <div class="bc-qty-ctrl">
                <button type="button" onclick="bcUpdateCartQty('${esc(it.key)}', ${it.quantity - 1})">−</button>
                <span>${it.quantity}</span>
                <button type="button" onclick="bcUpdateCartQty('${esc(it.key)}', ${it.quantity + 1})">+</button>
              </div>
              <button type="button" class="btn btn-link btn-sm text-danger p-0" onclick="bcRemoveCartItem('${esc(it.key)}', ${it.id}, ${it.variant_id || 0}, ${it.quantity})" title="Remove"><i class="fas fa-trash-can"></i></button>
            </div>
          </div>
        </div>
      `).join('');
      body.innerHTML = html;

      if (foot) {
        foot.innerHTML = `
          <div class="d-flex justify-content-between align-items-center mb-1 small"><span>Subtotal</span><strong>${CURRENCY}${parseFloat(data.subtotal).toFixed(2)}</strong></div>
          ${parseFloat(data.discount) > 0 ? `<div class="d-flex justify-content-between align-items-center mb-1 small text-success"><span>Coupon (${esc(data.coupon_code)})</span><strong>−${CURRENCY}${parseFloat(data.discount).toFixed(2)}</strong></div>` : ''}
          <div class="d-flex justify-content-between align-items-center mb-3"><span class="fw-bold">Estimated Total</span><strong class="fs-5">${CURRENCY}${parseFloat(data.grand_total).toFixed(2)}</strong></div>
          <div class="d-grid gap-2">
            <a href="checkout.php" class="bc-btn bc-btn-gold w-100">Proceed to Checkout →</a>
            <a href="cart.php" class="bc-btn bc-btn-outline w-100 bc-btn-sm">View Full Bag</a>
          </div>
        `;
      }
    } catch {
      body.innerHTML = '<p class="text-danger small">Could not load bag right now.</p>';
    }
  };

  window.bcAddToCart = async function (productId, qty = 1, variantId = 0, btnEl = null, openDrawer = true) {
    if (!productId) return false;
    const orig = btnEl ? btnEl.innerHTML : null;
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i>'; }
    const fd = new FormData();
    fd.append('action', 'add_to_cart');
    fd.append('product_id', productId);
    fd.append('variant_id', variantId);
    fd.append('quantity', qty);
    fd.append('csrf_token', CSRF());
    try {
      const res = await fetch('ajax-handler.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.status === 'success') {
        document.querySelectorAll('.cart-count-badge, .bc-bag-count').forEach(el => { el.textContent = data.cart_count; });
        window.bcMotionEvents?.onCartAdded?.(btnEl);
        window.bcToast(data.message || 'Added to your bag!');
        if (openDrawer && document.getElementById('bcMiniCartDrawer')) {
          window.bcOpenMiniCart();
        }
        return true;
      } else {
        window.bcToast(data.message || 'Could not add item.', 'error');
        return false;
      }
    } catch {
      window.bcToast('Network error updating bag.', 'error');
      return false;
    } finally {
      if (btnEl && orig !== null) { btnEl.disabled = false; btnEl.innerHTML = orig; }
    }
  };
  window.addToCart = (id, qty = 1) => window.bcAddToCart(id, qty, 0, null, true);

  window.bcBuyNow = async function (productId, qty = 1, variantId = 0) {
    const ok = await window.bcAddToCart(productId, qty, variantId, null, false);
    if (ok) location.href = 'checkout.php';
  };

  window.bcUpdateCartQty = async function (key, qty) {
    const fd = new FormData();
    fd.append('action', 'update_cart_item');
    fd.append('key', key);
    fd.append('quantity', qty);
    fd.append('csrf_token', CSRF());
    await fetch('ajax-handler.php', { method: 'POST', body: fd });
    await window.bcRefreshMiniCart();
  };

  window.bcRemoveCartItem = async function (key, productId, variantId, prevQty) {
    const fd = new FormData();
    fd.append('action', 'update_cart_item');
    fd.append('key', key);
    fd.append('quantity', 0);
    fd.append('csrf_token', CSRF());
    await fetch('ajax-handler.php', { method: 'POST', body: fd });
    await window.bcRefreshMiniCart();
    window.bcToast('Item removed from bag.', 'success', () => {
      window.bcAddToCart(productId, prevQty || 1, variantId || 0, null, true);
    });
  };

  /* =====================================================
     6. WISHLIST TOGGLE
     ===================================================== */
  window.bcToggleWishlist = async function (productId, btn) {
    const fd = new FormData();
    fd.append('action', 'toggle_wishlist');
    fd.append('product_id', productId);
    fd.append('csrf_token', CSRF());
    try {
      const res = await fetch('ajax-handler.php', { method: 'POST', body: fd });
      const data = await res.json();
      if (data.status === 'auth_required') {
        window.bcToast('Please sign in to save cookies to your wishlist.', 'error');
        setTimeout(() => { location.href = 'login.php'; }, 900);
        return;
      }
      if (data.status === 'success') {
        document.querySelectorAll(`[data-wish-id="${productId}"]`).forEach(el => {
          el.classList.toggle('is-saved', data.saved);
          el.classList.add('is-pop');
          el.setAttribute('aria-pressed', String(data.saved));
          const icon = el.querySelector('i');
          if (icon) icon.className = data.saved ? 'fas fa-heart' : 'far fa-heart';
        });
        document.querySelectorAll('.bc-wish-count').forEach(el => { el.textContent = data.wishlist_count; });
        window.bcMotionEvents?.onWishlistToggled?.(btn, !!data.saved);
        window.bcToast(data.saved ? 'Saved to your wishlist!' : 'Removed from wishlist.');
      } else {
        window.bcToast(data.message || 'Could not update wishlist.', 'error');
      }
    } catch {
      window.bcToast('Could not update wishlist.', 'error');
    }
  };

  /* =====================================================
     7. QUICK VIEW MODAL (Race-Safe Abort + Qty + Wishlist)
     ===================================================== */
  let qvAbort = null;
  let qvReqId = 0;

  window.bcQuickView = async function (productId) {
    const dlg = document.getElementById('bcQuickViewModal');
    const body = document.getElementById('bcQuickViewBody');
    if (!dlg || !body) { location.href = `product-details.php?id=${productId}`; return; }

    if (qvAbort) qvAbort.abort();
    qvAbort = new AbortController();
    const myReqId = ++qvReqId;

    body.innerHTML = '<div class="bc-skeleton" style="height:260px;"></div>';
    if (!dlg.open) dlg.showModal();
    window.bcMotionEvents?.onQuickViewOpen?.();
    if (!dlg.dataset.bcMotionBound) {
      dlg.dataset.bcMotionBound = '1';
      dlg.addEventListener('close', () => {
        if (qvAbort) qvAbort.abort();
        window.bcMotionEvents?.onQuickViewClose?.();
      });
    }

    try {
      const res = await fetch(`ajax-handler.php?action=quick_view&id=${encodeURIComponent(productId)}`, { signal: qvAbort.signal });
      const data = await res.json();
      if (myReqId !== qvReqId) return;
      if (data.status !== 'success' || !data.product) throw new Error();
      const p = data.product;
      const maxStock = Math.max(0, parseInt(p.stock || 0, 10));
      const inStock = maxStock > 0;

      body.innerHTML = `
        <div class="row g-4 align-items-center">
          <div class="col-md-5">
            <img src="${esc(p.image_url)}" alt="${esc(p.name)}" class="w-100 rounded-4" style="aspect-ratio:1;object-fit:cover;background:var(--bc-background-secondary);" onerror="this.src='assets/placeholder.svg'">
          </div>
          <div class="col-md-7">
            <span class="bc-eyebrow">${esc(p.category_name || 'Artisan Bakery')} · ${esc(p.weight || '250g')}</span>
            <h2 class="bc-display mb-2" style="font-size:28px;">${esc(p.name)}</h2>
            <div class="d-flex align-items-baseline flex-wrap gap-2 mb-3">
              <strong class="bc-display" style="font-size:28px;color:var(--bc-primary);">${window.bcFormatINR(p.effective_price)}</strong>
              ${p.discount_pct > 0 ? `<del class="text-muted">${window.bcFormatINR(p.price)}</del><span class="bc-badge bc-badge-sale">-${p.discount_pct}%</span>` : ''}
            </div>
            <p class="small text-muted mb-3">${esc(p.short_desc || '')}</p>
            <div class="small mb-3">${inStock ? `<span style="color:var(--bc-success);" class="fw-semibold"><i class="fas fa-circle-check me-1"></i>In Stock (${maxStock} available)</span>` : '<span class="text-danger fw-semibold">Out of Stock</span>'}</div>
            ${inStock ? `
              <div class="d-flex align-items-center gap-3 mb-3">
                <span class="small fw-bold">Quantity</span>
                <div class="bc-qty-ctrl" role="group" aria-label="Select quantity">
                  <button type="button" id="bcQvDec" aria-label="Decrease quantity">−</button>
                  <span id="bcQvQty" data-qty="1">1</span>
                  <button type="button" id="bcQvInc" aria-label="Increase quantity">+</button>
                </div>
              </div>
            ` : ''}
            <div class="d-flex flex-wrap gap-2 align-items-center">
              ${inStock ? `<button type="button" id="bcQvAddBtn" class="bc-btn bc-btn-gold"><i class="fas fa-bag-shopping"></i> Add to Bag</button>` : ''}
              <button type="button" class="bc-icon-pill bc-wish-btn" data-wish-id="${p.id}" onclick="bcToggleWishlist(${p.id}, this)" aria-label="Save to wishlist" title="Wishlist"><i class="far fa-heart"></i></button>
              <a href="product-details.php?id=${p.id}" class="bc-btn bc-btn-outline bc-btn-sm">Full Details →</a>
            </div>
          </div>
        </div>
      `;

      if (inStock) {
        let qty = 1;
        const qtyEl = body.querySelector('#bcQvQty');
        body.querySelector('#bcQvDec')?.addEventListener('click', () => {
          qty = Math.max(1, qty - 1);
          qtyEl.textContent = String(qty);
        });
        body.querySelector('#bcQvInc')?.addEventListener('click', () => {
          qty = Math.min(maxStock, qty + 1);
          qtyEl.textContent = String(qty);
        });
        body.querySelector('#bcQvAddBtn')?.addEventListener('click', async function () {
          const ok = await window.bcAddToCart(p.id, qty, 0, this, true);
          if (ok && dlg.open) dlg.close();
        });
      }
    } catch (err) {
      if (err && err.name === 'AbortError') return;
      if (myReqId !== qvReqId) return;
      body.innerHTML = `
        <div class="text-center py-4">
          <p class="text-danger fw-semibold mb-3">Unable to load product preview right now.</p>
          <div class="d-flex justify-content-center gap-2">
            <button type="button" class="bc-btn bc-btn-primary bc-btn-sm" onclick="bcQuickView(${Number(productId)})">Retry</button>
            <a href="product-details.php?id=${Number(productId)}" class="bc-btn bc-btn-outline bc-btn-sm">Open Product Page →</a>
          </div>
        </div>`;
    }
  };

  /* =====================================================
     8. PRODUCT COMPARISON BAR & MODAL
     ===================================================== */
  let compareList = [];
  try { compareList = JSON.parse(sessionStorage.getItem('bc_compare') || '[]'); } catch {}

  function renderCompareBar() {
    const bar = document.getElementById('bcCompareBar');
    if (!bar) return;
    if (!compareList.length) { bar.classList.remove('is-visible'); return; }
    bar.classList.add('is-visible');
    bar.querySelector('.bc-compare-count').textContent = `${compareList.length} selected to compare`;
  }

  window.bcToggleCompare = function (id, name) {
    const idx = compareList.findIndex(x => x.id === id);
    if (idx >= 0) {
      compareList.splice(idx, 1);
      window.bcToast(`Removed ${name} from compare.`);
    } else {
      if (compareList.length >= 4) {
        window.bcToast('You can compare up to 4 products at a time.', 'error');
        return;
      }
      compareList.push({ id, name });
      window.bcToast(`Added ${name} to compare.`);
    }
    try { sessionStorage.setItem('bc_compare', JSON.stringify(compareList)); } catch {}
    renderCompareBar();
  };

  window.bcClearCompare = function () {
    compareList = [];
    try { sessionStorage.removeItem('bc_compare'); } catch {}
    renderCompareBar();
  };

  window.bcOpenCompareModal = async function () {
    if (compareList.length < 2) {
      window.bcToast('Select at least 2 products to compare.', 'error');
      return;
    }
    const dlg = document.getElementById('bcCompareModal');
    const body = document.getElementById('bcCompareBody');
    if (!dlg || !body) return;
    body.innerHTML = '<div class="bc-skeleton" style="height:200px;"></div>';
    dlg.showModal();
    const ids = compareList.map(x => x.id).join(',');
    const res = await fetch(`ajax-handler.php?action=compare_products&ids=${encodeURIComponent(ids)}`);
    const data = await res.json();
    const list = data.products || [];
    body.innerHTML = `<div class="table-responsive"><table class="table align-middle small">
      <thead><tr><th>Attribute</th>${list.map(p => `<th><a href="product-details.php?id=${p.id}">${esc(p.name)}</a></th>`).join('')}</tr></thead>
      <tbody>
        <tr><td>Photo</td>${list.map(p => `<td><img src="${esc(p.image_url)}" style="width:68px;height:68px;object-fit:cover;border-radius:10px;" onerror="this.src='assets/placeholder.svg'"></td>`).join('')}</tr>
        <tr><td>Price</td>${list.map(p => `<td><strong>${CURRENCY}${parseFloat(p.effective_price).toFixed(2)}</strong></td>`).join('')}</tr>
        <tr><td>Pack Weight</td>${list.map(p => `<td>${esc(p.weight)}</td>`).join('')}</tr>
        <tr><td>Dietary</td>${list.map(p => `<td>${p.is_eggless ? 'Eggless' : 'Contains Egg'}${p.is_sugar_free ? ', Sugar-Free' : ''}${p.is_gluten_free ? ', Gluten-Free' : ''}</td>`).join('')}</tr>
        <tr><td>Availability</td>${list.map(p => `<td>${p.stock > 0 ? `${p.stock} in stock` : 'Out of stock'}</td>`).join('')}</tr>
        <tr><td>Rating</td>${list.map(p => `<td>${p.review_count > 0 ? `★ ${p.avg_rating} (${p.review_count})` : 'No reviews yet'}</td>`).join('')}</tr>
      </tbody>
    </table></div>`;
  };

  /* =====================================================
     9. PIN CODE CHECKER MODAL & HEADER SELECTOR
     ===================================================== */
  function initPincode() {
    const modal = document.getElementById('bcPinModal');
    const openBtn = document.getElementById('bcPinOpenBtn');
    const form = document.getElementById('bcPinForm');
    if (openBtn && modal) {
      openBtn.addEventListener('click', () => modal.showModal());
    }
    if (form) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const pinInput = document.getElementById('bcHeaderPinInput');
        const out = document.getElementById('bcHeaderPinResult');
        const pin = pinInput?.value.trim() || '';
        const fd = new FormData();
        fd.append('action', 'check_pincode');
        fd.append('pincode', pin);
        const res = await fetch('ajax-handler.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (out) {
          out.innerHTML = `<div class="p-3 rounded-3 small ${data.serviceable ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">${esc(data.message)}</div>`;
        }
        if (data.serviceable) {
          const pill = document.getElementById('bcHeaderPinLabel');
          if (pill) pill.textContent = `${data.pincode} · ${data.city || 'India'}`;
        }
      });
    }
  }

  /* =====================================================
     10. HERO SLIDER & FLASH SALE COUNTDOWN
     ===================================================== */
  function initHeroAndTimers() {
    const track = document.querySelector('.bc-hero-track');
    const dots = [...document.querySelectorAll('.bc-hero-dot')];
    if (track && dots.length > 1) {
      let cur = 0;
      const slider = track.parentElement;
      const toggle = slider.querySelector('.bc-hero-toggle');
      const prevBtn = slider.querySelector('.bc-hero-arrow.is-prev');
      const nextBtn = slider.querySelector('.bc-hero-arrow.is-next');
      const go = (i) => {
        cur = (i + dots.length) % dots.length;
        track.style.transform = `translateX(-${cur * 100}%)`;
        dots.forEach((d, k) => {
          d.classList.toggle('is-active', k === cur);
          d.setAttribute('aria-current', String(k === cur));
          const slide = track.children[k];
          if (slide) {
            slide.inert = k !== cur;
            const vid = slide.querySelector('video');
            if (vid) {
              if (k === cur) vid.play().catch(() => {});
              else vid.pause();
            }
          }
        });
      };
      const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      let paused = reduced, timer;
      function schedule() {
        clearInterval(timer);
        if (!paused && !document.hidden && !slider.matches(':hover') && !track.contains(document.activeElement)) {
          timer = setInterval(() => go(cur + 1), 4500);
        }
      }
      function setPaused(value) {
        paused = value;
        if (toggle) {
          toggle.hidden = false;
          toggle.setAttribute('aria-label', paused ? 'Play slideshow' : 'Pause slideshow');
          toggle.firstElementChild.textContent = paused ? '▶' : 'Ⅱ';
        }
        schedule();
      }
      dots.forEach((d, k) => d.addEventListener('click', () => { go(k); schedule(); }));
      prevBtn?.addEventListener('click', () => { go(cur - 1); schedule(); });
      nextBtn?.addEventListener('click', () => { go(cur + 1); schedule(); });
      let touchStartX = 0;
      slider.addEventListener('touchstart', (e) => { touchStartX = e.changedTouches[0].screenX; }, { passive: true });
      slider.addEventListener('touchend', (e) => {
        const dx = e.changedTouches[0].screenX - touchStartX;
        if (Math.abs(dx) > 45) { go(dx < 0 ? cur + 1 : cur - 1); schedule(); }
      }, { passive: true });
      toggle?.addEventListener('click', () => setPaused(!paused));
      slider.addEventListener('mouseenter', schedule);
      slider.addEventListener('mouseleave', schedule);
      track.addEventListener('focusin', schedule);
      track.addEventListener('focusout', () => setTimeout(schedule, 0));
      document.addEventListener('visibilitychange', schedule);
      go(0);
      setPaused(reduced);
    }

    document.querySelectorAll('[data-countdown-end]').forEach(el => {
      const target = new Date(el.dataset.countdownEnd).getTime();
      if (isNaN(target)) return;
      const tick = () => {
        const diff = Math.max(0, target - Date.now());
        const d = Math.floor(diff / 86400000);
        const h = Math.floor((diff % 86400000) / 3600000);
        const m = Math.floor((diff % 3600000) / 60000);
        const s = Math.floor((diff % 60000) / 1000);
        const set = (k, v) => { const n = el.querySelector(`[data-cd="${k}"]`); if (n) n.textContent = String(v).padStart(2, '0'); };
        set('d', d); set('h', h); set('m', m); set('s', s);
      };
      tick();
      setInterval(tick, 1000);
    });
  }

  /* =====================================================
     11. BACK TO TOP, IMAGE FALLBACK & PWA SERVICE WORKER
     ===================================================== */
  function initExtras() {
    document.addEventListener('error', (e) => {
      const img = e.target;
      if (img && img.tagName === 'IMG' && !img.src.endsWith('placeholder.svg')) {
        img.src = 'assets/placeholder.svg';
      }
    }, true);

    const btt = document.getElementById('bcBackToTop');
    if (btt) {
      window.addEventListener('scroll', () => {
        btt.classList.toggle('is-show', window.scrollY > 420);
      }, { passive: true });
      btt.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    }

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('./sw.js').catch(() => {});
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initNavigation();
    initSearch();
    initPincode();
    initHeroAndTimers();
    initExtras();
    renderCompareBar();
  });
})();

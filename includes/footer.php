<?php
$activePage = basename($_SERVER['SCRIPT_NAME'], '.php');
$footerWish = isset($wishCount) ? $wishCount : 0;
$footerCart = isset($cart_details) ? (int)$cart_details['total_count'] : (int)(get_cart_summary()['count'] ?? 0);
$tickerAnnouncement = trim((string)bc_setting('announcement_text', ''));
$freeMin = bc_setting('free_delivery_threshold', 499);
$tickerItems = [
    'FRESH BATCHES BAKED DAILY',
    'FREE DELIVERY FROM ₹' . $freeMin,
    'EGGLESS & GIFT BOX OPTIONS AVAILABLE',
    'ORDER BEFORE 4 PM FOR SAME-DAY DISPATCH',
    'AROMA-SEALED ARTISAN TINS ACROSS INDIA'
];
if ($tickerAnnouncement !== '' && !str_starts_with($tickerAnnouncement, 'Free fresh delivery across India')) {
    array_unshift($tickerItems, strtoupper($tickerAnnouncement));
}
?>
<!-- Premium Crimson & Espresso Footer -->
<footer class="bc-footer">
  <div class="bc-wrap">
    <div class="bc-footer-grid">
      <div>
        <a href="index.php" class="bc-logo text-white mb-3">
          <span class="bc-logo-mark" aria-hidden="true"></span>
          <span class="bc-logo-text">BUTTERCRUNCH</span>
        </a>
        <p class="small" style="color:#F3DFCE;max-width:340px;">
          Small-batch artisan butter biscuits and loaded cookies handcrafted with real creamery butter, slow-roasted nuts, and pure Belgian couverture chocolate.
        </p>
        <div class="small mt-2" style="color:var(--bc-yellow);">
          <i class="fas fa-location-dot me-1"></i> <?= sanitize(bc_setting('bakery_address', 'Surat, Gujarat 394190')) ?>
        </div>
        <div class="small mt-1" style="color:#F3DFCE;">
          <i class="fas fa-phone me-1"></i> <?= sanitize(bc_setting('bakery_phone', '+91 9725358466')) ?> ·
          <i class="fas fa-envelope ms-1 me-1"></i> <?= sanitize(bc_setting('bakery_email', 'support@buttercrunch.com')) ?>
        </div>
      </div>

      <div>
        <h4>Cookies &amp; Boxes</h4>
        <a href="products.php">All Cookies &amp; Biscuits</a>
        <a href="index.php#build-box">Build Your Cookie Box</a>
        <a href="products.php?best_seller=1">Bestsellers</a>
        <a href="products.php?featured=1">Chef's Collection</a>
        <a href="products.php?sale=1">Limited Time Offers</a>
      </div>

      <div>
        <h4>Customer Care</h4>
        <a href="<?= is_logged_in() ? 'account.php' : 'login.php' ?>">My Account</a>
        <a href="<?= is_logged_in() ? 'orders.php' : 'login.php' ?>">Track Order</a>
        <a href="<?= is_logged_in() ? 'account.php?tab=support' : 'contact.php' ?>">Support Centre</a>
        <a href="about-us.php">Our Bakery Story</a>
        <a href="contact.php">Bulk &amp; Gift Orders</a>
      </div>

      <div>
        <h4>Baked Fresh Promise</h4>
        <p class="small mb-2" style="color:#F3DFCE;">Aroma-sealed tins &amp; gift boxes dispatched fresh from our Surat bakery.</p>
        <?php $fssai = trim((string)bc_setting('bakery_fssai', '')); if ($fssai !== ''): ?>
          <p class="small mb-2" style="color:var(--bc-yellow);">FSSAI Lic: <?= sanitize($fssai) ?></p>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2 mt-3 align-items-center">
          <a href="https://wa.me/<?= preg_replace('/\D+/', '', bc_setting('bakery_whatsapp', '919725358466')) ?>" target="_blank" rel="noopener" class="bc-btn bc-btn-gold bc-btn-sm">
            <i class="fab fa-whatsapp"></i> WhatsApp Bakery
          </a>
          <form method="get" class="m-0 d-inline-flex align-items-center" aria-label="Language selector">
            <?php foreach ($_GET as $gk => $gv): if ($gk === 'lang' || is_array($gv)) continue; ?>
              <input type="hidden" name="<?= sanitize($gk) ?>" value="<?= sanitize($gv) ?>">
            <?php endforeach; ?>
            <select name="lang" class="bc-lang-select" onchange="this.form.submit()" aria-label="Choose language">
              <option value="en" <?= ($activeLang ?? 'en') === 'en' ? 'selected' : '' ?>>EN</option>
              <option value="hi" <?= ($activeLang ?? 'en') === 'hi' ? 'selected' : '' ?>>हिन्दी</option>
              <option value="gu" <?= ($activeLang ?? 'en') === 'gu' ? 'selected' : '' ?>>ગુજરાતી</option>
            </select>
          </form>
        </div>
      </div>
    </div>

    <div class="bc-footer-bottom">
      <span>© <?= date('Y') ?> <?= SITE_NAME ?> Bakery. All rights reserved.</span>
      <div class="d-flex flex-wrap align-items-center gap-3">
        <button type="button" class="bc-motion-btn" data-bc-motion-toggle>
          <i class="fas fa-sparkles"></i>
          <span data-bc-motion-label>Motion: Full</span>
        </button>
        <span>Prices in INR (₹) · Timezone IST (Asia/Kolkata)</span>
      </div>
    </div>
  </div>
</footer>

<!-- Global Bottom Crimson/Yellow Ticker -->
<div class="bc-bottom-ticker" aria-label="Store announcements">
  <div class="bc-ticker-track">
    <?php for ($rep = 0; $rep < 2; $rep++): ?>
      <div class="bc-ticker-group" <?= $rep === 1 ? 'aria-hidden="true"' : '' ?>>
        <?php foreach ($tickerItems as $ti): ?>
          <span><?= sanitize($ti) ?></span><i class="bc-ticker-star">✦</i>
        <?php endforeach; ?>
      </div>
    <?php endfor; ?>
  </div>
</div>

<!-- Mobile App Bottom Navigation -->
<nav class="bc-mobile-dock" aria-label="Mobile quick navigation">
  <a href="index.php" class="bc-dock-link <?= $activePage === 'index' ? 'is-active' : '' ?>">
    <i class="fas fa-house"></i><span><?= sanitize(__t('Home')) ?></span>
  </a>
  <a href="products.php" class="bc-dock-link <?= $activePage === 'products' ? 'is-active' : '' ?>">
    <i class="fas fa-cookie-bite"></i><span><?= sanitize(__t('Cookies')) ?></span>
  </a>
  <a href="index.php#build-box" class="bc-dock-link">
    <i class="fas fa-box-open"></i><span>Box</span>
  </a>
  <button type="button" onclick="bcOpenMiniCart()" class="bc-dock-link border-0 bg-transparent <?= $activePage === 'cart' ? 'is-active' : '' ?>">
    <i class="fas fa-bag-shopping"></i>
    <span><?= sanitize(__t('Bag')) ?> (<span class="cart-count-badge"><?= $footerCart ?></span>)</span>
  </button>
  <a href="<?= is_logged_in() ? 'account.php' : 'login.php' ?>" class="bc-dock-link <?= in_array($activePage, ['account', 'profile', 'orders'], true) ? 'is-active' : '' ?>">
    <i class="far fa-user"></i><span><?= sanitize(__t('Account')) ?></span>
  </a>
</nav>

<!-- Drawer Backdrop -->
<div id="bcDrawerBackdrop" class="bc-drawer-backdrop"></div>

<!-- Mobile Menu Drawer -->
<aside id="bcMobileDrawer" class="bc-drawer is-left" aria-label="Mobile menu">
  <div class="bc-drawer-head">
    <h3>Menu</h3>
    <button type="button" class="bc-close-x" data-close-drawer aria-label="Close menu">×</button>
  </div>
  <div class="bc-drawer-body d-flex flex-column gap-2">
    <a href="index.php" class="bc-pop-link"><i class="fas fa-house"></i> Home</a>
    <a href="products.php" class="bc-pop-link"><i class="fas fa-cookie-bite"></i> Shop All Cookies</a>
    <a href="index.php#build-box" class="bc-pop-link"><i class="fas fa-box-open"></i> Build Your Box</a>
    <a href="index.php#cookie-book" class="bc-pop-link"><i class="fas fa-book-open"></i> The Cookie Book</a>
    <a href="products.php?best_seller=1" class="bc-pop-link"><i class="fas fa-fire"></i> Bestsellers</a>
    <a href="account.php?tab=offers" class="bc-pop-link"><i class="fas fa-ticket"></i> Coupons &amp; Offers</a>
    <a href="about-us.php" class="bc-pop-link"><i class="fas fa-bread-slice"></i> Our Bakery Story</a>
    <a href="contact.php" class="bc-pop-link"><i class="fas fa-envelope"></i> Contact &amp; Bulk Orders</a>
    <button type="button" id="bcDrawerThemeBtn" class="bc-pop-link border-0 bg-transparent text-start w-100"><i class="fas fa-moon"></i> Toggle Dark / Light Mode</button>
    <hr>
    <div class="small fw-bold text-muted px-2">CATEGORIES</div>
    <?php foreach ($megaCats ?? [] as $mc): ?>
      <a href="products.php?category=<?= urlencode($mc['slug']) ?>" class="bc-pop-link"><?= sanitize($mc['name']) ?> (<?= (int)$mc['product_count'] ?>)</a>
    <?php endforeach; ?>
  </div>
</aside>

<!-- Slide-Out Receipt Mini Cart Drawer -->
<aside id="bcMiniCartDrawer" class="bc-drawer" aria-label="Shopping Bag">
  <div class="bc-drawer-head bc-drawer-head-crimson">
    <div>
      <small style="color:var(--bc-yellow);letter-spacing:0.12em;font-weight:700;text-transform:uppercase;">LIVE ORDER TICKET</small>
      <h3 class="m-0 text-white">Your Cookie Bag</h3>
    </div>
    <button type="button" class="bc-close-x" data-close-drawer aria-label="Close bag">×</button>
  </div>
  <div id="bcMiniCartBody" class="bc-drawer-body"></div>
  <div id="bcMiniCartFoot" class="bc-drawer-foot"></div>
</aside>

<!-- PIN Code Modal -->
<dialog id="bcPinModal" class="bc-modal" style="width:min(440px,92vw);">
  <div class="bc-modal-head">
    <h4 class="m-0">Check Delivery PIN Code</h4>
    <button type="button" class="bc-close-x" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
  </div>
  <div class="bc-modal-body">
    <p class="small text-muted">Enter your 6-digit Indian PIN code to view estimated fresh delivery date &amp; express availability.</p>
    <form id="bcPinForm" class="d-flex gap-2 mb-3">
      <input type="text" id="bcHeaderPinInput" class="form-control" maxlength="6" pattern="[1-9][0-9]{5}" placeholder="e.g. 394190" required value="<?= sanitize($_SESSION['delivery_pincode']['pincode'] ?? '') ?>">
      <button type="submit" class="bc-btn bc-btn-primary">Check</button>
    </form>
    <div id="bcHeaderPinResult"></div>
  </div>
</dialog>

<!-- Quick View Modal -->
<dialog id="bcQuickViewModal" class="bc-modal">
  <div class="bc-modal-head">
    <h4 class="m-0">Cookie Details</h4>
    <button type="button" class="bc-close-x" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
  </div>
  <div id="bcQuickViewBody" class="bc-modal-body"></div>
</dialog>

<!-- Compare Modal & Bar -->
<dialog id="bcCompareModal" class="bc-modal">
  <div class="bc-modal-head">
    <h4 class="m-0">Compare Cookies</h4>
    <button type="button" class="bc-close-x" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
  </div>
  <div id="bcCompareBody" class="bc-modal-body"></div>
</dialog>

<div id="bcCompareBar" class="bc-compare-bar no-print">
  <i class="fas fa-scale-balanced text-warning"></i>
  <span class="bc-compare-count small fw-semibold"></span>
  <button type="button" class="bc-btn bc-btn-gold bc-btn-sm" onclick="bcOpenCompareModal()">Compare Now</button>
  <button type="button" class="btn btn-link btn-sm text-white p-0" onclick="bcClearCompare()" title="Clear"><i class="fas fa-times"></i></button>
</div>

<div id="toast-container" aria-live="polite"></div>
<button type="button" id="bcBackToTop" class="bc-backtop" aria-label="Back to top"><i class="fas fa-arrow-up"></i></button>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js" defer></script>
<script src="assets/js/buttercrunch.js?v=6.0"></script>
<script src="assets/js/bc-motion.js?v=1.0" defer></script>
<script src="assets/js/bc-cursor.js?v=1.0" defer></script>
<script src="assets/js/bc-particles.js?v=1.0" defer></script>
<script src="assets/js/bc-interactions.js?v=1.0" defer></script>
<?php if ($activePage === 'index'): ?>
<script src="assets/js/buttercrunch-stage.js?v=6.1" defer></script>
<?php endif; ?>
</body>
</html>

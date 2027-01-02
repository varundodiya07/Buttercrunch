<?php
require_once __DIR__ . '/store.php';
$cart_details = bc_cart_details();
$shopPage = basename($_SERVER['SCRIPT_NAME'], '.php');
$isAuth = is_logged_in();
$uid = (int)($_SESSION['user_id'] ?? 0);

$megaCats = [];
try {
    $megaCats = bcq("SELECT c.*, COUNT(p.id) AS product_count
                     FROM categories c
                     LEFT JOIN products p ON p.category_id = c.id
                     GROUP BY c.id
                     ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$wishCount = 0;
$unreadNotifs = 0;
$notifsList = [];
$headerUser = null;
$headerTier = null;

if ($isAuth && $uid > 0) {
    try {
        $wishCount = (int)bcq("SELECT COUNT(*) FROM wishlist WHERE user_id = ?", [$uid])->fetchColumn();
        $unreadNotifs = (int)bcq("SELECT COUNT(*) FROM bc_notifications WHERE user_id = ? AND is_read = 0", [$uid])->fetchColumn();
        $notifsList = bcq("SELECT * FROM bc_notifications WHERE user_id = ? ORDER BY id DESC LIMIT 6", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $headerUser = bcq("SELECT id, name, email, avatar FROM users WHERE id = ? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
        $headerTier = bc_user_loyalty($uid);
    } catch (Throwable $e) {}
}

$activePin = $_SESSION['delivery_pincode'] ?? null;
$activeLang = bc_lang();
$pageTitle = $pageTitle ?? (ucwords(str_replace('-', ' ', $shopPage === 'index' ? 'Artisan Butter Biscuits & Cookies' : $shopPage)) . ' · ' . SITE_NAME);
$pageDescription = $pageDescription ?? 'ButterCrunch Artisan Bakery — Handcrafted butter biscuits, loaded cookies, and luxury gift boxes baked fresh daily.';
?>
<!doctype html>
<html lang="<?= sanitize($activeLang) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= sanitize($pageTitle) ?></title>
  <meta name="description" content="<?= sanitize($pageDescription) ?>">
  <meta name="theme-color" content="#482013">
  <meta name="csrf-token" content="<?= get_csrf_token() ?>">
  <link rel="manifest" href="manifest.webmanifest">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
  <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,400..700;1,9..144,400..600&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="assets/css/buttercrunch.css?v=7.0">
  <link rel="stylesheet" href="assets/css/bc-motion.css?v=4.0">
  <?php if (!empty($extraHeadHtml)) echo $extraHeadHtml; ?>
</head>
<body class="shop <?= $shopPage === 'index' ? 'is-home' : 'is-inner' ?>">
<script>try{var _m=localStorage.getItem('shopMode');if(_m==='dark'||(_m===null&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)){document.body.classList.add('bc-dark','cocoa');}}catch(e){}</script>
<a href="#bcMainContent" class="bc-skip-link">Skip to main content</a>

<!-- Floating Warm Ivory Navigation -->
<header class="bc-header">
  <div class="bc-wrap bc-header-shell">
    <div class="bc-float-nav">
      <button type="button" class="bc-burger" id="bcBurgerBtn" aria-label="Open menu">
        <i class="fas fa-bars"></i>
      </button>

      <a href="index.php" class="bc-logo">
        <span class="bc-logo-mark" aria-hidden="true"></span>
        <span class="bc-logo-text">BUTTERCRUNCH</span>
      </a>

      <!-- Center Capsule Links -->
      <nav class="bc-nav" aria-label="Primary navigation">
        <a href="index.php" class="bc-nav-link <?= $shopPage === 'index' ? 'is-active' : '' ?>"><?= sanitize(__t('Home')) ?></a>
        <div class="bc-mega-wrap">
          <a href="products.php" class="bc-nav-link <?= $shopPage === 'products' ? 'is-active' : '' ?>">
            <?= sanitize(__t('Cookies')) ?> <i class="fas fa-chevron-down ms-1" style="font-size:9px;"></i>
          </a>
          <div class="bc-mega-menu" role="region" aria-label="Cookie categories">
            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
              <strong class="bc-serif fs-5">Explore Fresh Batches</strong>
              <a href="products.php" class="small fw-bold" style="color:var(--bc-crimson);"><?= sanitize(__t('Shop All')) ?> →</a>
            </div>
            <div class="bc-mega-grid">
              <?php foreach ($megaCats as $mc): ?>
                <a href="products.php?category=<?= urlencode($mc['slug']) ?>" class="bc-mega-item">
                  <img src="<?= bc_image_url($mc['image']) ?>" alt="<?= sanitize($mc['name']) ?>">
                  <div>
                    <strong><?= sanitize($mc['name']) ?></strong>
                    <span><?= (int)$mc['product_count'] ?> <?= (int)$mc['product_count'] === 1 ? 'variety' : 'varieties' ?></span>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
            <div class="mt-3 pt-2 border-top d-flex flex-wrap gap-2">
              <a href="products.php?best_seller=1" class="bc-sd-chip"><i class="fas fa-fire text-warning me-1"></i>Bestsellers</a>
              <a href="products.php?featured=1" class="bc-sd-chip"><i class="fas fa-crown text-warning me-1"></i>Featured</a>
              <a href="products.php?sale=1" class="bc-sd-chip"><i class="fas fa-tag text-danger me-1"></i>Offers</a>
              <a href="products.php?sugar_free=1" class="bc-sd-chip"><i class="fas fa-leaf text-success me-1"></i>Sugar-Free</a>
            </div>
          </div>
        </div>
        <a href="<?= $shopPage === 'index' ? '#cookie-book' : 'index.php#cookie-book' ?>" class="bc-nav-link">Cookie Book</a>
        <a href="<?= $shopPage === 'index' ? '#fresh-oven' : 'about-us.php' ?>" class="bc-nav-link">Bakery</a>
      </nav>

      <!-- Live Search Trigger / Inline Search -->
      <div class="bc-search-box" id="bcSearchBox">
        <form action="products.php" method="get" class="bc-search-form" role="search">
          <input id="ajax-search" type="search" name="search" value="<?= sanitize($_GET['search'] ?? '') ?>" placeholder="<?= sanitize(__t('Search cookies…')) ?>" aria-label="Search cookies" autocomplete="off">
          <button type="button" class="bc-search-btn bc-voice-btn" id="bcVoiceBtn" aria-label="Voice search" title="Voice search"><i class="fas fa-microphone"></i></button>
          <button type="submit" class="bc-search-btn bc-search-submit" aria-label="Submit search"><i class="fas fa-magnifying-glass"></i></button>
        </form>
        <div id="search-results" class="bc-search-dropdown" role="listbox"></div>
      </div>

      <!-- Right Action Controls -->
      <div class="bc-header-actions">
        <button type="button" class="bc-action-btn d-md-none" id="bcMobileSearchBtn" aria-label="Toggle search" aria-expanded="false" aria-controls="bcSearchBox" title="Search">
          <i class="fas fa-magnifying-glass"></i>
        </button>

        <button type="button" class="bc-pin-pill d-none d-xl-inline-flex" id="bcPinOpenBtn" aria-label="Select delivery PIN code" title="Delivery PIN">
          <i class="fas fa-location-dot"></i>
          <strong id="bcHeaderPinLabel"><?= $activePin ? sanitize($activePin['pincode']) : 'PIN' ?></strong>
        </button>

        <a href="<?= $shopPage === 'index' ? '#build-box' : 'index.php#build-box' ?>" class="bc-nav-cta-outline d-none d-lg-inline-flex">BUILD A BOX</a>

        <button type="button" class="bc-action-btn d-none d-sm-inline-flex" id="bcThemeBtn" aria-label="Toggle light or dark mode" aria-pressed="false" title="Theme">
          <i class="fas fa-moon"></i>
        </button>

        <a href="<?= $isAuth ? 'account.php?tab=wishlist' : 'login.php' ?>" class="bc-action-btn d-none d-sm-inline-flex" aria-label="Wishlist" title="<?= sanitize(__t('Wishlist')) ?>">
          <i class="far fa-heart"></i>
          <span class="bc-count-pill bc-wish-count"><?= $wishCount ?></span>
        </a>

        <?php if ($isAuth): ?>
          <div class="bc-pop-wrap d-none d-md-block">
            <button type="button" class="bc-action-btn" id="bcNotifToggle" data-pop-toggle aria-label="Notifications">
              <i class="far fa-bell"></i>
              <?php if ($unreadNotifs > 0): ?><span class="bc-count-pill"><?= $unreadNotifs ?></span><?php endif; ?>
            </button>
            <div class="bc-pop-menu" aria-label="Notifications">
              <div class="bc-pop-head">
                <span>Notifications</span>
                <a href="account.php?tab=notifications" class="small" style="color:var(--bc-crimson);">See all</a>
              </div>
              <?php if (!$notifsList): ?>
                <p class="small text-muted p-3 m-0 text-center">No notifications yet.</p>
              <?php else: foreach ($notifsList as $n): ?>
                <a href="<?= sanitize($n['link'] ?: 'account.php') ?>" class="bc-notif-item <?= !$n['is_read'] ? 'is-unread' : '' ?>">
                  <strong class="d-block"><?= sanitize($n['title']) ?></strong>
                  <span class="text-muted"><?= sanitize($n['body']) ?></span>
                </a>
              <?php endforeach; endif; ?>
            </div>
          </div>

          <div class="bc-pop-wrap">
            <button type="button" class="bc-action-btn bc-user-pill" data-pop-toggle aria-label="Account menu">
              <img src="<?= bc_image_url($headerUser['avatar'] ?? '', 'assets/placeholder.svg') ?>" alt="">
              <span class="d-none d-xxl-inline small fw-bold"><?= sanitize(explode(' ', trim($headerUser['name'] ?? 'Account'))[0]) ?></span>
              <i class="fas fa-chevron-down" style="font-size:9px;"></i>
            </button>
            <div class="bc-pop-menu">
              <div class="bc-pop-head">
                <div>
                  <div class="fw-bold"><?= sanitize($headerUser['name'] ?? '') ?></div>
                  <small class="text-muted"><?= sanitize($headerTier['tier']['name'] ?? 'Bronze') ?> Member · <?= (int)($headerTier['points'] ?? 0) ?> pts</small>
                </div>
              </div>
              <a href="account.php" class="bc-pop-link"><i class="fas fa-gauge"></i> My Dashboard</a>
              <a href="orders.php" class="bc-pop-link"><i class="fas fa-box-open"></i> My Orders</a>
              <a href="account.php?tab=wishlist" class="bc-pop-link"><i class="far fa-heart"></i> Wishlist (<?= $wishCount ?>)</a>
              <a href="account.php?tab=addresses" class="bc-pop-link"><i class="fas fa-location-dot"></i> Saved Addresses</a>
              <a href="account.php?tab=rewards" class="bc-pop-link"><i class="fas fa-award"></i> Loyalty &amp; Rewards</a>
              <a href="account.php?tab=support" class="bc-pop-link"><i class="fas fa-headset"></i> Support Centre</a>
              <a href="profile.php" class="bc-pop-link"><i class="fas fa-user-gear"></i> Profile &amp; Security</a>
              <hr class="my-1">
              <a href="logout.php" class="bc-pop-link text-danger"><i class="fas fa-right-from-bracket"></i> Sign Out</a>
            </div>
          </div>
        <?php else: ?>
          <a href="login.php" class="bc-action-btn" aria-label="Sign In" title="Sign In"><i class="far fa-user"></i></a>
        <?php endif; ?>

        <!-- Primary Bag Pill CTA -->
        <button type="button" class="bc-nav-cta-yellow" onclick="bcOpenMiniCart()" aria-label="Open shopping bag">
          <i class="fas fa-bag-shopping" aria-hidden="true"></i>
          <span class="bc-cart-label">Bag</span>
          <span class="bc-bag-count cart-count-badge"><?= (int)$cart_details['total_count'] ?></span>
        </button>
      </div>
    </div>
  </div>
</header>

<?php if (isset($_SESSION['shop_notice'])): ?>
  <div class="bc-wrap mt-3">
    <div class="alert alert-warning alert-dismissible fade show rounded-4 border-0 shadow-sm mb-0" role="alert">
      <i class="fas fa-circle-info me-2"></i><?= sanitize($_SESSION['shop_notice']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  </div>
<?php unset($_SESSION['shop_notice']); endif; ?>

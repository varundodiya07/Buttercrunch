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
$pageTitle = $pageTitle ?? (ucwords(str_replace('-', ' ', $shopPage === 'index' ? 'Artisan Butter Biscuits & Bakery' : $shopPage)) . ' · ' . SITE_NAME);
$pageDescription = $pageDescription ?? 'ButterCrunch Artisan Bakery — Handcrafted butter biscuits, chocolate cookies, and luxury gift hampers baked fresh in small batches across India.';
?>
<!doctype html>
<html lang="<?= sanitize($activeLang) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= sanitize($pageTitle) ?></title>
  <meta name="description" content="<?= sanitize($pageDescription) ?>">
  <meta name="theme-color" content="#321B14">
  <meta name="csrf-token" content="<?= get_csrf_token() ?>">
  <link rel="manifest" href="manifest.webmanifest">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="assets/css/buttercrunch.css?v=4.3">
  <?php if (!empty($extraHeadHtml)) echo $extraHeadHtml; ?>
</head>
<body class="shop">

<!-- Announcement Bar -->
<div class="bc-announce">
  <div class="bc-wrap bc-announce-inner">
    <div class="bc-announce-msg">
      <i class="fas fa-truck-fast"></i>
      <span><?php $announcement=bc_setting("announcement_text",""); if(str_starts_with($announcement,"Free fresh delivery across India on orders")) $announcement="Free standard delivery from ₹".bc_setting("free_delivery_threshold",499)." · Check availability with your PIN"; echo sanitize($announcement); ?></span>
    </div>
    <div class="bc-announce-utils">
      <form method="get" class="m-0 d-inline-flex align-items-center gap-1" aria-label="Language selector">
        <?php foreach ($_GET as $gk => $gv): if ($gk === 'lang' || is_array($gv)) continue; ?>
          <input type="hidden" name="<?= sanitize($gk) ?>" value="<?= sanitize($gv) ?>">
        <?php endforeach; ?>
        <select name="lang" class="bc-lang-select" onchange="this.form.submit()" aria-label="Choose language">
          <option value="en" <?= $activeLang === 'en' ? 'selected' : '' ?>>EN</option>
          <option value="hi" <?= $activeLang === 'hi' ? 'selected' : '' ?>>हिन्दी</option>
          <option value="gu" <?= $activeLang === 'gu' ? 'selected' : '' ?>>ગુજરાતી</option>
        </select>
      </form>
    </div>
  </div>
</div>

<!-- Sticky Glass Navigation Header -->
<header class="bc-header">
  <div class="bc-wrap bc-header-row">
    <button type="button" class="bc-burger" id="bcBurgerBtn" aria-label="Open menu">
      <i class="fas fa-bars"></i>
    </button>

    <a href="index.php" class="bc-logo">
      <span class="bc-logo-mark" aria-hidden="true"></span>
      <span>ButterCrunch</span>
    </a>

    <!-- Delivery PIN Code Selector -->
    <button type="button" class="bc-pin-pill" id="bcPinOpenBtn" aria-label="Select delivery PIN code">
      <i class="fas fa-location-dot"></i>
      <span>
        <small><?= sanitize(__t('Deliver to')) ?></small>
        <strong id="bcHeaderPinLabel"><?= $activePin ? sanitize($activePin['pincode'] . ' · ' . ($activePin['city'] ?: 'India')) : 'Select PIN' ?></strong>
      </span>
    </button>

    <!-- Desktop Navigation + Mega Menu -->
    <nav class="bc-nav" aria-label="Primary navigation">
      <div class="bc-mega-wrap">
        <a href="products.php" class="bc-nav-link <?= $shopPage === 'products' ? 'is-active' : '' ?>">
          <?= sanitize(__t('Categories')) ?> <i class="fas fa-chevron-down ms-1" style="font-size:10px;"></i>
        </a>
        <div class="bc-mega-menu" role="region" aria-label="Product categories">
          <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
            <strong class="bc-serif fs-5">Explore Our Fresh Batches</strong>
            <a href="products.php" class="small fw-bold" style="color:var(--bc-caramel);"><?= sanitize(__t('Shop All')) ?> →</a>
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

      <a href="products.php" class="bc-nav-link"><?= sanitize(__t('Shop All')) ?></a>
      <a href="products.php?best_seller=1" class="bc-nav-link"><?= sanitize(__t('Bestsellers')) ?></a>
      <a href="account.php?tab=offers" class="bc-nav-link"><?= sanitize(__t('Offers')) ?></a>
      <a href="about-us.php" class="bc-nav-link <?= $shopPage === 'about-us' ? 'is-active' : '' ?>"><?= sanitize(__t('Our Story')) ?></a>
    </nav>

    <!-- Live Search Bar -->
    <div class="bc-search-box">
      <form action="products.php" method="get" class="bc-search-form" role="search">
        <input id="ajax-search" type="search" name="search" value="<?= sanitize($_GET['search'] ?? '') ?>" placeholder="<?= sanitize(__t('Search cookies, flavours, ingredients…')) ?>" aria-label="Search cookies" autocomplete="off">
        <button type="button" class="bc-search-btn bc-voice-btn" id="bcVoiceBtn" aria-label="Voice search" title="Voice search"><i class="fas fa-microphone"></i></button>
        <button type="submit" class="bc-search-btn bc-search-submit" aria-label="Submit search"><i class="fas fa-magnifying-glass"></i></button>
      </form>
      <div id="search-results" class="bc-search-dropdown" role="listbox"></div>
    </div>

    <!-- Right Header Controls -->
    <div class="bc-header-actions">
      <button type="button" class="bc-action-btn" id="bcThemeBtn" aria-label="Toggle light or dark mode" aria-pressed="false">
        <i class="fas fa-moon"></i>
      </button>

      <a href="<?= $isAuth ? 'account.php?tab=wishlist' : 'login.php' ?>" class="bc-action-btn d-none d-sm-inline-flex" aria-label="Wishlist" title="<?= sanitize(__t('Wishlist')) ?>">
        <i class="far fa-heart"></i>
        <span class="bc-count-pill bc-wish-count"><?= $wishCount ?></span>
      </a>

      <?php if ($isAuth): ?>
        <!-- Notifications -->
        <div class="bc-pop-wrap d-none d-md-block">
          <button type="button" class="bc-action-btn" id="bcNotifToggle" data-pop-toggle aria-label="Notifications">
            <i class="far fa-bell"></i>
            <?php if ($unreadNotifs > 0): ?><span class="bc-count-pill"><?= $unreadNotifs ?></span><?php endif; ?>
          </button>
          <div class="bc-pop-menu" aria-label="Notifications">
            <div class="bc-pop-head">
              <span>Notifications</span>
              <a href="account.php?tab=notifications" class="small" style="color:var(--bc-caramel);">See all</a>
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

        <!-- Customer Profile Dropdown -->
        <div class="bc-pop-wrap">
          <button type="button" class="bc-action-btn" data-pop-toggle aria-label="Account menu" style="width:auto;padding:0 10px;border-radius:999px;gap:7px;">
            <img src="<?= bc_image_url($headerUser['avatar'] ?? '', 'assets/placeholder.svg') ?>" alt="" style="width:26px;height:26px;border-radius:50%;object-fit:cover;">
            <span class="d-none d-lg-inline small fw-bold"><?= sanitize(explode(' ', trim($headerUser['name'] ?? 'Account'))[0]) ?></span>
            <i class="fas fa-chevron-down" style="font-size:10px;"></i>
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
        <a href="login.php" class="bc-btn bc-btn-outline bc-btn-sm d-none d-sm-inline-flex"><?= sanitize(__t('Sign In')) ?></a>
      <?php endif; ?>

      <!-- Mini Cart Trigger -->
      <button type="button" class="bc-cart-btn" onclick="bcOpenMiniCart()" aria-label="Open shopping bag">
        <i class="fas fa-bag-shopping"></i>
        <span class="bc-cart-label"><?= sanitize(__t('Bag')) ?></span>
        <span class="bc-bag-count cart-count-badge"><?= (int)$cart_details['total_count'] ?></span>
      </button>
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

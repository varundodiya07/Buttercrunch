<?php
$pageTitle = 'ButterCrunch · Artisan Butter Biscuits & Luxury Cookies';
$pageDescription = 'Handcrafted small-batch butter biscuits, Belgian chocolate chip cookies, and gourmet gift hampers delivered fresh across India.';
require __DIR__ . '/includes/header.php';

$wishIds = [];
if (is_logged_in()) {
    $wishIds = array_map('intval', bcq('SELECT product_id FROM wishlist WHERE user_id=?', [$_SESSION['user_id']])->fetchAll(PDO::FETCH_COLUMN));
}

$baseSelect = "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
    (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
    (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
    FROM products p LEFT JOIN categories c ON c.id=p.category_id";

// 1. Banners
$banners = bcq("SELECT * FROM bc_banners WHERE is_active=1 ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

// 2. Categories with real product counts (reused from header mega menu)
$categories = array_values(array_filter($megaCats ?? [], fn($c) => (int)($c['product_count'] ?? 0) > 0));
usort($categories, function ($a, $b) {
    $cmp = (int)$b['product_count'] <=> (int)$a['product_count'];
    return $cmp !== 0 ? $cmp : strcmp((string)$a['name'], (string)$b['name']);
});
foreach ($categories as &$catRef) {
    $catRef['prod_count'] = (int)$catRef['product_count'];
}
unset($catRef);

// 3 & 4. Flavour discovery + budget tiers derived strictly from real products in one query
$flavourMap = [
    'Chocolate' => ['label' => 'Belgian Chocolate', 'icon' => 'fa-cookie-bite', 'kw' => 'chocolate'],
    'Butter'    => ['label' => 'Pure Butter',       'icon' => 'fa-bread-slice', 'kw' => 'butter'],
    'Coconut'   => ['label' => 'Toasted Coconut',   'icon' => 'fa-sun',         'kw' => 'coconut'],
    'Oats'      => ['label' => 'Wholesome Oats',    'icon' => 'fa-wheat-awn',   'kw' => 'oat'],
    'Dry Fruit' => ['label' => 'Roasted Nuts',      'icon' => 'fa-seedling',    'kw' => 'almond'],
    'Golden'    => ['label' => 'Classic Golden',    'icon' => 'fa-crown',       'kw' => 'golden'],
];
$tierDefs = [
    ['label' => 'Under ₹400',     'sub' => 'Everyday tea-time treats', 'min' => 0,      'max' => 399.99],
    ['label' => '₹400 – ₹650',    'sub' => 'Signature tin favourites', 'min' => 400,    'max' => 650],
    ['label' => 'Above ₹650',     'sub' => 'Grand & gourmet editions', 'min' => 650.01, 'max' => 999999],
];
$aggRow = bcq("SELECT
    SUM(CASE WHEN p.flavour LIKE '%chocolate%' OR p.name LIKE '%chocolate%' OR c.name LIKE '%chocolate%' THEN 1 ELSE 0 END) AS f_chocolate,
    SUM(CASE WHEN p.flavour LIKE '%butter%' OR p.name LIKE '%butter%' OR c.name LIKE '%butter%' THEN 1 ELSE 0 END) AS f_butter,
    SUM(CASE WHEN p.flavour LIKE '%coconut%' OR p.name LIKE '%coconut%' OR c.name LIKE '%coconut%' THEN 1 ELSE 0 END) AS f_coconut,
    SUM(CASE WHEN p.flavour LIKE '%oat%' OR p.name LIKE '%oat%' OR c.name LIKE '%oat%' THEN 1 ELSE 0 END) AS f_oat,
    SUM(CASE WHEN p.flavour LIKE '%almond%' OR p.name LIKE '%almond%' OR c.name LIKE '%almond%' THEN 1 ELSE 0 END) AS f_almond,
    SUM(CASE WHEN p.flavour LIKE '%golden%' OR p.name LIKE '%golden%' OR c.name LIKE '%golden%' THEN 1 ELSE 0 END) AS f_golden,
    SUM(CASE WHEN COALESCE(NULLIF(p.discount_price,0),p.price) BETWEEN 0 AND 399.99 THEN 1 ELSE 0 END) AS t_0,
    SUM(CASE WHEN COALESCE(NULLIF(p.discount_price,0),p.price) BETWEEN 400 AND 650 THEN 1 ELSE 0 END) AS t_1,
    SUM(CASE WHEN COALESCE(NULLIF(p.discount_price,0),p.price) BETWEEN 650.01 AND 999999 THEN 1 ELSE 0 END) AS t_2
    FROM products p LEFT JOIN categories c ON c.id=p.category_id")->fetch(PDO::FETCH_ASSOC) ?: [];

$availableFlavours = [];
foreach ($flavourMap as $meta) {
    $cnt = (int)($aggRow['f_' . $meta['kw']] ?? 0);
    if ($cnt > 0) {
        $meta['count'] = $cnt;
        $meta['key'] = $meta['kw'];
        $availableFlavours[] = $meta;
    }
}

$budgetTiers = [];
foreach ($tierDefs as $idx => $td) {
    $cnt = (int)($aggRow['t_' . $idx] ?? 0);
    if ($cnt > 0) {
        $td['count'] = $cnt;
        $budgetTiers[] = $td;
    }
}

// 5. Real product collections
$bestsellers = bcq("$baseSelect WHERE p.best_seller=1 ORDER BY (p.stock>0) DESC, p.id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$trending = bcq("$baseSelect ORDER BY (p.views_count + COALESCE((SELECT SUM(quantity) FROM order_items WHERE product_id=p.id),0)*3) DESC, p.id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$newArrivals = bcq("$baseSelect ORDER BY p.id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$featured = bcq("$baseSelect WHERE p.featured=1 ORDER BY (p.stock>0) DESC, p.id DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$discounted = bcq("$baseSelect WHERE p.discount_price>0 AND p.discount_price<p.price ORDER BY (p.price-p.discount_price)/p.price DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$combos = bcq("$baseSelect WHERE p.is_combo=1 ORDER BY p.id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
$familyPacks = bcq("$baseSelect WHERE p.is_family_pack=1 ORDER BY p.id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
$giftHampers = bcq("$baseSelect WHERE p.is_gift_hamper=1 ORDER BY p.id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
$sugarFree = bcq("$baseSelect WHERE p.is_sugar_free=1 ORDER BY p.id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
$activeCoupons = bcq("SELECT * FROM coupons WHERE status='active' AND expiry_date>=CURRENT_DATE ORDER BY discount_percentage DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
$recentlyViewed = bc_get_recent_products(4);

// Personalized recommendations from user's real order/wishlist category affinity
$recommended = [];
if (is_logged_in()) {
    $affCats = bcq("SELECT DISTINCT p.category_id FROM orders o
                    JOIN order_items oi ON oi.order_id=o.id
                    JOIN products p ON p.id=oi.product_id
                    WHERE o.user_id=?
                    UNION
                    SELECT DISTINCT p.category_id FROM wishlist w
                    JOIN products p ON p.id=w.product_id
                    WHERE w.user_id=?", [$uid, $uid])->fetchAll(PDO::FETCH_COLUMN);
    if ($affCats) {
        $ph = implode(',', array_fill(0, count($affCats), '?'));
        $recommended = bcq("$baseSelect WHERE p.category_id IN ($ph) AND p.stock>0 ORDER BY p.best_seller DESC, p.id DESC LIMIT 4", $affCats)->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Real approved reviews
$homeReviews = bcq("SELECT r.*, u.name AS customer_name, p.name AS product_name, p.id AS pid
                    FROM reviews r
                    JOIN users u ON u.id=r.user_id
                    JOIN products p ON p.id=r.product_id
                    WHERE r.status='approved'
                    ORDER BY r.helpful_count DESC, r.id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);

// Flash sale config
$flashEnabled = (bool)(int)bc_setting('flash_sale_enabled', 0);
$flashEnd = trim((string)bc_setting('flash_sale_end', ''));
$flashActive = $flashEnabled && $flashEnd !== '' && strtotime($flashEnd) > time();
?>

<main>
  <!-- 1. FULL-WIDTH CINEMATIC HERO SLIDER -->
  <?php if (bc_section_visible('hero') && $banners): ?>
  <section class="bc-hero-section">
    <div class="bc-wrap">
      <div class="bc-hero-slider" role="region" aria-label="Bakery highlights" aria-roledescription="carousel">
        <div class="bc-hero-track">
          <?php foreach ($banners as $bi => $b): ?>
            <div class="bc-hero-slide <?= ($b['theme'] ?? 'warm') === 'dark' ? 'theme-dark' : '' ?>">
              <div class="bc-hero-copy">
                <?php if (!empty($b['badge_text'])): ?>
                  <span class="bc-hero-badge"><i class="fas fa-wheat-awn"></i> <?= sanitize($b['badge_text']) ?></span>
                <?php endif; ?>
                <h1><?= sanitize($b['title']) ?></h1>
                <?php if (!empty($b['subtitle'])): ?>
                  <p><?= sanitize($b['subtitle']) ?></p>
                <?php endif; ?>
                <div class="bc-hero-ctas">
                  <a href="<?= sanitize($b['cta_link'] ?: 'products.php') ?>" class="bc-btn bc-btn-gold">
                    <?= sanitize($b['cta_text'] ?: __t('Shop Now')) ?> <i class="fas fa-arrow-right"></i>
                  </a>
                  <?php if (!empty($b['secondary_cta_text'])): ?>
                    <a href="<?= sanitize($b['secondary_cta_link'] ?: 'products.php?featured=1') ?>" class="bc-btn bc-btn-outline">
                      <?= sanitize($b['secondary_cta_text']) ?>
                    </a>
                  <?php endif; ?>
                </div>
              </div>
              <div class="bc-hero-media">
                <?php if (bc_is_video_file($b['image'])): ?>
                  <video class="bc-hero-video" src="<?= bc_image_url($b['image']) ?>" <?= $bi === 0 ? 'autoplay' : '' ?> muted loop playsinline preload="metadata" aria-label="<?= sanitize($b['title']) ?>"></video>
                <?php else: ?>
                  <img <?= $bi === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?> decoding="async" src="<?= bc_image_url($b['image']) ?>" alt="<?= sanitize($b['title']) ?>">
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if (count($banners) > 1): ?>
          <button type="button" class="bc-hero-arrow is-prev" aria-label="Previous slide"><i class="fas fa-chevron-left"></i></button>
          <button type="button" class="bc-hero-arrow is-next" aria-label="Next slide"><i class="fas fa-chevron-right"></i></button>
          <div class="bc-hero-controls">
            <button type="button" class="bc-hero-toggle" aria-label="Pause slideshow" hidden><span aria-hidden="true">Ⅱ</span></button>
            <?php foreach ($banners as $idx => $b): ?>
              <button type="button" class="bc-hero-dot <?= $idx === 0 ? 'is-active' : '' ?>" aria-label="Slide <?= $idx + 1 ?>"></button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- REAL FLASH SALE COUNTDOWN (Only when enabled & future end time configured in Admin) -->
  <?php if ($flashActive): ?>
  <section class="bc-section pb-0">
    <div class="bc-wrap">
      <div class="bc-flash-bar">
        <div>
          <span class="bc-eyebrow text-warning"><i class="fas fa-bolt"></i> LIMITED TIME FLASH OFFER</span>
          <h2 class="text-white mb-1"><?= sanitize(bc_setting('flash_sale_title', 'Golden Oven Flash Offer')) ?></h2>
          <p class="small mb-0" style="color:#DFCBB5;">Grab freshly baked favourites before the countdown ends.</p>
        </div>
        <div class="bc-countdown" data-countdown-end="<?= sanitize($flashEnd) ?>">
          <div class="bc-cd-box"><strong data-cd="d">00</strong><span>Days</span></div>
          <div class="bc-cd-box"><strong data-cd="h">00</strong><span>Hrs</span></div>
          <div class="bc-cd-box"><strong data-cd="m">00</strong><span>Min</span></div>
          <div class="bc-cd-box"><strong data-cd="s">00</strong><span>Sec</span></div>
        </div>
        <a href="products.php?sale=1" class="bc-btn bc-btn-gold">Shop Flash Deals →</a>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 5. SHOP BY CATEGORY -->
  <?php if (bc_section_visible('categories') && $categories): ?>
  <section class="bc-section">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">CURATED COLLECTIONS</span>
          <h2 class="bc-section-title">Shop by Category</h2>
        </div>
        <a href="products.php" class="bc-section-link">Explore all categories <i class="fas fa-arrow-right"></i></a>
      </div>
      <div class="bc-cat-grid">
        <?php foreach ($categories as $c): ?>
          <a href="products.php?category=<?= urlencode($c['slug']) ?>" class="bc-cat-card">
            <img loading="lazy" src="<?= bc_image_url($c['image']) ?>" alt="<?= sanitize($c['name']) ?>">
            <h3><?= sanitize($c['name']) ?></h3>
            <span><?= (int)$c['prod_count'] ?> <?= (int)$c['prod_count'] === 1 ? 'variety' : 'varieties' ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 6 & 7. SHOP BY FLAVOUR & SHOP BY BUDGET -->
  <?php if ((bc_section_visible('flavours') && $availableFlavours) || (bc_section_visible('budget') && $budgetTiers)): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="row g-4">
        <?php if (bc_section_visible('flavours') && $availableFlavours): ?>
        <div class="col-lg-6">
          <div class="bc-panel h-100 mb-0">
            <span class="bc-eyebrow">TASTE PROFILE</span>
            <h3 class="mb-3">Shop by Flavour</h3>
            <div class="bc-pill-rail">
              <?php foreach ($availableFlavours as $fl): ?>
                <a href="products.php?search=<?= urlencode($fl['key']) ?>" class="bc-chip-link">
                  <i class="fas <?= sanitize($fl['icon']) ?> text-warning"></i>
                  <span><?= sanitize($fl['label']) ?></span>
                  <small class="text-muted">(<?= $fl['count'] ?>)</small>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <?php if (bc_section_visible('budget') && $budgetTiers): ?>
        <div class="col-lg-6">
          <div class="bc-panel h-100 mb-0">
            <span class="bc-eyebrow">VALUE PICKS</span>
            <h3 class="mb-3">Shop by Budget</h3>
            <div class="row g-2">
              <?php foreach ($budgetTiers as $bt): ?>
                <div class="col-sm-4">
                  <a href="products.php?min=<?= $bt['min'] ?>&max=<?= $bt['max'] ?>" class="d-block p-3 rounded-4 border h-100" style="background:var(--bc-surface-alt);">
                    <strong class="d-block fs-6"><?= sanitize($bt['label']) ?></strong>
                    <small class="text-muted d-block"><?= sanitize($bt['sub']) ?></small>
                    <span class="small fw-bold mt-1 d-inline-block" style="color:var(--bc-caramel);"><?= $bt['count'] ?> items →</span>
                  </a>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 8. BEST SELLING PRODUCTS -->
  <?php if (bc_section_visible('bestsellers') && $bestsellers): ?>
  <section class="bc-section">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow"><i class="fas fa-fire"></i> CUSTOMER FAVOURITES</span>
          <h2 class="bc-section-title">Best Selling Cookies</h2>
        </div>
        <a href="products.php?best_seller=1" class="bc-section-link">View all bestsellers <i class="fas fa-arrow-right"></i></a>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($bestsellers as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 12. LIMITED TIME OFFERS & COUPONS -->
  <?php if (bc_section_visible('offers') && ($activeCoupons || $discounted)): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <?php if ($activeCoupons): ?>
      <div class="bc-panel" style="background:linear-gradient(135deg,#321B14 0%,#171310 100%);color:#FFF8EB;border-color:#F4B942;">
        <div class="bc-section-head mb-3">
          <div>
            <span class="bc-eyebrow text-warning">ACTIVE BAKERY VOUCHERS</span>
            <h2 class="bc-section-title text-white">Limited Time Offers</h2>
          </div>
          <a href="account.php?tab=offers" class="bc-btn bc-btn-gold bc-btn-sm">All Coupons →</a>
        </div>
        <div class="row g-3">
          <?php foreach ($activeCoupons as $cp): ?>
            <div class="col-md-3 col-sm-6">
              <div class="p-3 rounded-4 h-100" style="background:rgba(255,255,255,0.06);border:1px dashed rgba(244,185,66,0.55);">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="badge bg-warning text-dark font-monospace fs-6"><?= sanitize($cp['code']) ?></span>
                  <button type="button" class="btn btn-link btn-sm text-warning p-0" onclick="navigator.clipboard?.writeText('<?= sanitize($cp['code']) ?>');bcToast('Copied <?= sanitize($cp['code']) ?>!')">Copy</button>
                </div>
                <strong class="d-block fs-5 text-white"><?= (float)$cp['discount_percentage'] ?>% OFF</strong>
                <small style="color:#DFCBB5;">Min. order ₹<?= number_format((float)$cp['min_order_amount'], 0) ?> · Valid till <?= sanitize($cp['expiry_date']) ?></small>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($discounted): ?>
      <div class="bc-section-head mt-4">
        <div>
          <span class="bc-eyebrow">SPECIAL SAVINGS</span>
          <h2 class="bc-section-title">On Sale Today</h2>
        </div>
        <a href="products.php?sale=1" class="bc-section-link">View all offers <i class="fas fa-arrow-right"></i></a>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($discounted as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- 9. TRENDING PRODUCTS -->
  <?php if (bc_section_visible('trending') && $trending): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">POPULAR NOW</span>
          <h2 class="bc-section-title">Trending in the Bakery</h2>
        </div>
        <a href="products.php?sort=popularity" class="bc-section-link">See trending <i class="fas fa-arrow-right"></i></a>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($trending as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 10. NEW ARRIVALS -->
  <?php if (bc_section_visible('new_arrivals') && $newArrivals): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">JUST BAKED</span>
          <h2 class="bc-section-title">New Arrivals</h2>
        </div>
        <a href="products.php?sort=newest" class="bc-section-link">Browse latest <i class="fas fa-arrow-right"></i></a>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($newArrivals as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 11. FEATURED COLLECTION -->
  <?php if (bc_section_visible('featured') && $featured): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">CHEF'S SELECTION</span>
          <h2 class="bc-section-title">Featured Collection</h2>
        </div>
        <a href="products.php?featured=1" class="bc-section-link">Explore featured <i class="fas fa-arrow-right"></i></a>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($featured as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 14, 15, 16, 17: SPECIAL COLLECTIONS (Only displayed when real tagged products exist) -->
  <?php
  $specialBlocks = [
      ['key' => 'combos',       'eyebrow' => 'BUNDLE & SAVE',       'title' => 'Combo Packs',          'link' => 'products.php?combo=1',       'rows' => $combos],
      ['key' => 'family_packs', 'eyebrow' => 'SHARING TINS',        'title' => 'Family Packs',         'link' => 'products.php?family_pack=1', 'rows' => $familyPacks],
      ['key' => 'gift_hampers', 'eyebrow' => 'LUXURY GIFTING',      'title' => 'Premium Gift Hampers', 'link' => 'products.php?gift_hamper=1', 'rows' => $giftHampers],
      ['key' => 'sugar_free',   'eyebrow' => 'GUILT-FREE CRUNCH',   'title' => 'Sugar-Free Collection','link' => 'products.php?sugar_free=1',  'rows' => $sugarFree],
  ];
  foreach ($specialBlocks as $blk):
    if (!bc_section_visible($blk['key']) || empty($blk['rows'])) continue;
  ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow"><?= $blk['eyebrow'] ?></span>
          <h2 class="bc-section-title"><?= $blk['title'] ?></h2>
        </div>
        <a href="<?= $blk['link'] ?>" class="bc-section-link">View all <i class="fas fa-arrow-right"></i></a>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($blk['rows'] as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
    </div>
  </section>
  <?php endforeach; ?>

  <!-- 18. RECENTLY VIEWED PRODUCTS -->
  <?php if (bc_section_visible('recently_viewed') && $recentlyViewed): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">PICK UP WHERE YOU LEFT OFF</span>
          <h2 class="bc-section-title">Recently Viewed</h2>
        </div>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($recentlyViewed as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 19. PERSONALIZED RECOMMENDATIONS (Real affinity from orders/wishlist) -->
  <?php if (bc_section_visible('recommended') && $recommended): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">BASED ON YOUR TASTE</span>
          <h2 class="bc-section-title">Recommended for You</h2>
        </div>
      </div>
      <div class="bc-product-grid">
        <?php foreach ($recommended as $p) bc_render_product_card($p, $wishIds); ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 20. CUSTOMER REVIEWS (Only real verified DB reviews) -->
  <?php if (bc_section_visible('reviews') && $homeReviews): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">REAL FEEDBACK</span>
          <h2 class="bc-section-title">What Customers Say</h2>
        </div>
      </div>
      <div class="row g-3">
        <?php foreach ($homeReviews as $rv): ?>
          <div class="col-md-4">
            <div class="bc-panel h-100 mb-0">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="text-warning small"><?= str_repeat('★', (int)$rv['rating']) ?><?= str_repeat('☆', 5 - (int)$rv['rating']) ?></div>
                <?php if (!empty($rv['verified_purchase'])): ?>
                  <span class="badge bg-success-subtle text-success rounded-pill">Verified Buyer</span>
                <?php endif; ?>
              </div>
              <?php if (!empty($rv['title'])): ?><strong class="d-block mb-1"><?= sanitize($rv['title']) ?></strong><?php endif; ?>
              <p class="small text-muted mb-3"><?= sanitize($rv['comment']) ?></p>
              <div class="small fw-semibold">
                <?= sanitize($rv['customer_name']) ?> · <a href="product-details.php?id=<?= (int)$rv['pid'] ?>" style="color:var(--bc-caramel);"><?= sanitize($rv['product_name']) ?></a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 21 & 22. OUR BAKERY STORY & INGREDIENTS QUALITY -->
  <?php if (bc_section_visible('story') || bc_section_visible('ingredients')): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="row g-4 align-items-stretch">
        <?php if (bc_section_visible('story')): ?>
        <div class="col-lg-6">
          <div class="bc-panel h-100 mb-0">
            <span class="bc-eyebrow">OUR BAKERY STORY</span>
            <h2 class="mb-3">Crafted Slowly, Baked with Pure Creamery Butter</h2>
            <p class="text-muted">Every ButterCrunch batch begins with real cultured dairy butter, slow-caramelised sugars, and unbleached stone-milled flour. We bake in small oven runs so every biscuit arrives crisp, fragrant, and unmistakably homemade.</p>
            <a href="about-us.php" class="bc-btn bc-btn-outline bc-btn-sm mt-2">Read Our Full Story →</a>
          </div>
        </div>
        <?php endif; ?>

        <?php if (bc_section_visible('ingredients')): ?>
        <div class="col-lg-6">
          <div class="bc-panel h-100 mb-0">
            <span class="bc-eyebrow">INGREDIENTS &amp; QUALITY</span>
            <h2 class="mb-3">Zero Shortcuts, Honest Pantry Standards</h2>
            <div class="row g-3 mt-1">
              <div class="col-sm-4">
                <div class="p-3 rounded-4 border h-100" style="background:var(--bc-surface-alt);">
                  <i class="fas fa-cow fs-4 text-warning mb-2 d-block"></i>
                  <strong class="d-block small">Real Dairy Butter</strong>
                  <small class="text-muted">No margarine or hydrogenated fats.</small>
                </div>
              </div>
              <div class="col-sm-4">
                <div class="p-3 rounded-4 border h-100" style="background:var(--bc-surface-alt);">
                  <i class="fas fa-temperature-high fs-4 text-warning mb-2 d-block"></i>
                  <strong class="d-block small">Small-Batch Ovens</strong>
                  <small class="text-muted">Baked fresh for peak crunch.</small>
                </div>
              </div>
              <div class="col-sm-4">
                <div class="p-3 rounded-4 border h-100" style="background:var(--bc-surface-alt);">
                  <i class="fas fa-box-open fs-4 text-warning mb-2 d-block"></i>
                  <strong class="d-block small">Aroma-Lock Seal</strong>
                  <small class="text-muted">Moisture-safe courier packaging.</small>
                </div>
              </div>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 23. FREQUENTLY ASKED QUESTIONS -->
  <?php if (bc_section_visible('faq')): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-panel">
        <span class="bc-eyebrow">HELPFUL ANSWERS</span>
        <h2 class="mb-3">Frequently Asked Questions</h2>
        <div class="accordion accordion-flush" id="homeFaq">
          <div class="accordion-item">
            <h3 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#hf1">How is free delivery calculated?</button></h3>
            <div id="hf1" class="accordion-collapse collapse" data-bs-parent="#homeFaq"><div class="accordion-body small text-muted">Orders with a subtotal of ₹<?= number_format((float)bc_setting('free_delivery_threshold', 499), 0) ?> or more enjoy complimentary standard delivery across India.</div></div>
          </div>
          <div class="accordion-item">
            <h3 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#hf2">How long do ButterCrunch cookies stay crisp?</button></h3>
            <div id="hf2" class="accordion-collapse collapse" data-bs-parent="#homeFaq"><div class="accordion-body small text-muted">Each pack is sealed immediately after cooling. Keep stored in an airtight container away from moisture and direct sunlight; exact shelf-life details are displayed on each product page.</div></div>
          </div>
          <div class="accordion-item">
            <h3 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#hf3">Can I check delivery speed to my PIN code before ordering?</button></h3>
            <div id="hf3" class="accordion-collapse collapse" data-bs-parent="#homeFaq"><div class="accordion-body small text-muted">Yes! Use the "Deliver to" PIN selector in the header or the PIN code checker on any product page to verify estimated delivery dates and express availability.</div></div>
          </div>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 24. NEWSLETTER SUBSCRIPTION -->
  <?php if (bc_section_visible('newsletter')): ?>
  <section class="bc-section pt-0">
    <div class="bc-wrap">
      <div class="bc-panel text-center" style="background:var(--bc-surface-alt);">
        <span class="bc-eyebrow">JOIN THE BAKERY CLUB</span>
        <h2 class="mb-2">Fresh Batch Alerts &amp; Seasonal Recipes</h2>
        <p class="small text-muted mx-auto mb-4" style="max-width:520px;">Receive early access to festive gift tins, new flavour drops, and verified subscriber offers.</p>
        <form id="bcNewsletterForm" class="d-flex flex-wrap justify-content-center gap-2 mx-auto" style="max-width:480px;">
          <input type="email" name="email" class="form-control rounded-pill px-4" placeholder="Enter your email address" required style="flex:1 1 240px;">
          <button type="submit" class="bc-btn bc-btn-primary">Subscribe</button>
        </form>
        <div id="bcNewsletterMsg" class="small mt-2"></div>
      </div>
    </div>
  </section>
  <?php endif; ?>
</main>

<script>
document.getElementById('bcNewsletterForm')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target;
  const out = document.getElementById('bcNewsletterMsg');
  const fd = new FormData(form);
  fd.append('action', 'subscribe_newsletter'); fd.append('csrf_token','<?=get_csrf_token()?>');
  const res = await fetch('ajax-handler.php', { method: 'POST', body: fd });
  const data = await res.json();
  out.className = 'small mt-2 fw-semibold ' + (data.status === 'success' ? 'text-success' : 'text-danger');
  out.textContent = data.message || '';
  if (data.status === 'success') form.reset();
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>

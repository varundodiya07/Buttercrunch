<?php
$pageTitle = 'ButterCrunch · Artisan Butter Biscuits & Signature Cookies';
$pageDescription = 'Handcrafted small-batch butter biscuits, loaded chocolate chip cookies, custom cookie boxes, and luxury gift tins delivered fresh across India.';
require __DIR__ . '/includes/header.php';

// 1. Real database products with category + approved rating
$allProducts = bcq("SELECT p.*, c.name AS category_name, c.slug AS category_slug,
    (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
    (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    ORDER BY p.best_seller DESC, p.featured DESC, p.id DESC")->fetchAll(PDO::FETCH_ASSOC);

$categories = array_values(array_filter($megaCats ?? [], fn($c) => (int)($c['product_count'] ?? 0) > 0));
$banners = bcq("SELECT * FROM bc_banners WHERE is_active=1 ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$activeCoupons = bcq("SELECT * FROM coupons WHERE status='active' AND expiry_date>=CURRENT_DATE ORDER BY discount_percentage DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);

// Hero tray items (prefer valid real products with existing images, exclude obvious "test" records)
$heroCandidates = array_values(array_filter($allProducts, function ($p) {
    $name = strtolower(trim((string)($p['name'] ?? '')));
    if ($name === '' || $name === 'test' || str_starts_with($name, 'test ')) return false;
    return bc_image_url($p['image'] ?? '') !== 'assets/placeholder.svg';
}));
if (!$heroCandidates) $heroCandidates = $allProducts;
$trayProducts = array_slice($heroCandidates, 0, 8);
$trayJson = [];
foreach ($trayProducts as $tp) {
    $effPrice = (!empty($tp['discount_price']) && $tp['discount_price'] > 0 && $tp['discount_price'] < $tp['price'])
        ? (float)$tp['discount_price'] : (float)$tp['price'];
    $img = bc_image_url($tp['image']);
    $trayJson[] = [
        'id' => (int)$tp['id'],
        'name' => $tp['name'],
        'category' => strtoupper($tp['category_name'] ?: 'SIGNATURE BATCH'),
        'short_desc' => mb_strimwidth(trim(strip_tags((string)$tp['description'])), 0, 125, '…'),
        'price' => $effPrice,
        'stock' => (int)$tp['stock'],
        'img' => $img,
        'hires' => $img,
    ];
}

// Oven video (if admin uploaded a video banner in bc_banners)
$ovenVideoUrl = '';
$ovenPosterUrl = 'assets/placeholder.svg';
foreach ($banners as $b) {
    if (bc_is_video_file($b['image'])) {
        $ovenVideoUrl = bc_image_url($b['image']);
    } elseif ($ovenPosterUrl === 'assets/placeholder.svg') {
        $ovenPosterUrl = bc_image_url($b['image']);
    }
}
if ($ovenPosterUrl === 'assets/placeholder.svg' && !empty($allProducts[0]['image'])) {
    $ovenPosterUrl = bc_image_url($allProducts[0]['image']);
}

// Bundle / Featured 4 cards for Fresh From the Oven (prefer valid imaged non-test products)
$ovenPool = array_values(array_filter($heroCandidates, fn($p) => !empty($p['featured']) || !empty($p['best_seller'])));
$ovenBundles = array_slice($ovenPool ?: $heroCandidates, 0, 4);
if (count($ovenBundles) < 4) $ovenBundles = array_slice($allProducts, 0, 4);

// Real Approved Customer Reviews (never fabricate!)
$approvedReviews = [];
try {
    $approvedReviews = bcq("SELECT r.rating, r.comment, r.created_at, u.name AS author, p.id AS product_id, p.name AS product_name
                            FROM reviews r
                            JOIN products p ON p.id = r.product_id
                            LEFT JOIN users u ON u.id = r.user_id
                            WHERE r.status = 'approved'
                            ORDER BY r.id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// 9 Real Photographic Strips for Inside Our Bakery (distinct captions, no duplicate titles)
$stripPool = [];
$seenStripImgs = [];
$galleryLabels = ['Oven Texture', 'Hand-Finished', 'Golden Edge', 'Fresh Batch', 'Artisan Crumb', 'Small-Batch Bake'];
$gIdx = 0;
foreach ($heroCandidates as $p) {
    $primaryUrl = bc_image_url($p['image']);
    if (!isset($seenStripImgs[$primaryUrl])) {
        $seenStripImgs[$primaryUrl] = true;
        $stripPool[] = ['img' => $primaryUrl, 'title' => $p['name'], 'sub' => $p['category_name'] ?: 'SMALL BATCH', 'href' => 'product-details.php?id=' . (int)$p['id']];
    }
    $gal = json_decode((string)($p['gallery'] ?? ''), true);
    if (is_array($gal)) {
        foreach ($gal as $g) {
            if (count($stripPool) >= 9) break;
            $gUrl = bc_image_url($g);
            if ($gUrl === 'assets/placeholder.svg' || isset($seenStripImgs[$gUrl]) || bc_is_video_file($g)) continue;
            $seenStripImgs[$gUrl] = true;
            $label = $galleryLabels[$gIdx++ % count($galleryLabels)];
            $stripPool[] = ['img' => $gUrl, 'title' => $p['name'] . ' · ' . $label, 'sub' => ($p['weight'] ?: 'FRESH BAKED'), 'href' => 'product-details.php?id=' . (int)$p['id']];
        }
    }
    if (count($stripPool) >= 9) break;
}
$bakeryStrips = array_slice($stripPool, 0, 9);

// Cookie Drop Reel (up to 8 real valid products)
$reelProducts = array_slice($heroCandidates, 0, 8);
$tilts = ['-2.2deg', '1.8deg', '-1.4deg', '2.3deg', '-1.8deg', '1.5deg', '-2.4deg', '1.6deg'];

// Offers slides from real active coupons + banners
$offerSlides = [];
foreach ($activeCoupons as $ci => $cp) {
    $prodSample = $allProducts[$ci % max(1, count($allProducts))] ?? null;
    $offerSlides[] = [
        'eyebrow' => 'USE CODE: ' . strtoupper($cp['code']),
        'title_1' => 'FRESH BAKERY',
        'title_2' => (int)$cp['discount_percentage'] . '% OFF',
        'sub' => 'Valid on orders ' . bc_inr((float)$cp['min_order_amount']) . '+ · Until ' . date('d M Y', strtotime($cp['expiry_date'])),
        'badge' => 'SAVE ' . (int)$cp['discount_percentage'] . '%',
        'cta' => 'ORDER NOW',
        'link' => 'products.php?sale=1',
        'img' => $prodSample ? bc_image_url($prodSample['image']) : 'assets/placeholder.svg',
    ];
}
foreach ($banners as $bn) {
    if (bc_is_video_file($bn['image'])) continue;
    $bnWords = preg_split('/\s+/', trim((string)$bn['title'])) ?: [];
    $bnShort = strtoupper(implode(' ', array_slice($bnWords, 0, 3)));
    $offerSlides[] = [
        'eyebrow' => $bn['badge_text'] ?: 'LIMITED BATCH',
        'title_1' => $bnShort !== '' ? $bnShort : 'LIMITED BATCH',
        'title_2' => 'BAKED FRESH',
        'sub' => $bn['subtitle'] ?: 'Crafted daily with pure creamery butter.',
        'badge' => 'FRESH DROP',
        'cta' => strtoupper($bn['cta_text'] ?: 'SHOP NOW'),
        'link' => $bn['cta_link'] ?: 'products.php',
        'img' => bc_image_url($bn['image']),
    ];
}

// Cookie Book chapters grouped by real categories
$bookChapters = [];
foreach ($categories as $cat) {
    $catProds = array_values(array_filter($allProducts, fn($p) => (int)$p['category_id'] === (int)$cat['id']));
    if ($catProds) {
        $bookChapters[] = [
            'name' => $cat['name'],
            'desc' => $cat['description'] ?: 'Handcrafted in small batches.',
            'img' => bc_image_url($cat['image']),
            'products' => array_slice($catProds, 0, 5),
        ];
    }
}

// Dough & Bake images (from 2 distinct real products)
$wipeLeftImg = isset($allProducts[1]) ? bc_image_url($allProducts[1]['image']) : $ovenPosterUrl;
$wipeRightImg = isset($allProducts[0]) ? bc_image_url($allProducts[0]['image']) : $ovenPosterUrl;

// Store dispatch status
$dispatchNotice = bc_setting('flash_sale_enabled') ? bc_setting('flash_sale_title', 'FRESH DROP · DISPATCH TODAY') : 'BAKING TODAY · DISPATCH ACROSS INDIA';
?>

<main id="bcMainContent">
  <!-- 1. SIGNATURE HERO: ROTATING COOKIE TASTING TRAY -->
  <?php if (bc_section_visible('hero') && $trayProducts): ?>
  <section id="hero-tray" class="bc-tray-hero" aria-label="Featured Cookie Tasting Tray">
    <div class="bc-wrap bc-tray-grid">
      <div class="bc-tray-copy">
        <div class="bc-tray-brandline">BUTTERCRUNCH · ARTISAN COOKIE KITCHEN</div>
        <div class="bc-tray-index-row">
          <span data-tray-index>01 / <?= str_pad((string)count($trayProducts), 2, '0', STR_PAD_LEFT) ?></span>
          <span>—</span>
          <span data-tray-cat><?= sanitize($trayJson[0]['category']) ?></span>
        </div>
        <h1 class="bc-tray-title" data-tray-title>
          <?php
          $w0 = explode(' ', trim($trayJson[0]['name']));
          $m0 = (int)ceil(count($w0) / 2);
          echo sanitize(implode(' ', array_slice($w0, 0, $m0)));
          if (count($w0) > 1) echo '<span>' . sanitize(implode(' ', array_slice($w0, $m0))) . '</span>';
          ?>
        </h1>
        <p class="bc-tray-desc" data-tray-desc><?= sanitize($trayJson[0]['short_desc']) ?></p>
        <div class="bc-tray-price-row">
          <span class="bc-tray-price" data-tray-price><?= bc_inr($trayJson[0]['price']) ?></span>
          <button type="button" class="bc-tray-view-btn" data-tray-view data-pid="<?= (int)$trayJson[0]['id'] ?>">
            VIEW THE COOKIE →
          </button>
          <button type="button" class="bc-btn bc-btn-gold bc-btn-sm" data-tray-add data-pid="<?= (int)$trayJson[0]['id'] ?>">
            + ADD TO BAG
          </button>
        </div>
        <div class="bc-tray-controls">
          <button type="button" class="bc-tray-arrow" data-tray-prev aria-label="Previous cookie">←</button>
          <div class="bc-tray-dots">
            <?php foreach ($trayProducts as $ti => $tp): ?>
              <button type="button" class="bc-tray-dot <?= $ti === 0 ? 'is-active' : '' ?>" aria-label="Cookie <?= $ti + 1 ?>"></button>
            <?php endforeach; ?>
          </div>
          <button type="button" class="bc-tray-arrow" data-tray-next aria-label="Next cookie">→</button>
          <button type="button" class="bc-tray-playbtn" data-tray-play aria-label="Pause auto-rotation" aria-pressed="false" title="Pause / Play rotation"><i class="fas fa-pause"></i></button>
        </div>
        <div class="bc-tray-hint">TAP A COOKIE OR USE ARROWS TO EXPLORE</div>
      </div>

      <div class="bc-tray-stage">
        <div class="bc-tray-wheel" role="region" aria-label="Interactive rotating cookie tray">
          <div class="bc-tray-ring-text"></div>
          <?php foreach ($trayProducts as $ti => $tp): $tImg = bc_image_url($tp['image']); ?>
            <div class="bc-tray-slot <?= $ti === 0 ? 'is-active' : '' ?>">
              <button type="button" class="bc-tray-cookie" aria-label="Select <?= sanitize($tp['name']) ?>">
                <img src="<?= $tImg ?>" data-hires="<?= $tImg ?>" <?= $ti === 0 ? 'fetchpriority="high"' : ($ti > 1 ? 'loading="lazy"' : '') ?> decoding="async" onerror="this.src='assets/placeholder.svg'" alt="<?= sanitize($tp['name']) ?>">
              </button>
              <div class="bc-tray-burst" aria-hidden="true">
                <span style="--bx:-62px;--by:-48px;">PURE BUTTER</span>
                <span style="--bx:64px;--by:-42px;">BELGIAN COCOA</span>
                <span style="--bx:-64px;--by:44px;">ROASTED NUTS</span>
                <span style="--bx:58px;--by:48px;">SMALL BATCH</span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="bc-tray-status"><i></i><span><?= sanitize(strtoupper($dispatchNotice)) ?></span></div>
      </div>
    </div>
    <script id="bcTrayData" type="application/json"><?= json_encode($trayJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  </section>
  <?php endif; ?>

  <?php if ($categories): ?>
  <!-- SHOP BY CATEGORY (Real DB Categories) -->
  <section class="bc-cat-strip" aria-label="Shop by Category">
    <div class="bc-wrap">
      <div class="bc-section-head mb-4">
        <div>
          <span class="bc-eyebrow">OUR COLLECTION</span>
          <h2 class="bc-section-title">Shop by <span class="bc-italic-accent">category</span></h2>
        </div>
        <a href="products.php" class="bc-section-link">Browse All Cookies →</a>
      </div>
      <div class="bc-cat-grid">
        <?php foreach ($categories as $cat): ?>
          <a href="products.php?category=<?= urlencode($cat['slug']) ?>" class="bc-cat-tile">
            <img loading="lazy" decoding="async" src="<?= bc_image_url($cat['image']) ?>" alt="<?= sanitize($cat['name']) ?>">
            <strong><?= sanitize($cat['name']) ?></strong>
            <span><?= (int)$cat['product_count'] ?> <?= (int)$cat['product_count'] === 1 ? 'cookie' : 'cookies' ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 2. BUILD YOUR COOKIE BOX -->
  <?php if ($allProducts): ?>
  <section id="build-box" class="bc-box-section">
    <div class="bc-wrap">
      <div class="bc-box-grid">
        <!-- Left: Visual Box Tray -->
        <div class="bc-box-tray-wrap">
          <div class="bc-box-tray" id="bcBoxTray" aria-label="Your custom cookie box tray">
            <div class="bc-box-tray-empty" id="bcBoxEmpty">
              <span>Tap <strong>+</strong> on any cookie to build your custom box</span>
            </div>
          </div>
        </div>

        <!-- Middle: Box Size + Customise Tabs + Rows -->
        <div>
          <span class="bc-eyebrow">CUSTOM CURATION</span>
          <h2 class="bc-section-title">Build Your <span class="bc-italic-accent">Cookie Box</span></h2>
          <div class="bc-plate-sizes" role="group" aria-label="Choose box size">
            <button type="button" class="bc-plate-size-btn" data-plate-size="2" data-plate-label="Mini Box">Mini Box (2)</button>
            <button type="button" class="bc-plate-size-btn is-active" data-plate-size="4" data-plate-label="Classic Box">Classic Box (4)</button>
            <button type="button" class="bc-plate-size-btn" data-plate-size="6" data-plate-label="Signature Box">Signature Box (6)</button>
          </div>
          <div class="bc-box-tabs" role="tablist" aria-label="Filter cookies by real category">
            <button type="button" class="bc-box-tab is-active" data-box-tab="all">All Cookies</button>
            <?php foreach ($categories as $cat): ?>
              <button type="button" class="bc-box-tab" data-box-tab="<?= (int)$cat['id'] ?>"><?= sanitize($cat['name']) ?></button>
            <?php endforeach; ?>
          </div>

          <div class="bc-box-list">
            <?php foreach ($allProducts as $p):
              $eff = (!empty($p['discount_price']) && $p['discount_price'] > 0 && $p['discount_price'] < $p['price'])
                  ? (float)$p['discount_price'] : (float)$p['price'];
              $pImg = bc_image_url($p['image']);
              $inStock = (int)$p['stock'] > 0;
            ?>
              <div class="bc-box-row"
                   data-box-cat="<?= (int)$p['category_id'] ?>"
                   data-id="<?= (int)$p['id'] ?>"
                   data-name="<?= sanitize($p['name']) ?>"
                   data-price="<?= $eff ?>"
                   data-img="<?= $pImg ?>">
                <img loading="lazy" decoding="async" src="<?= $pImg ?>" alt="<?= sanitize($p['name']) ?>">
                <div class="bc-box-row-info">
                  <h4><?= sanitize($p['name']) ?></h4>
                  <p><?= sanitize(mb_strimwidth(trim(strip_tags((string)$p['description'])), 0, 88, '…')) ?></p>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                  <span class="bc-box-row-price"><?= bc_inr($eff) ?></span>
                  <button type="button" class="bc-box-add-btn" <?= !$inStock ? 'disabled title="Out of stock"' : '' ?> aria-label="Add <?= sanitize($p['name']) ?> to box">+</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Right: Live Receipt ("YOUR BOX") -->
        <aside class="bc-receipt-card" aria-label="Your cookie box receipt">
          <div class="bc-receipt-head">
            <div>
              <small id="bcBoxItemCount" style="color:var(--bc-yellow);font-weight:800;letter-spacing:0.12em;">0 ITEMS</small>
              <h3>YOUR BOX</h3>
            </div>
            <button type="button" class="bc-receipt-clear" id="bcBoxClearBtn">CLEAR BOX</button>
          </div>
          <div class="bc-receipt-body" id="bcBoxReceiptBody"></div>
          <div class="bc-receipt-foot">
            <div class="bc-receipt-total-row">
              <span class="fw-bold small text-uppercase">Subtotal</span>
              <span class="bc-receipt-total-val" id="bcBoxTotal">₹0</span>
            </div>
            <button type="button" id="bcBoxCheckoutBtn" class="bc-btn bc-btn-gold w-100 justify-content-between" disabled>
              <span>PACK IN KRAFT BOX</span>
              <span class="bc-cta-arrow" aria-hidden="true">→</span>
            </button>
          </div>
        </aside>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 3. FRESH FROM THE OVEN (Cinematic Media + 4 Overlapping Bundles) -->
  <?php if ($ovenBundles): ?>
  <section id="fresh-oven" class="bc-oven-section">
    <div class="bc-oven-banner">
      <?php if ($ovenVideoUrl !== ''): ?>
        <video class="bc-oven-media" data-src="<?= $ovenVideoUrl ?>" poster="<?= $ovenPosterUrl ?>" muted loop playsinline preload="none"></video>
      <?php else: ?>
        <img class="bc-oven-media" loading="lazy" src="<?= $ovenPosterUrl ?>" alt="Fresh from the ButterCrunch oven">
      <?php endif; ?>
      <div class="bc-oven-scrim"></div>
      <div class="bc-wrap">
        <div class="bc-oven-copy">
          <span class="bc-eyebrow" style="color:var(--bc-yellow);">THE BAKERY</span>
          <h2>FRESH DOUGH.<br>HOT OVENS. <span>SERIOUS COOKIES.</span></h2>
          <p class="mb-4" style="color:rgba(255,248,238,0.86);max-width:460px;">
            Small batches, pure creamery butter, loaded centres, and aroma-sealed tins baked fresh daily.
          </p>
          <a href="products.php" class="bc-btn bc-btn-gold">SEE THE COOKIES →</a>
        </div>
      </div>
    </div>

    <div class="bc-wrap">
      <div class="bc-oven-bundles">
        <?php foreach ($ovenBundles as $bi => $bp):
          $bImg = bc_image_url($bp['image']);
          $hasDisc = !empty($bp['discount_price']) && $bp['discount_price'] > 0 && $bp['discount_price'] < $bp['price'];
          $bPrice = $hasDisc ? (float)$bp['discount_price'] : (float)$bp['price'];
          $saved = $hasDisc ? ((float)$bp['price'] - $bPrice) : 0;
          $tagLabel = !empty($bp['best_seller']) ? 'BESTSELLER' : (!empty($bp['featured']) ? 'CHEF PICK' : 'FRESH BATCH');
        ?>
          <article class="bc-bundle-card">
            <a href="product-details.php?id=<?= (int)$bp['id'] ?>" class="bc-bundle-media">
              <img loading="lazy" decoding="async" src="<?= $bImg ?>" alt="<?= sanitize($bp['name']) ?>">
              <span class="bc-bundle-tag"><?= $tagLabel ?></span>
              <div class="bc-bundle-meta">
                <span class="bc-bundle-pill"><?= sanitize(strtoupper($bp['weight'] ?: '250G')) ?></span>
                <?php if ((int)$bp['review_count'] > 0): ?>
                  <span class="bc-bundle-rating"><?= number_format((float)$bp['avg_rating'], 1) ?> ★ · <?= (int)$bp['review_count'] ?></span>
                <?php endif; ?>
              </div>
            </a>
            <div class="bc-bundle-body">
              <h3><a href="product-details.php?id=<?= (int)$bp['id'] ?>"><?= sanitize($bp['name']) ?></a></h3>
              <p class="bc-bundle-sub"><?= sanitize($bp['category_name'] ?: 'Signature Bakery') ?></p>
              <div class="bc-bundle-foot">
                <div>
                  <?php if ($hasDisc): ?><small class="text-muted text-decoration-line-through me-1"><?= bc_inr((float)$bp['price']) ?></small><?php endif; ?>
                  <strong class="fs-5"><?= bc_inr($bPrice) ?></strong>
                </div>
                <?php if ($saved > 0): ?>
                  <span class="bc-save-badge">Save <?= bc_inr($saved) ?></span>
                <?php else: ?>
                  <button type="button" class="bc-btn-add" onclick="bcAddToCart(<?= (int)$bp['id'] ?>, 1, 0, this)">+ Add</button>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 4. INSIDE OUR BAKERY (Expanding Strips) -->
  <?php if ($bakeryStrips): ?>
  <section class="bc-strips-section">
    <div class="bc-wrap">
      <div class="bc-strips-header">
        <span class="bc-eyebrow">SMALL BATCH CRAFT</span>
        <h2 class="bc-section-title">INSIDE OUR BAKERY</h2>
        <p class="small text-muted mt-2 mb-0">Hover on desktop or tap on mobile to explore every batch, texture, and hand-finished cookie.</p>
      </div>
      <div class="bc-bakery-strips">
        <?php foreach ($bakeryStrips as $si => $st): ?>
          <button type="button" class="bc-strip <?= $si === 0 ? 'is-open' : '' ?>" aria-expanded="<?= $si === 0 ? 'true' : 'false' ?>" onclick="window.innerWidth > 768 && (window.location.href='<?= sanitize($st['href']) ?>')">
            <img loading="lazy" decoding="async" src="<?= $st['img'] ?>" alt="<?= sanitize($st['title']) ?>">
            <span class="bc-strip-vlabel"><?= sanitize($st['title']) ?></span>
            <span class="bc-strip-caption">
              <small><?= sanitize($st['sub']) ?></small>
              <strong><?= sanitize($st['title']) ?></strong>
            </span>
          </button>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 5. COOKIE DROP REEL (Pinned Scroll + Jelly SVG Ribbon) -->
  <?php if ($reelProducts): ?>
  <section id="cookie-reel" class="bc-reel-section">
    <div class="bc-reel-sticky">
      <div class="bc-jelly-wrap" aria-hidden="true">
        <svg class="bc-jelly-svg" viewBox="0 0 1200 68" preserveAspectRatio="none">
          <path id="bcJellyPath" d="M 0,34 Q 150,20 300,34 T 600,34 T 900,34 T 1200,34" fill="none" stroke="#482013" stroke-width="46" stroke-linecap="round"></path>
          <text fill="#FFC453" font-family="Manrope, sans-serif" font-size="14" font-weight="800" letter-spacing="4" dy="5">
            <textPath id="bcJellyTextPath" href="#bcJellyPath" startOffset="0">
              <?php
              $ribbonNames = array_map(fn($rp) => strtoupper($rp['name']), $reelProducts);
              echo sanitize(implode('   ✦   ', array_merge($ribbonNames, $ribbonNames)));
              ?>
            </textPath>
          </text>
        </svg>
      </div>

      <h2 class="bc-reel-bg-title">
        <span class="bc-type-word">Freshly</span> Delicious.
      </h2>

      <div class="bc-reel-track">
        <?php foreach ($reelProducts as $ri => $rp): ?>
          <a href="product-details.php?id=<?= (int)$rp['id'] ?>" class="bc-reel-card" style="--base-tilt:<?= $tilts[$ri % count($tilts)] ?>;">
            <span class="bc-reel-num"><?= str_pad((string)($ri + 1), 2, '0', STR_PAD_LEFT) ?></span>
            <img loading="lazy" decoding="async" src="<?= bc_image_url($rp['image']) ?>" alt="<?= sanitize($rp['name']) ?>">
            <span class="bc-reel-name"><?= sanitize($rp['name']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <div class="bc-reel-progress">
        <span>SCROLL →</span>
        <span class="bc-reel-bar"><i></i></span>
        <span data-reel-progress>01 / <?= str_pad((string)count($reelProducts), 2, '0', STR_PAD_LEFT) ?></span>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 6. COOKIE OFFERS SLIDER -->
  <?php if ($offerSlides): ?>
  <section class="bc-offers-section">
    <div class="bc-wrap">
      <div class="bc-offers-stage">
        <div class="bc-offers-viewport">
          <div class="bc-offers-track">
            <?php foreach ($offerSlides as $os): ?>
              <div class="bc-offer-slide">
                <div class="bc-offer-badge"><?= sanitize($os['badge']) ?></div>
                <div>
                  <span class="bc-eyebrow" style="color:var(--bc-yellow);"><?= sanitize($os['eyebrow']) ?></span>
                  <h3><?= sanitize($os['title_1']) ?><span><?= sanitize($os['title_2']) ?></span></h3>
                  <p class="mb-4" style="color:rgba(255,248,238,0.88);"><?= sanitize($os['sub']) ?></p>
                  <a href="<?= sanitize($os['link']) ?>" class="bc-btn bc-btn-gold"><?= sanitize($os['cta']) ?> →</a>
                </div>
                <img loading="lazy" decoding="async" src="<?= $os['img'] ?>" alt="<?= sanitize($os['title_1']) ?>" class="bc-offer-img">
              </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php if (count($offerSlides) > 1): ?>
          <button type="button" class="bc-offer-arrow is-prev" aria-label="Previous offer">‹</button>
          <button type="button" class="bc-offer-arrow is-next" aria-label="Next offer">›</button>
          <div class="bc-offer-dots">
            <?php foreach ($offerSlides as $oi => $os): ?>
              <button type="button" class="bc-offer-dot <?= $oi === 0 ? 'is-active' : '' ?>" aria-label="Offer <?= $oi + 1 ?>"></button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 7. THE COOKIE BOOK (Scroll-Driven 3D Page Turns) -->
  <?php if ($bookChapters): ?>
  <section id="cookie-book" class="bc-book-section">
    <div class="bc-book-sticky">
      <div class="text-center mb-3">
        <span class="bc-eyebrow">THE BAKERY CATALOGUE</span>
        <h2 class="bc-section-title">OPEN THE <span style="color:var(--bc-yellow-deep);">BOOK</span></h2>
      </div>

      <div class="bc-book-stage">
        <div class="bc-book-spread">
          <!-- Cover Leaf -->
          <div class="bc-book-leaf">
            <div class="bc-book-face bc-book-front bc-book-cover">
              <span class="bc-eyebrow" style="color:var(--bc-yellow);">EST. SURAT</span>
              <h3>THE COOKIE BOOK</h3>
              <p class="small mb-0" style="color:rgba(255,248,238,0.85);">Scroll to turn pages</p>
            </div>
            <div class="bc-book-face bc-book-back">
              <img loading="lazy" src="<?= $bookChapters[0]['img'] ?>" alt="" class="bc-book-photo">
              <h4 class="bc-display text-uppercase mb-1" style="color:var(--bc-crimson);font-size:24px;">WELCOME TO BUTTERCRUNCH</h4>
              <p class="small text-muted mb-2">Every cookie on these pages is baked in small batches with pure creamery butter and zero shortcuts.</p>
            </div>
          </div>

          <?php foreach ($bookChapters as $ci => $ch):
            $nextCh = $bookChapters[$ci + 1] ?? null;
          ?>
            <div class="bc-book-leaf">
              <div class="bc-book-face bc-book-front">
                <small class="bc-eyebrow">CHAPTER <?= $ci + 1 ?></small>
                <h4 class="bc-display mb-1" style="color:var(--bc-crimson);font-size:26px;"><?= sanitize($ch['name']) ?></h4>
                <div class="bc-book-list">
                  <?php foreach ($ch['products'] as $cp):
                    $cpPrice = (!empty($cp['discount_price']) && $cp['discount_price'] > 0 && $cp['discount_price'] < $cp['price']) ? (float)$cp['discount_price'] : (float)$cp['price'];
                  ?>
                    <div>
                      <div class="bc-book-item-top">
                        <span class="veg-dot <?= empty($cp['is_eggless']) ? 'is-egg' : '' ?>"></span>
                        <a href="product-details.php?id=<?= (int)$cp['id'] ?>"><?= sanitize($cp['name']) ?></a>
                        <span class="bc-book-dots"></span>
                        <span><?= bc_inr($cpPrice) ?></span>
                      </div>
                      <div class="bc-book-item-sub">
                        <span><?= sanitize($cp['weight'] ?: '250g') ?></span>
                        <span><?= !empty($cp['is_eggless']) ? 'Eggless' : 'Classic' ?></span>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="bc-book-face bc-book-back">
                <?php if ($nextCh): ?>
                  <img loading="lazy" src="<?= $nextCh['img'] ?>" alt="<?= sanitize($nextCh['name']) ?>" class="bc-book-photo">
                  <h4 class="bc-display mb-1" style="color:var(--bc-crimson);font-size:24px;"><?= sanitize($nextCh['name']) ?></h4>
                  <p class="small text-muted"><?= sanitize(mb_strimwidth($nextCh['desc'], 0, 120, '…')) ?></p>
                <?php else: ?>
                  <div class="h-100 d-flex flex-column justify-content-center align-items-center text-center">
                    <h4 class="bc-display" style="color:var(--bc-crimson);font-size:28px;">READY TO ORDER?</h4>
                    <a href="products.php" class="bc-btn bc-btn-primary bc-btn-sm mt-2">Browse All Cookies →</a>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="bc-book-chapters" role="tablist" aria-label="Book chapters">
        <button type="button" class="bc-book-chip is-active">COVER</button>
        <?php foreach ($bookChapters as $ch): ?>
          <button type="button" class="bc-book-chip"><?= sanitize(strtoupper($ch['name'])) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="bc-book-mobile-nav">
        <button type="button" class="bc-btn bc-btn-outline bc-btn-sm bc-book-prev" aria-label="Previous chapter">← Prev</button>
        <span class="small fw-bold" data-book-page>1 / <?= count($bookChapters) + 1 ?></span>
        <button type="button" class="bc-btn bc-btn-primary bc-btn-sm bc-book-next" aria-label="Next chapter">Next →</button>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- 8. DOUGH & BAKE (Draggable Media Wipe Comparison) -->
  <section class="bc-wipe-section">
    <div class="bc-wipe-outline-bg" aria-hidden="true">DOUGH &amp; BAKE · CRUNCH &amp; GOOEY</div>
    <div class="bc-wipe-box" id="bcWipeBox">
      <img loading="lazy" src="<?= $wipeRightImg ?>" alt="Baked perfection" class="bc-wipe-layer">
      <img loading="lazy" src="<?= $wipeLeftImg ?>" alt="Crafted cookie dough" class="bc-wipe-layer bc-wipe-left">
      <div class="bc-wipe-scrim"></div>
      <div class="bc-wipe-overlay">
        <h2>Two stages. <span>One obsession.</span></h2>
        <p class="small mb-3" style="color:rgba(255,248,238,0.88);">Slow-rested butter dough meets golden-edge oven perfection.</p>
        <a href="#build-box" class="bc-btn bc-btn-gold">Order a Box →</a>
      </div>
      <div class="bc-wipe-labels">
        <div><small class="d-block">01 DOUGH</small><strong>CHILLED</strong></div>
        <div class="text-end"><small class="d-block">02 BAKE</small><strong>GOLDEN</strong></div>
      </div>
      <div class="bc-wipe-divider">
        <button type="button" class="bc-wipe-handle" role="slider" aria-label="Compare dough and baked cookie" aria-valuemin="5" aria-valuemax="95" aria-valuenow="50">↔</button>
      </div>
    </div>
  </section>

  <!-- 9. EVERY COOKIE HAS A MOOD (Crimson Rounded Container + Infinite Marquee) -->
  <?php if ($allProducts): ?>
  <section class="bc-mood-section">
    <div class="bc-mood-wrap">
      <div class="bc-mood-head">
        <small>THIS WEEK'S BATCHES</small>
        <h2>EVERY COOKIE HAS A MOOD.</h2>
      </div>
      <div class="bc-mood-marquee">
        <div class="bc-mood-track">
          <?php for ($loop = 0; $loop < 2; $loop++): ?>
            <?php foreach ($allProducts as $mi => $mp):
              $mPrice = (!empty($mp['discount_price']) && $mp['discount_price'] > 0 && $mp['discount_price'] < $mp['price']) ? (float)$mp['discount_price'] : (float)$mp['price'];
            ?>
              <article class="bc-mood-card" style="--tilt:<?= ($mi % 2 === 0 ? '-2deg' : '2deg') ?>;" <?= $loop === 1 ? 'aria-hidden="true"' : '' ?>>
                <div class="bc-mood-media">
                  <img loading="lazy" decoding="async" src="<?= bc_image_url($mp['image']) ?>" alt="<?= sanitize($mp['name']) ?>">
                  <span class="bc-mood-pill"><?= sanitize(strtoupper($mp['category_name'] ?: 'SIGNATURE')) ?></span>
                </div>
                <div class="bc-mood-bar">
                  <h3><?= sanitize($mp['name']) ?></h3>
                  <span class="bc-mood-arrow">↗</span>
                </div>
                <div class="bc-mood-detail">
                  <div class="d-flex justify-content-between fw-bold text-dark pt-2 mb-1">
                    <span><?= sanitize($mp['weight'] ?: '250g') ?></span>
                    <span style="color:var(--bc-accent);"><?= bc_inr($mPrice) ?></span>
                  </div>
                  <p class="mb-2"><?= sanitize(mb_strimwidth(trim(strip_tags((string)$mp['description'])), 0, 90, '…')) ?></p>
                  <a href="product-details.php?id=<?= (int)$mp['id'] ?>" class="small fw-bold" style="color:var(--bc-crimson);">View Cookie →</a>
                </div>
              </article>
            <?php endforeach; ?>
          <?php endfor; ?>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($approvedReviews): ?>
  <!-- REAL APPROVED CUSTOMER REVIEWS -->
  <section class="bc-section" style="background:var(--bc-surface);">
    <div class="bc-wrap">
      <div class="bc-section-head">
        <div>
          <span class="bc-eyebrow">VERIFIED FEEDBACK</span>
          <h2 class="bc-section-title">Loved by our <span class="bc-italic-accent">customers</span></h2>
        </div>
      </div>
      <div class="bc-reviews-grid">
        <?php foreach ($approvedReviews as $rv): ?>
          <article class="bc-review-card">
            <div class="bc-stars mb-2" aria-label="<?= (int)$rv['rating'] ?> out of 5 stars"><?= str_repeat('★', max(1, min(5, (int)$rv['rating']))) ?></div>
            <p class="small mb-3"><?= sanitize(mb_strimwidth(trim((string)$rv['comment']), 0, 180, '…')) ?></p>
            <div class="mt-auto pt-2 border-top d-flex justify-content-between align-items-center small">
              <strong><?= sanitize($rv['author'] ?: 'Customer') ?></strong>
              <a href="product-details.php?id=<?= (int)$rv['product_id'] ?>" class="text-muted text-truncate ms-2" style="max-width:160px;"><?= sanitize($rv['product_name']) ?></a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- WHY BUTTERCRUNCH (Authentic Craft Strip) -->
  <section class="bc-section">
    <div class="bc-wrap">
      <div class="bc-why-grid">
        <div class="bc-why-card">
          <i class="fas fa-cow"></i>
          <h3>Real creamery butter</h3>
          <p>Baked with cultured dairy butter for rich aroma and tender crumb.</p>
        </div>
        <div class="bc-why-card">
          <i class="fas fa-fire-burner"></i>
          <h3>Small-batch fresh</h3>
          <p>Every tray is mixed, rested, and baked in controlled batches daily.</p>
        </div>
        <div class="bc-why-card">
          <i class="fas fa-box-open"></i>
          <h3>Aroma-sealed packs</h3>
          <p>Cushioned airtight tins and kraft boxes keep cookies crisp in transit.</p>
        </div>
        <div class="bc-why-card">
          <i class="fas fa-truck-fast"></i>
          <h3>Pan-India dispatch</h3>
          <p>Check your 6-digit PIN code anytime for real serviceability &amp; ETA.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Newsletter Bar -->
  <?php if (bc_section_visible('newsletter')): ?>
  <section class="bc-section pt-2">
    <div class="bc-wrap">
      <div class="bc-newsletter-band d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
          <span class="bc-eyebrow">FRESH DROP ALERTS</span>
          <h3 class="bc-display m-0" style="font-size:clamp(22px,3vw,30px);">Get first access to <span class="bc-italic-accent">limited batches</span></h3>
        </div>
        <form id="bcNewsletterForm" class="d-flex gap-2 flex-wrap" style="flex:1;max-width:460px;">
          <input type="email" name="email" class="form-control rounded-pill" placeholder="Enter your email address…" required>
          <button type="submit" class="bc-btn bc-btn-primary">Subscribe</button>
        </form>
      </div>
    </div>
  </section>
  <?php endif; ?>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>

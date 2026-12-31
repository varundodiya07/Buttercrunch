<?php
require_once __DIR__ . '/config/config.php';

$product_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$product_id || $product_id <= 0) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    echo '<main class="bc-wrap bc-section"><div class="bc-empty-state"><i class="fas fa-cookie-bite"></i><h1 class="bc-section-title mb-2">Invalid Cookie Link</h1><p class="text-muted mb-3">No valid biscuit ID was specified.</p><a href="products.php" class="bc-btn bc-btn-gold">Browse All Cookies →</a></div></main>';
    require_once __DIR__ . '/includes/footer.php';
    exit();
}

$product = bcq("SELECT p.*, c.name AS category_name, c.slug AS category_slug
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.id = ? LIMIT 1", [$product_id])->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    echo '<main class="bc-wrap bc-section"><div class="bc-empty-state"><i class="fas fa-cookie-bite"></i><h1 class="bc-section-title mb-2">Cookie Not Found</h1><p class="text-muted mb-3">This small batch may have sold out or been moved.</p><a href="products.php" class="bc-btn bc-btn-gold">Browse All Cookies →</a></div></main>';
    require_once __DIR__ . '/includes/footer.php';
    exit();
}

$uid = is_logged_in() ? (int)$_SESSION['user_id'] : 0;
$pdpNotice = '';
$pdpError = '';

// Handle POST Actions: Review Submit/Edit/Delete & Product Q&A Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $pdpError = 'Session expired. Please refresh and retry.';
    } elseif (!$uid) {
        $pdpError = 'Please sign in to perform this action.';
    } else {
        $act = $_POST['pdp_action'] ?? '';
        try {
            if ($act === 'save_review') {
                $rating = (int)($_POST['rating'] ?? 0);
                $title = trim((string)($_POST['review_title'] ?? ''));
                $body = trim((string)($_POST['review_body'] ?? ''));
                bcCheck($rating >= 1 && $rating <= 5 && $body !== '' && mb_strlen($body) <= 1000, 'Please select a star rating (1–5) and write a review.');
                $hasDelivered = (bool)bcq("SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.user_id=? AND oi.product_id=? AND o.order_status='Delivered' LIMIT 1", [$uid, $product_id])->fetchColumn();
                bcCheck($hasDelivered, 'Only customers with a delivered purchase of this product can submit a verified review.');

                $photoName = null;
                if (!empty($_FILES['review_photo']['name']) && $_FILES['review_photo']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['review_photo']['name'], PATHINFO_EXTENSION));
                    bcCheck(in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true), 'Review photos must be JPG, PNG, or WEBP.');
                    bcCheck($_FILES['review_photo']['size'] <= 4 * 1024 * 1024, 'Review photo must be under 4 MB.');
                    $photoName = 'rev_' . $uid . '_' . $product_id . '_' . time() . '.' . $ext;
                    move_uploaded_file($_FILES['review_photo']['tmp_name'], __DIR__ . '/uploads/' . $photoName);
                }

                $existing = bcq("SELECT id, photo FROM reviews WHERE user_id=? AND product_id=? LIMIT 1", [$uid, $product_id])->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $finalPhoto = $photoName ?: $existing['photo'];
                    bcq("UPDATE reviews SET rating=?, title=?, comment=?, photo=?, verified_purchase=1, updated_at=NOW() WHERE id=? AND user_id=?", [
                        $rating, substr($title, 0, 140), $body, $finalPhoto, $existing['id'], $uid
                    ]);
                    $pdpNotice = 'Your review has been updated.';
                } else {
                    bcq("INSERT INTO reviews (product_id, user_id, rating, title, comment, photo, verified_purchase, status) VALUES (?,?,?,?,?,?,1,'approved')", [
                        $product_id, $uid, $rating, substr($title, 0, 140), $body, $photoName
                    ]);
                    $pdpNotice = 'Thank you! Your verified review is now live.';
                }
            } elseif ($act === 'delete_review') {
                bcq("DELETE FROM reviews WHERE product_id=? AND user_id=?", [$product_id, $uid]);
                $pdpNotice = 'Your review was removed.';
            } elseif ($act === 'ask_question') {
                $qText = trim((string)($_POST['question'] ?? ''));
                bcCheck($qText !== '' && mb_strlen($qText) <= 500, 'Enter a valid question (up to 500 characters).');
                bcq("INSERT INTO bc_product_qa (product_id, user_id, question) VALUES (?,?,?)", [$product_id, $uid, $qText]);
                $pdpNotice = 'Your question has been submitted to our bakery team.';
            }
        } catch (Throwable $e) {
            $pdpError = $e instanceof DomainException ? $e->getMessage() : 'Could not save your request.';
        }
    }
}

bc_track_recent_view($product_id);

$media_list = bc_gallery_list($product);
$variants = bcq("SELECT * FROM product_variants WHERE product_id=? ORDER BY is_default DESC, price ASC", [$product_id])->fetchAll(PDO::FETCH_ASSOC);
$specs = bcq("SELECT spec_key, spec_value FROM product_specifications WHERE product_id=?", [$product_id])->fetchAll(PDO::FETCH_ASSOC);
$activeCoupons = bcq("SELECT * FROM coupons WHERE status='active' AND expiry_date>=CURRENT_DATE ORDER BY discount_percentage DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);

// Real Reviews & Rating Distribution
$revSort = $_GET['rev_sort'] ?? 'newest';
$revFilter = $_GET['rev_filter'] ?? 'all';
$revWhere = "r.product_id=? AND r.status='approved'";
$revArgs = [$product_id];
if ($revFilter === 'photos') $revWhere .= " AND r.photo IS NOT NULL AND r.photo <> ''";
elseif (in_array($revFilter, ['1', '2', '3', '4', '5'], true)) { $revWhere .= " AND r.rating = ?"; $revArgs[] = (int)$revFilter; }

$revOrder = match ($revSort) {
    'highest' => 'r.rating DESC, r.id DESC',
    'lowest'  => 'r.rating ASC, r.id DESC',
    'helpful' => 'r.helpful_count DESC, r.id DESC',
    default   => 'r.id DESC'
};

$reviews = bcq("SELECT r.*, u.name AS author_name, u.avatar AS author_avatar
                FROM reviews r JOIN users u ON u.id=r.user_id
                WHERE $revWhere ORDER BY $revOrder", $revArgs)->fetchAll(PDO::FETCH_ASSOC);

$allStats = bcq("SELECT COUNT(*) AS cnt, COALESCE(ROUND(AVG(rating),1), 0) AS avg_r FROM reviews WHERE product_id=? AND status='approved'", [$product_id])->fetch(PDO::FETCH_ASSOC);
$distRaw = bcq("SELECT rating, COUNT(*) AS n FROM reviews WHERE product_id=? AND status='approved' GROUP BY rating", [$product_id])->fetchAll(PDO::FETCH_KEY_PAIR);
$ratingDist = [];
for ($s = 5; $s >= 1; $s--) $ratingDist[$s] = (int)($distRaw[$s] ?? 0);

$myReview = $uid ? bcq("SELECT * FROM reviews WHERE product_id=? AND user_id=? LIMIT 1", [$product_id, $uid])->fetch(PDO::FETCH_ASSOC) : null;
$canReview = $uid ? (bool)bcq("SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.user_id=? AND oi.product_id=? AND o.order_status='Delivered' LIMIT 1", [$uid, $product_id])->fetchColumn() : false;

// Q&A
$qas = bcq("SELECT q.*, u.name AS asker_name FROM bc_product_qa q JOIN users u ON u.id=q.user_id WHERE q.product_id=? ORDER BY q.id DESC LIMIT 12", [$product_id])->fetchAll(PDO::FETCH_ASSOC);

// Frequently Bought Together (real order co-occurrences first, fallback to complementary in-stock category products)
$fbt = bcq("SELECT p.*, c.name AS category_name, pairs.freq
            FROM (
                SELECT oi2.product_id, COUNT(*) AS freq
                FROM order_items oi1
                JOIN order_items oi2 ON oi2.order_id = oi1.order_id AND oi2.product_id <> oi1.product_id
                WHERE oi1.product_id = ?
                GROUP BY oi2.product_id
            ) pairs
            JOIN products p ON p.id = pairs.product_id
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE p.stock > 0
            ORDER BY pairs.freq DESC, p.id LIMIT 2", [$product_id])->fetchAll(PDO::FETCH_ASSOC);
if (!$fbt) {
    $fbt = bcq("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id=p.category_id
                WHERE p.id <> ? AND p.stock > 0 ORDER BY (p.category_id <> ?) ASC, p.best_seller DESC LIMIT 2", [$product_id, (int)$product['category_id']])->fetchAll(PDO::FETCH_ASSOC);
}

$similar = bcq("SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
                (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
                FROM products p LEFT JOIN categories c ON c.id=p.category_id
                WHERE p.category_id = ? AND p.id <> ? ORDER BY p.best_seller DESC, p.id DESC LIMIT 4", [(int)$product['category_id'], $product_id])->fetchAll(PDO::FETCH_ASSOC);
$recentProducts = bc_get_recent_products(4, $product_id);
$wishIds = $uid ? array_map('intval', bcq('SELECT product_id FROM wishlist WHERE user_id=?', [$uid])->fetchAll(PDO::FETCH_COLUMN)) : [];
$isWishlisted = in_array($product_id, $wishIds, true);

$effPrice = bc_effective_price($product);
$regPrice = (float)$product['price'];
$discPct = bc_discount_pct($product);
$savings = max(0, $regPrice - $effPrice);
$shareUrl = BASE_URL . 'product-details.php?id=' . $product_id;

$structured = [
    '@context' => 'https://schema.org/',
    '@type' => 'Product',
    'name' => $product['name'],
    'sku' => $product['sku'] ?: ('BC-CK-' . $product_id),
    'image' => [BASE_URL . bc_image_url($product['image'])],
    'description' => strip_tags((string)$product['description']),
    'brand' => ['@type' => 'Brand', 'name' => SITE_NAME],
    'offers' => [
        '@type' => 'Offer',
        'priceCurrency' => 'INR',
        'price' => number_format($effPrice, 2, '.', ''),
        'availability' => ((int)$product['stock'] > 0) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => $shareUrl
    ]
];
if ((int)$allStats['cnt'] > 0) {
    $structured['aggregateRating'] = [
        '@type' => 'AggregateRating',
        'ratingValue' => (string)$allStats['avg_r'],
        'reviewCount' => (string)$allStats['cnt']
    ];
}

$pageTitle = $product['name'] . ' · ButterCrunch';
$pageDescription = mb_substr(strip_tags((string)$product['description']), 0, 155);
$extraHeadHtml = '<script type="application/ld+json">' . json_encode($structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>';
require_once __DIR__ . '/includes/header.php';
?>

<main class="bc-wrap bc-section">
  <nav aria-label="breadcrumb" class="bc-pdp-breadcrumb mb-4">
    <ol class="breadcrumb small fw-medium">
      <li class="breadcrumb-item"><a href="index.php">Home</a></li>
      <li class="breadcrumb-item"><a href="products.php">Shop</a></li>
      <?php if (!empty($product['category_name'])): ?>
        <li class="breadcrumb-item"><a href="products.php?category=<?= urlencode($product['category_slug']) ?>"><?= sanitize($product['category_name']) ?></a></li>
      <?php endif; ?>
      <li class="breadcrumb-item active fw-bold"><?= sanitize($product['name']) ?></li>
    </ol>
  </nav>

  <?php if ($pdpNotice): ?><div class="alert alert-success rounded-4 border-0 shadow-sm mb-3"><?= sanitize($pdpNotice) ?></div><?php endif; ?>
  <?php if ($pdpError): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm mb-3"><?= sanitize($pdpError) ?></div><?php endif; ?>

  <div class="row g-4 align-items-start mb-5">
    <!-- LEFT: Gallery & Video Stage with Hover Zoom & Touch Swipe -->
    <div class="col-lg-6">
      <div class="bc-panel p-3">
        <div id="pdpMainStage" class="position-relative rounded-4 overflow-hidden d-flex align-items-center justify-content-center mb-3" style="background:var(--bc-cream-soft);min-height:380px;max-height:480px;">
          <?php if ($discPct > 0): ?>
            <span class="bc-badge bc-badge-sale position-absolute top-0 start-0 m-3 z-3">SAVE <?= $discPct ?>%</span>
          <?php endif; ?>
          <button type="button" class="bc-icon-pill position-absolute top-0 end-0 m-3 z-3" onclick="pdpOpenLightbox()" title="Fullscreen Viewer" aria-label="Open fullscreen image viewer">
            <i class="fas fa-expand"></i>
          </button>
          <?php if (count($media_list) > 1 && $media_list[1]['type'] === 'image'): ?>
            <button type="button" id="pdpCrackToggle" class="bc-btn bc-btn-gold bc-btn-sm position-absolute bottom-0 end-0 m-3 z-3" onclick="pdpToggleInsideView()" style="padding:6px 14px;font-size:11px;">
              <i class="fas fa-cookie-bite"></i> Inside Reveal
            </button>
          <?php endif; ?>
          <div id="pdpStageInner" class="w-100 h-100 d-flex align-items-center justify-content-center">
            <img id="mainMediaImg" src="<?= sanitize($media_list[0]['src']) ?>" onerror="this.src='assets/placeholder.svg'" alt="<?= sanitize($product['name']) ?>" class="img-fluid" style="max-height:440px;object-fit:contain;cursor:zoom-in;transition:transform 0.3s ease;">
          </div>
        </div>

        <?php if (count($media_list) > 1): ?>
        <div class="pdp-thumb-strip">
          <?php foreach ($media_list as $idx => $m): ?>
            <button type="button" class="pdp-thumb border rounded-3 p-1 bg-white position-relative <?= $idx === 0 ? 'border-warning border-2' : '' ?>" style="width:74px;height:74px;flex-shrink:0;" onclick="pdpSwitchMedia(<?= $idx ?>)">
              <img loading="lazy" src="<?= sanitize($m['thumb']) ?>" onerror="this.src='assets/placeholder.svg'" alt="View <?= $idx + 1 ?>" class="w-100 h-100 rounded-2 object-fit-cover">
              <?php if ($m['type'] !== 'image'): ?>
                <span class="position-absolute top-50 start-50 translate-middle badge rounded-pill bg-dark"><i class="fas fa-play"></i></span>
              <?php endif; ?>
            </button>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- RIGHT: Purchase Box, Variants, PIN Checker, Coupons -->
    <div class="col-lg-6">
      <div class="bc-panel bc-pdp-info-panel">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
          <span class="bc-eyebrow m-0"><?= sanitize($product['category_name'] ?? 'Artisan Cookie') ?></span>
          <small class="text-muted font-monospace">SKU: <?= sanitize($product['sku'] ?: ('BC-CK-' . $product_id)) ?></small>
        </div>

        <h1 class="bc-display mb-2" style="font-size:clamp(30px,3.6vw,46px);color:var(--bc-crimson);"><?= sanitize($product['name']) ?></h1>

        <!-- Real Verified Ratings -->
        <div class="d-flex flex-wrap align-items-center gap-3 mb-3 small">
          <?php if ((int)$allStats['cnt'] > 0): ?>
            <a href="#reviews" class="fw-bold text-decoration-none">
              <span class="text-warning">★ <?= number_format((float)$allStats['avg_r'], 1) ?></span>
              <span class="text-muted">(<?= (int)$allStats['cnt'] ?> verified <?= (int)$allStats['cnt'] === 1 ? 'review' : 'reviews' ?>)</span>
            </a>
          <?php else: ?>
            <a href="#reviews" class="text-muted">No customer reviews yet</a>
          <?php endif; ?>
          <?php if(!empty($product["eggless_verified"]) && !empty($product["is_eggless"])): ?><span class="bc-diet-dot">Eggless</span><?php endif ?>
          <?php if (!empty($product['is_sugar_free'])): ?><span class="bc-badge bc-badge-green">Sugar-Free</span><?php endif; ?>
          <?php if (!empty($product['is_gluten_free'])): ?><span class="bc-badge bc-badge-dark">Gluten-Free</span><?php endif; ?>
        </div>

        <!-- Price Display -->
        <div class="p-3 rounded-4 mb-3" style="background:var(--bc-surface-alt);border:1px solid var(--bc-border);">
          <div class="d-flex align-items-baseline gap-3 flex-wrap">
            <span id="pdpLivePrice" class="fs-2 fw-bold"><?= CURRENCY . number_format($effPrice, 2) ?></span>
            <?php if ($discPct > 0): ?>
              <del id="pdpLiveMrp" class="text-muted fs-5"><?= CURRENCY . number_format($regPrice, 2) ?></del>
              <span class="bc-badge bc-badge-sale">You save <?= CURRENCY . number_format($savings, 2) ?> (<?= $discPct ?>% OFF)</span>
            <?php endif; ?>
          </div>
          <small class="text-muted d-block mt-1">Inclusive of all taxes · Pack size: <strong id="pdpPackWeight"><?= sanitize($product['weight']) ?></strong><?= !empty($product['flavour']) ? ' · Flavour: <strong>' . sanitize($product['flavour']) . '</strong>' : '' ?></small>
        </div>

        <!-- Variants Selector (if configured) -->
        <?php if ($variants): ?>
        <div class="mb-3">
          <label class="form-label small fw-bold d-block">Select Pack / Flavour Variant</label>
          <div class="d-flex flex-wrap gap-2" id="pdpVariants">
            <?php foreach ($variants as $vi => $v):
              $vEff = bc_effective_price($v);
            ?>
              <button type="button"
                      class="bc-chip-link <?= $vi === 0 ? 'is-active' : '' ?>"
                      data-vid="<?= (int)$v['id'] ?>"
                      data-price="<?= $vEff ?>"
                      data-mrp="<?= (float)$v['price'] ?>"
                      data-stock="<?= min((int)$product["stock"],(int)$v["stock"]) ?>"
                      data-weight="<?= sanitize($v['weight']) ?>"
                      onclick="pdpSelectVariant(this)">
                <?= sanitize($v['label']) ?> · ₹<?= number_format($vEff, 0) ?>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <!-- Live Stock Status -->
        <div class="mb-3" id="pdpStockBadge">
          <?php if ((int)$product['stock'] > 0): ?>
            <span class="badge bg-success-subtle text-success border border-success px-3 py-2 rounded-pill">
              <i class="fas fa-circle-check me-1"></i> In Stock (<?= (int)$product['stock'] ?> packs available)
            </span>
          <?php else: ?>
            <span class="badge bg-danger-subtle text-danger border border-danger px-3 py-2 rounded-pill">
              <i class="fas fa-circle-xmark me-1"></i> Out of Stock — Baking Fresh Batch Soon
            </span>
          <?php endif; ?>
        </div>

        <p class="text-muted mb-3"><?= sanitize($product['description']) ?></p>

        <!-- Quantity & Primary CTAs -->
        <div class="p-3 rounded-4 border mb-3">
          <div class="row g-2 align-items-center">
            <div class="col-sm-4">
              <label class="small fw-bold d-block mb-1">Quantity</label>
              <div class="bc-qty-ctrl">
                <button type="button" onclick="pdpQty(-1)">−</button>
                <span id="pdpQtyVal">1</span>
                <button type="button" onclick="pdpQty(1)">+</button>
              </div>
              <small id="pdpCalcTotal" class="d-block text-muted mt-1">Total: <?= CURRENCY . number_format($effPrice, 2) ?></small>
            </div>
            <div class="col-sm-8 d-flex flex-wrap gap-2">
              <button type="button" id="pdpAddBtn" class="bc-btn bc-btn-gold flex-grow-1" onclick="pdpAddToCart()" <?= (int)$product['stock'] <= 0 ? 'disabled' : '' ?>>
                <i class="fas fa-bag-shopping"></i> Add to Bag
              </button>
              <button type="button" id="pdpBuyBtn" class="bc-btn bc-btn-primary flex-grow-1" onclick="pdpBuyNow()" <?= (int)$product['stock'] <= 0 ? 'disabled' : '' ?>>
                <i class="fas fa-bolt"></i> Buy Now
              </button>
              <button type="button" class="bc-action-btn bc-wish-btn <?= $isWishlisted ? 'is-saved' : '' ?>" data-wish-id="<?= $product_id ?>" onclick="bcToggleWishlist(<?= $product_id ?>, this)" title="Save to Wishlist">
                <i class="<?= $isWishlisted ? 'fas' : 'far' ?> fa-heart"></i>
              </button>
            </div>
          </div>
        </div>

        <!-- Share Actions -->
        <div class="d-flex flex-wrap gap-2 mb-3">
          <a href="https://wa.me/?text=<?= urlencode($product['name'] . ' on ButterCrunch: ' . $shareUrl) ?>" target="_blank" rel="noopener" class="bc-btn bc-btn-outline bc-btn-sm">
            <i class="fab fa-whatsapp text-success"></i> Share on WhatsApp
          </a>
          <button type="button" class="bc-btn bc-btn-outline bc-btn-sm" onclick="navigator.clipboard?.writeText('<?= sanitize($shareUrl) ?>');bcToast('Product link copied!')">
            <i class="fas fa-link"></i> Copy Link
          </button>
        </div>

        <!-- Delivery PIN Code Checker -->
        <div class="p-3 rounded-4 border mb-3" style="background:var(--bc-surface-alt);">
          <strong class="small d-block mb-2"><i class="fas fa-truck-fast text-warning me-1"></i> Check Delivery &amp; Estimated Date</strong>
          <form id="pdpPinForm" class="d-flex gap-2">
            <input type="text" id="pdpPinInput" class="form-control form-control-sm" maxlength="6" pattern="[1-9][0-9]{5}" placeholder="Enter 6-digit PIN (e.g. 394190)" value="<?= sanitize($_SESSION['delivery_pincode']['pincode'] ?? '') ?>" required>
            <button type="submit" class="bc-btn bc-btn-primary bc-btn-sm">Check</button>
          </form>
          <div id="pdpPinResult" class="small mt-2">
            <?php if (!empty($_SESSION['delivery_pincode']['message'])): ?>
              <span class="text-success fw-semibold"><i class="fas fa-circle-check me-1"></i><?= sanitize($_SESSION['delivery_pincode']['message']) ?></span>
            <?php endif; ?>
          </div>
        </div>

        <!-- Available Coupons -->
        <?php if ($activeCoupons): ?>
        <div class="p-3 rounded-4 border">
          <strong class="small d-block mb-2"><i class="fas fa-ticket text-warning me-1"></i> Available Bakery Coupons</strong>
          <div class="d-flex flex-wrap gap-2">
            <?php foreach ($activeCoupons as $cp): ?>
              <span class="badge bg-warning-subtle text-dark border border-warning px-2 py-1">
                <code><?= sanitize($cp['code']) ?></code> · <?= (float)$cp['discount_percentage'] ?>% off (Min ₹<?= number_format((float)$cp['min_order_amount'], 0) ?>)
              </span>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- FOOD-SPECIFIC INFORMATION & SPECIFICATIONS TABS -->
  <div class="bc-panel mb-5">
    <ul class="nav nav-tabs mb-3" role="tablist">
      <li class="nav-item"><button class="nav-link active fw-bold" data-bs-toggle="tab" data-bs-target="#tabIngredients" type="button">Ingredients &amp; Allergens</button></li>
      <li class="nav-item"><button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#tabNutrition" type="button">Nutrition Facts</button></li>
      <li class="nav-item"><button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#tabStorage" type="button">Storage, Shelf Life &amp; FSSAI</button></li>
    </ul>
    <div class="tab-content p-2">
      <div class="tab-pane fade show active" id="tabIngredients">
        <?php if (!empty($product['ingredients'])): ?>
          <p class="mb-2"><?= nl2br(sanitize($product['ingredients'])) ?></p>
        <?php else: ?>
          <p class="text-muted mb-2">Ingredient breakdown has not been added to this item's label yet.</p>
        <?php endif; ?>
        <?php if (!empty($product['allergens'])): ?>
          <div class="alert alert-warning border-0 rounded-3 small mb-0">
            <strong>Allergen Information:</strong> <?= sanitize($product['allergens']) ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="tab-pane fade" id="tabNutrition">
        <?php
        $nutrCards = array_filter([
            'Calories' => $product['calories_kcal'] ?? '',
            'Protein' => $product['protein_g'] ?? '',
            'Sugar' => $product['sugar_g'] ?? '',
            'Total Fat' => $product['fat_g'] ?? '',
            'Carbohydrates' => $product['carbs_g'] ?? '',
        ]);
        if ($nutrCards): ?>
          <div class="row g-2 mb-3">
            <?php foreach ($nutrCards as $nk => $nv): ?>
              <div class="col-6 col-md-2"><div class="p-2 rounded-3 border text-center"><small class="text-muted d-block"><?= $nk ?></small><strong><?= sanitize($nv) ?></strong></div></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if (!empty($product['nutrition_facts'])): ?>
          <p class="mb-0"><?= nl2br(sanitize($product['nutrition_facts'])) ?></p>
        <?php elseif (!$nutrCards): ?>
          <p class="text-muted mb-0">Nutritional label details have not been recorded for this product yet.</p>
        <?php endif; ?>
      </div>

      <div class="tab-pane fade" id="tabStorage">
        <div class="row g-3 small">
          <div class="col-md-6"><strong>Dietary Classification:</strong> <?= !empty($product["eggless_verified"]) && !empty($product["is_eggless"]) ? "Eggless" : "Check the pack label" ?></div>
          <?php if (!empty($product['storage_instructions'])): ?><div class="col-md-6"><strong>Storage:</strong> <?= sanitize($product['storage_instructions']) ?></div><?php endif; ?>
          <?php if (!empty($product['shelf_life'])): ?><div class="col-md-6"><strong>Shelf Life:</strong> <?= sanitize($product['shelf_life']) ?></div><?php endif; ?>
          <?php if (!empty($product['mfg_info'])): ?><div class="col-md-6"><strong>Manufacturing Info:</strong> <?= sanitize($product['mfg_info']) ?></div><?php endif; ?>
          <?php if (!empty($product['expiry_info'])): ?><div class="col-md-6"><strong>Best Before / Expiry:</strong> <?= sanitize($product['expiry_info']) ?></div><?php endif; ?>
          <?php $fssaiVal = trim((string)($product['fssai_no'] ?: bc_setting('bakery_fssai', ''))); if ($fssaiVal !== ''): ?>
            <div class="col-md-6"><strong>FSSAI License:</strong> <?= sanitize($fssaiVal) ?></div>
          <?php endif; ?>
          <?php foreach ($specs as $sp): ?>
            <div class="col-md-6"><strong><?= sanitize($sp['spec_key']) ?>:</strong> <?= sanitize($sp['spec_value']) ?></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- FREQUENTLY BOUGHT TOGETHER -->
  <?php if ($fbt): ?>
  <section class="bc-section pt-0">
    <div class="bc-panel">
      <div class="bc-section-head mb-3">
        <div><span class="bc-eyebrow">COMPLETE YOUR TEA BREAK</span><h2 class="bc-section-title">Frequently Bought Together</h2></div>
        <button type="button" class="bc-btn bc-btn-gold bc-btn-sm" onclick="pdpAddBundle([<?= $product_id ?>, <?= implode(',', array_map(fn($x) => (int)$x['id'], $fbt)) ?>])">
          Add Bundle to Bag
        </button>
      </div>
      <div class="row g-3 align-items-center">
        <div class="col-md-4">
          <div class="p-3 rounded-4 border d-flex align-items-center gap-3">
            <img src="<?= bc_image_url($product['image']) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:10px;">
            <div><strong class="small d-block"><?= sanitize($product['name']) ?></strong><span class="small fw-bold"><?= CURRENCY . number_format($effPrice, 2) ?></span></div>
          </div>
        </div>
        <?php foreach ($fbt as $fb): ?>
        <div class="col-md-4">
          <div class="p-3 rounded-4 border d-flex align-items-center gap-3">
            <img src="<?= bc_image_url($fb['image']) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:10px;">
            <div><a href="product-details.php?id=<?= (int)$fb['id'] ?>" class="small fw-bold d-block"><?= sanitize($fb['name']) ?></a><span class="small fw-bold"><?= CURRENCY . number_format(bc_effective_price($fb), 2) ?></span></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- CUSTOMER REVIEWS & Q&A -->
  <section id="reviews" class="bc-section pt-0">
    <div class="row g-4">
      <div class="col-lg-5">
        <div class="bc-panel h-100 mb-0">
          <span class="bc-eyebrow">VERIFIED RATINGS</span>
          <h3 class="mb-3">Customer Reviews</h3>
          <div class="d-flex align-items-center gap-3 mb-3">
            <div class="display-4 fw-bold"><?= (int)$allStats['cnt'] > 0 ? number_format((float)$allStats['avg_r'], 1) : '—' ?></div>
            <div>
              <div class="text-warning fs-5">
                <?php $rInt = (int)round((float)$allStats['avg_r']); echo str_repeat('★', $rInt) . str_repeat('☆', 5 - $rInt); ?>
              </div>
              <small class="text-muted">Based on <?= (int)$allStats['cnt'] ?> real <?= (int)$allStats['cnt'] === 1 ? 'review' : 'reviews' ?></small>
            </div>
          </div>

          <!-- Rating Distribution Chart -->
          <?php $totR = max(1, (int)$allStats['cnt']); foreach ($ratingDist as $star => $cnt): $w = (int)round(($cnt / $totR) * 100); ?>
            <div class="d-flex align-items-center gap-2 small mb-1">
              <span style="width:32px;"><?= $star ?> ★</span>
              <div class="bc-progress-track flex-grow-1 m-0"><div class="bc-progress-fill" style="width:<?= (int)$allStats['cnt'] ? $w : 0 ?>%"></div></div>
              <span style="width:28px;" class="text-end text-muted"><?= $cnt ?></span>
            </div>
          <?php endforeach; ?>

          <hr class="my-4">
          <?php if ($canReview): ?>
            <h5 class="mb-2"><?= $myReview ? 'Edit Your Review' : 'Write a Verified Review' ?></h5>
            <form method="POST" enctype="multipart/form-data" class="d-grid gap-2">
              <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
              <input type="hidden" name="pdp_action" value="save_review">
              <select name="rating" class="form-select form-select-sm" required>
                <?php for ($s = 5; $s >= 1; $s--): ?>
                  <option value="<?= $s ?>" <?= ((int)($myReview['rating'] ?? 5) === $s) ? 'selected' : '' ?>><?= $s ?> Stars</option>
                <?php endfor; ?>
              </select>
              <input type="text" name="review_title" class="form-control form-control-sm" maxlength="140" placeholder="Review headline (optional)" value="<?= sanitize($myReview['title'] ?? '') ?>">
              <textarea name="review_body" class="form-control form-control-sm" rows="3" maxlength="1000" required placeholder="Share freshness, taste & packaging feedback..."><?= sanitize($myReview['comment'] ?? '') ?></textarea>
              <label class="small text-muted">Optional Photo (JPG/PNG/WEBP): <input type="file" name="review_photo" accept="image/*" class="form-control form-control-sm mt-1"></label>
              <div class="d-flex gap-2">
                <button type="submit" class="bc-btn bc-btn-gold bc-btn-sm flex-grow-1"><?= $myReview ? 'Update Review' : 'Submit Review' ?></button>
              </div>
            </form>
            <?php if ($myReview): ?>
              <form method="POST" class="mt-2" onsubmit="return confirm('Delete your review?')">
                <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
                <input type="hidden" name="pdp_action" value="delete_review">
                <button type="submit" class="btn btn-link btn-sm text-danger p-0">Delete my review</button>
              </form>
            <?php endif; ?>
          <?php elseif ($uid): ?>
            <p class="small text-muted mb-0">Verified Purchase Badge: Reviews can be submitted once your order containing this product is marked <strong>Delivered</strong>.</p>
          <?php else: ?>
            <p class="small text-muted mb-0"><a href="login.php" class="fw-bold" style="color:var(--bc-caramel);">Sign in</a> after a delivered purchase to share your review.</p>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-lg-7">
        <div class="bc-panel mb-4">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="m-0">Verified Feedback</h4>
            <form method="get" class="d-flex gap-2">
              <input type="hidden" name="id" value="<?= $product_id ?>">
              <select name="rev_filter" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="all" <?= $revFilter === 'all' ? 'selected' : '' ?>>All Stars</option>
                <option value="photos" <?= $revFilter === 'photos' ? 'selected' : '' ?>>With Photos</option>
                <?php for ($s = 5; $s >= 1; $s--): ?>
                  <option value="<?= $s ?>" <?= $revFilter === (string)$s ? 'selected' : '' ?>><?= $s ?> Stars</option>
                <?php endfor; ?>
              </select>
              <select name="rev_sort" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="newest" <?= $revSort === 'newest' ? 'selected' : '' ?>>Newest</option>
                <option value="helpful" <?= $revSort === 'helpful' ? 'selected' : '' ?>>Most Helpful</option>
                <option value="highest" <?= $revSort === 'highest' ? 'selected' : '' ?>>Highest Rated</option>
                <option value="lowest" <?= $revSort === 'lowest' ? 'selected' : '' ?>>Lowest Rated</option>
              </select>
            </form>
          </div>

          <?php if (!$reviews): ?>
            <div class="bc-empty-state py-4"><i class="far fa-comment-dots"></i><p class="mb-0">No matching reviews yet.</p></div>
          <?php else: foreach ($reviews as $rv): ?>
            <article class="border-bottom py-3">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <div class="d-flex align-items-center gap-2">
                  <strong><?= sanitize($rv['author_name']) ?></strong>
                  <?php if ($rv['verified_purchase']): ?><span class="badge bg-success-subtle text-success rounded-pill">Verified Purchase</span><?php endif; ?>
                </div>
                <small class="text-muted"><?= date('d M Y', strtotime($rv['created_at'])) ?></small>
              </div>
              <div class="text-warning small mb-1"><?= str_repeat('★', (int)$rv['rating']) ?><?= str_repeat('☆', 5 - (int)$rv['rating']) ?></div>
              <?php if (!empty($rv['title'])): ?><strong class="d-block small mb-1"><?= sanitize($rv['title']) ?></strong><?php endif; ?>
              <p class="small mb-2"><?= nl2br(sanitize($rv['comment'])) ?></p>
              <?php if (!empty($rv['photo'])): ?>
                <img src="<?= bc_image_url($rv['photo']) ?>" alt="Customer photo" class="rounded-3 mb-2" style="width:90px;height:90px;object-fit:cover;cursor:pointer;" onclick="window.open(this.src)">
              <?php endif; ?>
              <?php if (!empty($rv['admin_reply'])): ?>
                <div class="p-2 rounded-3 small mb-2" style="background:var(--bc-surface-alt);">
                  <strong>ButterCrunch Bakery Reply:</strong> <?= sanitize($rv['admin_reply']) ?>
                </div>
              <?php endif; ?>
              <div class="d-flex gap-3 small">
                <button type="button" class="btn btn-link btn-sm p-0 text-muted" onclick="pdpHelpful(<?= (int)$rv['id'] ?>, this)">
                  <i class="far fa-thumbs-up"></i> Helpful (<span><?= (int)$rv['helpful_count'] ?></span>)
                </button>
                <button type="button" class="btn btn-link btn-sm p-0 text-muted" onclick="pdpReportReview(<?= (int)$rv['id'] ?>)">Report</button>
              </div>
            </article>
          <?php endforeach; endif; ?>
        </div>

        <!-- Customer Questions & Answers -->
        <div class="bc-panel mb-0">
          <h4 class="mb-3">Questions &amp; Answers</h4>
          <?php if ($uid): ?>
          <form method="POST" class="d-flex gap-2 mb-3">
            <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="pdp_action" value="ask_question">
            <input type="text" name="question" class="form-control form-control-sm" maxlength="500" required placeholder="Ask a question about ingredients, shelf life, or gifting...">
            <button type="submit" class="bc-btn bc-btn-primary bc-btn-sm">Ask</button>
          </form>
          <?php else: ?>
            <p class="small text-muted mb-3"><a href="login.php" style="color:var(--bc-caramel);font-weight:600;">Sign in</a> to ask a question about this product.</p>
          <?php endif; ?>

          <?php if (!$qas): ?>
            <p class="small text-muted mb-0">No questions asked yet.</p>
          <?php else: foreach ($qas as $qa): ?>
            <div class="border-top py-2 small">
              <div class="fw-bold">Q: <?= sanitize($qa['question']) ?></div>
              <div class="text-muted">Asked by <?= sanitize($qa['asker_name']) ?> · <?= date('d M Y', strtotime($qa['created_at'])) ?></div>
              <?php if (!empty($qa['answer'])): ?>
                <div class="mt-1 p-2 rounded-3" style="background:var(--bc-surface-alt);"><strong>A:</strong> <?= sanitize($qa['answer']) ?></div>
              <?php endif; ?>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>
  </section>

  <!-- SIMILAR & RECENTLY VIEWED -->
  <?php if ($similar): ?>
  <section class="bc-section pt-0">
    <div class="bc-section-head"><div><span class="bc-eyebrow">YOU MIGHT ALSO LOVE</span><h2 class="bc-section-title">Similar Cookies</h2></div></div>
    <div class="bc-product-grid"><?php foreach ($similar as $sp) bc_render_product_card($sp, $wishIds); ?></div>
  </section>
  <?php endif; ?>
</main>

<!-- Sticky Mobile Add to Cart Bar -->
<?php if ((int)$product['stock'] > 0): ?>
<div id="pdpStickyBar" class="bc-pdp-sticky d-md-none">
  <div style="min-width:0;">
    <div class="small fw-bold text-truncate"><?= sanitize($product['name']) ?></div>
    <div class="fw-bold" id="pdpStickyPrice" style="color:var(--bc-crimson);"><?= CURRENCY . number_format($effPrice, 2) ?></div>
  </div>
  <button type="button" class="bc-btn bc-btn-gold bc-btn-sm flex-shrink-0" onclick="pdpAddToCart()">+ Add to Bag</button>
</div>
<?php endif; ?>

<!-- Fullscreen Lightbox Modal -->
<dialog id="pdpLightbox" class="bc-modal" style="width:min(900px,95vw);">
  <div class="bc-modal-head"><h4 class="m-0"><?= sanitize($product['name']) ?></h4><button type="button" class="bc-close-x" onclick="this.closest('dialog').close()">×</button></div>
  <div class="bc-modal-body text-center"><img id="pdpLightboxImg" src="" alt="" class="img-fluid rounded-3" style="max-height:75vh;"></div>
</dialog>

<script>
const pdpMedia = <?= json_encode($media_list, JSON_HEX_TAG | JSON_HEX_APOS) ?>;
let pdpState = {
  pid: <?= $product_id ?>,
  vid: <?= $variants ? (int)$variants[0]['id'] : 0 ?>,
  price: <?= $variants ? bc_effective_price($variants[0]) : $effPrice ?>,
  stock: <?= $variants ? (int)$variants[0]['stock'] : (int)$product['stock'] ?>,
  qty: 1,
  curIdx: 0
};

function pdpSwitchMedia(idx) {
  pdpState.curIdx = idx;
  const item = pdpMedia[idx];
  const stage = document.getElementById('pdpStageInner');
  if (!item || !stage) return;
  document.querySelectorAll('.pdp-thumb').forEach((b, i) => {
    b.classList.toggle('border-warning', i === idx);
    b.classList.toggle('border-2', i === idx);
  });
  if (item.type === 'image') {
    stage.innerHTML = `<img id="mainMediaImg" src="${item.src}" onerror="this.src='assets/placeholder.svg'" alt="" class="img-fluid" style="max-height:440px;object-fit:contain;cursor:zoom-in;transition:transform 0.3s ease;">`;
  } else if (item.type === 'video') {
    stage.innerHTML = `<video controls autoplay muted class="w-100 rounded-3" style="max-height:440px;"><source src="${item.src}"></video>`;
  } else {
    stage.innerHTML = `<iframe src="${item.src}" class="w-100 rounded-3" style="height:380px;border:0;" allowfullscreen></iframe>`;
  }
}

// Swipeable mobile gallery
(() => {
  const stage = document.getElementById('pdpMainStage');
  let startX = 0;
  stage?.addEventListener('touchstart', e => { startX = e.touches[0].clientX; }, { passive: true });
  stage?.addEventListener('touchend', e => {
    const dx = e.changedTouches[0].clientX - startX;
    if (Math.abs(dx) > 45 && pdpMedia.length > 1) {
      const next = dx < 0 ? (pdpState.curIdx + 1) % pdpMedia.length : (pdpState.curIdx - 1 + pdpMedia.length) % pdpMedia.length;
      pdpSwitchMedia(next);
    }
  });
})();

function pdpOpenLightbox() {
  const img = document.getElementById('mainMediaImg');
  if (!img) return;
  document.getElementById('pdpLightboxImg').src = img.src;
  document.getElementById('pdpLightbox').showModal();
}

function pdpToggleInsideView() {
  const nextIdx = pdpState.curIdx === 0 ? 1 : 0;
  pdpSwitchMedia(nextIdx);
  const btn = document.getElementById('pdpCrackToggle');
  if (btn) btn.innerHTML = nextIdx === 1 ? '<i class="fas fa-rotate-left"></i> Exterior View' : '<i class="fas fa-cookie-bite"></i> Inside Reveal';
}

function pdpSelectVariant(btn) {
  document.querySelectorAll('#pdpVariants button').forEach(b => b.classList.remove('is-active'));
  btn.classList.add('is-active');
  pdpState.vid = parseInt(btn.dataset.vid, 10);
  pdpState.price = parseFloat(btn.dataset.price);
  pdpState.stock = parseInt(btn.dataset.stock, 10);
  pdpState.qty = 1;
  document.getElementById('pdpLivePrice').textContent = '₹' + pdpState.price.toFixed(2);
  document.getElementById('pdpPackWeight').textContent = btn.dataset.weight;
  document.getElementById('pdpQtyVal').textContent = '1';
  document.getElementById('pdpCalcTotal').textContent = 'Total: ₹' + pdpState.price.toFixed(2);
  const sb = document.getElementById('pdpStockBadge');
  const addB = document.getElementById('pdpAddBtn');
  const buyB = document.getElementById('pdpBuyBtn');
  if (pdpState.stock > 0) {
    sb.innerHTML = `<span class="badge bg-success-subtle text-success border border-success px-3 py-2 rounded-pill"><i class="fas fa-circle-check me-1"></i> In Stock (${pdpState.stock} packs available)</span>`;
    addB.disabled = false; buyB.disabled = false;
  } else {
    sb.innerHTML = `<span class="badge bg-danger-subtle text-danger border border-danger px-3 py-2 rounded-pill"><i class="fas fa-circle-xmark me-1"></i> Out of Stock</span>`;
    addB.disabled = true; buyB.disabled = true;
  }
}

function pdpQty(delta) {
  const next = pdpState.qty + delta;
  if (next < 1 || next > Math.max(1, pdpState.stock)) return;
  pdpState.qty = next;
  document.getElementById('pdpQtyVal').textContent = String(next);
  document.getElementById('pdpCalcTotal').textContent = 'Total: ₹' + (pdpState.price * next).toFixed(2);
}

function pdpAddToCart() { bcAddToCart(pdpState.pid, pdpState.qty, pdpState.vid, document.getElementById('pdpAddBtn')); }
function pdpBuyNow() { bcBuyNow(pdpState.pid, pdpState.qty, pdpState.vid); }
async function pdpAddBundle(ids) {
  for (const id of ids) { await bcAddToCart(id, 1, 0, null, false); }
  bcOpenMiniCart();
}

document.getElementById('pdpPinForm')?.addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData();
  fd.append('action', 'check_pincode');
  fd.append('pincode', document.getElementById('pdpPinInput').value.trim());
  const res = await fetch('ajax-handler.php', { method: 'POST', body: fd });
  const data = await res.json();
  const out = document.getElementById('pdpPinResult');
  out.innerHTML = data.serviceable
    ? `<span class="text-success fw-semibold"><i class="fas fa-circle-check me-1"></i>${data.message}${data.express_available ? ' · Express delivery available!' : ''}</span>`
    : `<span class="text-danger fw-semibold">${data.message}</span>`;
});

async function pdpHelpful(rid, btn) {
  const fd = new FormData();
  fd.append('action', 'helpful_review'); fd.append('csrf_token','<?=get_csrf_token()?>');
  fd.append('review_id', rid);
  const res = await fetch('ajax-handler.php', { method: 'POST', body: fd });
  const d = await res.json();
  if (d.status === 'success') btn.querySelector('span').textContent = d.helpful_count;
  else bcToast(d.message || 'Sign in to vote.', 'error');
}

async function pdpReportReview(rid) {
  const reason = prompt('Reason for reporting this review:');
  if (!reason) return;
  const fd = new FormData();
  fd.append('action', 'report_review'); fd.append('csrf_token','<?=get_csrf_token()?>');
  fd.append('review_id', rid);
  fd.append('reason', reason);
  const res = await fetch('ajax-handler.php', { method: 'POST', body: fd });
  const d = await res.json();
  bcToast(d.message || 'Reported.', d.status === 'success' ? 'success' : 'error');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

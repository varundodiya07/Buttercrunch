<?php
require_once __DIR__ . '/config/config.php';

$pageTitle = 'Shop Artisan Biscuits & Cookies · ButterCrunch';
require_once __DIR__ . '/includes/header.php';

$categories = bcq("SELECT c.*, COUNT(p.id) AS prod_count FROM categories c JOIN products p ON p.category_id=c.id GROUP BY c.id ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC);
$weights = bcq("SELECT DISTINCT weight FROM products WHERE weight<>'' ORDER BY weight")->fetchAll(PDO::FETCH_COLUMN);
$flavours = bcq("SELECT DISTINCT flavour FROM products WHERE flavour IS NOT NULL AND flavour<>'' ORDER BY flavour")->fetchAll(PDO::FETCH_COLUMN);
$recentProducts = bc_get_recent_products(4);
$wishIds = is_logged_in() ? array_map('intval', bcq('SELECT product_id FROM wishlist WHERE user_id=?', [$_SESSION['user_id']])->fetchAll(PDO::FETCH_COLUMN)) : [];

// Initial server-rendered query (matches AJAX filter logic for instant SSR + SEO)
$q = trim((string)($_GET['search'] ?? ''));
$cat = trim((string)($_GET['category'] ?? ''));
$sort = $_GET['sort'] ?? 'popularity';
$min = filter_var($_GET['min'] ?? '', FILTER_VALIDATE_FLOAT);
$max = filter_var($_GET['max'] ?? '', FILTER_VALIDATE_FLOAT);
$flavour = trim((string)($_GET['flavour'] ?? ''));
$weight = trim((string)($_GET['weight'] ?? ''));
$ingredient = trim((string)($_GET['ingredient'] ?? ''));
$minRating = filter_var($_GET['rating'] ?? '', FILTER_VALIDATE_FLOAT);
$minDisc = filter_var($_GET['discount'] ?? '', FILTER_VALIDATE_INT);

$likeOp = $pdo && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'ILIKE' : 'LIKE';
$where = ['1=1'];
$args = [];
if ($q !== '') {
    $where[] = "(p.name {$likeOp} ? OR p.description {$likeOp} ? OR p.ingredients {$likeOp} ? OR COALESCE(p.flavour,'') {$likeOp} ? OR c.name {$likeOp} ?)";
    array_push($args, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($cat !== '') { $where[] = "c.slug = ?"; $args[] = $cat; }
if ($flavour !== '') { $where[] = "(COALESCE(p.flavour,'') {$likeOp} ? OR p.name {$likeOp} ?)"; array_push($args, "%$flavour%", "%$flavour%"); }
if ($weight !== '') { $where[] = "p.weight = ?"; $args[] = $weight; }
if ($ingredient !== '') { $where[] = "p.ingredients {$likeOp} ?"; $args[] = "%$ingredient%"; }
if ($min !== false && $min > 0) { $where[] = "COALESCE(NULLIF(p.discount_price,0),p.price) >= ?"; $args[] = $min; }
if ($max !== false && $max > 0) { $where[] = "COALESCE(NULLIF(p.discount_price,0),p.price) <= ?"; $args[] = $max; }
if (!empty($_GET['stock'])) $where[] = "p.stock > 0";
if (!empty($_GET['featured'])) $where[] = "p.featured = 1";
if (!empty($_GET['best_seller'])) $where[] = "p.best_seller = 1";
if (!empty($_GET['sale'])) $where[] = "p.discount_price > 0 AND p.discount_price < p.price";
if (!empty($_GET['eggless'])) $where[] = "p.eggless_verified = 1 AND p.is_eggless = 1";
if (!empty($_GET['sugar_free'])) $where[] = "p.is_sugar_free = 1";
if (!empty($_GET['gluten_free'])) $where[] = "p.is_gluten_free = 1";
if (!empty($_GET['combo'])) $where[] = "p.is_combo = 1";
if (!empty($_GET['family_pack'])) $where[] = "p.is_family_pack = 1";
if (!empty($_GET['gift_hamper'])) $where[] = "p.is_gift_hamper = 1";
if ($minDisc !== false && $minDisc > 0) { $where[] = "p.discount_price > 0 AND ((p.price - p.discount_price) / p.price * 100) >= ?"; $args[] = $minDisc; }
if ($minRating !== false && $minRating > 0) { $where[] = "COALESCE((SELECT AVG(rating) FROM reviews WHERE product_id=p.id AND status='approved'), 0) >= ?"; $args[] = $minRating; }

$orderSql = match ($sort) {
    'best_selling'     => "sold_units DESC, p.best_seller DESC, p.id DESC",
    'price_low'        => "effective ASC, p.id DESC",
    'price_high'       => "effective DESC, p.id DESC",
    'rating'           => "avg_rating DESC, review_count DESC, p.id DESC",
    'newest'           => "p.id DESC",
    'highest_discount' => "disc_pct DESC, p.id DESC",
    'alphabetical'     => "p.name ASC",
    default            => "(p.views_count + sold_units * 3 + p.best_seller * 10) DESC, p.id DESC"
};
$whereStr = implode(' AND ', $where);
$totalCount = (int)bcq("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE $whereStr", $args)->fetchColumn();
$rows = bcq("SELECT p.*, c.name AS category_name, c.slug AS category_slug,
             COALESCE(NULLIF(p.discount_price,0),p.price) AS effective,
             CASE WHEN p.discount_price>0 AND p.discount_price<p.price THEN ((p.price-p.discount_price)/p.price*100) ELSE 0 END AS disc_pct,
             COALESCE((SELECT SUM(oi.quantity) FROM order_items oi WHERE oi.product_id=p.id), 0) AS sold_units,
             (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
             (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
             FROM products p LEFT JOIN categories c ON c.id=p.category_id
             WHERE $whereStr ORDER BY $orderSql LIMIT 12", $args)->fetchAll(PDO::FETCH_ASSOC);
?>

<main class="bc-wrap bc-section">
  <div class="bc-page-banner">
    <div>
      <span class="bc-eyebrow">ARTISAN BAKERY CATALOGUE</span>
      <h1>FRESH BISCUITS &amp; SIGNATURE COOKIES</h1>
      <p>Filter by flavour, pack size, dietary preference, or price — updated live without page reloads.</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <span id="bcCatalogCount" class="badge rounded-pill px-3 py-2" style="background:rgba(255,255,255,0.16);color:#FFD329;font-size:12.5px;"><?= $totalCount ?> products found</span>
      <button type="button" class="bc-btn bc-btn-gold bc-btn-sm d-lg-none" data-bs-toggle="collapse" data-bs-target="#bcFilterCol">
        <i class="fas fa-sliders"></i> Filters
      </button>
      <div class="btn-group" role="group" aria-label="View toggle">
        <button type="button" class="bc-btn bc-btn-gold bc-btn-sm is-active" id="bcGridBtn" title="Grid View"><i class="fas fa-grip"></i></button>
        <button type="button" class="bc-btn bc-btn-outline bc-btn-sm" id="bcListBtn" title="List View"><i class="fas fa-list"></i></button>
      </div>
    </div>
  </div>

  <div class="row g-4 align-items-start">
    <!-- Filter Sidebar -->
    <aside class="col-lg-3 collapse d-lg-block" id="bcFilterCol">
      <form id="bcCatalogFilters" class="bc-panel">
        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
          <h4 class="m-0 fs-5">Refine Selection</h4>
          <a href="products.php" class="small fw-semibold" style="color:var(--bc-caramel);">Reset</a>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-bold">Search / Ingredient</label>
          <input type="search" name="search" class="form-control form-control-sm" value="<?= sanitize($q) ?>" placeholder="Cookie name or ingredient…">
        </div>

        <div class="mb-3">
          <label class="form-label small fw-bold">Category</label>
          <select name="category" class="form-select form-select-sm">
            <option value="">All Categories</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= sanitize($c['slug']) ?>" <?= $cat === $c['slug'] ? 'selected' : '' ?>>
                <?= sanitize($c['name']) ?> (<?= (int)$c['prod_count'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-bold">Min ₹</label>
            <input type="number" name="min" min="0" step="10" class="form-control form-control-sm" value="<?= $min ? (float)$min : '' ?>" placeholder="0">
          </div>
          <div class="col-6">
            <label class="form-label small fw-bold">Max ₹</label>
            <input type="number" name="max" min="0" step="10" class="form-control form-control-sm" value="<?= $max ? (float)$max : '' ?>" placeholder="2000">
          </div>
        </div>

        <?php if ($flavours): ?>
        <div class="mb-3">
          <label class="form-label small fw-bold">Flavour</label>
          <select name="flavour" class="form-select form-select-sm">
            <option value="">All Flavours</option>
            <?php foreach ($flavours as $fl): ?>
              <option value="<?= sanitize($fl) ?>" <?= $flavour === $fl ? 'selected' : '' ?>><?= sanitize($fl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>

        <div class="mb-3">
          <label class="form-label small fw-bold">Pack Weight</label>
          <select name="weight" class="form-select form-select-sm">
            <option value="">Any Weight</option>
            <?php foreach ($weights as $w): ?>
              <option value="<?= sanitize($w) ?>" <?= $weight === $w ? 'selected' : '' ?>><?= sanitize($w) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-bold">Ingredient Focus</label>
          <input type="text" name="ingredient" class="form-control form-control-sm" value="<?= sanitize($ingredient) ?>" placeholder="e.g. Oats, Butter, Almond">
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-bold">Min Rating</label>
            <select name="rating" class="form-select form-select-sm">
              <option value="">Any</option>
              <option value="4" <?= $minRating == 4 ? 'selected' : '' ?>>4★ &amp; up</option>
              <option value="3" <?= $minRating == 3 ? 'selected' : '' ?>>3★ &amp; up</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-bold">Discount</label>
            <select name="discount" class="form-select form-select-sm">
              <option value="">Any</option>
              <option value="10" <?= $minDisc == 10 ? 'selected' : '' ?>>10%+</option>
              <option value="20" <?= $minDisc == 20 ? 'selected' : '' ?>>20%+</option>
              <option value="30" <?= $minDisc == 30 ? 'selected' : '' ?>>30%+</option>
            </select>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-bold d-block">Dietary &amp; Availability</label>
          <div class="d-flex flex-column gap-1 small">
            <label><input type="checkbox" name="stock" value="1" <?= !empty($_GET['stock']) ? 'checked' : '' ?>> In Stock Only</label>
            <label><input type="checkbox" name="best_seller" value="1" <?= !empty($_GET['best_seller']) ? 'checked' : '' ?>> Bestsellers</label>
            <label><input type="checkbox" name="featured" value="1" <?= !empty($_GET['featured']) ? 'checked' : '' ?>> Featured</label>
            <label><input type="checkbox" name="sale" value="1" <?= !empty($_GET['sale']) ? 'checked' : '' ?>> On Sale</label>
            <label><input type="checkbox" name="eggless" value="1" <?= !empty($_GET['eggless']) ? 'checked' : '' ?>> 100% Eggless</label>
            <label><input type="checkbox" name="sugar_free" value="1" <?= !empty($_GET['sugar_free']) ? 'checked' : '' ?>> Sugar-Free</label>
            <label><input type="checkbox" name="gluten_free" value="1" <?= !empty($_GET['gluten_free']) ? 'checked' : '' ?>> Gluten-Free</label>
            <label><input type="checkbox" name="combo" value="1" <?= !empty($_GET['combo']) ? 'checked' : '' ?>> Combo Packs</label>
            <label><input type="checkbox" name="family_pack" value="1" <?= !empty($_GET['family_pack']) ? 'checked' : '' ?>> Family Packs</label>
            <label><input type="checkbox" name="gift_hamper" value="1" <?= !empty($_GET['gift_hamper']) ? 'checked' : '' ?>> Gift Hampers</label>
          </div>
        </div>

        <button type="submit" class="bc-btn bc-btn-primary w-100 bc-btn-sm">Apply Filters</button>
      </form>
    </aside>

    <!-- Main Product Grid -->
    <div class="col-lg-9">
      <div class="bc-panel py-3 px-3 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap gap-2">
          <a href="products.php" class="bc-chip-link <?= !$cat && empty($_GET['best_seller']) && empty($_GET['sale']) ? 'is-active' : '' ?>" style="padding:6px 14px;font-size:12.5px;">All</a>
          <?php foreach (array_slice($categories, 0, 5) as $c): ?>
            <a href="products.php?category=<?= urlencode($c['slug']) ?>" class="bc-chip-link <?= $cat === $c['slug'] ? 'is-active' : '' ?>" style="padding:6px 14px;font-size:12.5px;"><?= sanitize($c['name']) ?></a>
          <?php endforeach; ?>
        </div>
        <div class="d-flex align-items-center gap-2">
          <label for="bcSortSelect" class="small fw-semibold text-muted m-0">Sort:</label>
          <select id="bcSortSelect" class="form-select form-select-sm" style="width:auto;">
            <?php
            $sortLabels = [
                'popularity' => 'Popularity',
                'best_selling' => 'Best Selling',
                'price_low' => 'Price: Low to High',
                'price_high' => 'Price: High to Low',
                'rating' => 'Customer Rating',
                'newest' => 'Newest First',
                'highest_discount' => 'Highest Discount',
                'alphabetical' => 'Alphabetical (A–Z)'
            ];
            foreach ($sortLabels as $sk => $sv): ?>
              <option value="<?= $sk ?>" <?= $sort === $sk ? 'selected' : '' ?>><?= $sv ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div id="bcCatalogGrid" class="bc-product-grid">
        <?php if ($rows): ?>
          <?php foreach ($rows as $p) bc_render_product_card($p, $wishIds); ?>
        <?php else: ?>
          <div class="bc-empty-state" style="grid-column:1/-1;">
            <i class="fas fa-cookie-bite"></i>
            <p>No cookies matched those filters.</p>
            <a href="products.php" class="bc-btn bc-btn-primary bc-btn-sm">Reset All Filters</a>
          </div>
        <?php endif; ?>
      </div>

      <div id="bcLoadMoreWrap" class="text-center mt-4" style="<?= $totalCount > count($rows) ? '' : 'display:none;' ?>">
        <button type="button" id="bcLoadMoreBtn" class="bc-btn bc-btn-outline">Load More Cookies →</button>
      </div>
    </div>
  </div>

  <?php if ($recentProducts): ?>
  <section class="bc-section pb-0">
    <div class="bc-section-head">
      <div><span class="bc-eyebrow">YOUR HISTORY</span><h2 class="bc-section-title">Recently Viewed</h2></div>
    </div>
    <div class="bc-product-grid">
      <?php foreach ($recentProducts as $rp) bc_render_product_card($rp, $wishIds); ?>
    </div>
  </section>
  <?php endif; ?>
</main>

<script>
(() => {
  const form = document.getElementById('bcCatalogFilters');
  const sortEl = document.getElementById('bcSortSelect');
  const grid = document.getElementById('bcCatalogGrid');
  const countEl = document.getElementById('bcCatalogCount');
  const loadWrap = document.getElementById('bcLoadMoreWrap');
  const loadBtn = document.getElementById('bcLoadMoreBtn');
  let page = 1;

  function buildParams(targetPage) {
    const fd = new FormData(form);
    const params = new URLSearchParams();
    for (const [k, v] of fd.entries()) {
      if (String(v).trim() !== '') params.append(k, v);
    }
    params.set('sort', sortEl.value);
    params.set('page', String(targetPage));
    return params;
  }

  async function fetchCatalog(append = false) {
    if (!append) page = 1;
    const params = buildParams(page);
    const urlParams = new URLSearchParams(params);
    urlParams.delete('page');
    history.replaceState(null, '', 'products.php' + (urlParams.toString() ? '?' + urlParams.toString() : ''));

    if (!append) {
      grid.innerHTML = '<div class="bc-skeleton" style="height:320px;"></div>'.repeat(4);
    } else if (loadBtn) {
      loadBtn.disabled = true;
      loadBtn.textContent = 'Loading…';
    }

    const res = await fetch('ajax-handler.php?action=filter_catalog&' + params.toString());
    const data = await res.json();
    if (data.status === 'success') {
      countEl.textContent = `${data.total} products found`;
      if (append) {
        grid.insertAdjacentHTML('beforeend', data.html);
      } else {
        grid.innerHTML = data.html || '<div class="bc-empty-state" style="grid-column:1/-1;"><i class="fas fa-cookie-bite"></i><p>No cookies matched those filters.</p><a href="products.php" class="bc-btn bc-btn-primary bc-btn-sm">Reset Filters</a></div>';
      }
      loadWrap.style.display = data.has_more ? '' : 'none';
    }
    if (loadBtn) {
      loadBtn.disabled = false;
      loadBtn.textContent = 'Load More Cookies →';
    }
  }

  form.addEventListener('submit', (e) => { e.preventDefault(); fetchCatalog(false); });
  form.querySelectorAll('select, input[type="checkbox"]').forEach(el => {
    el.addEventListener('change', () => fetchCatalog(false));
  });
  sortEl.addEventListener('change', () => fetchCatalog(false));
  loadBtn?.addEventListener('click', () => { page++; fetchCatalog(true); });

  const gBtn = document.getElementById('bcGridBtn');
  const lBtn = document.getElementById('bcListBtn');
  gBtn?.addEventListener('click', () => { grid.classList.remove('is-list'); gBtn.classList.add('is-active'); lBtn.classList.remove('is-active'); });
  lBtn?.addEventListener('click', () => { grid.classList.add('is-list'); lBtn.classList.add('is-active'); gBtn.classList.remove('is-active'); });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

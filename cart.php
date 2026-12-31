<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/store.php';

$uid = is_logged_in() ? (int)$_SESSION['user_id'] : 0;
$message = '';
$error = '';
$undoItem = $_SESSION['cart_undo'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security token expired. Please refresh and try again.";
    } else {
        $act = $_POST['cart_action'] ?? '';
        $key = (string)($_POST['key'] ?? '');
        [$pid, $vid] = bc_parse_cart_key($key);

        if ($act === 'remove_item' && $key !== '' && isset($_SESSION['cart'][$key])) {
            $_SESSION['cart_undo'] = ['key' => $key, 'item' => $_SESSION['cart'][$key]];
            $undoItem = $_SESSION['cart_undo'];
            $name = $_SESSION['cart'][$key]['name'];
            unset($_SESSION['cart'][$key]);
            if ($uid > 0) bc_cart_remove_item($uid, $pid, $vid);
            $message = "Removed '{$name}' from your bag.";
        } elseif ($act === 'undo_remove' && !empty($_SESSION['cart_undo'])) {
            $u = $_SESSION['cart_undo'];
            $_SESSION['cart'][$u['key']] = $u['item'];
            [$upid, $uvid] = bc_parse_cart_key($u['key']);
            if ($uid > 0) bc_cart_persist_item($uid, $upid, $uvid, (int)$u['item']['quantity'], (float)$u['item']['price'], true);
            unset($_SESSION['cart_undo']);
            $undoItem = null;
            $message = "Restored item to your bag.";
        } elseif ($act === 'update_bag') {
            $qtys = $_POST['quantities'] ?? [];
            $selectedKeys = array_flip((array)($_POST['selected_keys'] ?? []));
            foreach ($_SESSION['cart'] ?? [] as $k => $entry) {
                [$kpid, $kvid] = bc_parse_cart_key($k);
                $isSel = isset($selectedKeys[$k]);
                $newQ = isset($qtys[$k]) ? (int)$qtys[$k] : (int)$entry['quantity'];
                if ($newQ <= 0) {
                    unset($_SESSION['cart'][$k]);
                    if ($uid > 0) bc_cart_remove_item($uid, $kpid, $kvid);
                } else {
                    $maxStock = (int)bcq("SELECT stock FROM products WHERE id=?", [$kpid])->fetchColumn();
                    if ($kvid > 0) {
                        $vs = bcq("SELECT stock FROM product_variants WHERE id=? AND product_id=?", [$kvid, $kpid])->fetchColumn();
                        if ($vs !== false) $maxStock = (int)$vs;
                    }
                    $finalQ = min($newQ, max(1, $maxStock));
                    $_SESSION['cart'][$k]['quantity'] = $finalQ;
                    $_SESSION['cart'][$k]['selected'] = $isSel;
                    if ($uid > 0) bc_cart_persist_item($uid, $kpid, $kvid, $finalQ, (float)$entry['price'], $isSel);
                }
            }
            $_SESSION['cart_gift_wrap'] = !empty($_POST['gift_wrap']);
            $_SESSION['cart_gift_message'] = trim(substr((string)($_POST['gift_message'] ?? ''), 0, 240));
            $message = "Shopping bag updated.";
        } elseif ($act === 'save_for_later' && $key !== '' && isset($_SESSION['cart'][$key])) {
            if (!$uid) {
                $error = "Please sign in to save items for later.";
            } else {
                bcq($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'INSERT INTO bc_saved_for_later (user_id, product_id, variant_id) VALUES (?,?,?) ON CONFLICT (user_id, product_id, variant_id) DO NOTHING' : 'INSERT IGNORE INTO bc_saved_for_later (user_id, product_id, variant_id) VALUES (?,?,?)', [$uid, $pid, $vid]);
                unset($_SESSION['cart'][$key]);
                bc_cart_remove_item($uid, $pid, $vid);
                $message = "Moved item to Saved for Later.";
            }
        } elseif ($act === 'move_to_wishlist' && $key !== '' && isset($_SESSION['cart'][$key])) {
            if (!$uid) {
                $error = "Please sign in to move items to your wishlist.";
            } else {
                bcq($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'INSERT INTO wishlist (user_id, product_id) VALUES (?,?) ON CONFLICT (user_id, product_id) DO NOTHING' : 'INSERT IGNORE INTO wishlist (user_id, product_id) VALUES (?,?)', [$uid, $pid]);
                unset($_SESSION['cart'][$key]);
                bc_cart_remove_item($uid, $pid, $vid);
                $message = "Moved item to your Wishlist.";
            }
        } elseif ($act === 'move_to_cart' && $uid > 0) {
            $mpid = (int)($_POST['product_id'] ?? 0);
            $mvid = (int)($_POST['variant_id'] ?? 0);
            $prod = bcq("SELECT * FROM products WHERE id=? LIMIT 1", [$mpid])->fetch(PDO::FETCH_ASSOC);
            if ($prod && (int)$prod['stock'] > 0) {
                $mk = bc_cart_key($mpid, $mvid);
                $price = bc_effective_price($prod);
                $_SESSION['cart'][$mk] = [
                    'id' => $mpid, 'variant_id' => $mvid, 'variant_label' => '',
                    'name' => $prod['name'], 'price' => $price, 'weight' => $prod['weight'],
                    'image' => $prod['image'], 'quantity' => 1, 'selected' => true
                ];
                bc_cart_persist_item($uid, $mpid, $mvid, 1, $price, true);
                bcq("DELETE FROM bc_saved_for_later WHERE user_id=? AND product_id=? AND variant_id=?", [$uid, $mpid, $mvid]);
                $message = "Moved '{$prod['name']}' back to your bag.";
            } else {
                $error = "Item is currently out of stock.";
            }
        } elseif ($act === 'remove_saved_later' && $uid > 0) {
            bcq("DELETE FROM bc_saved_for_later WHERE user_id=? AND product_id=? AND variant_id=?", [$uid, (int)($_POST['product_id'] ?? 0), (int)($_POST['variant_id'] ?? 0)]);
            $message = "Removed from Saved for Later.";
        } elseif ($act === 'apply_coupon') {
            $code = strtoupper(trim((string)($_POST['coupon_code'] ?? '')));
            $pre = bc_cart_details();
            $coupon = bcq("SELECT * FROM coupons WHERE code=? AND status='active' AND expiry_date>=CURRENT_DATE LIMIT 1", [$code])->fetch(PDO::FETCH_ASSOC);
            if (!$coupon) {
                $error = "Invalid or expired coupon code.";
            } elseif ($pre['subtotal'] < (float)$coupon['min_order_amount']) {
                $error = "Minimum order of ₹" . number_format((float)$coupon['min_order_amount'], 2) . " required for {$coupon['code']}.";
            } else {
                $_SESSION['coupon_code'] = $coupon['code'];
                $message = "Coupon {$coupon['code']} applied!";
            }
        } elseif ($act === 'remove_coupon') {
            unset($_SESSION['coupon_code'], $_SESSION['coupon_discount']);
            $message = "Coupon removed.";
        }
    }
}

$bag = bc_cart_details();
$savedLater = $uid ? bcq("SELECT s.*, p.name, p.price, p.discount_price, p.image, p.weight, p.stock
                          FROM bc_saved_for_later s JOIN products p ON p.id=s.product_id
                          WHERE s.user_id=? ORDER BY s.created_at DESC", [$uid])->fetchAll(PDO::FETCH_ASSOC) : [];

$recommended = bcq("SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id=p.id AND status='approved') AS avg_rating,
                    (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND status='approved') AS review_count
                    FROM products p LEFT JOIN categories c ON c.id=p.category_id
                    WHERE p.stock > 0 ORDER BY p.best_seller DESC, p.id DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);
$wishIds = $uid ? array_map('intval', bcq('SELECT product_id FROM wishlist WHERE user_id=?', [$uid])->fetchAll(PDO::FETCH_COLUMN)) : [];

$pageTitle = 'Shopping Bag · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>

<main class="bc-wrap bc-section">
  <div class="bc-section-head">
    <div>
      <span class="bc-eyebrow">BAKERY BAG</span>
      <h1 class="bc-section-title">Your Shopping Bag</h1>
    </div>
    <a href="products.php" class="bc-btn bc-btn-outline bc-btn-sm">← Continue Shopping</a>
  </div>

  <?php if ($message): ?>
    <div class="alert alert-success rounded-4 border-0 shadow-sm d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span><i class="fas fa-circle-check me-2"></i><?= sanitize($message) ?></span>
      <?php if ($undoItem): ?>
        <form method="POST" class="m-0">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <input type="hidden" name="cart_action" value="undo_remove">
          <button type="submit" class="bc-btn bc-btn-gold bc-btn-sm">Undo Removal</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($error): ?>
    <div class="alert alert-danger rounded-4 border-0 shadow-sm"><?= sanitize($error) ?></div>
  <?php endif; ?>

  <?php foreach ($bag['price_changes'] as $pc): ?>
    <div class="alert alert-info rounded-4 border-0 shadow-sm small">
      Price updated for <strong><?= sanitize($pc['name']) ?></strong>: ₹<?= number_format($pc['old'], 2) ?> → <strong>₹<?= number_format($pc['new'], 2) ?></strong>
    </div>
  <?php endforeach; ?>

  <?php foreach ($bag['stock_alerts'] as $sa): ?>
    <div class="alert alert-warning rounded-4 border-0 shadow-sm small"><?= sanitize($sa) ?></div>
  <?php endforeach; ?>

  <?php if ($bag['items']): ?>
  <div class="row g-4 align-items-start">
    <div class="col-lg-8">
      <!-- Free Delivery Progress -->
      <div class="bc-panel py-3 mb-3">
        <div class="d-flex justify-content-between align-items-center small fw-semibold">
          <span>
            <i class="fas fa-truck-fast text-warning me-2"></i>
            <?php if ($bag['remaining_for_free'] > 0): ?>
              Add <strong>₹<?= number_format($bag['remaining_for_free'], 2) ?></strong> more for <strong>FREE Standard Delivery</strong>
            <?php else: ?>
              <span class="text-success">You unlocked FREE Standard Delivery!</span>
            <?php endif; ?>
          </span>
          <span><?= $bag['free_progress'] ?>%</span>
        </div>
        <div class="bc-progress-track"><div class="bc-progress-fill" style="width:<?= $bag['free_progress'] ?>%"></div></div>
      </div>

      <!-- Bag Items Form -->
      <form method="POST" action="cart.php" id="bcCartForm" class="bc-panel">
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
        <input type="hidden" name="cart_action" value="update_bag">

        <?php foreach ($bag['items'] as $k => $it): ?>
          <div class="d-flex flex-wrap gap-3 py-3 border-bottom align-items-center">
            <input type="checkbox" name="selected_keys[]" value="<?= sanitize($k) ?>" class="form-check-input mt-0" <?= $it['selected'] ? 'checked' : '' ?> onchange="this.form.submit()" aria-label="Select <?= sanitize($it['name']) ?>">
            <a href="product-details.php?id=<?= $it['id'] ?>">
              <img src="<?= bc_image_url($it['image']) ?>" alt="<?= sanitize($it['name']) ?>" style="width:76px;height:76px;object-fit:cover;border-radius:14px;background:var(--bc-cream-soft);">
            </a>
            <div style="flex:1;min-width:190px;">
              <a href="product-details.php?id=<?= $it['id'] ?>" class="fw-bold d-block"><?= sanitize($it['name']) ?></a>
              <small class="text-muted d-block"><?= sanitize($it['variant_label'] ?: $it['weight']) ?> · <?= $it['stock'] > 0 ? $it['stock'] . ' in stock' : '<span class="text-danger">Out of stock</span>' ?></small>
              <div class="d-flex flex-wrap gap-3 mt-1 small">
                <button type="submit" formaction="cart.php" name="cart_action" value="save_for_later" onclick="document.getElementById('cartActionKey').value='<?= sanitize($k) ?>'" class="btn btn-link btn-sm p-0 text-muted">Save for later</button>
                <button type="submit" formaction="cart.php" name="cart_action" value="move_to_wishlist" onclick="document.getElementById('cartActionKey').value='<?= sanitize($k) ?>'" class="btn btn-link btn-sm p-0 text-muted">Move to wishlist</button>
                <button type="submit" formaction="cart.php" name="cart_action" value="remove_item" onclick="document.getElementById('cartActionKey').value='<?= sanitize($k) ?>'" class="btn btn-link btn-sm p-0 text-danger">Remove</button>
              </div>
            </div>
            <div class="d-flex align-items-center gap-2">
              <div class="bc-qty-ctrl">
                <button type="button" onclick="cartStepQty('<?= sanitize($k) ?>', -1)">−</button>
                <span><?= $it['quantity'] ?></span>
                <button type="button" onclick="cartStepQty('<?= sanitize($k) ?>', 1)">+</button>
              </div>
              <input type="hidden" name="quantities[<?= sanitize($k) ?>]" id="qty_<?= sanitize(md5($k)) ?>" value="<?= $it['quantity'] ?>">
            </div>
            <div class="text-end" style="min-width:95px;">
              <strong class="d-block">₹<?= number_format($it['line_total'], 2) ?></strong>
              <?php if ($it['line_savings'] > 0): ?><small class="text-success">Saved ₹<?= number_format($it['line_savings'], 2) ?></small><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <input type="hidden" name="key" id="cartActionKey" value="">

        <!-- Gift Wrapping & Message -->
        <div class="mt-3 p-3 rounded-4 border" style="background:var(--bc-surface-alt);">
          <label class="d-flex align-items-center gap-2 fw-semibold small mb-2">
            <input type="checkbox" name="gift_wrap" value="1" class="form-check-input mt-0" <?= $bag['gift_wrap'] ? 'checked' : '' ?> onchange="this.form.submit()">
            <span>Add Luxury Ribbon &amp; Gift Wrapping (+₹<?= number_format((float)bc_setting('gift_wrap_fee', 35), 2) ?>)</span>
          </label>
          <input type="text" name="gift_message" class="form-control form-control-sm" maxlength="240" placeholder="Optional gift note for your recipient..." value="<?= sanitize($bag['gift_message']) ?>">
        </div>

        <div class="d-flex justify-content-end mt-3">
          <button type="submit" class="bc-btn bc-btn-outline bc-btn-sm"><i class="fas fa-rotate"></i> Save Bag Preferences</button>
        </div>
      </form>

      <!-- Coupons Box -->
      <div class="bc-panel">
        <h5 class="mb-2"><i class="fas fa-ticket text-warning me-2"></i>Apply Coupon Code</h5>
        <?php if ($bag['best_coupon'] && $bag['coupon_code'] !== $bag['best_coupon']['code']): ?>
          <div class="p-2 px-3 rounded-3 mb-3 d-flex justify-content-between align-items-center small" style="background:var(--bc-surface-alt);border:1px dashed var(--bc-gold);">
            <span>Best available offer: <strong><?= sanitize($bag['best_coupon']['code']) ?></strong> (Save ₹<?= number_format($bag['best_coupon']['potential_discount'], 2) ?>)</span>
            <form method="POST" class="m-0">
              <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
              <input type="hidden" name="cart_action" value="apply_coupon">
              <input type="hidden" name="coupon_code" value="<?= sanitize($bag['best_coupon']['code']) ?>">
              <button type="submit" class="bc-btn bc-btn-gold bc-btn-sm">Apply</button>
            </form>
          </div>
        <?php endif; ?>

        <?php if ($bag['coupon_code']): ?>
          <div class="d-flex justify-content-between align-items-center p-3 rounded-3 border border-success">
            <div>
              <strong class="text-success">Applied: <?= sanitize($bag['coupon_code']) ?></strong>
              <small class="d-block text-muted">Discount: −₹<?= number_format($bag['discount'], 2) ?></small>
            </div>
            <form method="POST" class="m-0">
              <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
              <input type="hidden" name="cart_action" value="remove_coupon">
              <button type="submit" class="bc-btn bc-btn-outline bc-btn-sm">Remove</button>
            </form>
          </div>
        <?php else: ?>
          <form method="POST" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="cart_action" value="apply_coupon">
            <input type="text" name="coupon_code" class="form-control text-uppercase fw-bold" style="flex:1 1 180px;min-width:0;" placeholder="Enter coupon code (e.g. DELIGHT10)" required>
            <button type="submit" class="bc-btn bc-btn-primary">Apply</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <!-- Summary Sidebar -->
    <div class="col-lg-4">
      <div class="bc-ticket-card position-sticky" style="top:92px;">
        <div class="bc-ticket-head">
          <small>LIVE BAKERY RECEIPT</small>
          <h4>ORDER SUMMARY</h4>
        </div>
        <div class="bc-ticket-body">
          <div class="d-flex justify-content-between small mb-2"><span>Selected Items (<?= $bag['selected_count'] ?>)</span><strong>₹<?= number_format($bag['subtotal'], 2) ?></strong></div>
          <div class="d-flex justify-content-between small mb-2"><span>Standard Delivery</span><strong><?= $bag['shipping_fee'] > 0 ? '₹' . number_format($bag['shipping_fee'], 2) : '<span class="text-success">FREE</span>' ?></strong></div>
          <?php if ($bag['gift_wrap_fee'] > 0): ?><div class="d-flex justify-content-between small mb-2"><span>Gift Wrapping</span><strong>₹<?= number_format($bag['gift_wrap_fee'], 2) ?></strong></div><?php endif; ?>
          <?php if ($bag['discount'] > 0): ?><div class="d-flex justify-content-between small mb-2 text-success"><span>Coupon Savings</span><strong>−₹<?= number_format($bag['discount'], 2) ?></strong></div><?php endif; ?>
        </div>
        <div class="bc-ticket-foot">
          <div class="d-flex justify-content-between align-items-baseline mb-2">
            <strong class="small text-uppercase fw-bold">Total Payable</strong>
            <strong class="bc-ticket-total">₹<?= number_format($bag['grand_total'], 2) ?></strong>
          </div>
          <?php if ($bag['total_savings'] > 0): ?>
            <div class="small text-success fw-semibold mb-3"><i class="fas fa-sparkles me-1"></i>Total savings on this bag: ₹<?= number_format($bag['total_savings'], 2) ?></div>
          <?php endif; ?>
          <a href="checkout.php" class="bc-btn bc-btn-gold w-100 <?= $bag['selected_count'] <= 0 ? 'disabled' : '' ?>">Proceed to Checkout →</a>
        </div>
      </div>
    </div>
  </div>
  <?php else: ?>
    <div class="bc-empty-state">
      <i class="fas fa-cookie-bite"></i>
      <h3>Your Shopping Bag is Empty</h3>
      <p class="text-muted">Discover small-batch golden butter cookies and rich Belgian chocolate assortments.</p>
      <a href="products.php" class="bc-btn bc-btn-gold">Explore Cookies →</a>
    </div>
  <?php endif; ?>

  <?php if ($savedLater): ?>
  <section class="bc-section pb-0">
    <div class="bc-panel">
      <h4 class="mb-3">Saved for Later (<?= count($savedLater) ?>)</h4>
      <div class="row g-3">
        <?php foreach ($savedLater as $sl): ?>
          <div class="col-md-4">
            <div class="p-3 rounded-4 border d-flex gap-3 align-items-center">
              <img src="<?= bc_image_url($sl['image']) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:10px;">
              <div style="flex:1;min-width:0;">
                <a href="product-details.php?id=<?= (int)$sl['product_id'] ?>" class="fw-bold small d-block text-truncate"><?= sanitize($sl['name']) ?></a>
                <strong class="small">₹<?= number_format(bc_effective_price($sl), 2) ?></strong>
                <div class="d-flex gap-2 mt-1">
                  <form method="POST" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
                    <input type="hidden" name="cart_action" value="move_to_cart">
                    <input type="hidden" name="product_id" value="<?= (int)$sl['product_id'] ?>">
                    <input type="hidden" name="variant_id" value="<?= (int)$sl['variant_id'] ?>">
                    <button type="submit" class="bc-btn bc-btn-primary bc-btn-sm" style="padding:4px 10px;font-size:12px;">Move to Bag</button>
                  </form>
                  <form method="POST" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
                    <input type="hidden" name="cart_action" value="remove_saved_later">
                    <input type="hidden" name="product_id" value="<?= (int)$sl['product_id'] ?>">
                    <input type="hidden" name="variant_id" value="<?= (int)$sl['variant_id'] ?>">
                    <button type="submit" class="btn btn-link btn-sm text-danger p-0">Remove</button>
                  </form>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($recommended): ?>
  <section class="bc-section pb-0">
    <div class="bc-section-head"><div><span class="bc-eyebrow">COMPLETE YOUR BOX</span><h2 class="bc-section-title">Recommended Treats</h2></div></div>
    <div class="bc-product-grid"><?php foreach ($recommended as $rp) bc_render_product_card($rp, $wishIds); ?></div>
  </section>
  <?php endif; ?>
</main>

<script>
const keyHashMap = { <?php foreach ($bag['items'] as $k => $it): ?> <?= json_encode($k) ?>: <?= json_encode(md5($k)) ?>, <?php endforeach; ?> };
function cartStepQty(key, delta) {
  const inp = document.getElementById('qty_' + keyHashMap[key]);
  if (!inp) return;
  const next = Math.max(0, parseInt(inp.value || '1', 10) + delta);
  inp.value = next;
  document.getElementById('bcCartForm').submit();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

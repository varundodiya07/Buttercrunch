<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/store.php';
require_login();

$uid = (int)$_SESSION['user_id'];
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Session expired. Please refresh and retry.';
    } else {
        $act = $_POST['order_action'] ?? '';
        $oid = (int)($_POST['order_id'] ?? 0);
        $ord = bcq("SELECT * FROM orders WHERE id=? AND user_id=? LIMIT 1", [$oid, $uid])->fetch(PDO::FETCH_ASSOC);

        if (!$ord) {
            $error = 'Order not found.';
        } elseif ($act === 'cancel_order') {
            $reason = trim((string)($_POST['cancel_reason'] ?? ''));
            if (!in_array($ord['order_status'], ['Pending', 'Processing'], true)) {
                $error = 'Only Pending or Processing orders can be cancelled.';
            } elseif ($reason === '') {
                $error = 'Please provide a cancellation reason.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $locked=bcq('SELECT order_status FROM orders WHERE id=? AND user_id=? FOR UPDATE',[$oid,$uid])->fetchColumn();
                    bcCheck(in_array($locked,['Pending','Processing'],true),'Order already processed.');
                    bcRestoreOrder($oid);
                    bcq("UPDATE orders SET order_status='Cancelled', fulfillment_stage='Cancelled', cancel_reason=? WHERE id=?", [substr($reason, 0, 240), $oid]);
                    bcq("INSERT INTO bc_order_events (order_id, status, note, actor_type) VALUES (?,?,?,?)", [$oid, 'Cancelled', $reason, 'customer']);
                    bc_notify_user($uid, 'Order Cancelled', "Order #{$ord['order_number']} was cancelled.", "orders.php?ord=" . urlencode($ord['order_number']));
                    $pdo->commit();
                    $notice = "Order #{$ord['order_number']} has been cancelled and stock restored.";
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $error = 'Could not cancel order right now.';
                }
            }
        } elseif ($act === 'reorder') {
            $items = bcq("SELECT oi.product_id, oi.quantity, oi.variant_id, p.name, p.price, p.discount_price, p.weight, p.image, p.stock
                          FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?", [$oid])->fetchAll(PDO::FETCH_ASSOC);
            $added = 0;
            foreach ($items as $it) {
                $vid=(int)$it['variant_id'];
                $v=$vid?bcq('SELECT * FROM product_variants WHERE product_id=? AND id=?',[$it['product_id'],$vid])->fetch():null;
                if($vid && !$v)continue;
                if($v){
                    $it['price']=$v['price'];$it['discount_price']=$v['discount_price'];
                    $it['weight']=$v['weight'];$it['stock']=min($it['stock'],$v['stock']);
                }
                if ((int)$it['stock'] > 0) {
                    $qty = min((int)$it['quantity'], (int)$it['stock']);
                    $k = bc_cart_key((int)$it['product_id'], $vid);
                    $price = bc_effective_price($it);
                    $_SESSION['cart'][$k] = [
                        'id' => (int)$it['product_id'], 'variant_id' => $vid, 'variant_label' => $v['label']??'',
                        'name' => $it['name'], 'price' => $price, 'weight' => $it['weight'],
                        'image' => $it['image'], 'quantity' => $qty, 'selected' => true
                    ];
                    bc_cart_persist_item($uid, (int)$it['product_id'], $vid, $qty, $price, true);
                    $added++;
                }
            }
            if ($added > 0) {
                header('Location: cart.php');
                exit;
            } else {
                $error = 'Items from that order are currently out of stock.';
            }
        } elseif ($act === 'order_issue') {
            $type = $_POST['request_type'] ?? 'return';
            $allowedTypes = ['return', 'replacement', 'missing_item', 'damaged_item'];
            $reason = trim((string)($_POST['reason'] ?? ''));
            $details = trim((string)($_POST['details'] ?? ''));
            if (!in_array($type, $allowedTypes, true) || $reason === '') {
                $error = 'Select an issue type and provide a reason.';
            } else {
                $photo = null;
                if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $photo = 'req_' . $uid . '_' . $oid . '_' . time() . '.' . $ext;
                        move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/uploads/' . $photo);
                    }
                }
                bcq("INSERT INTO bc_order_requests (order_id, user_id, request_type, reason, details, photo) VALUES (?,?,?,?,?,?)", [
                    $oid, $uid, $type, substr($reason, 0, 240), $details, $photo
                ]);
                $notice = "Request submitted for Order #{$ord['order_number']}. Track updates in My Returns / Refunds.";
            }
        }
    }
}

$filterOrd = trim((string)($_GET['ord'] ?? ''));
$orders = bcq("SELECT * FROM orders WHERE user_id=? " . ($filterOrd ? "AND order_number=?" : "") . " ORDER BY id DESC",
    $filterOrd ? [$uid, $filterOrd] : [$uid])->fetchAll(PDO::FETCH_ASSOC);

$allStages = ['Order Placed', 'Confirmed', 'Processing', 'Packed', 'Ready to Dispatch', 'Shipped', 'In Transit', 'Out for Delivery', 'Delivered'];
$stageFallbackIdx = ['Pending' => 0, 'Processing' => 2, 'Shipped' => 5, 'Delivered' => 8];

$pageTitle = 'My Orders & Real-Time Tracking · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>

<main class="bc-wrap bc-section">
  <div class="bc-section-head">
    <div>
      <span class="bc-eyebrow">ORDER TRACKING</span>
      <h1 class="bc-section-title">My Biscuit Orders</h1>
    </div>
    <div class="d-flex gap-2">
      <?php if ($filterOrd): ?><a href="orders.php" class="bc-btn bc-btn-outline bc-btn-sm">Show All Orders</a><?php endif; ?>
      <a href="products.php" class="bc-btn bc-btn-gold bc-btn-sm">Shop Fresh Cookies →</a>
    </div>
  </div>

  <?php if ($notice): ?><div class="alert alert-success rounded-4 border-0 shadow-sm"><?= sanitize($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger rounded-4 border-0 shadow-sm"><?= sanitize($error) ?></div><?php endif; ?>

  <?php if (!$orders): ?>
    <div class="bc-empty-state">
      <i class="fas fa-box-open"></i>
      <h3>No Orders Found</h3>
      <p class="text-muted">Place an order to track real-time baking and delivery milestones here.</p>
      <a href="products.php" class="bc-btn bc-btn-gold">Browse Bakery Catalog →</a>
    </div>
  <?php else: foreach ($orders as $ord):
    $oid = (int)$ord['id'];
    $items = bcq("SELECT oi.*, p.name, p.image, p.weight FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?", [$oid])->fetchAll(PDO::FETCH_ASSOC);
    $events = bcq("SELECT * FROM bc_order_events WHERE order_id=? ORDER BY id ASC", [$oid])->fetchAll(PDO::FETCH_ASSOC);
    $recordedStatuses = array_column($events, 'status');
    $currentStage = $ord['fulfillment_stage'] ?: ($ord['order_status'] === 'Pending' ? 'Order Placed' : $ord['order_status']);
    $maxIdx = array_search($currentStage, $allStages, true);
    if ($maxIdx === false) $maxIdx = $stageFallbackIdx[$ord['order_status']] ?? 0;
  ?>
    <article class="bc-order-card">
      <div class="bc-order-head">
        <div>
          <strong class="fs-5 font-monospace text-white">#<?= sanitize($ord['order_number']) ?></strong>
          <div class="small" style="color:rgba(255,248,238,0.86);">Placed <?= date('d M Y, h:i A', strtotime($ord['created_at'])) ?> · <?= sanitize($ord['payment_method']) ?><?php /* BC-UPI7 */ if($ord['payment_method']==='UPI'):?>
<a class="badge rounded-pill ms-2 text-decoration-none" style="background:var(--bc-yellow);color:var(--bc-ink);" href="upi.php?id=<?=(int)$ord['id']?>"><?=$ord['payment_status']==='Pending' && $ord['order_status']==='Pending'?'Pay / check UPI':'UPI details'?></a>
<?php endif?> · <?= sanitize($ord['order_status']==='Cancelled' && $ord['payment_status']==='Pending'?'No payment due':$ord['payment_status']) ?></div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <?php if (!empty($ord['estimated_delivery']) && $ord['order_status'] !== 'Delivered' && $ord['order_status'] !== 'Cancelled'): ?>
            <span class="badge rounded-pill" style="background:rgba(255,255,255,0.16);color:#fff;">ETA: <?= date('d M Y', strtotime($ord['estimated_delivery'])) ?></span>
          <?php endif; ?>
          <span class="badge px-3 py-2 rounded-pill" style="background:<?= $ord['order_status'] === 'Delivered' ? '#198754' : ($ord['order_status'] === 'Cancelled' ? '#181012' : 'var(--bc-yellow)') ?>;color:<?= ($ord['order_status'] === 'Delivered' || $ord['order_status'] === 'Cancelled') ? '#fff' : 'var(--bc-ink)' ?>;">
            <?= sanitize($ord['order_status']) ?>
          </span>
        </div>
      </div>
      <div class="bc-order-body">

      <!-- Visual Order Timeline -->
      <?php if ($ord['order_status'] !== 'Cancelled'): ?>
      <div class="bc-timeline mb-3 rounded-4 border" style="background:var(--bc-surface-alt);">
        <?php foreach ($allStages as $idx => $st):
          $done = in_array($st, $recordedStatuses, true) || $idx <= $maxIdx;
        ?>
          <div class="bc-tl-step <?= $done ? 'is-done' : '' ?>">
            <div class="bc-tl-dot"><?= $done ? '<i class="fas fa-check"></i>' : ($idx + 1) ?></div>
            <span><?= $st ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- Tracking & Courier Info (Only if recorded) -->
      <?php if (!empty($ord['tracking_number']) || !empty($ord['courier_name'])): ?>
        <div class="p-2 px-3 rounded-3 border mb-3 small" style="background:var(--bc-surface-alt);">
          <strong>Courier:</strong> <?= sanitize($ord['courier_name'] ?: 'ButterCrunch Express') ?> ·
          <strong>Tracking #:</strong> <code><?= sanitize($ord['tracking_number']) ?></code>
        </div>
      <?php endif; ?>

      <div class="row g-3 mb-3">
        <div class="col-md-7">
          <?php foreach ($items as $it): ?>
            <div class="d-flex align-items-center gap-3 py-2 border-bottom small">
              <img src="<?= bc_image_url($it['image']) ?>" alt="" style="width:52px;height:52px;object-fit:cover;border-radius:10px;">
              <div class="flex-grow-1">
                <a href="product-details.php?id=<?= (int)$it['product_id'] ?>" class="fw-bold d-block"><?= sanitize($it['name'].' '.($it['variant_label']??'')) ?></a>
                <span class="text-muted">Qty <?= (int)$it['quantity'] ?> × ₹<?= number_format((float)$it['price'], 2) ?></span>
              </div>
              <strong>₹<?= number_format((float)$it['price'] * (int)$it['quantity'], 2) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="col-md-5 small">
          <div class="p-3 rounded-4 border" style="background:var(--bc-surface-alt);">
            <strong>Shipping Details</strong>
            <div class="text-muted mt-1 mb-2"><?= nl2br(sanitize($ord['shipping_address'])) ?></div>
            <div class="d-flex justify-content-between"><span>Subtotal</span><span>₹<?= number_format((float)$ord['subtotal'], 2) ?></span></div>
            <?php if ((float)$ord['discount'] > 0): ?><div class="d-flex justify-content-between text-success"><span>Discount</span><span>−₹<?= number_format((float)$ord['discount'], 2) ?></span></div><?php endif; ?>
            <?php foreach (['Delivery' => $ord['shipping_fee'] ?? 0, 'Gift wrap' => $ord['gift_wrap_fee'] ?? 0, 'Unitemized difference' => bcUnitemizedPaise($ord)/100] as $label => $value): ?>
              <?php if ((float)$value != 0): ?><div class="d-flex justify-content-between"><span><?= $label ?></span><span><?= CURRENCY . number_format((float)$value, 2) ?></span></div><?php endif; ?>
            <?php endforeach; ?>
            <div class="d-flex justify-content-between fw-bold fs-6 mt-1"><span>Total</span><span>₹<?= number_format((float)$ord['total_amount'], 2) ?></span></div>
          </div>
        </div>
      </div>

      <!-- Recorded Event Log -->
      <?php if ($events): ?>
      <details class="mb-3 small">
        <summary class="fw-semibold" style="cursor:pointer;">Order Event History (<?= count($events) ?>)</summary>
        <div class="mt-2 ps-3 border-start">
          <?php foreach ($events as $ev): ?>
            <div class="mb-1"><strong><?= sanitize($ev['status']) ?></strong> · <span class="text-muted"><?= date('d M Y, h:i A', strtotime($ev['created_at'])) ?></span><?= !empty($ev['note']) ? ' — ' . sanitize($ev['note']) : '' ?></div>
          <?php endforeach; ?>
        </div>
      </details>
      <?php endif; ?>

      <!-- Order Action Buttons -->
      <div class="d-flex flex-wrap gap-2">
        <a href="invoice.php?ord=<?= urlencode($ord['order_number']) ?>" class="bc-btn bc-btn-gold bc-btn-sm"><i class="fas fa-file-pdf"></i> PDF Invoice</a>
        <form method="POST" class="m-0">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <input type="hidden" name="order_action" value="reorder">
          <input type="hidden" name="order_id" value="<?= $oid ?>">
          <button type="submit" class="bc-btn bc-btn-outline bc-btn-sm"><i class="fas fa-rotate-right"></i> Reorder</button>
        </form>
        <a href="account.php?tab=support&order_id=<?= $oid ?>" class="bc-btn bc-btn-outline bc-btn-sm"><i class="fas fa-headset"></i> Contact Support</a>

        <?php if (in_array($ord['order_status'], ['Pending', 'Processing'], true)): ?>
          <button type="button" class="bc-btn bc-btn-outline bc-btn-sm text-danger border-danger" onclick="document.getElementById('cancelForm_<?= $oid ?>').classList.toggle('d-none')">Cancel Order</button>
        <?php elseif ($ord['order_status'] === 'Delivered'): ?>
          <button type="button" class="bc-btn bc-btn-outline bc-btn-sm" onclick="document.getElementById('issueForm_<?= $oid ?>').classList.toggle('d-none')">Return / Report Issue</button>
        <?php endif; ?>
      </div>

      <!-- Inline Cancel Form -->
      <form id="cancelForm_<?= $oid ?>" method="POST" class="d-none mt-3 p-3 rounded-4 border">
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
        <input type="hidden" name="order_action" value="cancel_order">
        <input type="hidden" name="order_id" value="<?= $oid ?>">
        <label class="small fw-bold mb-1">Cancellation Reason *</label>
        <div class="d-flex flex-wrap gap-2">
          <input name="cancel_reason" class="form-control form-control-sm" style="flex:1 1 180px;min-width:0;" required placeholder="Changed my mind / Ordered by mistake / Wrong address">
          <button type="submit" class="bc-btn bc-btn-primary bc-btn-sm">Confirm Cancel</button>
        </div>
      </form>

      <!-- Inline Return / Missing / Damaged Request Form -->
      <form id="issueForm_<?= $oid ?>" method="POST" enctype="multipart/form-data" class="d-none mt-3 p-3 rounded-4 border row g-2">
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
        <input type="hidden" name="order_action" value="order_issue">
        <input type="hidden" name="order_id" value="<?= $oid ?>">
        <div class="col-md-4"><select name="request_type" class="form-select form-select-sm"><option value="return">Return Request</option><option value="replacement">Replacement Request</option><option value="missing_item">Report Missing Product</option><option value="damaged_item">Report Damaged Product</option></select></div>
        <div class="col-md-4"><input name="reason" class="form-control form-control-sm" required placeholder="Short reason"></div>
        <div class="col-md-4"><input type="file" name="photo" accept="image/*" class="form-control form-control-sm"></div>
        <div class="col-12"><textarea name="details" class="form-control form-control-sm" rows="2" placeholder="Additional details..."></textarea></div>
        <div class="col-12"><button type="submit" class="bc-btn bc-btn-primary bc-btn-sm">Submit Request</button></div>
      </form>
      </div>
    </article>
  <?php endforeach; endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

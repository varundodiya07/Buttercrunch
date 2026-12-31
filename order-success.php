<?php
require_once __DIR__ . '/config/config.php';
require_login();
// BC-UPI7: Route pending UPI orders to the authenticated payment page after cart cleanup.
if(isset($_GET['ord'],$_SESSION['user_id']) && is_string($_GET['ord'])){
    $upPending=bcq("SELECT id FROM orders WHERE order_number=? AND user_id=? AND payment_method='UPI' AND payment_status='Pending' AND order_status='Pending'",[$_GET['ord'],(int)$_SESSION['user_id']])->fetchColumn();
    if($upPending){header('Location: upi.php?id='.(int)$upPending,true,303);exit;}
}

$uid = (int)$_SESSION['user_id'];
$ordNum = trim((string)($_GET['ord'] ?? ''));
$order = bcq("SELECT * FROM orders WHERE order_number=? AND user_id=? LIMIT 1", [$ordNum, $uid])->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header("Location: orders.php");
    exit;
}

$items = bcq("SELECT oi.*, p.name, p.weight, p.image FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?", [(int)$order['id']])->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Order Confirmed · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>

<main class="bc-wrap bc-section">
  <div class="bc-ticket-card mx-auto" style="max-width:780px;">
    <div class="bc-ticket-head text-center py-4">
      <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:68px;height:68px;font-size:30px;background:var(--bc-yellow);color:var(--bc-ink);">
        <i class="fas fa-circle-check"></i>
      </div>
      <small>STEP 5 · ORDER CONFIRMED</small>
      <h1 class="bc-display text-white mb-2" style="font-size:clamp(30px,4vw,44px);">THANK YOU! YOUR FRESH BATCH IS QUEUED</h1>
      <p class="mb-2" style="color:rgba(255,248,238,0.9);">Order Number: <strong class="font-monospace" style="color:var(--bc-yellow);"><?= sanitize($order['order_number']) ?></strong></p>
      <?php if (!empty($order['estimated_delivery'])): ?>
        <span class="badge rounded-pill px-3 py-2" style="background:var(--bc-yellow);color:var(--bc-ink);">
          Estimated Delivery: <?= date('D, d M Y', strtotime($order['estimated_delivery'])) ?>
        </span>
      <?php endif; ?>
    </div>
    <div class="bc-ticket-body">

    <div class="row g-3 small mb-4">
      <div class="col-md-6">
        <strong class="d-block mb-1">Delivery Address</strong>
        <div class="p-3 rounded-4 border" style="background:var(--bc-surface-alt);"><?= nl2br(sanitize($order['shipping_address'])) ?></div>
      </div>
      <div class="col-md-6">
        <strong class="d-block mb-1">Payment &amp; Summary</strong>
        <div class="p-3 rounded-4 border" style="background:var(--bc-surface-alt);">
          <div>Method: <strong><?= sanitize($order['payment_method']) ?></strong></div>
          <div>Subtotal: ₹<?= number_format((float)$order['subtotal'], 2) ?></div>
          <?php if ((float)$order['discount'] > 0): ?><div class="text-success">Discount: −₹<?= number_format((float)$order['discount'], 2) ?></div><?php endif; ?>
          <div>Delivery: ₹<?= number_format((float)($order['shipping_fee'] ?? 0), 2) ?></div>
          <?php if ((float)($order['gift_wrap_fee'] ?? 0) > 0): ?><div>Gift wrap <?= CURRENCY . number_format((float)$order['gift_wrap_fee'], 2) ?></div><?php endif; ?>
          <?php if ($diff = bcUnitemizedPaise($order)): ?><div>Unitemized difference <?= CURRENCY . number_format($diff/100, 2) ?></div><?php endif; ?>
          <div class="fs-5 fw-bold mt-1">Total: ₹<?= number_format((float)$order['total_amount'], 2) ?></div>
        </div>
      </div>
    </div>

    <h5 class="mb-2">Items Ordered</h5>
    <div class="mb-4">
      <?php foreach ($items as $it): ?>
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom small">
          <div class="d-flex align-items-center gap-2">
            <img src="<?= bc_image_url($it['image']) ?>" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:8px;">
            <span><strong><?= sanitize($it['name']) ?></strong> × <?= (int)$it['quantity'] ?></span>
          </div>
          <strong>₹<?= number_format((float)$it['price'] * (int)$it['quantity'], 2) ?></strong>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="d-flex flex-wrap gap-2 justify-content-center">
      <a href="invoice.php?ord=<?= urlencode($order['order_number']) ?>" class="bc-btn bc-btn-gold">
        <i class="fas fa-file-pdf"></i> Download PDF Invoice
      </a>
      <a href="orders.php?ord=<?= urlencode($order['order_number']) ?>" class="bc-btn bc-btn-primary">Track Order →</a>
      <a href="products.php" class="bc-btn bc-btn-outline">Continue Shopping</a>
    </div>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

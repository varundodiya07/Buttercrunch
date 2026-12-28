<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/pdf_invoice.php';

if (!is_logged_in() && !is_admin()) {
    header("Location: login.php");
    exit;
}

$ordNum = trim((string)($_GET['ord'] ?? ''));
$ordId = (int)($_GET['id'] ?? 0);

if ($ordNum !== '') {
    $order = bcq("SELECT * FROM orders WHERE order_number = ? LIMIT 1", [$ordNum])->fetch(PDO::FETCH_ASSOC);
} elseif ($ordId > 0) {
    $order = bcq("SELECT * FROM orders WHERE id = ? LIMIT 1", [$ordId])->fetch(PDO::FETCH_ASSOC);
} else {
    $order = false;
}

if (!$order) {
    http_response_code(404);
    exit('Order invoice not found.');
}

// Customer-level authorization check
if (!is_admin() && (int)$order['user_id'] !== (int)$_SESSION['user_id']) {
    http_response_code(403);
    exit('Access denied.');
}

$items = bcq("SELECT oi.*, p.name, COALESCE(NULLIF(oi.variant_label,''),p.weight) AS weight, p.sku FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?", [(int)$order['id']])->fetchAll(PDO::FETCH_ASSOC);
$customer = bcq("SELECT name, email, phone FROM users WHERE id=?", [(int)$order['user_id']])->fetch(PDO::FETCH_ASSOC) ?: [];

if (($_GET['format'] ?? 'pdf') !== 'html') {
    bc_output_invoice_pdf($order, $items, $customer);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Invoice <?= sanitize($order['order_number']) ?> · ButterCrunch</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body class="bg-light py-4">
<div class="container bg-white p-4 p-md-5 rounded-4 shadow-sm" style="max-width:820px;">
  <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
    <div>
      <h2 class="fw-bold mb-1">ButterCrunch Artisan Bakery</h2>
      <div class="small text-muted"><?= sanitize(bc_setting('bakery_address', 'Surat, Gujarat 394190')) ?></div>
      <div class="small text-muted"><?= sanitize(bc_setting('bakery_email', 'support@buttercrunch.com')) ?></div>
    </div>
    <div class="text-end">
      <span class="badge bg-dark fs-6 mb-2">INVOICE</span>
      <div class="small"><strong>#<?= sanitize($order['order_number']) ?></strong></div>
      <div class="small text-muted"><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></div>
    </div>
  </div>
  <div class="row mb-4 small">
    <div class="col-md-6">
      <strong>Billed &amp; Shipped To:</strong>
      <div class="mt-1"><?= nl2br(sanitize($order['shipping_address'])) ?></div>
    </div>
    <div class="col-md-6 text-md-end">
      <strong>Payment Method:</strong> <?= sanitize($order['payment_method']) ?><br>
      <strong>Payment Status:</strong> <?= sanitize($order['payment_status'] ?? 'Pending') ?><br>
      <strong>Order Status:</strong> <?= sanitize($order['order_status']) ?>
    </div>
  </div>
  <table class="table table-bordered small align-middle">
    <thead class="table-light"><tr><th>Product</th><th>SKU</th><th class="text-center">Qty</th><th class="text-end">Price</th><th class="text-end">Total</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
      <tr>
        <td><?= sanitize($it['name']) ?> (<?= sanitize($it['weight']) ?>)</td>
        <td><?= sanitize($it['sku'] ?: ('BC-CK-' . $it['product_id'])) ?></td>
        <td class="text-center"><?= (int)$it['quantity'] ?></td>
        <td class="text-end">₹<?= number_format((float)$it['price'], 2) ?></td>
        <td class="text-end fw-bold">₹<?= number_format((float)$it['price'] * (int)$it['quantity'], 2) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <div class="ms-auto" style="max-width:300px;">
    <div class="d-flex justify-content-between small mb-1"><span>Subtotal</span><span>₹<?= number_format((float)$order['subtotal'], 2) ?></span></div>
    <?php if ((float)$order['discount'] > 0): ?><div class="d-flex justify-content-between small mb-1 text-success"><span>Coupon Discount</span><span>-₹<?= number_format((float)$order['discount'], 2) ?></span></div><?php endif; ?>
    <?php if ((float)($order['shipping_fee'] ?? 0) > 0): ?><div class="d-flex justify-content-between small mb-1"><span>Delivery Fee</span><span>₹<?= number_format((float)$order['shipping_fee'], 2) ?></span></div><?php endif; ?>
    <?php if ((float)($order['gift_wrap_fee'] ?? 0) > 0): ?><div class="d-flex justify-content-between small mb-1"><span>Gift Wrap</span><span>₹<?= number_format((float)$order['gift_wrap_fee'], 2) ?></span></div><?php endif; ?>
    <?php if ($diff = bcUnitemizedPaise($order)): ?>
    <div class="d-flex justify-content-between small mb-1"><span>Unitemized difference</span><span><?= CURRENCY . number_format($diff/100, 2) ?></span></div>
    <?php endif; ?>
    <hr><div class="d-flex justify-content-between fw-bold fs-5"><span>Grand Total</span><span>₹<?= number_format((float)$order['total_amount'], 2) ?></span></div>
  </div>
  <div class="mt-4 d-print-none d-flex gap-2">
    <a href="invoice.php?ord=<?= urlencode($order['order_number']) ?>" class="btn btn-warning fw-bold">Download PDF</a>
    <button onclick="window.print()" class="btn btn-outline-dark">Print</button>
  </div>
</div>
</body>
</html>

<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/store.php';
require_login();
require_once __DIR__.'/includes/bcup.php';
$upConfig=upCfg();
$upChoice=$_POST['payment_method']??($upConfig['cod_enabled']?'COD':'UPI');

$uid = (int)$_SESSION['user_id'];
$deliveryType = ($_POST['delivery_type'] ?? ($_GET['delivery'] ?? 'standard')) === 'express' ? 'express' : 'standard';
$pinCheck = bc_check_pincode((string)($_POST['zip_code'] ?? $_SESSION['delivery_pincode']['pincode'] ?? ''));
$bag = bc_cart_details($deliveryType,$pinCheck);
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['preview_delivery'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    if (!verify_csrf($_POST['csrf_token']??'')) {http_response_code(403); exit;}
    echo json_encode([
        'error'=>upCheckoutError($pinCheck,$bag,$deliveryType,$upChoice,$upConfig),
        'message'=>$pinCheck['message'],
        'standard'=>$bag['subtotal'] >= $bag['free_threshold'] ? 0 : $bag['standard_fee'],
        'express'=>$bag['express_fee'],
        'available'=>!empty($pinCheck['express_available']) && $bag['express_enabled'],
        'fee'=>$bag['shipping_fee'],'total'=>$bag['grand_total']
    ]);
    exit;
}
$selectedItems = array_filter($bag['items'], fn($it) => $it['selected'] && $it['stock'] > 0);

if (empty($selectedItems)) {
    $_SESSION['shop_notice'] = 'Your shopping bag has no selected in-stock items to checkout.';
    header("Location: cart.php");
    exit;
}

if (empty($_SESSION['checkout_idempotency'])) {
    $_SESSION['checkout_idempotency'] = bin2hex(random_bytes(16));
}

$addresses = shopAddressBook();
$userInfo = bcq("SELECT id, name, email, phone, address FROM users WHERE id=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC) ?: [];
$gatewayEnabled = (bool)(int)bc_setting('payment_gateway_enabled', 0);
$gatewayKeyId = trim((string)bc_setting('payment_gateway_key_id', ''));
$gatewayReady = false; // Enable only with server-side capture verification.
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security token expired. Please refresh and try again.";
    } else {
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));
        $fullName = sanitize($_POST['full_name'] ?? '');
        $phone = preg_replace('/\s+/', '', (string)($_POST['phone'] ?? ''));
        $street = sanitize($_POST['street_address'] ?? '');
        $landmark = sanitize($_POST['landmark'] ?? '');
        $city = sanitize($_POST['city'] ?? '');
        $state = sanitize($_POST['state'] ?? '');
        $pin = trim((string)($_POST['zip_code'] ?? ''));
        $addrType = in_array($_POST['address_type'] ?? '', ['Home', 'Office', 'Other'], true) ? $_POST['address_type'] : 'Home';
        $orderNotes = sanitize($_POST['order_notes'] ?? '');
        $paymentMethod = $_POST['payment_method'] ?? '';
        $saveAddress = !empty($_POST['save_address']);


        $selectedItems = array_filter($bag['items'], fn($it) => $it['selected'] && $it['stock'] > 0);

        // Strict validations
        if (!hash_equals($_SESSION["checkout_idempotency"],$idemKey)) {
            $error = "Invalid checkout submission token.";
        } elseif (bcq("SELECT id FROM orders WHERE idempotency_key=? AND user_id=? LIMIT 1", [$idemKey,$uid])->fetchColumn()) {
            $existingOrd = bcq("SELECT order_number FROM orders WHERE idempotency_key=? AND user_id=? LIMIT 1", [$idemKey,$uid])->fetchColumn();
            header("Location: order-success.php?ord=" . urlencode($existingOrd));
            exit;
        } elseif ($fullName === '' || $street === '' || $city === '') {
            $error = "Please fill in recipient name, street address, and city.";
        } elseif (!preg_match('/^(?:\+91|91)?[6-9]\d{9}$/', $phone)) {
            $error = "Please enter a valid 10-digit Indian mobile number (starting with 6–9).";
        } elseif (!preg_match('/^[1-9]\d{5}$/', $pin)) {
            $error = "Please enter a valid 6-digit Indian PIN code.";
        } elseif (($_POST['quoted_total'] ?? '') !== number_format($bag['grand_total'], 2, '.', '')) {
            $error = "Order total was updated due to live price or delivery option changes. Please review and confirm again.";
        } elseif (upMethodError($paymentMethod,$upConfig)!=='') {
            $error = upMethodError($paymentMethod,$upConfig);
        }

        if ($error === '') {
            $error=upCheckoutError($pinCheck,$bag,$deliveryType,$upChoice,$upConfig);
            if ($error==='') {
                $etaDays = $deliveryType === 'express' ? max(1, $pinCheck['delivery_days'] - 1) : $pinCheck['delivery_days'];
                $estDelivery = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->modify("+{$etaDays} days")->format('Y-m-d');
                $combinedAddress = "[$addrType] Recipient: $fullName\nPhone: $phone\nAddress: $street" . ($landmark ? " ($landmark)" : '') . "\nCity: $city" . ($state ? ", $state" : '') . " - $pin";

                try {
                    $pdo->beginTransaction();

                    ksort($selectedItems);
                    foreach ($selectedItems as $line) {
                        bcq('SELECT id FROM products WHERE id=? FOR UPDATE',[$line['id']]);
                        if ($line['variant_id']) bcq('SELECT id FROM product_variants WHERE id=? FOR UPDATE',[$line['variant_id']]);
                    }
                    if ($bag['coupon_code']) bcq('SELECT id FROM coupons WHERE code=? FOR UPDATE',[$bag['coupon_code']]);
                    bcq('SELECT pincode FROM bc_pincodes WHERE pincode=? FOR UPDATE',[$pin]);
                    $currentArea=bc_check_pincode($pin);
                    if ($currentArea!=$pinCheck) throw new DomainException('Delivery settings changed. Please review your order.');
                    $verified = bc_cart_details($deliveryType,$currentArea);
                    if ($verified['items'] != $bag['items'] || $verified['grand_total'] != $bag['grand_total'] || $verified['coupon_code'] !== $bag['coupon_code'])
                        throw new DomainException('Your bag changed. Please review it before ordering.');
                    $couponCode = $bag['coupon_code'] ?: null;
                    $orderNumber = 'BC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

                    $stmt = $pdo->prepare("INSERT INTO orders
                        (order_number, user_id, subtotal, discount, total_amount, shipping_address, payment_method, order_status,
                         delivery_type, shipping_fee, gift_wrap_fee, gift_message, order_notes, coupon_code, payment_status,
                         estimated_delivery, idempotency_key, fulfillment_stage, created_at)
                        VALUES (?,?,?,?,?,?,?,'Pending',?,?,?,?,?,?,'Pending',?,?, 'Order Placed', NOW())" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? ' RETURNING id' : ''));
                    $stmt->execute([
                        $orderNumber, $uid, $bag['subtotal'], $bag['discount'], $bag['grand_total'],
                        $combinedAddress, $paymentMethod, $deliveryType, $bag['shipping_fee'],
                        $bag['gift_wrap_fee'], $bag['gift_message'], $orderNotes, $couponCode,
                        $estDelivery, $idemKey
                    ]);
                    $orderId = (int)($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? $stmt->fetchColumn() : $pdo->lastInsertId());

                    $itemStmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, price, quantity, variant_id, variant_label) VALUES (?,?,?,?,?,?)");
                    $lockProd = $pdo->prepare("SELECT stock FROM products WHERE id=? FOR UPDATE");
                    $deductProd = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id=? AND stock >= ?");
                    $deductVar = $pdo->prepare("UPDATE product_variants SET stock = stock - ? WHERE id=? AND product_id=? AND stock >= ?");

                    foreach ($selectedItems as $k => $it) {
                        $pid = (int)$it['id'];
                        $vid = (int)$it['variant_id'];
                        $qty = (int)$it['quantity'];
                        $lockProd->execute([$pid]);
                        $curStock = (int)$lockProd->fetchColumn();
                        if ($curStock < $qty) {
                            throw new DomainException("Insufficient stock for {$it['name']}. Available: {$curStock}.");
                        }
                        $deductProd->execute([$qty, $pid, $qty]);
                        if (!$deductProd->rowCount()) {
                            throw new DomainException("Stock changed for {$it['name']}. Please review your bag.");
                        }
                        if ($vid > 0) {
                            $deductVar->execute([$qty, $vid, $pid, $qty]);
                            if(!$deductVar->rowCount())throw new DomainException("This pack is no longer available.");
                        }
                        $itemStmt->execute([$orderId,$pid,$it['price'],$qty,$vid?:null,!empty($it["variant_id"])?mb_substr($it["variant_label"]." · ".$it["weight"],0,160):null]);
                        bcq("DELETE FROM bc_cart_items WHERE user_id=? AND product_id=? AND variant_id=?",[$uid,$pid,$vid]);
                    }
                    // Initial Order Timeline Event
                    bcq("INSERT INTO bc_order_events (order_id, status, note, actor_type) VALUES (?,?,?,?)", [
                        $orderId, 'Order Placed', "Order placed via {$paymentMethod} (" . ucfirst($deliveryType) . " delivery)", 'customer'
                    ]);

                    // Save address if requested
                    if ($saveAddress) {
                        bcq("INSERT INTO bc_addresses (user_id, label, recipient, phone, street, landmark, city, state, postal) VALUES (?,?,?,?,?,?,?,?,?)", [
                            $uid, $addrType, $fullName, $phone, $street, $landmark, $city, $state, $pin
                        ]);
                    }

                    // Update user's profile fallback phone/address if empty
                    bcq("UPDATE users SET phone = COALESCE(NULLIF(phone,''), ?), address = COALESCE(NULLIF(address,''), ?) WHERE id=?", [
                        $phone, "$street, $city - $pin", $uid
                    ]);

                    // Award Loyalty Points (points accrue; monetary conversion remains disabled unless configured)
                    $loyalty = bc_user_loyalty($uid);
                    $rate = max(1, (int)($loyalty['tier']['points_per_100'] ?? 5));
                    $earnedPts = (int)floor(($bag['subtotal'] / 100) * $rate);
                    if ($earnedPts > 0) {
                        $expDate = date('Y-m-d', strtotime('+365 days'));
                        bcq("INSERT INTO bc_loyalty_points (user_id, order_id, points, type, description, expires_at) VALUES (?,?,?,'earn',?,?)", [
                            $uid, $orderId, $earnedPts, "Earned on Order #{$orderNumber}", $expDate
                        ]);
                    }

                    bc_notify_user($uid, 'Order Placed!', "Order #{$orderNumber} for ₹" . number_format($bag['grand_total'], 2) . " has been received.", "orders.php?ord=" . urlencode($orderNumber));

                    upAttach($orderNumber,$uid,$paymentMethod,$_POST['up_revision']??0);
                    $pdo->commit();
                    foreach(array_keys($selectedItems) as $key)unset($_SESSION["cart"][$key]);

                    unset($_SESSION['coupon_code'], $_SESSION['coupon_discount'], $_SESSION['cart_gift_wrap'], $_SESSION['cart_gift_message'], $_SESSION['checkout_idempotency']);
                    header("Location: order-success.php?ord=" . urlencode($orderNumber));
                    exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $error = $e instanceof DomainException ? $e->getMessage() : "Could not complete your order. Please retry.";
                }
            }
        }
    }
}

$pageTitle = 'Secure Checkout · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>

<main class="bc-wrap bc-section">
  <!-- 5-Step Checkout Progress Bar -->
  <div class="bc-panel py-3 mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 small fw-semibold">
      <span class="text-success"><i class="fas fa-circle-check me-1"></i> 1. Account Signed In</span>
      <span style="color:var(--bc-caramel);"><i class="fas fa-circle-dot me-1"></i> 2. Delivery Address</span>
      <span style="color:var(--bc-caramel);"><i class="fas fa-circle-dot me-1"></i> 3. Delivery Speed</span>
      <span style="color:var(--bc-caramel);"><i class="fas fa-circle-dot me-1"></i> 4. Payment</span>
      <span class="text-muted"><i class="far fa-circle me-1"></i> 5. Confirmation</span>
    </div>
  </div>

  <?php if ($error): ?>
    <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-4"><i class="fas fa-circle-exclamation me-2"></i><?= sanitize($error) ?></div>
  <?php endif; ?>

  <form method="POST" action="checkout.php" id="bcCheckoutForm">
    <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
    <input type="hidden" name="idempotency_key" value="<?= sanitize($_SESSION['checkout_idempotency']) ?>">
    <input type="hidden" name="quoted_total" id="quotedTotalInput" value="<?= number_format($bag['grand_total'], 2, '.', '') ?>">

    <div class="row g-4 align-items-start">
      <div class="col-lg-7">
        <!-- Step 1 & 2: Customer & Saved Addresses -->
        <div class="bc-panel">
          <h4 class="mb-3">1 &amp; 2. Customer &amp; Delivery Address</h4>

          <?php if ($addresses): ?>
          <div class="mb-3">
            <label class="form-label small fw-bold">Choose Saved Address</label>
            <select id="savedAddressSelect" class="form-select form-select-sm" onchange="fillSavedAddress(this)">
              <option value="">-- Enter new address or pick saved --</option>
              <?php foreach ($addresses as $ad): ?>
                <option value="<?= sanitize(json_encode($ad)) ?>" <?= $ad['is_default'] ? 'selected' : '' ?>>
                  <?= sanitize($ad['label'] . ' — ' . $ad['recipient'] . ', ' . $ad['street'] . ', ' . $ad['city'] . ' - ' . $ad['postal']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>

          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label small fw-bold">Address Type</label>
              <select name="address_type" id="addrTypeField" class="form-select form-select-sm">
                <option value="Home">Home</option>
                <option value="Office">Office</option>
                <option value="Other">Other</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-bold">Full Name *</label>
              <input type="text" name="full_name" id="fullNameField" class="form-control form-control-sm" required value="<?= sanitize($_POST['full_name'] ?? ($userInfo['name'] ?? '')) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-bold">10-Digit Mobile *</label>
              <input type="tel" name="phone" id="phoneField" class="form-control form-control-sm" pattern="(?:\+91|91)?[6-9][0-9]{9}" placeholder="9876543210" required value="<?= sanitize($_POST['phone'] ?? ($userInfo['phone'] ?? '')) ?>">
            </div>
            <div class="col-12">
              <label class="form-label small fw-bold">House / Flat / Street Address *</label>
              <input type="text" name="street_address" id="streetField" class="form-control form-control-sm" required value="<?= sanitize($_POST['street_address'] ?? ($userInfo['address'] ?? '')) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-bold">Landmark (Optional)</label>
              <input type="text" name="landmark" id="landmarkField" class="form-control form-control-sm" value="<?= sanitize($_POST['landmark'] ?? '') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-bold">City *</label>
              <input type="text" name="city" id="cityField" class="form-control form-control-sm" required value="<?= sanitize($_POST['city'] ?? '') ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label small fw-bold">State</label>
              <input type="text" name="state" id="stateField" class="form-control form-control-sm" value="<?= sanitize($_POST['state'] ?? '') ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label small fw-bold">PIN Code *</label>
              <input type="text" name="zip_code" id="pinField" class="form-control form-control-sm" maxlength="6" pattern="[1-9][0-9]{5}" required value="<?= sanitize($_POST['zip_code'] ?? ($_SESSION['delivery_pincode']['pincode'] ?? '')) ?>">
            </div>
            <div class="col-12">
              <label class="small d-flex align-items-center gap-2">
                <input type="checkbox" name="save_address" value="1" class="form-check-input mt-0" <?= empty($addresses) ? 'checked' : '' ?>>
                <span>Save this address to my address book</span>
              </label>
            </div>
            <div class="col-12">
              <label class="form-label small fw-bold">Delivery Instructions / Order Notes</label>
              <textarea name="order_notes" class="form-control form-control-sm" rows="2" placeholder="Gate code, call on arrival, gift instructions..."><?= sanitize($_POST['order_notes'] ?? '') ?></textarea>
            </div>
          </div>
        </div>

        <!-- Step 3: Delivery Options -->
        <div class="bc-panel">
          <h4 class="mb-3">3. Delivery Options</h4><p id="deliveryNote" role="status" class="small"></p>
          <div class="d-grid gap-2">
            <label class="p-3 rounded-4 border d-flex justify-content-between align-items-center" style="cursor:pointer;background:var(--bc-surface-alt);">
              <span class="d-flex align-items-center gap-2">
                <input type="radio" name="delivery_type" value="standard" <?= $deliveryType === 'standard' ? 'checked' : '' ?> onchange="switchDelivery('standard')">
                <span>
                  <strong class="d-block small">Standard Fresh Delivery</strong>
                  <small class="text-muted">Aroma-sealed courier dispatch (2–5 business days)</small>
                </span>
              </span>
              <strong id="standardCost"><?= $bag['subtotal'] >= $bag['free_threshold'] ? '<span class="text-success">FREE</span>' : '₹' . number_format($bag['standard_fee'], 2) ?></strong>
            </label>

            <?php if ($bag['express_enabled']): ?>
            <label class="p-3 rounded-4 border d-flex justify-content-between align-items-center" style="cursor:pointer;">
              <span class="d-flex align-items-center gap-2">
                <input type="radio" name="delivery_type" value="express" <?= $deliveryType === 'express' ? 'checked' : '' ?> onchange="switchDelivery('express')">
                <span>
                  <strong class="d-block small">Express Priority Dispatch</strong>
                  <small class="text-muted">Priority oven-to-door handling (1–3 business days)</small>
                </span>
              </span>
              <strong id="expressCost">₹<?= number_format($bag['express_fee'], 2) ?></strong>
            </label>
            <?php endif; ?>
          </div>
        </div>

        <!-- Step 4: Payment -->
        <?php require __DIR__.'/includes/bcup-choice.php'; ?>
      </div>

      <!-- Summary Column -->
      <div class="col-lg-5">
        <div class="bc-ticket-card position-sticky" style="top:92px;">
          <div class="bc-ticket-head">
            <small>STEP 5 PREVIEW · <?= $bag['selected_count'] ?> ITEMS</small>
            <h4>YOUR ORDER TICKET</h4>
          </div>
          <div class="bc-ticket-body">
            <div class="mb-3" style="max-height:260px;overflow-y:auto;">
              <?php foreach ($selectedItems as $it): ?>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom small">
                  <div>
                    <strong class="d-block"><?= sanitize($it['name']) ?></strong>
                    <span class="text-muted">Qty <?= $it['quantity'] ?> × ₹<?= number_format($it['price'], 2) ?></span>
                  </div>
                  <strong>₹<?= number_format($it['line_total'], 2) ?></strong>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="d-flex justify-content-between small mb-1"><span>Subtotal</span><span>₹<?= number_format($bag['subtotal'], 2) ?></span></div>
            <?php if ($bag['discount'] > 0): ?><div class="d-flex justify-content-between small mb-1 text-success"><span>Coupon (<?= sanitize($bag['coupon_code']) ?>)</span><span>−₹<?= number_format($bag['discount'], 2) ?></span></div><?php endif; ?>
            <div class="d-flex justify-content-between small mb-1"><span id="deliveryMode">Delivery (<?= ucfirst($deliveryType) ?>)</span><span id="deliveryCost"><?= $bag['shipping_fee'] > 0 ? '₹' . number_format($bag['shipping_fee'], 2) : 'FREE' ?></span></div>
            <?php if ($bag['gift_wrap_fee'] > 0): ?><div class="d-flex justify-content-between small mb-1"><span>Gift Wrap</span><span>₹<?= number_format($bag['gift_wrap_fee'], 2) ?></span></div><?php endif; ?>
          </div>
          <div class="bc-ticket-foot">
            <div class="d-flex justify-content-between align-items-baseline mb-3">
              <strong class="small text-uppercase fw-bold">Total Payable</strong>
              <strong id="payable" class="bc-ticket-total">₹<?= number_format($bag['grand_total'], 2) ?></strong>
            </div>
            <button type="submit" class="bc-btn bc-btn-gold w-100">Confirm &amp; Place Order →</button>
          </div>
        </div>
      </div>
    </div>
  </form>
</main>

<script>
function fillSavedAddress(sel) {
  if (!sel.value) return;
  try {
    const a = JSON.parse(sel.value);
    document.getElementById('addrTypeField').value = ['Home','Office','Other'].includes(a.label) ? a.label : 'Other';
    document.getElementById('fullNameField').value = a.recipient || '';
    document.getElementById('phoneField').value = a.phone || '';
    document.getElementById('streetField').value = a.street || '';
    document.getElementById('landmarkField').value = a.landmark || '';
    document.getElementById('cityField').value = a.city || '';
    document.getElementById('stateField').value = a.state || '';
    document.getElementById('pinField').value = a.postal || '';
    switchDelivery();
  } catch {}
}
window.addEventListener('DOMContentLoaded', () => {
  const sel = document.getElementById('savedAddressSelect');
  pinInput.addEventListener('input',switchDelivery);
  if (sel && sel.value && <?= json_encode($_SERVER['REQUEST_METHOD']!=='POST') ?>) fillSavedAddress(sel);
  else switchDelivery();
});
const checkoutForm=document.getElementById('bcCheckoutForm');
const pinInput=document.getElementById('pinField');
let quoteSerial=0;
async function switchDelivery(){
  const seq=++quoteSerial, note=document.getElementById('deliveryNote');
  const submit=checkoutForm.querySelector('[type=submit]');
  const pin=pinInput.value.trim(), type=checkoutForm.elements.delivery_type.value;
  const express=checkoutForm.querySelector('[value="express"]');
  submit.disabled=true;
  note.className='small text-muted';
  if(!/^[1-9]\d{5}$/.test(pin)){note.textContent='Enter a six-digit PIN for delivery pricing.';return;}
  note.textContent='Checking delivery…';
  try{
    const body=new URLSearchParams({preview_delivery:'1',payment_method:checkoutForm.elements.payment_method?.value||'',zip_code:pin,delivery_type:type,csrf_token:checkoutForm.elements.csrf_token.value});
    const response=await fetch('checkout.php',{method:'POST',body});
    if(!response.ok) throw Error();
    const q=await response.json();
    if(seq!==quoteSerial)return;
    if(express){
      express.disabled=!q.available;
      if(express.disabled && express.checked){
        checkoutForm.elements.delivery_type.value='standard';
        return switchDelivery();
      }
      document.getElementById('expressCost').textContent=q.available?'₹'+q.express.toFixed(2):'Unavailable';
    }
    const price=n=>n?'₹'+n.toFixed(2):'FREE';
    document.getElementById('standardCost').textContent=price(q.standard);
    document.getElementById('deliveryCost').textContent=price(q.fee);
    document.getElementById('deliveryMode').textContent=type==='express'?'Express delivery':'Standard delivery';
    document.getElementById('payable').textContent='₹'+q.total.toFixed(2);
    document.getElementById('quotedTotalInput').value=q.total.toFixed(2);
    note.className=q.error?'small text-danger':'small text-success';
    note.textContent=q.error || (type==='express'?'Express delivery available for '+pin:q.message);
    submit.disabled=!!q.error;
  }catch{
    if(seq===quoteSerial)note.textContent='Unable to verify delivery. Re-enter your PIN or refresh.';
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

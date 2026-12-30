<?php
require_once __DIR__ . '/../config/config.php';
require_admin();
header('Cache-Control: no-store');

$flash = $_SESSION['sf_flash'] ?? '';
$error = '';
unset($_SESSION['sf_flash']);

$sectionsList = [
    'hero' => 'Hero Banner Slider',
    'categories' => 'Shop by Category',
    'flavours' => 'Shop by Flavour',
    'budget' => 'Shop by Budget',
    'bestsellers' => 'Best Selling Products',
    'trending' => 'Trending Products',
    'new_arrivals' => 'New Arrivals',
    'featured' => 'Featured Collection',
    'offers' => 'Limited Time Offers & Coupons',
    'combos' => 'Combo Packs',
    'family_packs' => 'Family Packs',
    'gift_hampers' => 'Premium Gift Hampers',
    'sugar_free' => 'Sugar-Free Collection',
    'recently_viewed' => 'Recently Viewed',
    'recommended' => 'Personalized Recommendations',
    'reviews' => 'Customer Reviews',
    'story' => 'Our Bakery Story',
    'ingredients' => 'Ingredients & Quality',
    'faq' => 'Frequently Asked Questions',
    'newsletter' => 'Newsletter Subscription'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        bcCheck(verify_csrf($_POST['csrf'] ?? ''), 'Session expired. Refresh and retry.');
        $act = $_POST['sf_action'] ?? '';

        if ($act === 'save_settings') {
            $keys = [
                'announcement_text', 'free_delivery_threshold', 'standard_shipping_fee',
                'express_shipping_fee', 'gift_wrap_fee', 'flash_sale_title', 'flash_sale_end',
                'bakery_fssai', 'bakery_whatsapp', 'bakery_phone', 'bakery_email', 'bakery_address',
                'payment_gateway_key_id'
            ];
            $stmt = $pdo->prepare($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'INSERT INTO bc_store_settings (setting_key, setting_value) VALUES (?,?) ON CONFLICT (setting_key) DO UPDATE SET setting_value=EXCLUDED.setting_value' : 'INSERT INTO bc_store_settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
            foreach (["free_delivery_threshold","standard_shipping_fee","express_shipping_fee","gift_wrap_fee"] as $fee) {
                bcCheck(is_numeric($_POST[$fee]??null) && $_POST[$fee]>=0 && $_POST[$fee]<=1000000,"Check the delivery and gift fees.");
            }
            foreach ($keys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            $stmt->execute(['express_shipping_enabled', !empty($_POST['express_shipping_enabled']) ? '1' : '0']);
            $stmt->execute(['flash_sale_enabled', !empty($_POST['flash_sale_enabled']) ? '1' : '0']);
            $stmt->execute(['payment_gateway_enabled', '0']);
            $stmt->execute(['monetary_rewards_enabled', !empty($_POST['monetary_rewards_enabled']) ? '1' : '0']);

            $vis = [];
            $postedVis = $_POST['vis'] ?? [];
            foreach (array_keys($sectionsList) as $sk) {
                $vis[$sk] = !empty($postedVis[$sk]) ? 1 : 0;
            }
            $stmt->execute(['section_visibility', json_encode($vis)]);
            $_SESSION['sf_flash'] = 'Storefront settings & homepage visibility saved.';
        } elseif ($act === 'add_banner') {
            $title = trim((string)($_POST['title'] ?? ''));
            $subtitle = trim((string)($_POST['subtitle'] ?? ''));
            $badge = trim((string)($_POST['badge_text'] ?? ''));
            $ctaText = trim((string)($_POST['cta_text'] ?? 'Shop Now'));
            $ctaLink = trim((string)($_POST['cta_link'] ?? 'products.php'));
            $theme = ($_POST['theme'] ?? 'warm') === 'dark' ? 'dark' : 'warm';
            $image = trim((string)($_POST['existing_image'] ?? ''));
            $allowedMedia = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'mp4', 'webm', 'mov', 'm4v', 'ogv', 'ogg'];
            if (!empty($_FILES['banner_image']['name'])) {
                $fErr = $_FILES['banner_image']['error'] ?? UPLOAD_ERR_NO_FILE;
                if ($fErr === UPLOAD_ERR_INI_SIZE || $fErr === UPLOAD_ERR_FORM_SIZE) {
                    bcCheck(false, 'Uploaded file is too large for server limit. Compress the video or increase upload_max_filesize in php.ini.');
                }
                bcCheck($fErr === UPLOAD_ERR_OK, 'Upload failed (error code ' . (int)$fErr . '). Please try again.');
                $ext = strtolower(pathinfo($_FILES['banner_image']['name'], PATHINFO_EXTENSION));
                bcCheck(in_array($ext, $allowedMedia, true), 'Upload a valid photo (JPG, PNG, WEBP, GIF, AVIF) or video (MP4, WEBM, MOV, M4V, OGG).');
                $isVid = in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogv', 'ogg'], true);
                $maxBytes = $isVid ? 50 * 1024 * 1024 : 10 * 1024 * 1024;
                bcCheck(($_FILES['banner_image']['size'] ?? 0) <= $maxBytes, $isVid ? 'Video must be 50MB or smaller.' : 'Image must be 10MB or smaller.');
                $image = ($isVid ? 'banner_vid_' : 'banner_') . time() . '_' . rand(100, 999) . '.' . $ext;
                bcCheck(move_uploaded_file($_FILES['banner_image']['tmp_name'], __DIR__ . '/../uploads/' . $image), 'Could not save uploaded file.');
            }
            bcCheck($title !== '' && $image !== '', 'Banner title and photo/video are required.');
            bcq("INSERT INTO bc_banners (title, subtitle, badge_text, cta_text, cta_link, image, theme, is_active) VALUES (?,?,?,?,?,?,?,1)", [
                $title, $subtitle, $badge, $ctaText, $ctaLink, $image, $theme
            ]);
            $_SESSION['sf_flash'] = 'Homepage banner added.';
        } elseif ($act === 'update_banner_media') {
            $bid = (int)($_POST['banner_id'] ?? 0);
            bcCheck($bid > 0, 'Invalid banner.');
            $image = trim((string)($_POST['existing_image'] ?? ''));
            $allowedMedia = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'mp4', 'webm', 'mov', 'm4v', 'ogv', 'ogg'];
            if (!empty($_FILES['banner_image']['name'])) {
                $fErr = $_FILES['banner_image']['error'] ?? UPLOAD_ERR_NO_FILE;
                if ($fErr === UPLOAD_ERR_INI_SIZE || $fErr === UPLOAD_ERR_FORM_SIZE) {
                    bcCheck(false, 'Uploaded file is too large for server limit. Compress the video or increase upload_max_filesize in php.ini.');
                }
                bcCheck($fErr === UPLOAD_ERR_OK, 'Upload failed (error code ' . (int)$fErr . '). Please try again.');
                $ext = strtolower(pathinfo($_FILES['banner_image']['name'], PATHINFO_EXTENSION));
                bcCheck(in_array($ext, $allowedMedia, true), 'Upload a valid photo (JPG, PNG, WEBP, GIF, AVIF) or video (MP4, WEBM, MOV, M4V, OGG).');
                $isVid = in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogv', 'ogg'], true);
                $maxBytes = $isVid ? 50 * 1024 * 1024 : 10 * 1024 * 1024;
                bcCheck(($_FILES['banner_image']['size'] ?? 0) <= $maxBytes, $isVid ? 'Video must be 50MB or smaller.' : 'Image must be 10MB or smaller.');
                $image = ($isVid ? 'banner_vid_' : 'banner_') . time() . '_' . rand(100, 999) . '.' . $ext;
                bcCheck(move_uploaded_file($_FILES['banner_image']['tmp_name'], __DIR__ . '/../uploads/' . $image), 'Could not save uploaded file.');
            }
            bcCheck($image !== '', 'Choose a photo/video file or enter an existing filename.');
            bcq("UPDATE bc_banners SET image=? WHERE id=?", [$image, $bid]);
            $_SESSION['sf_flash'] = 'Banner media updated.';
        } elseif ($act === 'toggle_banner') {
            $bid = (int)($_POST['banner_id'] ?? 0);
            bcq("UPDATE bc_banners SET is_active = 1 - is_active WHERE id=?", [$bid]);
            $_SESSION['sf_flash'] = 'Banner visibility updated.';
        } elseif ($act === 'delete_banner') {
            bcq("DELETE FROM bc_banners WHERE id=?", [(int)($_POST['banner_id'] ?? 0)]);
            $_SESSION['sf_flash'] = 'Banner removed.';
        } elseif ($act === 'update_product_tags') {
            $pid = (int)($_POST['product_id'] ?? 0);
            bcq("UPDATE products SET flavour=?, eggless_verified=1, is_eggless=?, is_sugar_free=?, is_gluten_free=?, is_combo=?, is_family_pack=?, is_gift_hamper=?, shelf_life=?, allergens=? WHERE id=?", [
                trim((string)($_POST['flavour'] ?? '')),
                !empty($_POST['is_eggless']) ? 1 : 0,
                !empty($_POST['is_sugar_free']) ? 1 : 0,
                !empty($_POST['is_gluten_free']) ? 1 : 0,
                !empty($_POST['is_combo']) ? 1 : 0,
                !empty($_POST['is_family_pack']) ? 1 : 0,
                !empty($_POST['is_gift_hamper']) ? 1 : 0,
                trim((string)($_POST['shelf_life'] ?? '')),
                trim((string)($_POST['allergens'] ?? '')),
                $pid
            ]);
            $_SESSION['sf_flash'] = 'Product attributes synced with storefront.';
        } elseif ($act === 'reply_review') {
            $rid = (int)($_POST['review_id'] ?? 0);
            $status = in_array($_POST['status'] ?? '', ['approved', 'hidden', 'flagged'], true) ? $_POST['status'] : 'approved';
            $reply = trim((string)($_POST['admin_reply'] ?? ''));
            bcq("UPDATE reviews SET status=?, admin_reply=?, admin_replied_at=IF(?<>'', NOW(), admin_replied_at) WHERE id=?", [$status, $reply, $reply, $rid]);
            $_SESSION['sf_flash'] = 'Review updated.';
        } elseif ($act === 'answer_qa') {
            $qid = (int)($_POST['qa_id'] ?? 0);
            $ans = trim((string)($_POST['answer'] ?? ''));
            bcCheck($ans !== '', 'Enter an answer.');
            bcq("UPDATE bc_product_qa SET answer=?, answered_by=?, answered_at=NOW() WHERE id=?", [$ans, (int)$_SESSION['admin_id'], $qid]);
            $_SESSION['sf_flash'] = 'Question answered.';
        } elseif ($act === 'handle_order_request') {
            $rqId = (int)($_POST['request_id'] ?? 0);
            $status = in_array($_POST['status'] ?? '', ['Pending', 'Approved', 'Rejected', 'Completed', 'Refunded'], true) ? $_POST['status'] : 'Pending';
            bcCheck($status!=='Refunded','Record completed refunds in Payments.');
            $refund = (float)($_POST['refund_amount'] ?? 0);
            $note = trim((string)($_POST['admin_note'] ?? ''));
            $orderTotal=bcq("SELECT o.total_amount FROM orders o JOIN bc_order_requests r ON r.order_id=o.id WHERE r.id=?",[$rqId])->fetchColumn();
            bcCheck($orderTotal!==false && $refund>=0 && $refund<=(float)$orderTotal,"Check the refund amount against the order total.");
            $changed=bcq("UPDATE bc_order_requests SET status=?, refund_amount=?, admin_note=? WHERE id=? AND status<>'Refunded'", [$status, $refund, $note, $rqId]);
            bcCheck($changed->rowCount()>0,'No change or refund already recorded.');
            $reqRow = bcq("SELECT r.user_id, o.order_number FROM bc_order_requests r JOIN orders o ON o.id=r.order_id WHERE r.id=?", [$rqId])->fetch(PDO::FETCH_ASSOC);
            if ($reqRow) {
                bc_notify_user((int)$reqRow['user_id'], "Request Update · {$reqRow['order_number']}", "Your return/issue request is now marked: {$status}.", "account.php?tab=returns");
            }
            $_SESSION['sf_flash'] = 'Customer request updated.';
        } elseif ($act === 'update_order_tracking') {
            $oid = (int)($_POST['order_id'] ?? 0);
            $stage = trim((string)($_POST['fulfillment_stage'] ?? ''));
            $courier = trim((string)($_POST['courier_name'] ?? ''));
            $tracking = trim((string)($_POST['tracking_number'] ?? ''));
            bcCheck($oid > 0 && $stage !== '', 'Select order and stage.');
            bcUpdateTracking($oid,$stage,$courier,$tracking);
            $_SESSION['sf_flash'] = 'Order tracking timeline updated.';
        }

        header('Location: storefront.php', true, 303);
        exit;
    } catch (Throwable $e) {
        $error = $e instanceof DomainException ? $e->getMessage() : 'Could not save changes.';
    }
}

$visMap = json_decode((string)bc_setting('section_visibility', '{}'), true) ?: [];
$banners = bcq("SELECT * FROM bc_banners ORDER BY sort_order ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
$products = bcq("SELECT id, name, image, flavour, eggless_verified, is_eggless, is_sugar_free, is_gluten_free, is_combo, is_family_pack, is_gift_hamper, shelf_life, allergens FROM products ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$sfItem=max(0,(int)($_GET['item']??0));
$sfFocus=$_GET['focus']??'';
$reviews = bcq("SELECT r.*, p.name AS product_name, u.name AS customer_name FROM reviews r JOIN products p ON p.id=r.product_id JOIN users u ON u.id=r.user_id ORDER BY (r.id=?) DESC, r.id DESC LIMIT 20",[$sfFocus==='reviews'?$sfItem:0])->fetchAll(PDO::FETCH_ASSOC);
$qas = bcq("SELECT q.*, p.name AS product_name, u.name AS asker_name FROM bc_product_qa q JOIN products p ON p.id=q.product_id JOIN users u ON u.id=q.user_id ORDER BY (q.id=?) DESC, q.id DESC LIMIT 20",[$sfFocus==='questions'?$sfItem:0])->fetchAll(PDO::FETCH_ASSOC);
$orderReqs = bcq("SELECT r.*, o.order_number, u.name AS customer_name FROM bc_order_requests r JOIN orders o ON o.id=r.order_id JOIN users u ON u.id=r.user_id ORDER BY (r.id=?) DESC, r.id DESC LIMIT 20",[$sfFocus==='requests'?$sfItem:0])->fetchAll(PDO::FETCH_ASSOC);
$activeOrders = bcq("SELECT id, order_number, order_status, fulfillment_stage, courier_name, tracking_number FROM orders WHERE order_status NOT IN ('Delivered','Cancelled') AND (payment_method='COD' OR payment_status='Paid') ORDER BY (id=?) DESC,id DESC LIMIT 30",[$sfFocus==='tracking'?$sfItem:0])->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Storefront Controls · ButterCrunch Admin</title>
<link rel="stylesheet" href="studio.css?v=5">
<style>
  .sf-card { background:#fff; border:1px solid #e6dfd5; border-radius:16px; padding:20px; margin-bottom:20px; }
  .sf-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; }
  .sf-field { display:flex; flex-direction:column; gap:5px; font-size:13px; }
  .sf-field input, .sf-field select, .sf-field textarea { padding:9px 11px; border:1px solid #d9d0c5; border-radius:9px; font:inherit; }
  .sf-btn { background:#321B14; color:#FFF8EB; border:0; border-radius:10px; padding:9px 16px; font-weight:600; cursor:pointer; }
  .sf-btn-gold { background:#F4B942; color:#321B14; }
  table.sf-tbl { width:100%; border-collapse:collapse; font-size:13px; }
  table.sf-tbl th, table.sf-tbl td { padding:9px 8px; border-bottom:1px solid #eee7dd; text-align:left; }
</style>
</head>
<body class="bc">
<?php require __DIR__ . '/shell.php'; ?>
<main>
  <div class="bc-row">
    <div><div class="eyebrow">CUSTOMER STOREFRONT</div><h1>Storefront, Banners &amp; Operations Sync</h1></div>
    <a class="gold" href="../index.php" target="_blank">Preview Storefront ↗</a>
  </div>

  <?php if ($flash || $error): ?>
    <p role="alert" style="padding:12px 16px;border-radius:12px;background:<?= $error ? '#fee2e2' : '#dcfce7' ?>;font-weight:600;">
      <?= sanitize($error ?: $flash) ?>
    </p>
  <?php endif; ?>

  <!-- 1. Store Settings & Homepage Visibility -->
  <section class="sf-card">
    <h2>Delivery Rules, Flash Sale, Gateway &amp; Section Visibility</h2>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
      <input type="hidden" name="sf_action" value="save_settings">
      <div class="sf-grid">
        <label class="sf-field">Announcement Bar Text<input name="announcement_text" value="<?= sanitize(bc_setting('announcement_text')) ?>"></label>
        <label class="sf-field">Free Delivery Threshold (₹)<input type="number" step="1" name="free_delivery_threshold" value="<?= sanitize(bc_setting('free_delivery_threshold', 499)) ?>"></label>
        <label class="sf-field">Standard Shipping Fee (₹)<input type="number" step="1" name="standard_shipping_fee" value="<?= sanitize(bc_setting('standard_shipping_fee', 49)) ?>"></label>
        <label class="sf-field">Express Shipping Fee (₹)<input type="number" step="1" name="express_shipping_fee" value="<?= sanitize(bc_setting('express_shipping_fee', 99)) ?>"></label>
        <label class="sf-field">Gift Wrap Fee (₹)<input type="number" step="1" name="gift_wrap_fee" value="<?= sanitize(bc_setting('gift_wrap_fee', 35)) ?>"></label>
        <label class="sf-field">Bakery FSSAI Number<input name="bakery_fssai" value="<?= sanitize(bc_setting('bakery_fssai')) ?>"></label>
        <label class="sf-field">WhatsApp Number<input name="bakery_whatsapp" value="<?= sanitize(bc_setting('bakery_whatsapp')) ?>"></label>
        <label class="sf-field">Bakery Phone<input name="bakery_phone" value="<?= sanitize(bc_setting('bakery_phone')) ?>"></label>
        <label class="sf-field">Bakery Email<input name="bakery_email" value="<?= sanitize(bc_setting('bakery_email')) ?>"></label>
        <label class="sf-field">Bakery Address<input name="bakery_address" value="<?= sanitize(bc_setting('bakery_address')) ?>"></label>
        <label class="sf-field">Flash Sale Title<input name="flash_sale_title" value="<?= sanitize(bc_setting('flash_sale_title')) ?>"></label>
        <label class="sf-field">Flash Sale End (YYYY-MM-DD HH:MM:SS)<input name="flash_sale_end" placeholder="2026-12-31 23:59:59" value="<?= sanitize(bc_setting('flash_sale_end')) ?>"></label>
        <label class="sf-field">Gateway Key ID (Razorpay/etc.)<input name="payment_gateway_key_id" value="<?= sanitize(bc_setting('payment_gateway_key_id')) ?>"></label>
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:16px;margin:14px 0;font-size:13px;">
        <label><input type="checkbox" name="express_shipping_enabled" value="1" <?= bc_setting('express_shipping_enabled') ? 'checked' : '' ?>> Express Delivery Enabled</label>
        <label><input type="checkbox" name="flash_sale_enabled" value="1" <?= bc_setting('flash_sale_enabled') ? 'checked' : '' ?>> Flash Sale Active</label>
        <p>Cash on delivery only. Online payments require a verified gateway integration.</p>
        <label><input type="checkbox" name="monetary_rewards_enabled" value="1" <?= bc_setting('monetary_rewards_enabled') ? 'checked' : '' ?>> Enable Monetary Loyalty Redemption</label>
      </div>
      <h3>Homepage Section Visibility</h3>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:8px;margin-bottom:14px;font-size:13px;">
        <?php foreach ($sectionsList as $sk => $sl): ?>
          <label><input type="checkbox" name="vis[<?= $sk ?>]" value="1" <?= ($visMap[$sk] ?? 1) ? 'checked' : '' ?>> <?= sanitize($sl) ?></label>
        <?php endforeach; ?>
      </div>
      <button class="sf-btn sf-btn-gold" type="submit">Save Storefront Configuration</button>
    </form>
  </section>

  <!-- 2. Granular Order Tracking Stages -->
  <section class="sf-card">
    <h2 id="tracking">Order tracking &amp; delivery</h2>
    <form method="post" class="sf-grid" style="align-items:end;">
      <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
      <input type="hidden" name="sf_action" value="update_order_tracking">
      <label class="sf-field">Open Order
        <select name="order_id" required>
          <option value="">Select active order...</option>
          <?php foreach ($activeOrders as $ao): ?>
            <option value="<?= (int)$ao['id'] ?>" <?= $sfFocus==='tracking' && (int)$ao['id']===$sfItem?'selected':'' ?>
              data-stage="<?=sanitize($ao['fulfillment_stage'] ?: ($ao['order_status']==='Pending'?'Order Placed':$ao['order_status']))?>"
              data-courier="<?=sanitize($ao['courier_name']??'')?>" data-tracking="<?=sanitize($ao['tracking_number']??'')?>"><?= sanitize($ao['order_number'] . ' (' . $ao['order_status'] . ' / ' . ($ao['fulfillment_stage'] ?: 'Order Placed') . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="sf-field">Fulfillment Milestone
        <select name="fulfillment_stage" required><option value="">Choose next milestone</option>
          <?php foreach (['Order Placed','Confirmed','Processing','Packed','Ready to Dispatch','Shipped','In Transit','Out for Delivery','Delivered'] as $st): ?>
            <option value="<?= $st ?>"><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="sf-field">Courier Partner<input name="courier_name" placeholder="BlueDart / Delhivery"></label>
      <label class="sf-field">Tracking Number<input name="tracking_number" placeholder="AWB123456"></label>
      <button class="sf-btn" type="submit">Update Timeline</button>
    </form>
  </section>

  <!-- 3. Homepage Banners -->
  <section class="sf-card">
    <h2 id="banners">Homepage Hero Banners</h2>
    <form method="post" enctype="multipart/form-data" class="sf-grid" style="align-items:end;margin-bottom:16px;">
      <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
      <input type="hidden" name="sf_action" value="add_banner">
      <label class="sf-field">Headline *<input name="title" required></label>
      <label class="sf-field">Subtitle<input name="subtitle"></label>
      <label class="sf-field">Badge<input name="badge_text" placeholder="FRESH BATCH"></label>
      <label class="sf-field">CTA Link<input name="cta_link" value="products.php"></label>
      <label class="sf-field">Existing Upload Filename<input name="existing_image" placeholder="prod_1786423271_110.webp"></label>
      <label class="sf-field">Or Upload Photo / Video<input type="file" name="banner_image" accept="image/*,video/mp4,video/webm,video/quicktime,video/ogg,.mp4,.webm,.mov,.m4v,.ogg"></label>
      <label class="sf-field">Theme<select name="theme"><option value="warm">Warm Cream</option><option value="dark">Dark Chocolate</option></select></label>
      <button class="sf-btn sf-btn-gold" type="submit">Add Banner</button>
    </form>
    <p style="font-size:12px;color:#75584B;margin:0 0 12px;">Supports photos (JPG, PNG, WEBP, GIF, AVIF up to 10MB) and videos (MP4, WEBM, MOV, M4V, OGG up to 50MB). Videos autoplay muted &amp; looped in the hero box and slide automatically.</p>
    <table class="sf-tbl">
      <thead><tr><th>Title</th><th>Media Preview &amp; Replace</th><th>Theme</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($banners as $b): $isVid = bc_is_video_file($b['image']); ?>
        <tr>
          <td><strong><?= sanitize($b['title']) ?></strong><br><small><?= sanitize($b['subtitle']) ?></small></td>
          <td>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
              <?php if ($isVid): ?>
                <video src="../<?= bc_image_url($b['image']) ?>" muted loop playsinline autoplay style="width:96px;height:56px;object-fit:cover;border-radius:8px;background:#171310;"></video>
              <?php else: ?>
                <img src="../<?= bc_image_url($b['image']) ?>" alt="" style="width:96px;height:56px;object-fit:cover;border-radius:8px;background:#f5efe6;">
              <?php endif; ?>
              <form method="post" enctype="multipart/form-data" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
                <input type="hidden" name="sf_action" value="update_banner_media">
                <input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>">
                <input type="file" name="banner_image" accept="image/*,video/mp4,video/webm,video/quicktime,video/ogg,.mp4,.webm,.mov,.m4v,.ogg" style="max-width:190px;font-size:12px;" required>
                <button class="sf-btn" type="submit" style="padding:6px 10px;font-size:12px;">Replace</button>
              </form>
            </div>
            <small style="color:#75584B;"><?= $isVid ? 'Video' : 'Photo' ?>: <?= sanitize($b['image']) ?></small>
          </td>
          <td><?= sanitize($b['theme']) ?></td>
          <td><?= $b['is_active'] ? 'Active' : 'Hidden' ?></td>
          <td style="display:flex;gap:6px;">
            <form method="post"><input type="hidden" name="csrf" value="<?= get_csrf_token() ?>"><input type="hidden" name="sf_action" value="toggle_banner"><input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>"><button class="sf-btn" type="submit"><?= $b['is_active'] ? 'Hide' : 'Show' ?></button></form>
            <form method="post"><input type="hidden" name="csrf" value="<?= get_csrf_token() ?>"><input type="hidden" name="sf_action" value="delete_banner"><input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>"><button class="sf-btn" type="submit" style="background:#991b1b;">Delete</button></form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <!-- 4. Product Dietary & Collection Tags -->
  <section class="sf-card">
    <h2>Product Dietary, Flavour &amp; Pack Tags</h2>
    <table class="sf-tbl">
      <thead><tr><th>Product</th><th>Attributes</th><th>Save</th></tr></thead>
      <tbody>
        <?php foreach ($products as $pr): ?>
        <tr>
          <td><strong><?= sanitize($pr['name']) ?></strong></td>
          <td colspan="2">
            <form method="post" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
              <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
              <input type="hidden" name="sf_action" value="update_product_tags">
              <input type="hidden" name="product_id" value="<?= (int)$pr['id'] ?>">
              <input name="flavour" value="<?= sanitize($pr['flavour'] ?? '') ?>" placeholder="Flavour" style="width:110px;padding:5px;">
              <input name="shelf_life" value="<?= sanitize($pr['shelf_life'] ?? '') ?>" placeholder="Shelf life" style="width:100px;padding:5px;">
              <input name="allergens" value="<?= sanitize($pr['allergens'] ?? '') ?>" placeholder="Allergens" style="width:130px;padding:5px;">
              <label><input type="checkbox" name="is_eggless" value="1" <?= $pr['eggless_verified'] && $pr['is_eggless'] ? 'checked' : '' ?>> Confirmed eggless</label>
              <label><input type="checkbox" name="is_sugar_free" value="1" <?= $pr['is_sugar_free'] ? 'checked' : '' ?>> Sugar-Free</label>
              <label><input type="checkbox" name="is_gluten_free" value="1" <?= $pr['is_gluten_free'] ? 'checked' : '' ?>> Gluten-Free</label>
              <label><input type="checkbox" name="is_combo" value="1" <?= $pr['is_combo'] ? 'checked' : '' ?>> Combo</label>
              <label><input type="checkbox" name="is_family_pack" value="1" <?= $pr['is_family_pack'] ? 'checked' : '' ?>> Family</label>
              <label><input type="checkbox" name="is_gift_hamper" value="1" <?= $pr['is_gift_hamper'] ? 'checked' : '' ?>> Gift Hamper</label>
              <button class="sf-btn" type="submit">Save</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <!-- 5. Return / Replacement / Refund Requests -->
  <section class="sf-card">
    <h2 id="returns">Customer Return, Replacement &amp; Refund Requests (<?= count($orderReqs) ?>)</h2>
    <?php if (!$orderReqs): ?><p>No return or issue requests yet.</p><?php else: ?>
    <table class="sf-tbl">
      <thead><tr><th>Order</th><th>Customer</th><th>Type &amp; Reason</th><th>Manage</th></tr></thead>
      <tbody>
        <?php foreach ($orderReqs as $rq): ?>
        <tr id="requests-<?=(int)$rq['id']?>">
          <td><?php if($bcShowFinance): ?><a href="payments.php?order=<?=(int)$rq['order_id']?>"><?= sanitize($rq['order_number']) ?> · Payments</a><?php else: ?><?=sanitize($rq['order_number'])?><?php endif ?></td>
          <td><?= sanitize($rq['customer_name']) ?></td>
          <td><strong><?= sanitize($rq['request_type']) ?></strong>: <?= sanitize($rq['reason']) ?><br><small><?= sanitize($rq['details']) ?></small></td>
          <td>
            <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;">
              <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
              <input type="hidden" name="sf_action" value="handle_order_request">
              <input type="hidden" name="request_id" value="<?= (int)$rq['id'] ?>">
              <select name="status">
                <?php foreach (['Pending','Approved','Rejected','Completed','Refunded'] as $rs): ?>
                  <option <?= $rs==='Refunded'?'disabled':'' ?> <?= $rq['status'] === $rs ? 'selected' : '' ?>><?= $rs ?></option>
                <?php endforeach; ?>
              </select>
              <input type="number" step="0.01" title="Proposed amount only. Record completed refunds in Payments." name="refund_amount" value="<?= (float)$rq['refund_amount'] ?>" placeholder="Refund ₹" style="width:90px;">
              <input name="admin_note" value="<?= sanitize($rq['admin_note'] ?? '') ?>" placeholder="Admin note">
              <button class="sf-btn" type="submit">Update</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>

  <!-- 6. Reviews & Product Q&A Moderation -->
  <section class="sf-card">
    <h2 id="moderation">Reviews &amp; Product Q&amp;A Moderation</h2>
    <?php if ($reviews): ?>
    <table class="sf-tbl" style="margin-bottom:16px;">
      <thead><tr><th>Product &amp; Customer</th><th>Review</th><th>Moderate / Reply</th></tr></thead>
      <tbody>
        <?php foreach ($reviews as $rv): ?>
        <tr id="reviews-<?=(int)$rv['id']?>">
          <td><strong><?= sanitize($rv['product_name']) ?></strong><br><small><?= sanitize($rv['customer_name']) ?> · <?= (int)$rv['rating'] ?>★</small></td>
          <td><?= sanitize($rv['comment']) ?></td>
          <td>
            <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;">
              <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
              <input type="hidden" name="sf_action" value="reply_review">
              <input type="hidden" name="review_id" value="<?= (int)$rv['id'] ?>">
              <select name="status"><option value="approved" <?= $rv['status']==='approved'?'selected':'' ?>>Approved</option><option value="hidden" <?= $rv['status']==='hidden'?'selected':'' ?>>Hidden</option><option value="flagged" <?= $rv['status']==='flagged'?'selected':'' ?>>Flagged</option></select>
              <input name="admin_reply" value="<?= sanitize($rv['admin_reply'] ?? '') ?>" placeholder="Reply to customer...">
              <button class="sf-btn" type="submit">Save</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>

    <?php if ($qas): ?>
    <table class="sf-tbl">
      <thead><tr><th>Product</th><th>Question</th><th>Answer</th></tr></thead>
      <tbody>
        <?php foreach ($qas as $qa): ?>
        <tr id="questions-<?=(int)$qa['id']?>">
          <td><?= sanitize($qa['product_name']) ?></td>
          <td><?= sanitize($qa['question']) ?></td>
          <td>
            <form method="post" style="display:flex;gap:6px;">
              <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
              <input type="hidden" name="sf_action" value="answer_qa">
              <input type="hidden" name="qa_id" value="<?= (int)$qa['id'] ?>">
              <input name="answer" value="<?= sanitize($qa['answer'] ?? '') ?>" placeholder="Type bakery answer..." required>
              <button class="sf-btn" type="submit">Reply</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php else: ?><p>No product questions pending.</p><?php endif; ?>
  </section>
</main>
</body>
</html>

<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/store.php';

$tab = $_GET['tab'] ?? 'dashboard';
if ($tab === 'home') $tab = 'dashboard';
if ($tab === 'saved') $tab = 'wishlist';
if ($tab === 'help') $tab = 'support';

if ($tab !== 'offers' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
}
$uid = (int)($_SESSION['user_id'] ?? 0);
header('Cache-Control: no-store');

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $task = $_POST['task'] ?? '';
    $pid = (int)($_POST['pid'] ?? 0);
    $dest = 'account.php?tab=' . urlencode($tab);

    try {
        bcCheck(verify_csrf($_POST['csrf'] ?? ($_POST['csrf_token'] ?? '')), 'Session expired. Please refresh and retry.');

        switch ($task) {
            case 'save':
            case 'remove':
                $dest = 'account.php?tab=wishlist';
                if ($task === 'save') {
                    bcCheck(bcq('SELECT id FROM products WHERE id=?', [$pid])->fetchColumn(), 'Product unavailable.');
                    bcq($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'INSERT INTO wishlist(user_id,product_id) VALUES(?,?) ON CONFLICT (user_id,product_id) DO NOTHING' : 'INSERT IGNORE INTO wishlist(user_id,product_id) VALUES(?,?)', [$uid, $pid]);
                } else {
                    bcq('DELETE FROM wishlist WHERE user_id=? AND product_id=?', [$uid, $pid]);
                }
                break;

            case 'update_profile':
                $dest = 'account.php?tab=profile';
                $name = trim((string)($_POST['name'] ?? ''));
                $phone = trim((string)($_POST['phone'] ?? ''));
                $bday = trim((string)($_POST['birthday'] ?? ''));
                bcCheck($name !== '' && mb_strlen($name) <= 100, 'Enter a valid full name.');
                bcCheck($phone === '' || preg_match('/^(?:\+91|91)?[6-9]\d{9}$/', $phone), 'Enter a valid 10-digit Indian mobile number.');
                bcq('UPDATE users SET name=?, phone=? WHERE id=?', [$name, $phone, $uid]);
                $_SESSION['user_name'] = $name;
                if ($bday !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $bday)) {
                    bcq($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'INSERT INTO bc_user_preferences (user_id, birthday) VALUES (?,?) ON CONFLICT (user_id) DO UPDATE SET birthday=EXCLUDED.birthday' : 'INSERT INTO bc_user_preferences (user_id, birthday) VALUES (?,?) ON DUPLICATE KEY UPDATE birthday=VALUES(birthday)', [$uid, $bday]);
                }
                if (!empty($_FILES['avatar']['name']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                    bcCheck(in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true), 'Avatar must be JPG, PNG, or WEBP.');
                    bcCheck($_FILES['avatar']['size'] <= 4 * 1024 * 1024, 'Avatar must be under 4 MB.');
                    $fname = 'avatar_' . $uid . '_' . time() . '.' . $ext;
                    move_uploaded_file($_FILES['avatar']['tmp_name'], __DIR__ . '/uploads/' . $fname);
                    bcq('UPDATE users SET avatar=? WHERE id=?', [$fname, $uid]);
                }
                break;

            case 'change_password':
                $dest = 'account.php?tab=password';
                $curr = (string)($_POST['current_password'] ?? '');
                $newp = (string)($_POST['new_password'] ?? '');
                $conf = (string)($_POST['confirm_password'] ?? '');
                $hash = bcq('SELECT password FROM users WHERE id=?', [$uid])->fetchColumn();
                bcCheck($hash && password_verify($curr, (string)$hash), 'Current password is incorrect.');
                $pwErr = bc_validate_password_policy($newp, 8);
                bcCheck($pwErr === '', $pwErr);
                bcCheck($newp === $conf, 'New passwords do not match.');
                bcq('UPDATE users SET password=? WHERE id=?', [bc_password_hash($newp), $uid]);
                bcq('UPDATE bc_people SET revision=revision+1 WHERE user_id=?', [$uid]);
                bcq('DELETE FROM bc_customer_remember_tokens WHERE user_id=?', [$uid]);
                bcq('DELETE FROM bc_user_sessions WHERE user_id=? AND session_id<>?', [$uid, session_id()]);
                session_regenerate_id(true);
                bc_record_session($uid);
                $_SESSION['bc_rev'] = (int)bcq('SELECT revision FROM bc_people WHERE user_id=?', [$uid])->fetchColumn();
                break;

            case 'address':
                $dest = 'account.php?tab=addresses';
                $label = in_array($_POST['label'] ?? '', ['Home', 'Office', 'Other'], true) ? $_POST['label'] : 'Home';
                $recipient = trim((string)($_POST['recipient'] ?? ''));
                $phone = preg_replace('/\s+/', '', (string)($_POST['phone'] ?? ''));
                $street = trim((string)($_POST['street'] ?? ''));
                $landmark = trim((string)($_POST['landmark'] ?? ''));
                $city = trim((string)($_POST['city'] ?? ''));
                $state = trim((string)($_POST['state'] ?? ''));
                $postal = trim((string)($_POST['postal'] ?? ''));
                $isDef = !empty($_POST['is_default']) ? 1 : 0;
                bcCheck($recipient !== '' && $street !== '' && $city !== '', 'Fill in all required address fields.');
                bcCheck(preg_match('/^(?:\+91|91)?[6-9]\d{9}$/', $phone), 'Enter a valid 10-digit Indian phone number.');
                bcCheck(preg_match('/^[1-9]\d{5}$/', $postal), 'Enter a valid 6-digit PIN code.');
                if ($isDef) bcq('UPDATE bc_addresses SET is_default=0 WHERE user_id=?', [$uid]);
                bcq('INSERT INTO bc_addresses (user_id, label, recipient, phone, street, landmark, city, state, postal, is_default) VALUES (?,?,?,?,?,?,?,?,?,?)', [
                    $uid, $label, $recipient, $phone, $street, $landmark, $city, $state, $postal, $isDef
                ]);
                break;

            case 'set_default_address':
                $dest = 'account.php?tab=addresses';
                bcq('UPDATE bc_addresses SET is_default=0 WHERE user_id=?', [$uid]);
                bcq('UPDATE bc_addresses SET is_default=1 WHERE id=? AND user_id=?', [$pid, $uid]);
                break;

            case 'forget':
                $dest = 'account.php?tab=addresses';
                bcq('DELETE FROM bc_addresses WHERE id=? AND user_id=?', [$pid, $uid]);
                break;

            case 'ticket':
            case 'reply':
                $dest = 'account.php?tab=support';
                $body = trim((string)($_POST['body'] ?? ''));
                bcCheck($body !== '' && mb_strlen($body) <= 1500, 'Please enter your message.');
                if ($task === 'ticket') {
                    $subject = trim((string)($_POST['subject'] ?? ''));
                    $category = trim((string)($_POST['category'] ?? 'Order Support'));
                    $orderId = (int)($_POST['order_id'] ?? 0) ?: null;
                    bcCheck($subject !== '' && mb_strlen($subject) <= 120, 'Enter a ticket subject.');
                    if ($orderId) {
                        bcCheck((bool)bcq('SELECT id FROM orders WHERE id=? AND user_id=?', [$orderId, $uid])->fetchColumn(), 'Invalid order reference.');
                    }
                    $attach = null;
                    if (!empty($_FILES['attachment']['name']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
                        $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
                        bcCheck(in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true), 'Attachment must be JPG, PNG, WEBP, or PDF.');
                        $attach = 'tkt_' . $uid . '_' . time() . '.' . $ext;
                        move_uploaded_file($_FILES['attachment']['tmp_name'], __DIR__ . '/uploads/' . $attach);
                    }
                    $tNum = 'TKT-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
                    $ticketStmt=bcq("INSERT INTO bc_tickets (user_id, ticket_number, order_id, category, subject, attachment, status) VALUES (?,?,?,?,?,?,'Open')" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? ' RETURNING id' : ''), [
                        $uid, $tNum, $orderId, substr($category, 0, 32), $subject, $attach
                    ]);
                    $tid = (int)($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql' ? $ticketStmt->fetchColumn() : $pdo->lastInsertId());
                    bcq('INSERT INTO bc_ticket_messages (ticket_id, body) VALUES (?,?)', [$tid, $body]);
                } else {
                    bcCheck((bool)bcq('SELECT id FROM bc_tickets WHERE id=? AND user_id=?', [$pid, $uid])->fetchColumn(), 'Ticket not found.');
                    bcq("UPDATE bc_tickets SET status='Open', updated_at=CURRENT_TIMESTAMP WHERE id=?", [$pid]);
                    bcq('INSERT INTO bc_ticket_messages (ticket_id, body) VALUES (?,?)', [$pid, $body]);
                }
                break;

            case 'submit_feedback':
                $dest = 'account.php?tab=support';
                $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
                $msg = trim((string)($_POST['message'] ?? ''));
                bcCheck($msg !== '', 'Please write your feedback.');
                $uRow = bcq('SELECT name, email FROM users WHERE id=?', [$uid])->fetch(PDO::FETCH_ASSOC);
                bcq('INSERT INTO bc_feedback (user_id, name, email, rating, message) VALUES (?,?,?,?,?)', [$uid, $uRow['name'], $uRow['email'], $rating, $msg]);
                break;

            case 'save_preferences':
                $dest = 'account.php?tab=privacy';
                bcq('INSERT INTO bc_user_preferences (user_id, notif_orders, notif_offers, notif_newsletter, privacy_show_reviews, privacy_personalized) VALUES (?,?,?,?,?,?) ' . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? 'ON CONFLICT (user_id) DO UPDATE SET notif_orders=EXCLUDED.notif_orders, notif_offers=EXCLUDED.notif_offers, notif_newsletter=EXCLUDED.notif_newsletter, privacy_show_reviews=EXCLUDED.privacy_show_reviews, privacy_personalized=EXCLUDED.privacy_personalized' : 'ON DUPLICATE KEY UPDATE notif_orders=VALUES(notif_orders), notif_offers=VALUES(notif_offers), notif_newsletter=VALUES(notif_newsletter), privacy_show_reviews=VALUES(privacy_show_reviews), privacy_personalized=VALUES(privacy_personalized)'), [
                    $uid,
                    !empty($_POST['notif_orders']) ? 1 : 0,
                    !empty($_POST['notif_offers']) ? 1 : 0,
                    !empty($_POST['notif_newsletter']) ? 1 : 0,
                    !empty($_POST['privacy_show_reviews']) ? 1 : 0,
                    !empty($_POST['privacy_personalized']) ? 1 : 0,
                ]);
                break;

            case 'revoke_session':
                $dest = 'account.php?tab=sessions';
                bcq('DELETE FROM bc_user_sessions WHERE id=? AND user_id=?', [$pid, $uid]);
                break;

            case 'deactivate_account':
                $pw = $_POST['confirm_password'] ?? '';
                $hash = bcq('SELECT password FROM users WHERE id=?', [$uid])->fetchColumn();
                bcCheck($hash && password_verify($pw, $hash), 'Password incorrect. Account deactivation cancelled.');
                bcRecord($uid);
                bcq('UPDATE bc_people SET archived=?, revision=revision+1 WHERE user_id=?', [bcnow(), $uid]);
                bcq('UPDATE bc_user_preferences SET deactivated_at=NOW() WHERE user_id=?', [$uid]);
                bcq('DELETE FROM bc_user_sessions WHERE user_id=?', [$uid]);
                bc_customer_clear_remember_cookie($pdo, $uid);
                session_destroy();
                header('Location: login.php');
                exit;
        }
        $_SESSION['shop_notice'] = 'Changes saved successfully.';
    } catch (Throwable $e) {
        $_SESSION['shop_notice'] = $e instanceof DomainException ? $e->getMessage() : 'Could not complete action.';
    }
    header('Location: ' . $dest, true, 303);
    exit;
}

// Fetch Dashboard Data
$user = $uid ? bcq('SELECT * FROM users WHERE id=?', [$uid])->fetch(PDO::FETCH_ASSOC) : null;
$prefs = $uid ? (bcq('SELECT * FROM bc_user_preferences WHERE user_id=?', [$uid])->fetch(PDO::FETCH_ASSOC) ?: []) : [];
$loyalty = $uid ? bc_user_loyalty($uid) : null;

$stats = $uid ? bcq("SELECT
    COUNT(*) AS total_orders,
    SUM(CASE WHEN order_status='Delivered' THEN 1 ELSE 0 END) AS delivered_orders,
    SUM(CASE WHEN order_status IN ('Pending','Processing','Shipped') THEN 1 ELSE 0 END) AS pending_orders,
    COALESCE(SUM(CASE WHEN order_status='Delivered' THEN total_amount ELSE 0 END), 0) AS lifetime_spent,
    COALESCE(SUM(CASE WHEN order_status!='Cancelled' THEN discount ELSE 0 END), 0) AS total_savings
    FROM orders WHERE user_id=?", [$uid])->fetch(PDO::FETCH_ASSOC) : [];

$wishCountDash = $uid ? (int)bcq('SELECT COUNT(*) FROM wishlist WHERE user_id=?', [$uid])->fetchColumn() : 0;
$couponCount = (int)bcq("SELECT COUNT(*) FROM coupons WHERE status='active' AND expiry_date>=CURRENT_DATE")->fetchColumn();
$activeCoupons = bcq("SELECT * FROM coupons WHERE status='active' AND expiry_date>=CURRENT_DATE ORDER BY expiry_date ASC")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = ($tab === 'offers' ? 'Bakery Coupons & Offers' : 'My Account Dashboard') . ' · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>

<main class="bc-wrap bc-section">
  <?php if ($tab === 'offers' && !$uid): ?>
    <div class="bc-section-head">
      <div><span class="bc-eyebrow">BAKERY VOUCHERS</span><h1 class="bc-section-title">Active Coupons &amp; Offers</h1></div>
      <a href="products.php" class="bc-btn bc-btn-gold bc-btn-sm">Shop Now →</a>
    </div>
    <div class="row g-3">
      <?php if (!$activeCoupons): ?><p class="text-muted">No active coupons right now.</p><?php endif; ?>
      <?php foreach ($activeCoupons as $cp): ?>
        <div class="col-md-4"><div class="bc-panel">
          <span class="badge bg-warning text-dark font-monospace fs-6 mb-2"><?= sanitize($cp['code']) ?></span>
          <h3><?= (float)$cp['discount_percentage'] ?>% OFF</h3>
          <p class="small text-muted mb-1">Minimum order: ₹<?= number_format((float)$cp['min_order_amount'], 2) ?></p>
          <small class="text-muted">Valid through <?= sanitize($cp['expiry_date']) ?></small>
        </div></div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
  <div class="bc-dash-shell">
    <!-- Sidebar Navigation -->
    <aside class="bc-dash-side">
      <div class="d-flex align-items-center gap-3 pb-3 border-bottom">
        <img src="<?= bc_image_url($user['avatar'] ?? '', 'assets/placeholder.svg') ?>" alt="" style="width:52px;height:52px;border-radius:50%;object-fit:cover;border:2px solid var(--bc-gold);">
        <div style="min-width:0;">
          <strong class="d-block text-truncate"><?= sanitize($user['name']) ?></strong>
          <span class="badge rounded-pill" style="background:<?= sanitize($loyalty['tier']['badge_color']) ?>;color:#fff;font-size:11px;"><?= sanitize($loyalty['tier']['name']) ?> · <?= (int)$loyalty['points'] ?> pts</span>
        </div>
      </div>
      <nav class="bc-dash-nav" aria-label="Account sections">
        <?php
        $navItems = [
            'dashboard'     => ['icon' => 'fa-gauge',           'label' => 'My Dashboard'],
            'profile'       => ['icon' => 'fa-user',            'label' => 'My Profile & Photo'],
            'password'      => ['icon' => 'fa-key',             'label' => 'Change Password'],
            'orders_link'   => ['icon' => 'fa-box-open',        'label' => 'My Orders', 'href' => 'orders.php'],
            'addresses'     => ['icon' => 'fa-location-dot',    'label' => 'My Addresses'],
            'wishlist'      => ['icon' => 'fa-heart',           'label' => 'My Wishlist (' . $wishCountDash . ')'],
            'cart_link'     => ['icon' => 'fa-bag-shopping',    'label' => 'My Shopping Cart', 'href' => 'cart.php'],
            'saved_later'   => ['icon' => 'fa-bookmark',        'label' => 'Saved for Later'],
            'recent'        => ['icon' => 'fa-clock-rotate-left','label'=> 'Recently Viewed'],
            'offers'        => ['icon' => 'fa-ticket',          'label' => 'My Coupons (' . $couponCount . ')'],
            'reviews'       => ['icon' => 'fa-star',            'label' => 'My Reviews'],
            'returns'       => ['icon' => 'fa-rotate-left',     'label' => 'My Returns'],
            'refunds'       => ['icon' => 'fa-indian-rupee-sign','label'=> 'My Refunds'],
            'notifications' => ['icon' => 'fa-bell',            'label' => 'My Notifications'],
            'support'       => ['icon' => 'fa-headset',         'label' => 'My Support Tickets'],
            'rewards'       => ['icon' => 'fa-award',           'label' => 'My Rewards & Membership'],
            'sessions'      => ['icon' => 'fa-shield-halved',   'label' => 'Login History & Sessions'],
            'privacy'       => ['icon' => 'fa-sliders',         'label' => 'Privacy & Notifications'],
            'deactivate'    => ['icon' => 'fa-user-slash',      'label' => 'Account Deactivation'],
        ];
        foreach ($navItems as $key => $meta):
            $href = $meta['href'] ?? ('account.php?tab=' . $key);
        ?>
          <a href="<?= $href ?>" class="<?= $tab === $key ? 'is-active' : '' ?>">
            <span><i class="fas <?= $meta['icon'] ?> me-2" style="width:18px;"></i><?= $meta['label'] ?></span>
          </a>
        <?php endforeach; ?>
        <a href="logout.php" class="text-danger mt-2 border-top pt-3"><i class="fas fa-right-from-bracket me-2"></i>Logout</a>
      </nav>
    </aside>

    <!-- Main Dashboard Pane -->
    <div>
      <?php if ($tab === 'dashboard'): ?>
        <div class="bc-page-banner mb-4">
          <div>
            <span class="bc-eyebrow">WELCOME BACK</span>
            <h1>HELLO, <?= sanitize(strtoupper($user['name'])) ?></h1>
            <p>Manage your fresh cookie orders, saved addresses, loyalty tier, and support tickets.</p>
          </div>
          <div class="d-flex gap-2">
            <a href="products.php" class="bc-btn bc-btn-gold bc-btn-sm">Shop Fresh Cookies</a>
            <a href="orders.php" class="bc-btn bc-btn-outline bc-btn-sm">Track Orders</a>
          </div>
        </div>

        <div class="bc-kpi-grid">
          <div class="bc-kpi-card"><small>Total Orders</small><strong><?= (int)($stats['total_orders'] ?? 0) ?></strong></div>
          <div class="bc-kpi-card"><small>Delivered Purchases</small><strong><?= (int)($stats['delivered_orders'] ?? 0) ?></strong></div>
          <div class="bc-kpi-card"><small>Lifetime Spending</small><strong>₹<?= number_format((float)($stats['lifetime_spent'] ?? 0), 2) ?></strong></div>
          <div class="bc-kpi-card"><small>Total Savings</small><strong>₹<?= number_format((float)($stats['total_savings'] ?? 0), 2) ?></strong></div>
          <div class="bc-kpi-card"><small>Pending Orders</small><strong><?= (int)($stats['pending_orders'] ?? 0) ?></strong></div>
          <div class="bc-kpi-card"><small>Wishlist Items</small><strong><?= $wishCountDash ?></strong></div>
          <div class="bc-kpi-card"><small>Available Coupons</small><strong><?= $couponCount ?></strong></div>
          <div class="bc-kpi-card"><small>Reward Points</small><strong><?= (int)$loyalty['points'] ?></strong></div>
        </div>

        <div class="bc-panel">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 class="m-0">Recent Orders</h3>
            <a href="orders.php" class="small fw-bold" style="color:var(--bc-caramel);">View all orders →</a>
          </div>
          <?php $recentOrders = bcq("SELECT id, order_number, order_status, total_amount, created_at FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 5", [$uid])->fetchAll(PDO::FETCH_ASSOC);
          if (!$recentOrders): ?>
            <p class="small text-muted mb-0">No orders placed yet. <a href="products.php" style="color:var(--bc-caramel);">Browse cookies →</a></p>
          <?php else: foreach ($recentOrders as $ro): ?>
            <a href="orders.php?ord=<?= urlencode($ro['order_number']) ?>" class="d-flex justify-content-between align-items-center py-2 border-bottom small">
              <div><strong><?= sanitize($ro['order_number']) ?></strong> <span class="text-muted">· <?= date('d M Y', strtotime($ro['created_at'])) ?></span></div>
              <div><span class="badge bg-warning-subtle text-dark me-2"><?= sanitize($ro['order_status']) ?></span><strong>₹<?= number_format((float)$ro['total_amount'], 2) ?></strong></div>
            </a>
          <?php endforeach; endif; ?>
        </div>

      <?php elseif ($tab === 'profile'): ?>
        <div class="bc-panel">
          <h2 class="mb-3">My Profile &amp; Photo</h2>
          <form method="POST" enctype="multipart/form-data" class="row g-3">
            <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="task" value="update_profile">
            <div class="col-md-6"><label class="form-label small fw-bold">Full Name</label><input name="name" class="form-control" required value="<?= sanitize($user['name']) ?>"></div>
            <div class="col-md-6"><label class="form-label small fw-bold">Email <?= !empty($user['email_verified']) ? '<span class="badge bg-success ms-1">Verified</span>' : '<span class="badge bg-secondary ms-1">Unverified</span>' ?></label><input class="form-control" value="<?= sanitize($user['email']) ?>" readonly></div>
            <div class="col-md-6"><label class="form-label small fw-bold">Indian Mobile Number</label><input name="phone" class="form-control" value="<?= sanitize($user['phone'] ?? '') ?>" placeholder="9876543210"></div>
            <div class="col-md-6"><label class="form-label small fw-bold">Birthday (for Birthday Bonus Offers)</label><input type="date" name="birthday" class="form-control" value="<?= sanitize($prefs['birthday'] ?? '') ?>"></div>
            <div class="col-12"><label class="form-label small fw-bold">Update Profile Photo</label><input type="file" name="avatar" accept="image/*" class="form-control"></div>
            <div class="col-12"><button type="submit" class="bc-btn bc-btn-gold">Save Profile Changes</button></div>
          </form>
        </div>

      <?php elseif ($tab === 'password'): ?>
        <div class="bc-panel">
          <h2 class="mb-3">Change Password</h2>
          <form method="POST" class="row g-3" style="max-width:460px;">
            <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="task" value="change_password">
            <div class="col-12"><label class="form-label small fw-bold">Current Password</label><input type="password" name="current_password" class="form-control" autocomplete="current-password" required></div>
            <div class="col-12"><label class="form-label small fw-bold">New Password (min 8 chars, letters + number/symbol)</label><input type="password" name="new_password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required></div>
            <div class="col-12"><label class="form-label small fw-bold">Confirm New Password</label><input type="password" name="confirm_password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required></div>
            <div class="col-12"><button type="submit" class="bc-btn bc-btn-primary">Update Password</button></div>
          </form>
        </div>

      <?php elseif ($tab === 'addresses'): $addrs = shopAddressBook(); ?>
        <div class="bc-panel">
          <h2 class="mb-3">Saved Delivery Addresses</h2>
          <div class="row g-3 mb-4">
            <?php if (!$addrs): ?><p class="small text-muted">No saved addresses yet.</p><?php endif; ?>
            <?php foreach ($addrs as $a): ?>
              <div class="col-md-6"><div class="p-3 rounded-4 border h-100">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <strong><?= sanitize($a['label']) ?></strong>
                  <?php if ($a['is_default']): ?><span class="badge bg-success">Default</span><?php endif; ?>
                </div>
                <div class="small text-muted mb-2"><?= sanitize($a['recipient']) ?> · <?= sanitize($a['phone']) ?><br><?= sanitize($a['street']) ?>, <?= sanitize($a['city']) ?> - <?= sanitize($a['postal']) ?></div>
                <div class="d-flex gap-2">
                  <?php if (!$a['is_default']): ?>
                    <form method="POST" class="m-0"><input type="hidden" name="csrf" value="<?= get_csrf_token() ?>"><input type="hidden" name="task" value="set_default_address"><input type="hidden" name="pid" value="<?= (int)$a['id'] ?>"><button class="bc-btn bc-btn-outline bc-btn-sm">Set Default</button></form>
                  <?php endif; ?>
                  <form method="POST" class="m-0" onsubmit="return confirm('Delete this address?')"><input type="hidden" name="csrf" value="<?= get_csrf_token() ?>"><input type="hidden" name="task" value="forget"><input type="hidden" name="pid" value="<?= (int)$a['id'] ?>"><button class="btn btn-link btn-sm text-danger">Delete</button></form>
                </div>
              </div></div>
            <?php endforeach; ?>
          </div>
          <h4>Add New Address</h4>
          <form method="POST" class="row g-2">
            <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="task" value="address">
            <div class="col-md-3"><select name="label" class="form-select form-select-sm"><option>Home</option><option>Office</option><option>Other</option></select></div>
            <div class="col-md-4"><input name="recipient" class="form-control form-control-sm" placeholder="Full name *" required></div>
            <div class="col-md-5"><input name="phone" class="form-control form-control-sm" placeholder="10-digit mobile *" pattern="(?:\+91|91)?[6-9][0-9]{9}" required></div>
            <div class="col-md-6"><input name="street" class="form-control form-control-sm" placeholder="House, street & locality *" required></div>
            <div class="col-md-6"><input name="landmark" class="form-control form-control-sm" placeholder="Landmark (optional)"></div>
            <div class="col-md-4"><input name="city" class="form-control form-control-sm" placeholder="City *" required></div>
            <div class="col-md-4"><input name="state" class="form-control form-control-sm" placeholder="State"></div>
            <div class="col-md-4"><input name="postal" class="form-control form-control-sm" placeholder="6-digit PIN *" maxlength="6" pattern="[1-9][0-9]{5}" required></div>
            <div class="col-12"><label class="small"><input type="checkbox" name="is_default" value="1"> Make default delivery address</label></div>
            <div class="col-12"><button type="submit" class="bc-btn bc-btn-gold bc-btn-sm">Save Address</button></div>
          </form>
        </div>

      <?php elseif ($tab === 'wishlist'):
        $wRows = bcq("SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM wishlist w JOIN products p ON p.id=w.product_id LEFT JOIN categories c ON c.id=p.category_id WHERE w.user_id=?", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $wIds = array_map(fn($x) => (int)$x['id'], $wRows);
      ?>
        <div class="bc-panel">
          <h2 class="mb-3">My Wishlist (<?= count($wRows) ?>)</h2>
          <?php if (!$wRows): ?><p class="text-muted">No saved cookies yet. Tap the heart icon on any cookie to save it here.</p>
          <?php else: ?><div class="bc-product-grid"><?php foreach ($wRows as $wr) bc_render_product_card($wr, $wIds); ?></div><?php endif; ?>
        </div>

      <?php elseif ($tab === 'saved_later'):
        $slRows = bcq("SELECT s.*, p.name, p.price, p.discount_price, p.image, p.weight FROM bc_saved_for_later s JOIN products p ON p.id=s.product_id WHERE s.user_id=?", [$uid])->fetchAll(PDO::FETCH_ASSOC);
      ?>
        <div class="bc-panel">
          <h2 class="mb-3">Saved for Later</h2>
          <?php if (!$slRows): ?><p class="text-muted">No items saved for later from your cart.</p>
          <?php else: foreach ($slRows as $sl): ?>
            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
              <div><strong><?= sanitize($sl['name']) ?></strong> · ₹<?= number_format(bc_effective_price($sl), 2) ?></div>
              <a href="cart.php" class="bc-btn bc-btn-outline bc-btn-sm">Manage in Cart →</a>
            </div>
          <?php endforeach; endif; ?>
        </div>

      <?php elseif ($tab === 'recent'):
        $recRows = bc_get_recent_products(8);
        $wIds = array_map('intval', bcq('SELECT product_id FROM wishlist WHERE user_id=?', [$uid])->fetchAll(PDO::FETCH_COLUMN));
      ?>
        <div class="bc-panel">
          <h2 class="mb-3">Recently Viewed Products</h2>
          <?php if (!$recRows): ?><p class="text-muted">Browse our cookie collection to see your recently viewed items here.</p>
          <?php else: ?><div class="bc-product-grid"><?php foreach ($recRows as $rr) bc_render_product_card($rr, $wIds); ?></div><?php endif; ?>
        </div>

      <?php elseif ($tab === 'offers'): ?>
        <div class="bc-panel">
          <h2 class="mb-3">My Available Coupons</h2>
          <div class="row g-3">
            <?php if (!$activeCoupons): ?><p class="text-muted">No active coupons at the moment.</p><?php endif; ?>
            <?php foreach ($activeCoupons as $cp): ?>
              <div class="col-md-4"><div class="p-3 rounded-4 border" style="background:var(--bc-surface-alt);">
                <span class="badge bg-warning text-dark font-monospace fs-6 mb-2"><?= sanitize($cp['code']) ?></span>
                <strong class="d-block fs-5"><?= (float)$cp['discount_percentage'] ?>% OFF</strong>
                <small class="text-muted d-block">Min. order ₹<?= number_format((float)$cp['min_order_amount'], 2) ?></small>
                <small class="text-muted">Valid till <?= sanitize($cp['expiry_date']) ?></small>
              </div></div>
            <?php endforeach; ?>
          </div>
        </div>

      <?php elseif ($tab === 'reviews'):
        $myRevs = bcq("SELECT r.*, p.name AS product_name FROM reviews r JOIN products p ON p.id=r.product_id WHERE r.user_id=? ORDER BY r.id DESC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
      ?>
        <div class="bc-panel">
          <h2 class="mb-3">My Product Reviews</h2>
          <?php if (!$myRevs): ?><p class="text-muted">You haven't reviewed any delivered products yet.</p>
          <?php else: foreach ($myRevs as $mr): ?>
            <div class="py-3 border-bottom small">
              <div class="d-flex justify-content-between">
                <a href="product-details.php?id=<?= (int)$mr['product_id'] ?>#reviews" class="fw-bold"><?= sanitize($mr['product_name']) ?></a>
                <span class="text-warning"><?= str_repeat('★', (int)$mr['rating']) ?></span>
              </div>
              <p class="mb-1"><?= sanitize($mr['comment']) ?></p>
              <a href="product-details.php?id=<?= (int)$mr['product_id'] ?>#reviews" style="color:var(--bc-caramel);">Edit or manage on product page →</a>
            </div>
          <?php endforeach; endif; ?>
        </div>

      <?php elseif ($tab === 'returns' || $tab === 'refunds'):
        $reqs = bcq("SELECT r.*, o.order_number FROM bc_order_requests r JOIN orders o ON o.id=r.order_id WHERE r.user_id=? ORDER BY r.id DESC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $credits = bcq("SELECT * FROM bc_credit_ledger WHERE user_id=? ORDER BY id DESC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
      ?>
        <div class="bc-panel">
          <h2 class="mb-3"><?= $tab === 'returns' ? 'My Return & Replacement Requests' : 'My Refunds & Credit Ledger' ?></h2>
          <?php if (!$reqs): ?><p class="text-muted">No return, replacement, or refund requests recorded. You can request one from <a href="orders.php" style="color:var(--bc-caramel);">My Orders</a>.</p>
          <?php else: foreach ($reqs as $rq): ?>
            <div class="p-3 rounded-4 border mb-2 small">
              <div class="d-flex justify-content-between">
                <strong>Order #<?= sanitize($rq['order_number']) ?> · <?= ucfirst(str_replace('_', ' ', $rq['request_type'])) ?></strong>
                <span class="badge bg-warning-subtle text-dark"><?= sanitize($rq['status']) ?></span>
              </div>
              <div class="text-muted"><?= sanitize($rq['reason']) ?></div>
              <?php if ((float)$rq['refund_amount'] > 0): ?><div class="fw-bold text-success mt-1">Refund Amount: ₹<?= number_format((float)$rq['refund_amount'], 2) ?></div><?php endif; ?>
              <?php if (!empty($rq['admin_note'])): ?><div class="mt-1">Note: <?= sanitize($rq['admin_note']) ?></div><?php endif; ?>
            </div>
          <?php endforeach; endif; ?>
          <?php if ($tab === 'refunds' && $credits): ?>
            <h4 class="mt-4">Store Credit Ledger</h4>
            <?php foreach ($credits as $cl): ?>
              <div class="d-flex justify-content-between py-2 border-bottom small">
                <span><?= sanitize($cl['reason']) ?></span><strong>₹<?= number_format((float)$cl['amount'], 2) ?></strong>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

      <?php elseif ($tab === 'notifications'):
        bcq("UPDATE bc_notifications SET is_read=1 WHERE user_id=?", [$uid]);
        $allNotifs = bcq("SELECT * FROM bc_notifications WHERE user_id=? ORDER BY id DESC LIMIT 30", [$uid])->fetchAll(PDO::FETCH_ASSOC);
      ?>
        <div class="bc-panel">
          <h2 class="mb-3">My Notifications</h2>
          <?php if (!$allNotifs): ?><p class="text-muted">No notifications yet.</p>
          <?php else: foreach ($allNotifs as $n): ?>
            <a href="<?= sanitize($n['link'] ?: 'account.php') ?>" class="d-block py-3 border-bottom">
              <strong class="d-block small"><?= sanitize($n['title']) ?></strong>
              <span class="small text-muted"><?= sanitize($n['body']) ?> · <?= date('d M Y, h:i A', strtotime($n['created_at'])) ?></span>
            </a>
          <?php endforeach; endif; ?>
        </div>

      <?php elseif ($tab === 'support'):
        $myOrdersList = bcq("SELECT id, order_number FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 20", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $tickets = bcq("SELECT t.*, o.order_number FROM bc_tickets t LEFT JOIN orders o ON o.id=t.order_id WHERE t.user_id=? ORDER BY t.updated_at DESC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $preOrder = (int)($_GET['order_id'] ?? 0);
      ?>
        <div class="bc-panel">
          <h2 class="mb-3">Customer Support Centre</h2>
          <form method="POST" enctype="multipart/form-data" class="row g-2 mb-4 pb-4 border-bottom">
            <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="task" value="ticket">
            <div class="col-md-4"><select name="category" class="form-select form-select-sm"><option>Order Issue</option><option>Delivery Delay</option><option>Missing / Damaged Item</option><option>Payment &amp; Refund</option><option>Product / Allergen Query</option></select></div>
            <div class="col-md-4"><select name="order_id" class="form-select form-select-sm"><option value="">Link to Order (optional)</option><?php foreach ($myOrdersList as $mo): ?><option value="<?= (int)$mo['id'] ?>" <?= $preOrder === (int)$mo['id'] ? 'selected' : '' ?>><?= sanitize($mo['order_number']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><input type="file" name="attachment" accept="image/*,.pdf" class="form-control form-control-sm" title="Optional photo attachment"></div>
            <div class="col-12"><input name="subject" class="form-control form-control-sm" maxlength="120" required placeholder="Brief summary of your issue"></div>
            <div class="col-12"><textarea name="body" class="form-control form-control-sm" rows="3" maxlength="1500" required placeholder="Describe how our bakery team can help..."></textarea></div>
            <div class="col-12"><button type="submit" class="bc-btn bc-btn-gold bc-btn-sm">Raise Support Ticket</button></div>
          </form>

          <h4>Your Tickets (<?= count($tickets) ?>)</h4>
          <?php if (!$tickets): ?><p class="small text-muted">No support tickets raised yet.</p><?php endif; ?>
          <?php foreach ($tickets as $tk): ?>
            <details class="p-3 rounded-4 border mb-2">
              <summary class="fw-bold small d-flex justify-content-between align-items-center">
                <span><?= sanitize(($tk['ticket_number'] ? $tk['ticket_number'] . ' · ' : '') . $tk['subject']) ?> <?= $tk['order_number'] ? '(' . sanitize($tk['order_number']) . ')' : '' ?></span>
                <span class="badge bg-warning-subtle text-dark"><?= sanitize($tk['status']) ?></span>
              </summary>
              <div class="mt-3 pt-2 border-top small">
                <?php if (!empty($tk['attachment'])): ?><div class="mb-2"><a href="<?= bc_image_url($tk['attachment']) ?>" target="_blank" style="color:var(--bc-caramel);">View Attachment ↗</a></div><?php endif; ?>
                <?php foreach (bcq("SELECT * FROM bc_ticket_messages WHERE ticket_id=? ORDER BY id ASC", [(int)$tk['id']]) as $tm): ?>
                  <div class="p-2 rounded-3 mb-2" style="background:<?= $tm['admin_id'] ? 'var(--bc-surface-alt)' : 'transparent' ?>;border:1px solid var(--bc-border);">
                    <strong><?= $tm['admin_id'] ? 'ButterCrunch Support' : 'You' ?></strong> · <span class="text-muted"><?= sanitize($tm['created_at']) ?></span><br>
                    <?= nl2br(sanitize($tm['body'])) ?>
                  </div>
                <?php endforeach; ?>
                <form method="POST" class="d-flex flex-wrap gap-2 mt-2">
                  <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
                  <input type="hidden" name="task" value="reply">
                  <input type="hidden" name="pid" value="<?= (int)$tk['id'] ?>">
                  <input name="body" class="form-control form-control-sm" style="flex:1 1 180px;min-width:0;" required maxlength="1500" placeholder="Add a reply...">
                  <button type="submit" class="bc-btn bc-btn-primary bc-btn-sm">Send</button>
                </form>
              </div>
            </details>
          <?php endforeach; ?>

          <hr class="my-4">
          <h4>Share Store Feedback</h4>
          <form method="POST" class="row g-2">
            <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="task" value="submit_feedback">
            <div class="col-md-3"><select name="rating" class="form-select form-select-sm"><option value="5">5 Stars</option><option value="4">4 Stars</option><option value="3">3 Stars</option><option value="2">2 Stars</option><option value="1">1 Star</option></select></div>
            <div class="col-md-7"><input name="message" class="form-control form-control-sm" required placeholder="Tell us about your shopping experience..."></div>
            <div class="col-md-2"><button type="submit" class="bc-btn bc-btn-outline bc-btn-sm w-100">Submit</button></div>
          </form>
        </div>

      <?php elseif ($tab === 'rewards'):
        $ledger = bcq("SELECT * FROM bc_loyalty_points WHERE user_id=? ORDER BY id DESC LIMIT 20", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $refCode = $prefs['referral_code'] ?? ('BC' . $uid);
      ?>
        <div class="bc-panel">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
              <span class="bc-eyebrow">LOYALTY &amp; MEMBERSHIP</span>
              <h2 class="m-0"><?= sanitize($loyalty['tier']['name']) ?> Tier · <?= (int)$loyalty['points'] ?> Points</h2>
            </div>
            <span class="badge rounded-pill px-3 py-2 <?= $loyalty['monetary_enabled'] ? 'bg-success' : 'bg-secondary' ?>">
              <?= $loyalty['monetary_enabled'] ? 'Monetary Redemption Active' : 'Monetary Redemption Disabled Until Rules Configured' ?>
            </span>
          </div>

          <p class="small text-muted"><?= sanitize($loyalty['tier']['perks_text']) ?></p>
          <?php if ($loyalty['next_tier']): ?>
            <div class="small fw-semibold">Progress to <?= sanitize($loyalty['next_tier']['name']) ?> (<?= (int)$loyalty['points_to_next'] ?> pts to go)</div>
            <div class="bc-progress-track mb-4"><div class="bc-progress-fill" style="width:<?= (int)$loyalty['progress'] ?>%"></div></div>
          <?php endif; ?>

          <div class="row g-2 mb-4">
            <?php foreach ($loyalty['all_tiers'] as $tr): ?>
              <div class="col-6 col-sm-4 col-md"><div class="p-2 rounded-3 border text-center small <?= $tr['name'] === $loyalty['tier']['name'] ? 'border-warning border-2' : '' ?>">
                <strong class="d-block"><?= sanitize($tr['name']) ?></strong>
                <span class="text-muted"><?= (int)$tr['min_points'] ?>+ pts</span>
              </div></div>
            <?php endforeach; ?>
          </div>

          <div class="p-3 rounded-4 border mb-4" style="background:var(--bc-surface-alt);">
            <strong class="small d-block mb-1">Your Referral Code</strong>
            <div class="d-flex flex-wrap align-items-center gap-2">
              <code class="fs-5 fw-bold"><?= sanitize($refCode) ?></code>
              <button type="button" class="bc-btn bc-btn-outline bc-btn-sm" onclick="navigator.clipboard?.writeText('<?= BASE_URL ?>register.php?ref=<?= sanitize($refCode) ?>');bcToast('Referral link copied!')">Copy Referral Link</button>
            </div>
          </div>

          <h4>Points Transaction History</h4>
          <?php if (!$ledger): ?><p class="small text-muted">Place your first delivered order to start accumulating loyalty points.</p>
          <?php else: foreach ($ledger as $lg): ?>
            <div class="d-flex justify-content-between py-2 border-bottom small">
              <div><strong><?= sanitize($lg['description']) ?></strong> <span class="text-muted">· <?= date('d M Y', strtotime($lg['created_at'])) ?></span></div>
              <strong class="<?= $lg['points'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= $lg['points'] >= 0 ? '+' : '' ?><?= (int)$lg['points'] ?> pts</strong>
            </div>
          <?php endforeach; endif; ?>
        </div>

      <?php elseif ($tab === 'sessions'):
        $logins = bcq("SELECT * FROM bc_login_events WHERE user_id=? ORDER BY id DESC LIMIT 12", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $sessions = bcq("SELECT * FROM bc_user_sessions WHERE user_id=? ORDER BY last_active DESC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
      ?>
        <div class="bc-panel">
          <h2 class="mb-3">Active Sessions</h2>
          <?php foreach ($sessions as $s): $isCurr = $s['session_id'] === session_id(); ?>
            <div class="d-flex justify-content-between align-items-center py-2 border-bottom small">
              <div>
                <strong><?= sanitize(substr($s['user_agent'] ?: 'Browser', 0, 75)) ?></strong>
                <?= $isCurr ? '<span class="badge bg-success ms-1">Current</span>' : '' ?>
                <div class="text-muted">IP: <?= sanitize($s['ip_address'] ?: '—') ?> · Last active: <?= sanitize($s['last_active']) ?></div>
              </div>
              <?php if (!$isCurr): ?>
                <form method="POST" class="m-0"><input type="hidden" name="csrf" value="<?= get_csrf_token() ?>"><input type="hidden" name="task" value="revoke_session"><input type="hidden" name="pid" value="<?= (int)$s['id'] ?>"><button class="bc-btn bc-btn-outline bc-btn-sm">Revoke</button></form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>

          <h3 class="mt-4 mb-2">Login History</h3>
          <?php if (!$logins): ?><p class="small text-muted">No recorded login events yet.</p><?php endif; ?>
          <?php foreach ($logins as $lh): ?>
            <div class="d-flex justify-content-between py-2 border-bottom small">
              <span><?= $lh['success'] ? '<span class="text-success fw-semibold">Successful sign-in</span>' : '<span class="text-danger fw-semibold">Failed attempt</span>' ?></span>
              <span class="text-muted"><?= date('d M Y, h:i A', strtotime($lh['created_at'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>

      <?php elseif ($tab === 'privacy'): ?>
        <div class="bc-panel">
          <h2 class="mb-3">Privacy &amp; Notification Preferences</h2>
          <form method="POST" class="d-grid gap-3">
            <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="task" value="save_preferences">
            <label class="d-flex align-items-center gap-2 small"><input type="checkbox" name="notif_orders" value="1" <?= ($prefs['notif_orders'] ?? 1) ? 'checked' : '' ?>> Order tracking &amp; delivery status alerts</label>
            <label class="d-flex align-items-center gap-2 small"><input type="checkbox" name="notif_offers" value="1" <?= ($prefs['notif_offers'] ?? 1) ? 'checked' : '' ?>> Exclusive coupons &amp; seasonal bakery drops</label>
            <label class="d-flex align-items-center gap-2 small"><input type="checkbox" name="notif_newsletter" value="1" <?= ($prefs['notif_newsletter'] ?? 1) ? 'checked' : '' ?>> Newsletter updates</label>
            <label class="d-flex align-items-center gap-2 small"><input type="checkbox" name="privacy_show_reviews" value="1" <?= ($prefs['privacy_show_reviews'] ?? 1) ? 'checked' : '' ?>> Display my first name on verified product reviews</label>
            <label class="d-flex align-items-center gap-2 small"><input type="checkbox" name="privacy_personalized" value="1" <?= ($prefs['privacy_personalized'] ?? 1) ? 'checked' : '' ?>> Personalize homepage cookie recommendations based on my orders</label>
            <div><button type="submit" class="bc-btn bc-btn-primary">Save Preferences</button></div>
          </form>
        </div>

      <?php elseif ($tab === 'deactivate'): ?>
        <div class="bc-panel">
          <h2 class="text-danger mb-2">Account Deactivation</h2>
          <p class="small text-muted">Deactivating your account archives your login access while preserving historical invoices for compliance. Contact bakery support if you ever wish to restore it.</p>
          <form method="POST" style="max-width:420px;" onsubmit="return confirm('Are you sure you want to deactivate your account?')">
            <input type="hidden" name="csrf" value="<?= get_csrf_token() ?>">
            <input type="hidden" name="task" value="deactivate_account">
            <label class="form-label small fw-bold">Confirm Current Password</label>
            <input type="password" name="confirm_password" class="form-control mb-3" required>
            <button type="submit" class="bc-btn bc-btn-outline text-danger border-danger">Deactivate My Account</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

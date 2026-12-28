<?php
require_once __DIR__ . '/config/config.php';

if (is_logged_in()) {
    header("Location: account.php");
    exit();
}

$error = '';
$name = '';
$email = '';
$phone = '';
$refInput = trim((string)($_GET['ref'] ?? ($_POST['referral_code'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security token expired. Please refresh and try again.";
    } else {
        $name = sanitize($_POST['name'] ?? '');
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = preg_replace('/\s+/', '', (string)($_POST['phone'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($name === '' || $email === '' || $password === '' || $confirm === '') {
            $error = "Please fill in all mandatory fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif ($phone !== '' && !preg_match('/^(?:\+91|91)?[6-9]\d{9}$/', $phone)) {
            $error = "Please enter a valid 10-digit Indian mobile number.";
        } elseif (strlen($password) < 6) {
            $error = "Password must be at least 6 characters long.";
        } elseif ($password !== $confirm) {
            $error = "Passwords do not match.";
        } elseif (bcq("SELECT id FROM users WHERE LOWER(email)=? LIMIT 1", [$email])->fetchColumn()) {
            $error = "This email is already registered. Please sign in.";
        } else {
            try {
                $pdo->beginTransaction();
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $insertStmt = bcq("INSERT INTO users (name, email, phone, password, created_at) VALUES (?,?,?,?,NOW())" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? " RETURNING id" : ""), [$name, $email, $phone, $hash]);
                $newUid = (int)($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? $insertStmt->fetchColumn() : $pdo->lastInsertId());
                bcRecord($newUid);

                $referredBy = null;
                if ($refInput !== '') {
                    $referredBy = bcq("SELECT user_id FROM bc_user_preferences WHERE referral_code=? LIMIT 1", [strtoupper($refInput)])->fetchColumn() ?: null;
                }
                $prefix = substr(preg_replace('/[^A-Z]/', '', strtoupper($name)) ?: 'BC', 0, 4);
                $myRef = $prefix . str_pad((string)$newUid, 3, '0', STR_PAD_LEFT) . strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
                bcq("INSERT INTO bc_user_preferences (user_id, referral_code, referred_by) VALUES (?,?,?)", [$newUid, $myRef, $referredBy]);

                bc_notify_user($newUid, 'Welcome to ButterCrunch!', 'Your bakery account is ready. Explore freshly baked butter biscuits & active coupons.', 'products.php');
                $pdo->commit();

                header("Location: login.php?registered=1");
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = "Registration failed. Please try again.";
            }
        }
    }
}

$pageTitle = 'Create Account · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bc-wrap bc-section">
  <div class="bc-panel mx-auto" style="max-width:480px;">
    <div class="text-center mb-4">
      <span class="bc-eyebrow">JOIN BUTTERCRUNCH</span>
      <h1 class="mb-1">Create Your Account</h1>
      <p class="small text-muted mb-0">Order artisan cookies, save favourites &amp; track deliveries.</p>
    </div>

    <?php if ($error): ?><div class="alert alert-danger rounded-3 small"><?= sanitize($error) ?></div><?php endif; ?>

    <form method="POST" action="register.php" class="d-grid gap-3">
      <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
      <div><label class="form-label small fw-bold">Full Name *</label><input type="text" name="name" class="form-control" required value="<?= $name ?>"></div>
      <div><label class="form-label small fw-bold">Email Address *</label><input type="email" name="email" class="form-control" required value="<?= sanitize($email) ?>"></div>
      <div><label class="form-label small fw-bold">Indian Mobile Number (Optional)</label><input type="tel" name="phone" class="form-control" placeholder="9876543210" value="<?= sanitize($phone) ?>"></div>
      <div><label class="form-label small fw-bold">Password *</label><input type="password" name="password" class="form-control" minlength="6" required></div>
      <div><label class="form-label small fw-bold">Confirm Password *</label><input type="password" name="confirm_password" class="form-control" minlength="6" required></div>
      <div><label class="form-label small fw-bold">Referral Code (Optional)</label><input type="text" name="referral_code" class="form-control text-uppercase" value="<?= sanitize($refInput) ?>" placeholder="e.g. VARU002ABC"></div>
      <button type="submit" class="bc-btn bc-btn-gold w-100">Create Account →</button>
    </form>

    <div class="text-center mt-4 pt-3 border-top small">
      Already have an account? <a href="login.php" class="fw-bold" style="color:var(--bc-caramel);">Sign In</a>
    </div>
  </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

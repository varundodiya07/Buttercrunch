<?php
require_once __DIR__ . '/config/config.php';

if (is_logged_in()) {
    header("Location: " . (!empty($_SESSION['cart']) ? "checkout.php" : "account.php"));
    exit();
}

$error = '';
$success = '';
if (isset($_GET['registered'])) $success = "Account created successfully! Please sign in.";
elseif (isset($_GET['logged_out'])) $success = "You have been signed out safely.";
elseif (isset($_GET['reset'])) $success = "Password updated! Sign in with your new password.";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security token expired. Please refresh and try again.";
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = $_POST['password'] ?? '';
        $ipKey = hash('sha256', $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));

        if ($email === '' || $password === '') {
            $error = "Please enter both your email address and password.";
        } else {
            // Rate limit: max 5 failed attempts in last 15 minutes
            $fails = (int)bcq("SELECT COUNT(*) FROM bc_login_events WHERE actor='customer' AND identity_key=? AND success=0 AND created_at >= CURRENT_TIMESTAMP - INTERVAL '15' MINUTE", [$ipKey])->fetchColumn();
            if ($fails >= 5) {
                $error = "Too many failed sign-in attempts. Please wait 15 minutes or reset your password.";
            } else {
                $user = bcq("SELECT * FROM users WHERE LOWER(email)=? LIMIT 1", [$email])->fetch(PDO::FETCH_ASSOC);
                if ($user && password_verify($password, $user['password']) && bcLogin((int)$user['id'])) {
                    bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('customer', ?, ?, 1)", [$ipKey, (int)$user['id']]);
                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    bc_cart_merge_on_login((int)$user['id']);
                    $_SESSION['bc_cart_synced'] = true;
                    bc_record_session((int)$user['id']);
                    header("Location: " . (!empty($_SESSION['cart']) ? "checkout.php" : "account.php"));
                    exit();
                } else {
                    bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('customer', ?, ?, 0)", [$ipKey, $user ? (int)$user['id'] : null]);
                    $error = $user && !bcAllowed(bcq('SELECT * FROM bc_people WHERE user_id=?', [(int)$user['id']])->fetch(PDO::FETCH_ASSOC))
                        ? "This account is currently suspended or deactivated. Contact bakery support."
                        : "Invalid email address or password.";
                }
            }
        }
    }
}

$pageTitle = 'Sign In · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bc-wrap bc-section">
  <div class="bc-panel mx-auto" style="max-width:460px;">
    <div class="text-center mb-4">
      <span class="bc-eyebrow">WELCOME BACK</span>
      <h1 class="mb-1">Sign In to ButterCrunch</h1>
      <p class="small text-muted mb-0">Track orders, manage addresses, and redeem bakery offers.</p>
    </div>

    <?php if ($error): ?><div class="alert alert-danger rounded-3 small"><?= sanitize($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success rounded-3 small"><?= sanitize($success) ?></div><?php endif; ?>

    <form method="POST" action="login.php" class="d-grid gap-3">
      <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
      <div>
        <label class="form-label small fw-bold">Email Address</label>
        <input type="email" name="email" class="form-control" required value="<?= sanitize($_POST['email'] ?? '') ?>" placeholder="you@example.com">
      </div>
      <div>
        <div class="d-flex justify-content-between align-items-center mb-1">
          <label class="form-label small fw-bold m-0">Password</label>
          <a href="forgot-password.php" class="small" style="color:var(--bc-caramel);">Forgot password?</a>
        </div>
        <input type="password" name="password" class="form-control" required placeholder="••••••••">
      </div>
      <button type="submit" class="bc-btn bc-btn-gold w-100">Sign In →</button>
    </form>

    <div class="text-center mt-4 pt-3 border-top small">
      New to ButterCrunch? <a href="register.php" class="fw-bold" style="color:var(--bc-caramel);">Create an Account</a>
    </div>
  </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

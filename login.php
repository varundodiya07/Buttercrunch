<?php
require_once __DIR__ . '/config/config.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$redirectTarget = bc_safe_redirect_path($_GET['redirect'] ?? ($_POST['redirect'] ?? ''), '');

if (is_logged_in()) {
    $dest = $redirectTarget !== '' ? $redirectTarget : (!empty($_SESSION['cart']) ? 'checkout.php' : 'account.php');
    header('Location: ' . $dest);
    exit();
}

$error = '';
$success = '';
if (isset($_GET['registered'])) $success = 'Account created successfully! Sign in with your email and password.';
elseif (isset($_GET['logged_out'])) $success = 'You have been signed out safely.';
elseif (isset($_GET['reset'])) $success = 'Password updated! Sign in with your new password.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh the page and try again.';
    } else {
        $email = (string)($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $rememberMe = !empty($_POST['remember_me']);

        $result = bc_customer_attempt_login($pdo, $email, $password, $rememberMe);
        if (!empty($result['ok'])) {
            $dest = $redirectTarget !== '' ? $redirectTarget : (!empty($_SESSION['cart']) ? 'checkout.php' : 'account.php');
            header('Location: ' . $dest);
            exit();
        }
        $error = (string)($result['error'] ?? 'Unable to sign in.');
    }
}

$pageTitle = 'Sign In · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bc-wrap bc-section">
  <div class="bc-auth-card bc-auth-split">
    <div class="bc-auth-brand">
      <div>
        <div class="bc-auth-cookie-emblem" aria-hidden="true"><i class="fas fa-cookie-bite"></i></div>
        <span class="bc-eyebrow"><i class="fas fa-sparkles"></i> WELCOME BACK</span>
        <h1>SIGN IN TO BUTTERCRUNCH</h1>
        <p>Freshly baked artisan cookies, delivered warm to your doorstep.</p>
      </div>
      <ul class="bc-auth-perks">
        <li><i class="fa-solid fa-cookie-bite"></i><span>Track oven-fresh batches &amp; live courier updates</span></li>
        <li><i class="fa-solid fa-location-dot"></i><span>One-tap saved delivery addresses &amp; PIN check</span></li>
        <li><i class="fa-solid fa-ticket"></i><span>Unlock bakery coupons, rewards &amp; gift boxes</span></li>
      </ul>
    </div>
    <div class="bc-auth-body">
      <h2 class="h4 fw-bold mb-1">Customer Sign In</h2>
      <p class="small text-muted mb-3">Enter your email address and password to continue.</p>
      <?php if ($error): ?><div class="alert alert-danger rounded-3 small" role="alert"><?= sanitize($error) ?></div><?php endif; ?>
      <?php if ($success): ?><div class="alert alert-success rounded-3 small" role="status"><?= sanitize($success) ?></div><?php endif; ?>

      <form method="POST" action="login.php" id="bcCustomerLoginForm" class="d-grid gap-3" novalidate>
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
        <?php if ($redirectTarget !== ''): ?>
          <input type="hidden" name="redirect" value="<?= sanitize($redirectTarget) ?>">
        <?php endif; ?>

        <div>
          <label class="form-label small fw-bold" for="loginEmail">Email Address</label>
          <input type="email" name="email" id="loginEmail" class="form-control" autocomplete="email" required value="<?= sanitize($_POST['email'] ?? '') ?>" placeholder="you@example.com">
          <div class="bc-field-msg" id="loginEmailMsg"></div>
        </div>

        <div>
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label small fw-bold m-0" for="loginPassword">Password</label>
            <a href="forgot-password.php" class="small fw-semibold" style="color:var(--bc-crimson);">Forgot password?</a>
          </div>
          <div class="bc-pw-wrap">
            <input type="password" name="password" id="loginPassword" class="form-control" autocomplete="current-password" required placeholder="Enter your password">
            <button type="button" class="bc-pw-toggle" data-pw-toggle="loginPassword" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
          </div>
          <div class="bc-field-msg" id="loginPassMsg"></div>
        </div>

        <label class="d-flex align-items-center gap-2 small mb-0" style="cursor:pointer;">
          <input type="checkbox" name="remember_me" value="1" class="form-check-input m-0" <?= !empty($_POST['remember_me']) ? 'checked' : '' ?>>
          <span>Remember me securely on this device for 30 days</span>
        </label>

        <button type="submit" id="loginSubmitBtn" class="bc-btn bc-btn-gold w-100">
          <span class="bc-btn-label">Sign In →</span>
        </button>
      </form>

      <div class="text-center mt-4 pt-3 border-top small d-flex flex-column gap-2">
        <div>New to ButterCrunch? <a href="register.php" class="fw-bold" style="color:var(--bc-crimson);">Create an Account</a></div>
        <div><a href="index.php" class="text-muted fw-semibold"><i class="fa-solid fa-arrow-left me-1"></i>Back to Store</a></div>
      </div>
    </div>
  </div>
</main>
<script>
(() => {
  document.querySelectorAll('[data-pw-toggle]').forEach(btn => {
    btn.addEventListener('click', () => {
      const inp = document.getElementById(btn.dataset.pwToggle);
      if (!inp) return;
      const show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      btn.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
    });
  });

  const form = document.getElementById('bcCustomerLoginForm');
  const email = document.getElementById('loginEmail');
  const pass = document.getElementById('loginPassword');
  const emailMsg = document.getElementById('loginEmailMsg');
  const passMsg = document.getElementById('loginPassMsg');
  const btn = document.getElementById('loginSubmitBtn');

  function validateEmail() {
    const v = email.value.trim();
    const ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
    emailMsg.textContent = v === '' ? 'Email address is required.' : (!ok ? 'Enter a valid email address.' : '');
    return ok;
  }
  function validatePass() {
    const ok = pass.value.length > 0;
    passMsg.textContent = ok ? '' : 'Password is required.';
    return ok;
  }

  email.addEventListener('blur', validateEmail);
  email.addEventListener('input', () => { if (emailMsg.textContent) validateEmail(); });
  pass.addEventListener('input', () => { if (passMsg.textContent) validatePass(); });

  form.addEventListener('submit', (e) => {
    const okEmail = validateEmail();
    const okPass = validatePass();
    if (!okEmail || !okPass) {
      e.preventDefault();
      return;
    }
    btn.classList.add('is-loading');
    btn.disabled = true;
    btn.querySelector('.bc-btn-label').innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Signing In...';
  });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

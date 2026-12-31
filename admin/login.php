<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/google_oidc.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (is_admin()) {
    header('Location: index.php');
    exit();
}

$googleCfg = bc_google_config();
$error = (string)($_SESSION['admin_login_error'] ?? '');
unset($_SESSION['admin_login_error']);
$message = '';

if (isset($_GET['logged_out']) && $_GET['logged_out'] == '1') {
    $message = 'You have been signed out safely from the admin console.';
} elseif (isset($_GET['session_expired']) && $_GET['session_expired'] == '1') {
    $message = 'Your administrator session expired or was revoked. Please sign in again.';
} elseif (isset($_GET['reset']) && $_GET['reset'] == '1') {
    $message = 'Administrator password updated. Sign in with your new password.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation token expired. Please refresh the page and try again.';
    } else {
        $email = (string)($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $trustDevice = !empty($_POST['trust_device']);

        try {
            $res = bc_admin_attempt_password_login($pdo, $email, $password, $trustDevice);
            if (!empty($res['ok'])) {
                header('Location: index.php');
                exit();
            }
            $error = (string)($res['error'] ?? 'Invalid administrator credentials.');
        } catch (Throwable $e) {
            $error = $e instanceof DomainException ? $e->getMessage() : 'Authentication service temporarily unavailable.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Sign In · ButterCrunch</title>
<link rel="stylesheet" href="studio.css?v=6">
</head>
<body class="signin">
<aside>
  <div class="bc-brand"><span></span>ButterCrunch</div>
  <div class="biscuit" aria-hidden="true"></div>
  <h2>Every bite,<br>pure delight.</h2>
</aside>
<main>
  <div class="eyebrow">BUTTERCRUNCH · ADMIN AUTHENTICATION</div>
  <h1>Welcome back</h1>
  <p>Choose an authorized authentication method to access store operations &amp; security controls.</p>

  <?php if ($error !== ''): ?><p role="alert"><?= sanitize($error) ?></p><?php endif ?>
  <?php if ($message !== '' && $error === ''): ?><p class="notice-ok" role="status"><?= sanitize($message) ?></p><?php endif ?>

  <section aria-labelledby="methodAHeading" class="auth-section">
    <h2 id="methodAHeading" class="auth-subhead">Sign In with Email &amp; Password</h2>
    <form method="post" action="login.php" id="adminLoginForm" novalidate>
      <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
      <label for="email">Admin email address</label>
      <input type="email" name="email" id="email" autocomplete="username" placeholder="admin@buttercrunch.com" value="<?= sanitize($_POST['email'] ?? '') ?>" required>

      <div class="label-row">
        <label for="password">Password</label>
        <a href="forgot-password.php" class="inline-link">Forgot password?</a>
      </div>
      <div class="pw-wrap">
        <input type="password" name="password" id="password" autocomplete="current-password" placeholder="Enter admin password" required>
        <button id="show" type="button" aria-controls="password" aria-label="Show password">Show</button>
      </div>

      <label class="check-row">
        <input type="checkbox" name="trust_device" value="1" <?= !empty($_POST['trust_device']) ? 'checked' : '' ?>>
        <span>Register this browser in Trusted Devices</span>
      </label>

      <button type="submit" id="adminSubmitBtn">Sign In with Email &amp; Password →</button>
    </form>
  </section>

  <div class="auth-divider"><span>OR</span></div>

  <section aria-labelledby="methodBHeading" class="auth-section">
    <h2 id="methodBHeading" class="auth-subhead">Continue with Google</h2>
    <?php if ($googleCfg['configured']): ?>
      <a href="google-login.php?mode=login" class="google-btn">
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
          <path fill="#EA4335" d="M12 10.2v3.9h5.4c-.2 1.2-1.4 3.6-5.4 3.6-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.7 3.2 14.6 2.3 12 2.3A9.7 9.7 0 0 0 2.3 12 9.7 9.7 0 0 0 12 21.7c5.6 0 9.3-3.9 9.3-9.5 0-.6-.1-1.1-.2-1.6H12z"/>
        </svg>
        <span>Continue with Google</span>
      </a>
      <p class="auth-hint">Only administrators with a pre-linked Google account may sign in via Google OAuth.</p>
    <?php else: ?>
      <button type="button" class="google-btn is-disabled" disabled aria-disabled="true">
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="#9CA3AF" d="M12 10.2v3.9h5.4c-.2 1.2-1.4 3.6-5.4 3.6-3.3 0-6-2.7-6-6s2.7-6 6-6c1.9 0 3.1.8 3.8 1.5l2.6-2.5C16.7 3.2 14.6 2.3 12 2.3A9.7 9.7 0 0 0 2.3 12 9.7 9.7 0 0 0 12 21.7c5.6 0 9.3-3.9 9.3-9.5 0-.6-.1-1.1-.2-1.6H12z"/></svg>
        <span>Continue with Google (Setup Required)</span>
      </button>
      <p class="auth-hint"><?= sanitize(implode(' ', $googleCfg['issues'])) ?></p>
    <?php endif ?>
  </section>

  <div class="auth-footer-links">
    <a href="../index.php">← Back to store</a>
  </div>
</main>
<script>
document.getElementById('show').onclick = function () {
  const field = document.getElementById('password');
  field.type = field.type === 'password' ? 'text' : 'password';
  this.textContent = field.type === 'password' ? 'Show' : 'Hide';
  this.setAttribute('aria-label', field.type === 'password' ? 'Show password' : 'Hide password');
};
document.getElementById('adminLoginForm').addEventListener('submit', function (e) {
  const em = document.getElementById('email').value.trim();
  const pw = document.getElementById('password').value;
  if (!em || !pw) return;
  const btn = document.getElementById('adminSubmitBtn');
  btn.disabled = true;
  btn.textContent = 'Verifying credentials...';
});
</script>
</body>
</html>

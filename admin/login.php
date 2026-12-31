<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/totp.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (is_admin()) {
    header('Location: index.php');
    exit();
}

$error = (string)($_SESSION['admin_login_error'] ?? '');
unset($_SESSION['admin_login_error']);
$message = '';

if (isset($_GET['logged_out']) && $_GET['logged_out'] == '1') {
    $message = 'You have been signed out safely from the admin console.';
} elseif (isset($_GET['session_expired']) && $_GET['session_expired'] == '1') {
    $message = 'Your administrator session expired or was revoked. Please sign in again.';
} elseif (isset($_GET['reset']) && $_GET['reset'] == '1') {
    $message = 'Administrator password updated. Sign in with your new password.';
} elseif (isset($_GET['cancel_2fa'])) {
    unset($_SESSION['bc_admin_totp_pending']);
}

$pending2fa = $_SESSION['bc_admin_totp_pending'] ?? null;
if (is_array($pending2fa) && time() > (int)($pending2fa['expires_at'] ?? 0)) {
    unset($_SESSION['bc_admin_totp_pending']);
    $pending2fa = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation token expired. Please refresh the page and try again.';
    } elseif (($_POST['login_step'] ?? '') === 'totp') {
        $code = trim((string)($_POST['totp_code'] ?? ''));
        if (!is_array($pending2fa) || empty($pending2fa['admin_id'])) {
            $error = 'Two-factor verification session expired. Please sign in again.';
            $pending2fa = null;
        } else {
            $aid = (int)$pending2fa['admin_id'];
            $adm = bcq("SELECT * FROM admins WHERE id=? AND status='active' LIMIT 1", [$aid])->fetch(PDO::FETCH_ASSOC);
            $totpRow = bcq("SELECT provider_subject FROM bc_admin_identities WHERE admin_id=? AND provider='totp' LIMIT 1", [$aid])->fetch(PDO::FETCH_ASSOC);
            if (!$adm || !$totpRow) {
                unset($_SESSION['bc_admin_totp_pending']);
                $pending2fa = null;
                $error = 'Administrator authenticator configuration unavailable.';
            } elseif (!bc_totp_verify((string)$totpRow['provider_subject'], $code, 1)) {
                bc_admin_log_event($pdo, $aid, 'login_failed', 'totp', 'failure', 'Invalid 6-digit Google Authenticator code.');
                $error = 'Invalid or expired 6-digit Google Authenticator code. Please check your app and try again.';
            } else {
                unset($_SESSION['bc_admin_totp_pending']);
                bc_admin_complete_login($pdo, $adm, 'password_totp', !empty($pending2fa['trust_device']));
                header('Location: index.php');
                exit();
            }
        }
    } else {
        $email = (string)($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $trustDevice = !empty($_POST['trust_device']);
        $emailNorm = strtolower(trim($email));

        if ($emailNorm === '' || $password === '') {
            $error = 'Please enter both your admin email address and password.';
        } elseif (bc_admin_rate_limited($emailNorm)) {
            $error = 'Too many failed attempts. Wait 15 minutes or use password recovery.';
        } else {
            $adm = bcq("SELECT * FROM admins WHERE LOWER(email)=? LIMIT 1", [$emailNorm])->fetch(PDO::FETCH_ASSOC);
            if (!$adm || !bc_admin_has_password($adm) || !password_verify($password, (string)$adm['password'])) {
                $ipKey = hash('sha256', $emailNorm . '|' . bc_client_ip());
                bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('admin', ?, ?, 0)", [$ipKey, $adm ? (int)$adm['id'] : null]);
                bc_admin_log_event($pdo, $adm ? (int)$adm['id'] : null, 'login_failed', 'password', 'failure', 'Invalid email/password sign-in attempt for ' . substr($emailNorm, 0, 100));
                $error = 'Invalid email address or password.';
            } elseif (($adm['status'] ?? 'active') !== 'active') {
                $error = 'This administrator account is currently disabled.';
            } else {
                $hasTotp = (bool)bcq("SELECT id FROM bc_admin_identities WHERE admin_id=? AND provider='totp' LIMIT 1", [(int)$adm['id']])->fetchColumn();
                if ($hasTotp) {
                    $_SESSION['bc_admin_totp_pending'] = [
                        'admin_id' => (int)$adm['id'],
                        'email' => $adm['email'],
                        'trust_device' => $trustDevice,
                        'expires_at' => time() + 300,
                    ];
                    $pending2fa = $_SESSION['bc_admin_totp_pending'];
                } else {
                    bc_admin_complete_login($pdo, $adm, 'password', $trustDevice);
                    header('Location: index.php');
                    exit();
                }
            }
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
  <div class="eyebrow">BUTTERCRUNCH · ADMIN CONSOLE</div>
  <?php if (is_array($pending2fa)): ?>
    <h1>2-Step Verification</h1>
    <p>Open the <strong>Google Authenticator</strong> app on your phone and enter the 6-digit code for <strong><?= sanitize($pending2fa['email'] ?? 'Admin') ?></strong>.</p>
    <?php if ($error !== ''): ?><p role="alert"><?= sanitize($error) ?></p><?php endif ?>

    <form method="post" action="login.php">
      <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
      <input type="hidden" name="login_step" value="totp">
      <label for="totpCode">6-Digit Authenticator Code</label>
      <input type="text" name="totp_code" id="totpCode" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" autofocus required style="font-size:22px;letter-spacing:0.35em;text-align:center;font-weight:700;">
      <button type="submit">Verify &amp; Sign In →</button>
    </form>
    <div class="auth-footer-links">
      <a href="login.php?cancel_2fa=1">← Use a different account</a>
    </div>
  <?php else: ?>
    <h1>Welcome back</h1>
    <p>Sign in with your administrator email and password.</p>
    <?php if ($error !== ''): ?><p role="alert"><?= sanitize($error) ?></p><?php endif ?>
    <?php if ($message !== '' && $error === ''): ?><p class="notice-ok" role="status"><?= sanitize($message) ?></p><?php endif ?>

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

      <button type="submit" id="adminSubmitBtn">Sign In →</button>
    </form>

    <div class="auth-footer-links">
      <a href="../index.php">← Back to store</a>
    </div>
  <?php endif ?>
</main>
<script>
const showBtn = document.getElementById('show');
if (showBtn) {
  showBtn.onclick = function () {
    const field = document.getElementById('password');
    field.type = field.type === 'password' ? 'text' : 'password';
    this.textContent = field.type === 'password' ? 'Show' : 'Hide';
  };
}
const f = document.getElementById('adminLoginForm');
if (f) {
  f.addEventListener('submit', function () {
    const em = document.getElementById('email').value.trim();
    const pw = document.getElementById('password').value;
    if (!em || !pw) return;
    const btn = document.getElementById('adminSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Verifying credentials...';
  });
}
</script>
</body>
</html>

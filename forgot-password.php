<?php
require_once __DIR__ . '/config/config.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$tokenParam = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$notice = '';
$error = '';
$mailCfg = bc_mail_config();

$validTokenRecord = null;
if ($tokenParam !== '') {
    $hashToken = hash('sha256', $tokenParam);
    $validTokenRecord = bcq(
        "SELECT * FROM bc_password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() LIMIT 1",
        [$hashToken]
    )->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$validTokenRecord && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $error = 'This password reset link is invalid, already used, or has expired.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } elseif ($tokenParam !== '') {
        $pw = (string)($_POST['password'] ?? '');
        $conf = (string)($_POST['confirm_password'] ?? '');
        $pwPolicyErr = bc_validate_password_policy($pw, 8);
        if (!$validTokenRecord) {
            $error = 'This password reset link is invalid, already used, or has expired.';
        } elseif ($pwPolicyErr !== '') {
            $error = $pwPolicyErr;
        } elseif ($pw !== $conf) {
            $error = 'Passwords do not match.';
        } else {
            try {
                $uid = (int)$validTokenRecord['user_id'];
                $pdo->beginTransaction();
                // Single-use conditional update prevents replay race conditions
                $claimed = bcq(
                    "UPDATE bc_password_resets SET used_at=UTC_TIMESTAMP() WHERE id=? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()",
                    [(int)$validTokenRecord['id']]
                )->rowCount();
                bcCheck($claimed === 1, 'This password reset link has already been used or expired.');
                bcq("UPDATE users SET password=? WHERE id=?", [bc_password_hash($pw), $uid]);
                bcq("UPDATE bc_people SET revision=revision+1 WHERE user_id=?", [$uid]);
                bcq("DELETE FROM bc_user_sessions WHERE user_id=?", [$uid]);
                bcq("DELETE FROM bc_customer_remember_tokens WHERE user_id=?", [$uid]);
                $pdo->commit();
                header('Location: login.php?reset=1');
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $e instanceof DomainException ? $e->getMessage() : 'Could not update password. Please request a fresh link.';
            }
        }
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (!$mailCfg['configured']) {
            $error = 'Email password recovery is currently unavailable because mail delivery is not configured on this server. Please contact ButterCrunch support.';
        } else {
            $user = bcq("SELECT id, name, email FROM users WHERE LOWER(email)=? LIMIT 1", [$email])->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);
                bcq(
                    "INSERT INTO bc_password_resets (user_id, token_hash, expires_at) VALUES (?,?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))",
                    [(int)$user['id'], $tokenHash]
                );
                $resetUrl = BASE_URL . 'forgot-password.php?token=' . urlencode($rawToken);
                $mailBody = "Hello " . ($user['name'] ?: 'Customer') . ",\n\n"
                    . "We received a request to reset your ButterCrunch account password.\n"
                    . "Open the single-use link below within 30 minutes:\n\n"
                    . $resetUrl . "\n\n"
                    . "If you did not request this, you can safely ignore this message.\n";
                $sendRes = bc_send_mail((string)$user['email'], 'Reset your ButterCrunch password', $mailBody);
                if (!$sendRes['sent']) {
                    // Clean up unused token if mail dispatch failed
                    bcq("UPDATE bc_password_resets SET used_at=UTC_TIMESTAMP() WHERE token_hash=?", [$tokenHash]);
                    $error = 'Unable to send recovery email right now (' . $sendRes['error'] . ').';
                } else {
                    $notice = 'If an account matches that email address, a single-use password reset link has been sent (valid for 30 minutes).';
                }
            } else {
                $notice = 'If an account matches that email address, a single-use password reset link has been sent (valid for 30 minutes).';
            }
        }
    }
}

$pageTitle = 'Password Recovery · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bc-wrap bc-section">
  <div class="bc-auth-card">
    <div class="bc-auth-head">
      <span class="bc-eyebrow">ACCOUNT RECOVERY</span>
      <h1><?= $tokenParam !== '' ? 'CHOOSE NEW PASSWORD' : 'RESET YOUR PASSWORD' ?></h1>
      <p>Secure email link recovery — expiring single-use links.</p>
    </div>
    <div class="bc-auth-body">
      <?php if ($error): ?><div class="alert alert-danger rounded-3 small" role="alert"><?= sanitize($error) ?></div><?php endif; ?>
      <?php if ($notice): ?><div class="alert alert-success rounded-3 small" role="status"><?= sanitize($notice) ?></div><?php endif; ?>

      <?php if ($tokenParam !== '' && $validTokenRecord): ?>
        <form method="POST" class="d-grid gap-3" id="bcResetForm">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <input type="hidden" name="token" value="<?= sanitize($tokenParam) ?>">
          <div>
            <label class="form-label small fw-bold" for="resetPw">New Password</label>
            <div class="bc-pw-wrap">
              <input type="password" name="password" id="resetPw" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required placeholder="Min. 8 chars with letter &amp; number/symbol">
              <button type="button" class="bc-pw-toggle" data-pw-toggle="resetPw" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
            </div>
          </div>
          <div>
            <label class="form-label small fw-bold" for="resetConf">Confirm New Password</label>
            <div class="bc-pw-wrap">
              <input type="password" name="confirm_password" id="resetConf" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required>
              <button type="button" class="bc-pw-toggle" data-pw-toggle="resetConf" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
            </div>
          </div>
          <button type="submit" class="bc-btn bc-btn-gold w-100">Update Password →</button>
        </form>
      <?php elseif ($tokenParam !== ''): ?>
        <div class="d-grid gap-2 text-center">
          <a href="forgot-password.php" class="bc-btn bc-btn-primary w-100">Request a New Reset Link</a>
          <a href="login.php" class="small fw-semibold text-muted mt-1">Return to Sign In</a>
        </div>
      <?php else: ?>
        <?php if (!$mailCfg['configured']): ?>
          <div class="alert alert-warning rounded-3 small mb-3">
            <strong>Mail service not configured:</strong> Automated password reset links cannot be dispatched until SMTP/mail settings are enabled on this server. Please <a href="contact.php" class="fw-bold text-decoration-underline">contact store support</a> for assistance.
          </div>
        <?php endif; ?>
        <p class="small text-muted">Enter your registered email address. When mail delivery is enabled, we send a cryptographically secure, single-use reset link valid for 30 minutes.</p>
        <form method="POST" class="d-grid gap-3">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <div>
            <label class="form-label small fw-bold" for="recEmail">Email Address</label>
            <input type="email" name="email" id="recEmail" class="form-control" autocomplete="email" required value="<?= sanitize($_POST['email'] ?? '') ?>" placeholder="you@example.com">
          </div>
          <button type="submit" class="bc-btn bc-btn-primary w-100" <?= !$mailCfg['configured'] ? 'disabled' : '' ?>>Send Reset Link</button>
        </form>
      <?php endif; ?>

      <div class="text-center mt-4 pt-3 border-top small">
        <a href="login.php" class="fw-bold" style="color:var(--bc-crimson);">← Back to Sign In</a> ·
        <a href="index.php" class="text-muted">Storefront</a>
      </div>
    </div>
  </div>
</main>
<script>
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
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

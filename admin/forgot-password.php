<?php
require_once __DIR__ . '/../config/config.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$tokenParam = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$error = '';
$notice = '';
$mailCfg = bc_mail_config();

$validReset = null;
if ($tokenParam !== '') {
    $tokenHash = hash('sha256', $tokenParam);
    $validReset = bcq(
        "SELECT * FROM bc_admin_password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() LIMIT 1",
        [$tokenHash]
    )->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$validReset && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $error = 'This administrator recovery link is invalid, already used, or expired.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation token expired. Refresh and retry.';
    } elseif ($tokenParam !== '') {
        $pw = (string)($_POST['password'] ?? '');
        $conf = (string)($_POST['confirm_password'] ?? '');
        $policyErr = bc_validate_password_policy($pw, 10);
        if (!$validReset) {
            $error = 'Invalid or expired administrator password reset link.';
        } elseif ($policyErr !== '') {
            $error = $policyErr;
        } elseif ($pw !== $conf) {
            $error = 'Password and confirmation do not match.';
        } else {
            try {
                $aid = (int)$validReset['admin_id'];
                $pdo->beginTransaction();
                $claimed = bcq(
                    "UPDATE bc_admin_password_resets SET used_at=UTC_TIMESTAMP() WHERE id=? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()",
                    [(int)$validReset['id']]
                )->rowCount();
                bcCheck($claimed === 1, 'This recovery link has already been used or expired.');
                bcq(
                    "UPDATE admins SET password=?, password_changed_at=UTC_TIMESTAMP() WHERE id=?",
                    [bc_password_hash($pw), $aid]
                );
                bcq(
                    "UPDATE bc_admin_sessions SET revoked_at=UTC_TIMESTAMP(), revoked_reason='Password reset completed' WHERE admin_id=? AND revoked_at IS NULL",
                    [$aid]
                );
                $pdo->commit();

                bc_admin_log_event($pdo, $aid, 'password_reset', 'reset_link', 'success', 'Administrator password reset completed and all prior sessions revoked.');
                bc_admin_audit($pdo, $aid, 'admin_password_reset', 'Completed password recovery link flow', 'All active admin sessions revoked');
                $admRow = bcq("SELECT * FROM admins WHERE id=?", [$aid])->fetch(PDO::FETCH_ASSOC);
                if ($admRow) {
                    bc_admin_notify_security($pdo, $admRow, 'notify_security_changes', 'Admin password reset completed', "The password for administrator {$admRow['email']} was reset via recovery link and all sessions were revoked.");
                }
                header('Location: login.php?reset=1');
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $e instanceof DomainException ? $e->getMessage() : 'Could not update password.';
            }
        }
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid administrator email address.';
        } elseif (!$mailCfg['configured']) {
            $error = 'Automated admin password recovery requires a configured mail/SMTP service. Configure SMTP variables or use another authorized admin session.';
        } else {
            $adm = bcq("SELECT id, name, email, recovery_email, status FROM admins WHERE LOWER(email)=? AND status='active' LIMIT 1", [$email])->fetch(PDO::FETCH_ASSOC);
            if ($adm) {
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);
                bcq(
                    "INSERT INTO bc_admin_password_resets (admin_id, token_hash, expires_at) VALUES (?,?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))",
                    [(int)$adm['id'], $tokenHash]
                );
                $resetUrl = BASE_URL . 'admin/forgot-password.php?token=' . urlencode($rawToken);
                $targetEmail = !empty($adm['recovery_email']) && filter_var($adm['recovery_email'], FILTER_VALIDATE_EMAIL)
                    ? (string)$adm['recovery_email']
                    : (string)$adm['email'];
                $send = bc_send_mail(
                    $targetEmail,
                    '[ButterCrunch Admin] Password Reset Request',
                    "Administrator password reset requested for {$adm['email']}.\n\nOpen this single-use link within 30 minutes:\n{$resetUrl}\n\nIf you did not request this, sign in and review Security Center -> Login History immediately."
                );
                if (!$send['sent']) {
                    bcq("UPDATE bc_admin_password_resets SET used_at=UTC_TIMESTAMP() WHERE token_hash=?", [$tokenHash]);
                    $error = 'Failed to dispatch recovery email: ' . $send['error'];
                } else {
                    bc_admin_log_event($pdo, (int)$adm['id'], 'password_reset', 'reset_link', 'info', 'Admin password reset link dispatched to ' . $targetEmail);
                    $notice = 'If an active administrator account matches that email, recovery instructions have been sent.';
                }
            } else {
                $notice = 'If an active administrator account matches that email, recovery instructions have been sent.';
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
<title>Admin Password Recovery · ButterCrunch</title>
<link rel="stylesheet" href="studio.css?v=6">
</head>
<body class="signin">
<aside>
  <div class="bc-brand"><span></span>ButterCrunch</div>
  <div class="biscuit" aria-hidden="true"></div>
  <h2>Admin<br>Recovery.</h2>
</aside>
<main>
  <div class="eyebrow">BUTTERCRUNCH · ADMIN RECOVERY</div>
  <h1><?= $tokenParam !== '' ? 'Set new admin password' : 'Reset admin password' ?></h1>
  <p>Cryptographically signed, single-use recovery links (valid 30 minutes).</p>

  <?php if ($error !== ''): ?><p role="alert"><?= sanitize($error) ?></p><?php endif ?>
  <?php if ($notice !== ''): ?><p class="notice-ok" role="status"><?= sanitize($notice) ?></p><?php endif ?>

  <?php if ($tokenParam !== '' && $validReset): ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
      <input type="hidden" name="token" value="<?= sanitize($tokenParam) ?>">
      <label for="pw">New password (min. 10 characters, letters + number/symbol)</label>
      <div class="pw-wrap"><input type="password" name="password" id="pw" minlength="10" maxlength="72" required><button type="button" data-show="pw">Show</button></div>
      <label for="conf">Confirm new password</label>
      <div class="pw-wrap"><input type="password" name="confirm_password" id="conf" minlength="10" maxlength="72" required><button type="button" data-show="conf">Show</button></div>
      <button type="submit">Update Admin Password →</button>
    </form>
  <?php elseif ($tokenParam === ''): ?>
    <?php if (!$mailCfg['configured']): ?>
      <p role="alert">Mail server is not configured (`SMTP_HOST` / `MAIL_FROM`). Recovery emails cannot be sent until configured.</p>
    <?php endif ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
      <label for="email">Registered admin email address</label>
      <input type="email" name="email" id="email" autocomplete="username" required value="<?= sanitize($_POST['email'] ?? '') ?>">
      <button type="submit" <?= !$mailCfg['configured'] ? 'disabled' : '' ?>>Send Recovery Link →</button>
    </form>
  <?php endif ?>

  <div class="auth-footer-links">
    <a href="login.php">← Back to admin sign in</a>
  </div>
</main>
<script>
document.querySelectorAll('[data-show]').forEach(btn => {
  btn.onclick = function () {
    const inp = document.getElementById(this.dataset.show);
    inp.type = inp.type === 'password' ? 'text' : 'password';
    this.textContent = inp.type === 'password' ? 'Show' : 'Hide';
  };
});
</script>
</body>
</html>

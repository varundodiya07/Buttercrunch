<?php
require_once __DIR__ . '/config/config.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$tokenParam = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh and try again.';
    } elseif ($tokenParam !== '') {
        $pw = $_POST['password'] ?? '';
        $conf = $_POST['confirm_password'] ?? '';
        $hashToken = hash('sha256', $tokenParam);
        $rec = bcq("SELECT * FROM bc_password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at > NOW() LIMIT 1", [$hashToken])->fetch(PDO::FETCH_ASSOC);
        if (!$rec) {
            $error = 'This password reset link is invalid or has expired.';
        } elseif (strlen($pw) < 6 || $pw !== $conf) {
            $error = 'Passwords must match and be at least 6 characters.';
        } else {
            bcq("UPDATE users SET password=? WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), (int)$rec['user_id']]);
            bcq("UPDATE bc_people SET revision=revision+1 WHERE user_id=?", [(int)$rec['user_id']]);
            bcq("UPDATE bc_password_resets SET used_at=NOW() WHERE id=?", [(int)$rec['id']]);
            header("Location: login.php?reset=1");
            exit;
        }
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } else {
            if(getenv('BC_RESET_EMAIL')!=='1' && getenv('BC_LOCAL_RESET')!=='1'){
                $error='Email recovery is unavailable. Please contact store support.';
                $user=null;
            }else $user=bcq("SELECT id FROM users WHERE LOWER(email)=? LIMIT 1",[$email])->fetch();
            if ($user) {
                $rawToken = bin2hex(random_bytes(24));
                $tokenHash = hash('sha256', $rawToken);
                bcq("INSERT INTO bc_password_resets (user_id, token_hash, expires_at) VALUES (?,?, CURRENT_TIMESTAMP + INTERVAL '30' MINUTE)", [(int)$user['id'], $tokenHash]);
                $resetUrl = BASE_URL . 'forgot-password.php?token=' . urlencode($rawToken);
                $isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
                $notice = "Password recovery instructions generated (valid 30 minutes).";
                if(getenv('BC_RESET_EMAIL')==='1' && str_starts_with(BASE_URL,'https://')){
                    mail($email,'ButterCrunch password recovery',"Reset your password within 30 minutes: ".$resetUrl);
                }
                $notice = "If an account exists for that email, recovery instructions have been prepared.";
                if ($isLocal && getenv('BC_LOCAL_RESET')==='1') {
                    $notice .= " Local XAMPP reset link: <a href='" . sanitize($resetUrl) . "' class='fw-bold'>Reset Password Now</a>";
                }
            } elseif (!$error) {
                $notice = "If an account exists for that email, recovery instructions have been prepared.";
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
      <span class="bc-eyebrow">ACCOUNT SECURITY</span>
      <h1><?= $tokenParam ? 'CHOOSE NEW PASSWORD' : 'RESET YOUR PASSWORD' ?></h1>
    </div>
    <div class="bc-auth-body">
      <?php if ($error): ?><div class="alert alert-danger rounded-3 small"><?= sanitize($error) ?></div><?php endif; ?>
      <?php if ($notice): ?><div class="alert alert-success rounded-3 small"><?= $notice ?></div><?php endif; ?>

      <?php if ($tokenParam): ?>
        <form method="POST" class="d-grid gap-3">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <input type="hidden" name="token" value="<?= sanitize($tokenParam) ?>">
          <div><label class="form-label small fw-bold">New Password</label><input type="password" name="password" class="form-control" minlength="6" required></div>
          <div><label class="form-label small fw-bold">Confirm Password</label><input type="password" name="confirm_password" class="form-control" minlength="6" required></div>
          <button type="submit" class="bc-btn bc-btn-gold w-100">Update Password →</button>
        </form>
      <?php else: ?>
        <p class="small text-muted">Enter your registered email address to generate a time-limited password reset link.</p>
        <form method="POST" class="d-grid gap-3">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <div><label class="form-label small fw-bold">Email Address</label><input type="email" name="email" class="form-control" required></div>
          <button type="submit" class="bc-btn bc-btn-primary w-100">Request Reset Link</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/../config/config.php';
header('Cache-Control: no-store');

$token = trim((string)($_GET['token'] ?? ''));
$statusOk = false;
$message = '';

if ($token === '') {
    $message = 'Missing email verification token.';
} else {
    $hash = hash('sha256', $token);
    try {
        $req = bcq(
            "SELECT * FROM bc_admin_email_changes WHERE token_hash=? AND verified_at IS NULL AND cancelled_at IS NULL AND expires_at > UTC_TIMESTAMP() LIMIT 1",
            [$hash]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            $message = 'This email verification link is invalid, already used, or expired.';
        } else {
            $aid = (int)$req['admin_id'];
            $newEmail = strtolower(trim((string)$req['new_email']));
            $oldEmail = strtolower(trim((string)$req['old_email']));

            $pdo->beginTransaction();
            $adm = bcq("SELECT * FROM admins WHERE id=? AND status='active' FOR UPDATE", [$aid])->fetch(PDO::FETCH_ASSOC);
            bcCheck($adm, 'Administrator account unavailable.');

            $dup = bcq("SELECT id FROM admins WHERE LOWER(email)=? AND id<>? LIMIT 1", [$newEmail, $aid])->fetchColumn();
            bcCheck(!$dup, 'This email address is already used by another administrator.');

            $claimed = bcq(
                "UPDATE bc_admin_email_changes SET verified_at=UTC_TIMESTAMP() WHERE id=? AND verified_at IS NULL AND cancelled_at IS NULL",
                [(int)$req['id']]
            )->rowCount();
            bcCheck($claimed === 1, 'Verification token already consumed.');

            bcq(
                "UPDATE admins SET email=?, email_verified=1, email_verified_at=UTC_TIMESTAMP() WHERE id=?",
                [$newEmail, $aid]
            );
            // Cancel any other pending email changes for this admin
            bcq("UPDATE bc_admin_email_changes SET cancelled_at=UTC_TIMESTAMP() WHERE admin_id=? AND id<>? AND verified_at IS NULL", [$aid, (int)$req['id']]);
            $pdo->commit();

            if (is_admin() && (int)($_SESSION['admin_id'] ?? 0) === $aid) {
                $_SESSION['admin_email'] = $newEmail;
            }

            bc_admin_log_event($pdo, $aid, 'email_changed', 'email_link', 'success', "Primary admin email changed from {$oldEmail} to {$newEmail}");
            bc_admin_audit($pdo, $aid, 'admin_email_changed', 'Verified new registered admin email', "{$oldEmail} -> {$newEmail}");

            if (bc_mail_config()['configured'] && filter_var($oldEmail, FILTER_VALIDATE_EMAIL)) {
                bc_send_mail(
                    $oldEmail,
                    '[ButterCrunch Security] Your admin email was updated',
                    "The registered administrator email for your ButterCrunch Admin Console was changed from {$oldEmail} to {$newEmail}. Linked Google sign-in identity settings were preserved."
                );
            }

            $statusOk = true;
            $message = 'Your registered administrator email address has been verified and updated to ' . $newEmail . '.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = $e instanceof DomainException ? $e->getMessage() : 'Could not verify email change.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Email Verification · ButterCrunch</title>
<link rel="stylesheet" href="studio.css?v=6">
</head>
<body class="signin">
<aside>
  <div class="bc-brand"><span></span>ButterCrunch</div>
  <div class="biscuit" aria-hidden="true"></div>
  <h2>Email<br>Verified.</h2>
</aside>
<main>
  <div class="eyebrow">BUTTERCRUNCH · ADMIN SECURITY</div>
  <h1><?= $statusOk ? 'Email updated' : 'Verification failed' ?></h1>
  <p class="<?= $statusOk ? 'notice-ok' : '' ?>" role="<?= $statusOk ? 'status' : 'alert' ?>"><?= sanitize($message) ?></p>
  <div class="auth-footer-links" style="margin-top:24px;">
    <?php if (is_admin()): ?>
      <a href="security.php?section=email">Go to Security Center →</a>
    <?php else: ?>
      <a href="login.php">Sign In to Admin Console →</a>
    <?php endif ?>
  </div>
</main>
</body>
</html>

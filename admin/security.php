<?php
require_once __DIR__ . '/../config/config.php';
require_admin();
require_once __DIR__ . '/../includes/totp.php';
header('Cache-Control: no-store');

$aid = (int)$_SESSION['admin_id'];
$admin = bcq("SELECT * FROM admins WHERE id=? AND status='active' LIMIT 1", [$aid])->fetch(PDO::FETCH_ASSOC);
if (!$admin) {
    bc_admin_clear_session_state();
    header('Location: login.php?session_expired=1');
    exit();
}

$role = bc_admin_role($pdo, $aid);
$isSuperAdmin = ($role === 'Super Admin');
$hasPassword = bc_admin_has_password($admin);
$totpLink = bcq("SELECT * FROM bc_admin_identities WHERE admin_id=? AND provider='totp' LIMIT 1", [$aid])->fetch(PDO::FETCH_ASSOC) ?: null;
$googleLink = $totpLink;
$mailCfg = bc_mail_config();
$currentSidHash = hash('sha256', (string)($_SESSION['bc_admin_auth']['sid_token'] ?? ''));

$sections = [
    'overview' => 'Security Overview',
    'account'  => 'Account Information',
    'email'    => 'Email Management',
    'password' => 'Password Management',
    'google'   => 'Google Authentication',
    'sessions' => 'Active Sessions',
    'devices'  => 'Trusted Devices',
    'logins'   => 'Login History',
    'activity' => 'Security Activity',
    'recovery' => 'Recovery Settings',
];
$section = (string)($_GET['section'] ?? 'overview');
if (!isset($sections[$section])) {
    $section = 'overview';
}

$scopeMap = [
    'account'  => 'profile_sensitive',
    'email'    => 'email_change',
    'password' => 'password_change',
    'google'   => 'google_identity',
    'sessions' => 'session_revoke',
    'recovery' => 'recovery_settings',
];
$sectionScope = $scopeMap[$section] ?? '';

$flashOk = (string)($_SESSION['sec_flash_ok'] ?? '');
$flashErr = (string)($_SESSION['sec_flash_err'] ?? '');
unset($_SESSION['sec_flash_ok'], $_SESSION['sec_flash_err']);

function secFmtIst(?string $utcStr): string {
    if (!$utcStr) return 'Never recorded';
    $ts = strtotime($utcStr . ' UTC');
    if ($ts === false) {
        $ts = strtotime($utcStr);
    }
    if ($ts === false) return sanitize($utcStr);
    return gmdate('d M Y, h:i A', $ts + 19800) . ' IST';
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $destSection = (string)($_POST['return_section'] ?? $section);
    if (!isset($sections[$destSection])) $destSection = 'overview';

    try {
        bcCheck(verify_csrf($_POST['csrf_token'] ?? ''), 'Security validation token expired. Please refresh and retry.');
        $act = (string)($_POST['sec_action'] ?? '');

        if ($act === 'reauth_totp') {
            $scope = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['reauth_scope'] ?? ''));
            bcCheck(in_array($scope, ['profile_sensitive', 'email_change', 'password_change', 'google_identity', 'session_revoke', 'recovery_settings'], true), 'Invalid scope.');
            bcCheck((bool)$totpLink, 'Google Authenticator is not enabled.');
            $code = trim((string)($_POST['reauth_totp'] ?? ''));
            bcCheck(bc_totp_verify((string)$totpLink['provider_subject'], $code, 1), 'Invalid 6-digit Google Authenticator code.');
            bc_admin_issue_reauth($aid, $scope, 'totp');
            bc_admin_log_event($pdo, $aid, 'reauth_success', 'totp', 'success', "Re-authenticated via Google Authenticator for: {$scope}");
            $_SESSION['sec_flash_ok'] = 'Identity verified via Google Authenticator for 5 minutes.';
        } elseif ($act === 'reauth_password') {
            $scope = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['reauth_scope'] ?? ''));
            bcCheck(in_array($scope, ['profile_sensitive', 'email_change', 'password_change', 'google_identity', 'session_revoke', 'recovery_settings'], true), 'Invalid re-authentication scope.');
            $res = bc_admin_verify_reauth_password($pdo, $aid, (string)($_POST['reauth_password'] ?? ''), $scope);
            bcCheck($res['ok'], $res['error']);
            $_SESSION['sec_flash_ok'] = 'Identity verified for 5 minutes. You may now complete your sensitive action.';
        } elseif ($act === 'update_profile') {
            $destSection = 'account';
            bcCheck(bc_admin_has_reauth($aid, 'profile_sensitive'), 'Recent identity verification (5 min window) is required before updating account information.');
            $fullName = trim((string)($_POST['name'] ?? ''));
            $displayName = trim((string)($_POST['display_name'] ?? ''));
            $phone = preg_replace('/\s+/', '', (string)($_POST['phone'] ?? ''));
            $jobTitle = trim((string)($_POST['job_title'] ?? ''));
            $tz = trim((string)($_POST['timezone'] ?? 'Asia/Kolkata'));
            $allowedTz = ['Asia/Kolkata', 'UTC', 'Asia/Dubai', 'Europe/London', 'America/New_York', 'Asia/Singapore'];

            bcCheck($fullName !== '' && mb_strlen($fullName) <= 100, 'Full name is required (max 100 characters).');
            bcCheck(mb_strlen($displayName) <= 100, 'Display name cannot exceed 100 characters.');
            bcCheck($phone === '' || preg_match('/^\+?[0-9]{7,15}$/', $phone), 'Contact number must be 7–15 digits.');
            bcCheck(mb_strlen($jobTitle) <= 100, 'Job title cannot exceed 100 characters.');
            bcCheck(in_array($tz, $allowedTz, true), 'Select a supported timezone.');

            $avatarFile = (string)($admin['avatar'] ?? 'default-avatar.jpg');
            if (!empty($_FILES['avatar']['name'])) {
                bcCheck(($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK, 'Avatar upload failed.');
                bcCheck((int)($_FILES['avatar']['size'] ?? 0) <= 4 * 1024 * 1024, 'Profile photo must be 4 MB or smaller.');
                $ext = strtolower(pathinfo((string)$_FILES['avatar']['name'], PATHINFO_EXTENSION));
                bcCheck(in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true), 'Profile photo must be JPG, PNG, or WEBP.');
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['avatar']['tmp_name']);
                bcCheck(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 'Invalid image file detected.');
                $newAvatar = 'avatar_' . bin2hex(random_bytes(16)) . '.' . $ext;
                bcCheck(move_uploaded_file($_FILES['avatar']['tmp_name'], __DIR__ . '/../uploads/' . $newAvatar), 'Unable to store uploaded profile photo.');
                $avatarFile = $newAvatar;
            }

            bcq(
                "UPDATE admins SET name=?, display_name=?, phone=?, job_title=?, timezone=?, avatar=? WHERE id=?",
                [$fullName, $displayName ?: null, $phone ?: null, $jobTitle ?: null, $tz, $avatarFile, $aid]
            );
            $_SESSION['admin_name'] = $displayName ?: $fullName;
            bc_admin_clear_reauth();
            bc_admin_log_event($pdo, $aid, 'profile_updated', 'session', 'success', 'Updated administrator profile details.');
            bc_admin_audit($pdo, $aid, 'admin_profile_updated', 'Updated own account information', 'Profile fields updated (role untouched)');
            bc_admin_notify_security($pdo, $admin, 'notify_security_changes', 'Administrator profile updated', "Profile details for {$admin['email']} were updated.");
            $_SESSION['sec_flash_ok'] = 'Account information updated securely.';
        } elseif ($act === 'request_email_change' || $act === 'verify_current_email') {
            $destSection = 'email';
            bcCheck(bc_admin_has_reauth($aid, 'email_change'), 'Recent identity verification (5 min window) is required before initiating email changes.');
            bcCheck($mailCfg['configured'], 'Email verification requires an active mail/SMTP configuration on this server.');

            $targetEmail = $act === 'verify_current_email'
                ? strtolower((string)$admin['email'])
                : strtolower(trim((string)($_POST['new_email'] ?? '')));
            bcCheck(filter_var($targetEmail, FILTER_VALIDATE_EMAIL), 'Enter a valid email address.');
            if ($act === 'request_email_change') {
                bcCheck($targetEmail !== strtolower((string)$admin['email']), 'New email must differ from your current registered email.');
                bcCheck(!bcq("SELECT id FROM admins WHERE LOWER(email)=? AND id<>? LIMIT 1", [$targetEmail, $aid])->fetchColumn(), 'That email address is already registered to another administrator.');
            }

            $rawToken = bin2hex(random_bytes(32));
            $hashToken = hash('sha256', $rawToken);
            bcq("UPDATE bc_admin_email_changes SET cancelled_at=UTC_TIMESTAMP() WHERE admin_id=? AND verified_at IS NULL AND cancelled_at IS NULL", [$aid]);
            bcq(
                "INSERT INTO bc_admin_email_changes (admin_id, old_email, new_email, token_hash, expires_at) VALUES (?,?,?,?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 60 MINUTE))",
                [$aid, (string)$admin['email'], $targetEmail, $hashToken]
            );
            $verifyUrl = BASE_URL . 'admin/verify-email.php?token=' . urlencode($rawToken);
            $send = bc_send_mail(
                $targetEmail,
                '[ButterCrunch Admin] Verify your email address',
                "Confirm ownership of {$targetEmail} for ButterCrunch Admin Console.\n\nOpen this single-use link within 60 minutes:\n{$verifyUrl}\n\nYour registered email will remain unchanged until verification completes."
            );
            if (!$send['sent']) {
                bcq("UPDATE bc_admin_email_changes SET cancelled_at=UTC_TIMESTAMP() WHERE token_hash=?", [$hashToken]);
                throw new DomainException('Could not send verification email (' . $send['error'] . ').');
            }
            bc_admin_clear_reauth();
            bc_admin_log_event($pdo, $aid, 'email_change_requested', 'email_link', 'info', "Verification link sent to {$targetEmail}");
            bc_admin_audit($pdo, $aid, 'admin_email_change_request', 'Requested email verification link', "Target: {$targetEmail}");
            $_SESSION['sec_flash_ok'] = "Verification link sent to {$targetEmail}. Your login email remains unchanged until verified.";
        } elseif ($act === 'cancel_email_change') {
            $destSection = 'email';
            bcq("UPDATE bc_admin_email_changes SET cancelled_at=UTC_TIMESTAMP() WHERE admin_id=? AND verified_at IS NULL AND cancelled_at IS NULL", [$aid]);
            $_SESSION['sec_flash_ok'] = 'Pending email change request cancelled.';
        } elseif ($act === 'change_password') {
            $destSection = 'password';
            bcCheck(bc_admin_has_reauth($aid, 'password_change'), 'Recent identity verification (5 min window) is required before changing your password.');

            if ($hasPassword) {
                $currPw = (string)($_POST['current_password'] ?? '');
                bcCheck($currPw !== '' && password_verify($currPw, (string)$admin['password']), 'Current password did not match.');
            }
            $newPw = (string)($_POST['new_password'] ?? '');
            $confPw = (string)($_POST['confirm_password'] ?? '');
            $policyErr = bc_validate_password_policy($newPw, 10);
            bcCheck($policyErr === '', $policyErr);
            bcCheck($newPw === $confPw, 'New password and confirmation do not match.');

            $pdo->beginTransaction();
            bcq("UPDATE admins SET password=?, password_changed_at=UTC_TIMESTAMP() WHERE id=?", [bc_password_hash($newPw), $aid]);
            // Revoke all other active sessions
            bcq(
                "UPDATE bc_admin_sessions SET revoked_at=UTC_TIMESTAMP(), revoked_reason='Password changed by administrator' WHERE admin_id=? AND session_token_hash<>? AND revoked_at IS NULL",
                [$aid, $currentSidHash]
            );
            // Rotate current session identifier + sid_token
            session_regenerate_id(true);
            $newSidToken = bin2hex(random_bytes(32));
            $newSidHash = hash('sha256', $newSidToken);
            bcq("UPDATE bc_admin_sessions SET session_token_hash=?, last_activity=UTC_TIMESTAMP() WHERE admin_id=? AND session_token_hash=? AND revoked_at IS NULL", [$newSidHash, $aid, $currentSidHash]);
            $_SESSION['bc_admin_auth']['sid_token'] = $newSidToken;
            $pdo->commit();

            bc_admin_clear_reauth();
            $evt = $hasPassword ? 'password_changed' : 'password_set';
            bc_admin_log_event($pdo, $aid, $evt, 'session', 'success', 'Administrator password updated and all other sessions revoked.');
            bc_admin_audit($pdo, $aid, 'admin_password_updated', 'Changed own admin password', 'Other sessions revoked');
            bc_admin_notify_security($pdo, $admin, 'notify_security_changes', 'Admin password updated', "Password for {$admin['email']} was changed and all other active admin sessions were signed out.");
            $_SESSION['sec_flash_ok'] = 'Password updated securely. All other active sessions have been signed out.';
        } elseif ($act === 'begin_totp_setup') {
            $destSection = 'google';
            bcCheck(bc_admin_has_reauth($aid, 'google_identity'), 'Please verify your identity first before setting up Google Authenticator.');
            $_SESSION['bc_totp_setup'] = [
                'secret' => bc_totp_generate_secret(20),
                'expires_at' => time() + 600,
            ];
        } elseif ($act === 'confirm_totp_setup') {
            $destSection = 'google';
            bcCheck(bc_admin_has_reauth($aid, 'google_identity'), 'Please verify your identity first.');
            $setup = $_SESSION['bc_totp_setup'] ?? null;
            bcCheck(is_array($setup) && !empty($setup['secret']) && time() <= (int)($setup['expires_at'] ?? 0), 'Setup session expired. Generate a new QR code.');
            $code = trim((string)($_POST['totp_code'] ?? ''));
            bcCheck(bc_totp_verify((string)$setup['secret'], $code, 1), 'Invalid 6-digit code from Google Authenticator. Please check your device time and try again.');

            $secret = (string)$setup['secret'];
            if ($totpLink) {
                bcq("UPDATE bc_admin_identities SET provider_subject=?, provider_email=?, email_verified=1, connected_at=UTC_TIMESTAMP() WHERE id=?", [$secret, $admin['email'], (int)$totpLink['id']]);
            } else {
                bcq("INSERT INTO bc_admin_identities (admin_id, provider, provider_subject, provider_email, email_verified, connected_at) VALUES (?,?,?,?,1,UTC_TIMESTAMP())", [$aid, 'totp', $secret, $admin['email']]);
            }
            unset($_SESSION['bc_totp_setup']);
            bc_admin_clear_reauth();
            bc_admin_log_event($pdo, $aid, 'google_linked', 'totp', 'success', 'Enabled Google Authenticator (TOTP 2FA).');
            bc_admin_audit($pdo, $aid, 'admin_totp_enabled', 'Enabled Google Authenticator 2FA', 'TOTP secret enrolled');
            $_SESSION['sec_flash_ok'] = 'Google Authenticator (2FA) is now active on your administrator account!';
        } elseif ($act === 'unlink_google') {
            $destSection = 'google';
            bcCheck(bc_admin_has_reauth($aid, 'google_identity'), 'Please complete recent identity verification before disabling Google Authenticator.');
            bcCheck(!empty($_POST['confirm_unlink']), 'Please confirm disabling Google Authenticator.');
            bcCheck($hasPassword, 'Cannot disable Google Authenticator because no password is set.');
            bcCheck((bool)$totpLink, 'Google Authenticator is not currently enabled.');

            bcq("DELETE FROM bc_admin_identities WHERE id=? AND admin_id=?", [(int)$totpLink['id'], $aid]);
            bc_admin_clear_reauth();
            bc_admin_log_event($pdo, $aid, 'google_unlinked', 'totp', 'success', 'Disabled Google Authenticator (TOTP 2FA).');
            bc_admin_audit($pdo, $aid, 'admin_totp_disabled', 'Disabled Google Authenticator 2FA', 'Removed TOTP enrollment');
            $_SESSION['sec_flash_ok'] = 'Google Authenticator (2FA) has been disabled.';
        } elseif ($act === 'revoke_session') {
            $destSection = 'sessions';
            bcCheck(bc_admin_has_reauth($aid, 'session_revoke'), 'Verify your identity first before revoking administrator sessions.');
            $sessId = (int)($_POST['session_id'] ?? 0);
            $rev = bcq(
                "UPDATE bc_admin_sessions SET revoked_at=UTC_TIMESTAMP(), revoked_reason='Signed out remotely by administrator' WHERE id=? AND admin_id=? AND session_token_hash<>? AND revoked_at IS NULL",
                [$sessId, $aid, $currentSidHash]
            )->rowCount();
            bcCheck($rev === 1, 'Session not found, already ended, or is your current session.');
            bc_admin_log_event($pdo, $aid, 'session_revoked', 'session', 'info', "Signed out admin session #{$sessId}.");
            bc_admin_audit($pdo, $aid, 'admin_session_revoked', 'Signed out another active session', "Session #{$sessId}");
            $_SESSION['sec_flash_ok'] = 'Selected session has been signed out immediately.';
        } elseif ($act === 'revoke_all_other') {
            $destSection = 'sessions';
            bcCheck(bc_admin_has_reauth($aid, 'session_revoke'), 'Verify your identity first before revoking administrator sessions.');
            $cnt = bcq(
                "UPDATE bc_admin_sessions SET revoked_at=UTC_TIMESTAMP(), revoked_reason='Signed out all other sessions' WHERE admin_id=? AND session_token_hash<>? AND revoked_at IS NULL",
                [$aid, $currentSidHash]
            )->rowCount();
            bc_admin_log_event($pdo, $aid, 'sessions_revoked_all', 'session', 'info', "Signed out {$cnt} other active session(s).");
            bc_admin_audit($pdo, $aid, 'admin_sessions_revoked_all', 'Revoked all other admin sessions', "Count: {$cnt}");
            bc_admin_notify_security($pdo, $admin, 'notify_security_changes', 'Other admin sessions signed out', "{$cnt} other active administrator session(s) were revoked for {$admin['email']}.");
            $_SESSION['sec_flash_ok'] = $cnt > 0 ? "Signed out {$cnt} other active session(s)." : 'No other active sessions were open.';
        } elseif ($act === 'trust_current_device') {
            $destSection = 'devices';
            bcCheck(!bc_admin_match_trusted_device($pdo, $aid), 'This browser is already registered as a trusted device.');
            $nick = trim((string)($_POST['nickname'] ?? ''));
            bcCheck(mb_strlen($nick) <= 80, 'Device nickname must be 80 characters or fewer.');
            bc_admin_register_trusted_device($pdo, $aid, $nick);
            $_SESSION['sec_flash_ok'] = 'Current browser registered in Trusted Devices.';
        } elseif ($act === 'rename_device') {
            $destSection = 'devices';
            $devId = (int)($_POST['device_id'] ?? 0);
            $nick = trim((string)($_POST['nickname'] ?? ''));
            bcCheck($nick !== '' && mb_strlen($nick) <= 80, 'Enter a valid device nickname (1–80 chars).');
            bcq("UPDATE bc_admin_trusted_devices SET nickname=? WHERE id=? AND admin_id=? AND revoked_at IS NULL", [$nick, $devId, $aid]);
            $_SESSION['sec_flash_ok'] = 'Trusted device nickname updated.';
        } elseif ($act === 'remove_device') {
            $destSection = 'devices';
            $devId = (int)($_POST['device_id'] ?? 0);
            $dev = bcq("SELECT id, device_token_hash, nickname FROM bc_admin_trusted_devices WHERE id=? AND admin_id=? AND revoked_at IS NULL LIMIT 1", [$devId, $aid])->fetch(PDO::FETCH_ASSOC);
            bcCheck($dev, 'Trusted device record not found.');
            bcq("UPDATE bc_admin_trusted_devices SET revoked_at=UTC_TIMESTAMP() WHERE id=?", [$devId]);
            $currRaw = (string)($_COOKIE['BC_ADMIN_TRUST'] ?? '');
            if ($currRaw !== '' && hash_equals((string)$dev['device_token_hash'], hash('sha256', $currRaw))) {
                setcookie('BC_ADMIN_TRUST', '', bc_admin_cookie_opts(time() - 42000));
            }
            bc_admin_log_event($pdo, $aid, 'device_removed', 'session', 'info', 'Removed trusted device: ' . $dev['nickname']);
            $_SESSION['sec_flash_ok'] = 'Trusted device removed.';
        } elseif ($act === 'save_recovery') {
            $destSection = 'recovery';
            bcCheck(bc_admin_has_reauth($aid, 'recovery_settings'), 'Verify your identity first before updating recovery or security preferences.');
            $recEmail = strtolower(trim((string)($_POST['recovery_email'] ?? '')));
            bcCheck($recEmail === '' || filter_var($recEmail, FILTER_VALIDATE_EMAIL), 'Enter a valid recovery email address or leave blank.');
            $timeout = max(15, min(1440, (int)($_POST['session_timeout_minutes'] ?? 480)));
            $nNewDev = !empty($_POST['notify_new_device']) ? 1 : 0;
            $nFails  = !empty($_POST['notify_failed_logins']) ? 1 : 0;
            $nChanges = !empty($_POST['notify_security_changes']) ? 1 : 0;

            bcq(
                "UPDATE admins SET recovery_email=?, session_timeout_minutes=?, notify_new_device=?, notify_failed_logins=?, notify_security_changes=? WHERE id=?",
                [$recEmail ?: null, $timeout, $nNewDev, $nFails, $nChanges, $aid]
            );
            bc_admin_clear_reauth();
            bc_admin_log_event($pdo, $aid, 'recovery_updated', 'session', 'info', 'Updated administrator recovery email and security alert preferences.');
            bc_admin_audit($pdo, $aid, 'admin_recovery_updated', 'Updated recovery & session preferences', "Timeout: {$timeout}m");
            $_SESSION['sec_flash_ok'] = 'Recovery settings and security preferences saved.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['sec_flash_err'] = $e instanceof DomainException ? $e->getMessage() : 'Security action could not be completed.';
    }

    header('Location: security.php?section=' . urlencode($destSection), true, 303);
    exit();
}

// Fetch real Security Data
$activeSessions = bcq("SELECT * FROM bc_admin_sessions WHERE admin_id=? AND revoked_at IS NULL ORDER BY last_activity DESC", [$aid])->fetchAll(PDO::FETCH_ASSOC);
$trustedDevices = bcq("SELECT * FROM bc_admin_trusted_devices WHERE admin_id=? AND revoked_at IS NULL ORDER BY last_seen_at DESC", [$aid])->fetchAll(PDO::FETCH_ASSOC);
$pendingEmailReq = bcq("SELECT * FROM bc_admin_email_changes WHERE admin_id=? AND verified_at IS NULL AND cancelled_at IS NULL AND expires_at > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1", [$aid])->fetch(PDO::FETCH_ASSOC) ?: null;

$lastSuccessLogin = bcq(
    "SELECT created_at, auth_method, ip_masked, device_label FROM bc_admin_security_events WHERE admin_id=? AND event_type IN ('login_success','google_login_success') AND status='success' ORDER BY id DESC LIMIT 1",
    [$aid]
)->fetch(PDO::FETCH_ASSOC) ?: null;
$lastFailedLogin = bcq(
    "SELECT created_at, auth_method, ip_masked, details FROM bc_admin_security_events WHERE admin_id=? AND status='failure' ORDER BY id DESC LIMIT 1",
    [$aid]
)->fetch(PDO::FETCH_ASSOC) ?: null;

$reauthRem = $sectionScope !== '' ? bc_admin_reauth_remaining($aid, $sectionScope) : 0;
$openReauthOnLoad = !empty($_GET['reauth']) && $sectionScope !== '' && $reauthRem === 0;

$currentTrustHash = !empty($_COOKIE['BC_ADMIN_TRUST']) ? hash('sha256', (string)$_COOKIE['BC_ADMIN_TRUST']) : '';
$currentBrowserTrusted = false;
foreach ($trustedDevices as $td) {
    if ($currentTrustHash !== '' && hash_equals((string)$td['device_token_hash'], $currentTrustHash)) {
        $currentBrowserTrusted = true;
        break;
    }
}

$authMethods = [];
if ($hasPassword) $authMethods[] = 'Email & Password';
if ($googleLink) $authMethods[] = 'Google OAuth';

// Real protection status label
$protectionLabel = count($authMethods) >= 2 ? 'Dual-Method Configured' : ($hasPassword ? 'Password Configured' : 'Google Identity Only');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= sanitize($sections[$section]) ?> · Security Center · ButterCrunch</title>
<link rel="stylesheet" href="studio.css?v=6">
<link rel="stylesheet" href="security.css?v=1">
</head>
<body class="bc">
<?php require __DIR__ . '/shell.php'; ?>
<main class="sec-wrap">

  <section class="sec-hero">
    <div class="sec-hero-id">
      <div class="sec-shield" aria-hidden="true">
        <div class="sec-shield-ring"></div>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 2l8 4v6c0 5-3.5 9.5-8 10-4.5-.5-8-5-8-10V6l8-4z"/>
          <path d="M9 12l2 2 4-4"/>
        </svg>
      </div>
      <div>
        <div class="eyebrow">BUTTERCRUNCH · ADMIN SECURITY CENTER</div>
        <h1><?= sanitize($sections[$section]) ?></h1>
        <p><?= sanitize($admin['email']) ?> · Role: <strong><?= sanitize($role) ?></strong> · <?= sanitize($protectionLabel) ?></p>
      </div>
    </div>
    <div class="sec-pills">
      <span class="sec-pill <?= $hasPassword ? 'is-ok' : 'is-warn' ?>"><?= $hasPassword ? 'Password Set' : 'No Password Set' ?></span>
      <span class="sec-pill <?= $googleLink ? 'is-ok' : '' ?>"><?= $googleLink ? 'Google Linked' : 'Google Unlinked' ?></span>
      <span class="sec-pill <?= !empty($admin['email_verified']) ? 'is-ok' : 'is-warn' ?>"><?= !empty($admin['email_verified']) ? 'Email Verified' : 'Email Unverified' ?></span>
    </div>
  </section>

  <nav class="sec-tabs" aria-label="Security Center sections">
    <?php foreach ($sections as $sk => $sl): ?>
      <a href="security.php?section=<?= $sk ?>" <?= $section === $sk ? 'aria-current="page"' : '' ?>><?= sanitize($sl) ?></a>
    <?php endforeach ?>
  </nav>

  <?php if ($flashOk !== ''): ?><div class="sec-alert ok" role="status"><?= sanitize($flashOk) ?></div><?php endif ?>
  <?php if ($flashErr !== ''): ?><div class="sec-alert err" role="alert"><?= sanitize($flashErr) ?></div><?php endif ?>

  <?php if ($sectionScope !== ''): ?>
    <div class="sec-reauth-bar <?= $reauthRem > 0 ? 'is-verified' : '' ?>">
      <div>
        <?php if ($reauthRem > 0): ?>
          <strong>Identity Verified</strong> · Protected actions unlocked for <span id="secReauthCountdown" data-secs="<?= $reauthRem ?>"><?= gmdate('i:s', $reauthRem) ?></span>.
        <?php else: ?>
          <strong>Sensitive Operation Locked</strong> · Verify your identity via current password or linked Google account to modify this section.
        <?php endif ?>
      </div>
      <?php if ($reauthRem === 0): ?>
        <button type="button" class="sec-btn sec-btn-gold sec-btn-sm" id="secOpenReauthBtn">Verify Identity →</button>
      <?php endif ?>
    </div>
  <?php endif ?>

  <?php if ($section === 'overview'):
    $recentEvents = bcq("SELECT * FROM bc_admin_security_events WHERE admin_id=? ORDER BY id DESC LIMIT 8", [$aid])->fetchAll(PDO::FETCH_ASSOC);
  ?>
    <div class="sec-stat-row">
      <div class="sec-stat"><small>Protection Status</small><strong><?= sanitize($protectionLabel) ?></strong></div>
      <div class="sec-stat"><small>Active Sessions</small><strong><?= count($activeSessions) ?></strong></div>
      <div class="sec-stat"><small>Trusted Devices</small><strong><?= count($trustedDevices) ?></strong></div>
      <div class="sec-stat"><small>Password Hash</small><strong><?= defined('PASSWORD_ARGON2ID') ? 'Argon2id' : 'PHP Default' ?></strong></div>
    </div>

    <div class="sec-grid">
      <section class="sec-card">
        <h2>Identity &amp; Credential Posture</h2>
        <p class="sec-sub">Real status calculated directly from your administrator security records.</p>
        <div class="sec-item-list">
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Registered Email</strong>
              <small><?= sanitize($admin['email']) ?></small>
            </div>
            <span class="sec-badge <?= !empty($admin['email_verified']) ? 'ok' : 'warn' ?>"><?= !empty($admin['email_verified']) ? 'Verified' : 'Unverified' ?></span>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Password Authentication</strong>
              <small>Last changed: <?= sanitize(secFmtIst($admin['password_changed_at'] ?? null)) ?></small>
            </div>
            <span class="sec-badge <?= $hasPassword ? 'ok' : 'warn' ?>"><?= $hasPassword ? 'Configured' : 'Not Set' ?></span>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Google OAuth Authentication</strong>
              <small><?= $googleLink ? sanitize($googleLink['provider_email'] . ' · Linked ' . secFmtIst($googleLink['connected_at'])) : 'No Google identity connected' ?></small>
            </div>
            <span class="sec-badge <?= $googleLink ? 'ok' : '' ?>"><?= $googleLink ? 'Connected' : 'Disconnected' ?></span>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Available Sign-In Methods</strong>
              <small><?= sanitize(implode(' · ', $authMethods) ?: 'None') ?></small>
            </div>
            <a class="sec-btn sec-btn-outline sec-btn-sm" href="security.php?section=google">Manage →</a>
          </div>
        </div>
      </section>

      <section class="sec-card">
        <h2>Authentication Telemetry</h2>
        <p class="sec-sub">Actual recorded login events for this administrator account.</p>
        <div class="sec-item-list">
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Last Successful Sign-In</strong>
              <small><?= $lastSuccessLogin ? sanitize(secFmtIst($lastSuccessLogin['created_at']) . ' · ' . ($lastSuccessLogin['auth_method'] ?? '') . ' · ' . ($lastSuccessLogin['ip_masked'] ?? '')) : 'No recent successful sign-in recorded in v8 log yet' ?></small>
            </div>
            <span class="sec-badge ok">Recorded</span>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Last Failed Attempt</strong>
              <small><?= $lastFailedLogin ? sanitize(secFmtIst($lastFailedLogin['created_at']) . ' · ' . ($lastFailedLogin['details'] ?? '')) : 'None recorded' ?></small>
            </div>
            <span class="sec-badge <?= $lastFailedLogin ? 'warn' : 'ok' ?>"><?= $lastFailedLogin ? 'Attention' : 'Clean' ?></span>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Current Session Tracking</strong>
              <small><?= count($activeSessions) ?> active server-registered session(s)</small>
            </div>
            <a class="sec-btn sec-btn-outline sec-btn-sm" href="security.php?section=sessions">Review Sessions →</a>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Mail Security Alerts</strong>
              <small><?= $mailCfg['configured'] ? 'Configured via ' . strtoupper($mailCfg['driver']) : 'Mail server not configured' ?></small>
            </div>
            <a class="sec-btn sec-btn-outline sec-btn-sm" href="security.php?section=recovery">Preferences →</a>
          </div>
        </div>
      </section>

      <section class="sec-card sec-card-full">
        <div class="bc-row" style="margin-bottom:10px;">
          <div>
            <h2>Recent Security Activity</h2>
            <p class="sec-sub" style="margin:0;">Latest security &amp; authentication events recorded for your account.</p>
          </div>
          <a class="sec-btn sec-btn-outline sec-btn-sm" href="security.php?section=logins">View Full Login History →</a>
        </div>
        <?php if (!$recentEvents): ?>
          <p class="empty">No recorded security events yet.</p>
        <?php else: ?>
          <div class="sec-table-wrap">
            <table class="sec-table">
              <thead><tr><th>Time (IST)</th><th>Event</th><th>Method</th><th>Status</th><th>Device / IP</th><th>Details</th></tr></thead>
              <tbody>
                <?php foreach ($recentEvents as $ev): ?>
                  <tr>
                    <td><?= sanitize(secFmtIst($ev['created_at'])) ?></td>
                    <td><code><?= sanitize($ev['event_type']) ?></code></td>
                    <td><?= sanitize($ev['auth_method'] ?: '—') ?></td>
                    <td><span class="sec-badge <?= $ev['status'] === 'success' ? 'ok' : ($ev['status'] === 'failure' ? 'bad' : '') ?>"><?= sanitize(ucfirst($ev['status'])) ?></span></td>
                    <td><?= sanitize(($ev['device_label'] ?: '') . ' · ' . ($ev['ip_masked'] ?: '')) ?></td>
                    <td><?= sanitize($ev['details']) ?></td>
                  </tr>
                <?php endforeach ?>
              </tbody>
            </table>
          </div>
        <?php endif ?>
      </section>
    </div>

  <?php elseif ($section === 'account'): ?>
    <section class="sec-card">
      <h2>Administrator Account Information</h2>
      <p class="sec-sub">Manage your display details, contact information, timezone, and avatar. Role permissions cannot be self-modified.</p>

      <form method="post" enctype="multipart/form-data" class="sec-form">
        <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
        <input type="hidden" name="sec_action" value="update_profile">
        <input type="hidden" name="return_section" value="account">

        <?php $adminAvatarSrc = bc_image_url($admin['avatar'] ?? '', '../assets/placeholder.svg'); if (str_starts_with($adminAvatarSrc, 'uploads/')) $adminAvatarSrc = '../' . $adminAvatarSrc; ?>
        <div style="display:flex;align-items:center;gap:14px;">
          <img class="sec-avatar" src="<?= sanitize($adminAvatarSrc) ?>" alt="Admin avatar" onerror="this.src='../assets/placeholder.svg'">
          <div>
            <strong><?= sanitize($admin['display_name'] ?: $admin['name']) ?></strong>
            <div style="font-size:12.5px;color:var(--soft);">Assigned Role: <span class="sec-badge ok"><?= sanitize($role) ?></span> (Read-only)</div>
          </div>
        </div>

        <div><label for="accFullName">Full Name *</label><input type="text" id="accFullName" name="name" maxlength="100" required value="<?= sanitize($admin['name']) ?>"></div>
        <div><label for="accDispName">Display Name</label><input type="text" id="accDispName" name="display_name" maxlength="100" value="<?= sanitize($admin['display_name'] ?? '') ?>" placeholder="Shown in admin header"></div>
        <div><label for="accPhone">Contact Number</label><input type="tel" id="accPhone" name="phone" maxlength="20" value="<?= sanitize($admin['phone'] ?? '') ?>" placeholder="+919876543210"></div>
        <div><label for="accTitle">Job Title</label><input type="text" id="accTitle" name="job_title" maxlength="100" value="<?= sanitize($admin['job_title'] ?? '') ?>" placeholder="e.g. Store Operations Lead"></div>
        <div>
          <label for="accTz">Preferred Time Zone</label>
          <select id="accTz" name="timezone">
            <?php foreach (['Asia/Kolkata' => 'Asia/Kolkata (IST)', 'UTC' => 'UTC', 'Asia/Dubai' => 'Asia/Dubai (GST)', 'Europe/London' => 'Europe/London', 'America/New_York' => 'America/New_York', 'Asia/Singapore' => 'Asia/Singapore'] as $tzVal => $tzLbl): ?>
              <option value="<?= $tzVal ?>" <?= ($admin['timezone'] ?? 'Asia/Kolkata') === $tzVal ? 'selected' : '' ?>><?= sanitize($tzLbl) ?></option>
            <?php endforeach ?>
          </select>
        </div>
        <div>
          <label>Registered Email</label>
          <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <input type="email" value="<?= sanitize($admin['email']) ?>" readonly style="flex:1;">
            <a class="sec-btn sec-btn-outline sec-btn-sm" href="security.php?section=email">Change Email →</a>
          </div>
        </div>
        <div><label for="accAvatar">Profile Photograph (JPG, PNG, WEBP under 4 MB)</label><input type="file" id="accAvatar" name="avatar" accept="image/jpeg,image/png,image/webp"></div>

        <div><button type="submit" class="sec-btn sec-btn-gold" <?= $reauthRem === 0 ? 'disabled' : '' ?>>Save Account Information →</button></div>
      </form>
    </section>

  <?php elseif ($section === 'email'): ?>
    <div class="sec-grid">
      <section class="sec-card">
        <h2>Current Registered Email</h2>
        <p class="sec-sub">Your primary administrator login email remains unchanged until ownership of a new email is verified via link.</p>
        <div class="sec-item" style="margin-bottom:14px;">
          <div class="sec-item-meta">
            <strong><?= sanitize($admin['email']) ?></strong>
            <small><?= !empty($admin['email_verified']) ? 'Verified on ' . secFmtIst($admin['email_verified_at']) : 'Email address has not been verified yet' ?></small>
          </div>
          <span class="sec-badge <?= !empty($admin['email_verified']) ? 'ok' : 'warn' ?>"><?= !empty($admin['email_verified']) ? 'Verified' : 'Unverified' ?></span>
        </div>

        <?php if (empty($admin['email_verified'])): ?>
          <form method="post">
            <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
            <input type="hidden" name="sec_action" value="verify_current_email">
            <input type="hidden" name="return_section" value="email">
            <button type="submit" class="sec-btn sec-btn-outline sec-btn-sm" <?= ($reauthRem === 0 || !$mailCfg['configured']) ? 'disabled' : '' ?>>Send Verification Link to Current Email</button>
          </form>
        <?php endif ?>

        <?php if ($pendingEmailReq): ?>
          <div class="sec-reauth-bar" style="margin-top:16px;">
            <div>
              <strong>Pending Verification:</strong> <?= sanitize($pendingEmailReq['new_email']) ?><br>
              <small>Expires <?= sanitize(secFmtIst($pendingEmailReq['expires_at'])) ?>.</small>
            </div>
            <form method="post">
              <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
              <input type="hidden" name="sec_action" value="cancel_email_change">
              <input type="hidden" name="return_section" value="email">
              <button type="submit" class="sec-btn sec-btn-danger sec-btn-sm">Cancel Request</button>
            </form>
          </div>
        <?php endif ?>
      </section>

      <section class="sec-card">
        <h2>Change Administrator Email</h2>
        <p class="sec-sub">Preserves your linked Google identity unless you explicitly update it under Google Authentication.</p>
        <?php if (!$mailCfg['configured']): ?>
          <div class="sec-alert err" style="margin-bottom:14px;">Mail service not configured (`SMTP_HOST` / `MAIL_FROM`). Verified email changes require real email delivery.</div>
        <?php endif ?>
        <form method="post" class="sec-form">
          <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
          <input type="hidden" name="sec_action" value="request_email_change">
          <input type="hidden" name="return_section" value="email">
          <div><label for="curEm">Current Email</label><input type="email" id="curEm" value="<?= sanitize($admin['email']) ?>" readonly></div>
          <div><label for="newEm">New Email Address *</label><input type="email" id="newEm" name="new_email" required placeholder="new-admin@buttercrunch.com"></div>
          <div><button type="submit" class="sec-btn sec-btn-gold" <?= ($reauthRem === 0 || !$mailCfg['configured']) ? 'disabled' : '' ?>>Send Verification Link →</button></div>
        </form>
      </section>
    </div>

  <?php elseif ($section === 'password'): ?>
    <section class="sec-card">
      <h2><?= $hasPassword ? 'Change Administrator Password' : 'Set Initial Password' ?></h2>
      <p class="sec-sub">
        Last password change: <strong><?= sanitize(secFmtIst($admin['password_changed_at'] ?? null)) ?></strong> ·
        Changing your password revokes all other active administrator sessions automatically.
      </p>

      <form method="post" class="sec-form" id="secPwForm">
        <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
        <input type="hidden" name="sec_action" value="change_password">
        <input type="hidden" name="return_section" value="password">

        <?php if ($hasPassword): ?>
          <div>
            <label for="secCurrPw">Current Password *</label>
            <div class="sec-pw-row">
              <input type="password" id="secCurrPw" name="current_password" autocomplete="current-password" required>
              <button type="button" data-sec-show="secCurrPw">Show</button>
            </div>
          </div>
        <?php endif ?>

        <div>
          <label for="secNewPw">New Password (min. 10 characters, letters + numbers/symbols) *</label>
          <div class="sec-pw-row">
            <input type="password" id="secNewPw" name="new_password" minlength="10" maxlength="72" autocomplete="new-password" required>
            <button type="button" data-sec-show="secNewPw">Show</button>
          </div>
          <div class="sec-strength" id="secPwMeter" data-s="0"><span></span><span></span><span></span><span></span></div>
          <small id="secPwHint" style="color:var(--soft);display:block;margin-top:4px;">Minimum 10 characters, mix of upper/lowercase, digits and symbols recommended.</small>
        </div>

        <div>
          <label for="secConfPw">Confirm New Password *</label>
          <div class="sec-pw-row">
            <input type="password" id="secConfPw" name="confirm_password" minlength="10" maxlength="72" autocomplete="new-password" required>
            <button type="button" data-sec-show="secConfPw">Show</button>
          </div>
        </div>

        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
          <button type="submit" class="sec-btn sec-btn-gold" <?= $reauthRem === 0 ? 'disabled' : '' ?>>Save Password Changes →</button>
          <a href="forgot-password.php" class="sec-btn sec-btn-outline sec-btn-sm">Forgot Password Flow</a>
        </div>
      </form>
    </section>

  <?php elseif ($section === 'google'):
    $totpSetup = $_SESSION['bc_totp_setup'] ?? null;
    if (is_array($totpSetup) && time() > (int)($totpSetup['expires_at'] ?? 0)) {
        unset($_SESSION['bc_totp_setup']);
        $totpSetup = null;
    }
    $totpUri = (is_array($totpSetup) && !empty($totpSetup['secret']))
        ? bc_totp_uri((string)$admin['email'], (string)$totpSetup['secret'], 'ButterCrunch Admin')
        : '';
  ?>
    <div class="sec-grid">
      <section class="sec-card">
        <h2>Google Authenticator App (TOTP 2FA)</h2>
        <p class="sec-sub">Protect your administrator login with time-based 6-digit codes that refresh every 30 seconds in the Google Authenticator app.</p>

        <div class="sec-item" style="margin-bottom:16px;">
          <div class="sec-item-meta">
            <strong><?= $totpLink ? 'Google Authenticator Enabled' : 'Not Configured' ?></strong>
            <small>
              <?php if ($totpLink): ?>
                Enabled: <?= sanitize(secFmtIst($totpLink['connected_at'])) ?> · Account: <?= sanitize($admin['email']) ?>
              <?php else: ?>
                Scan a QR code with the Google Authenticator app to enable 2-Step Verification.
              <?php endif ?>
            </small>
          </div>
          <span class="sec-badge <?= $totpLink ? 'ok' : 'warn' ?>"><?= $totpLink ? 'Active' : 'Inactive' ?></span>
        </div>

        <?php if (is_array($totpSetup) && $totpUri !== '' && $reauthRem > 0): ?>
          <div style="border:1px solid var(--line);border-radius:14px;padding:16px;background:#fffaf0;margin-bottom:14px;">
            <strong style="display:block;margin-bottom:8px;">Step 1: Scan QR Code in Google Authenticator</strong>
            <div id="bcTotpQr" data-uri="<?= sanitize($totpUri) ?>" style="display:inline-block;padding:10px;background:#fff;border-radius:10px;border:1px solid #e5d8c5;"></div>
            <div style="margin-top:10px;font-size:12.5px;">
              Or enter setup key manually: <code style="font-weight:700;font-size:13.5px;"><?= sanitize($totpSetup['secret']) ?></code>
            </div>
            <form method="post" class="sec-form" style="margin-top:14px;">
              <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
              <input type="hidden" name="sec_action" value="confirm_totp_setup">
              <input type="hidden" name="return_section" value="google">
              <div>
                <label for="totpVerifyCode">Step 2: Enter 6-Digit Code from App *</label>
                <input type="text" id="totpVerifyCode" name="totp_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required style="max-width:200px;letter-spacing:0.25em;font-weight:700;text-align:center;">
              </div>
              <div><button type="submit" class="sec-btn sec-btn-gold">Verify &amp; Activate 2FA →</button></div>
            </form>
          </div>
          <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
          <script>
            (() => {
              const el = document.getElementById('bcTotpQr');
              if (el && typeof qrcode === 'function') {
                const qr = qrcode(0, 'M');
                qr.addData(el.dataset.uri);
                qr.make();
                el.innerHTML = qr.createSvgTag(4, 2);
              }
            })();
          </script>
        <?php else: ?>
          <form method="post">
            <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
            <input type="hidden" name="sec_action" value="begin_totp_setup">
            <input type="hidden" name="return_section" value="google">
            <button type="submit" class="sec-btn sec-btn-gold" <?= $reauthRem === 0 ? 'disabled' : '' ?>>
              <?= $totpLink ? 'Rotate / Re-pair Authenticator App →' : 'Setup Google Authenticator →' ?>
            </button>
          </form>
        <?php endif ?>
      </section>

      <section class="sec-card">
        <h2>Disable Google Authenticator</h2>
        <p class="sec-sub">Disabling removes the 6-digit code requirement on sign-in. Your email &amp; password remain active.</p>
        <?php if ($totpLink): ?>
          <form method="post" class="sec-form">
            <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
            <input type="hidden" name="sec_action" value="unlink_google">
            <input type="hidden" name="return_section" value="google">
            <label class="check-row" style="display:flex;gap:8px;align-items:center;font-weight:500;">
              <input type="checkbox" name="confirm_unlink" value="1" required>
              <span>I confirm disabling Google Authenticator 2FA for <strong><?= sanitize($admin['email']) ?></strong>.</span>
            </label>
            <div><button type="submit" class="sec-btn sec-btn-danger" <?= $reauthRem === 0 ? 'disabled' : '' ?>>Disable Authenticator</button></div>
          </form>
        <?php else: ?>
          <p class="empty">Google Authenticator is not enabled on this account.</p>
        <?php endif ?>
      </section>
    </div>

  <?php elseif ($section === 'sessions'): ?>
    <section class="sec-card">
      <div class="bc-row" style="margin-bottom:14px;">
        <div>
          <h2>Active Administrator Sessions (<?= count($activeSessions) ?>)</h2>
          <p class="sec-sub" style="margin:0;">Server-registered sessions enforced on every admin request. Revoking a session terminates access immediately.</p>
        </div>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
          <input type="hidden" name="sec_action" value="revoke_all_other">
          <input type="hidden" name="return_section" value="sessions">
          <button type="submit" class="sec-btn sec-btn-danger sec-btn-sm" <?= ($reauthRem === 0 || count($activeSessions) <= 1) ? 'disabled' : '' ?>>Sign Out All Other Sessions</button>
        </form>
      </div>

      <div class="sec-item-list">
        <?php foreach ($activeSessions as $as): $isCurr = hash_equals($currentSidHash, (string)$as['session_token_hash']); ?>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>
                <?= sanitize($as['device_type'] . ' · ' . $as['browser'] . ' on ' . $as['os']) ?>
                <?php if ($isCurr): ?><span class="sec-badge ok" style="margin-left:6px;">Current Session</span><?php endif ?>
              </strong>
              <small>
                Method: <strong><?= sanitize($as['auth_method'] === 'google' ? 'Google OAuth' : 'Email & Password') ?></strong> ·
                Masked IP: <?= sanitize($as['ip_masked'] ?: 'Unavailable') ?>
                <?= !empty($as['location_label']) ? ' · Location: ' . sanitize($as['location_label']) : '' ?><br>
                Signed in: <?= sanitize(secFmtIst($as['logged_in_at'])) ?> · Last activity: <?= sanitize(secFmtIst($as['last_activity'])) ?>
              </small>
            </div>
            <?php if (!$isCurr): ?>
              <form method="post">
                <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
                <input type="hidden" name="sec_action" value="revoke_session">
                <input type="hidden" name="session_id" value="<?= (int)$as['id'] ?>">
                <input type="hidden" name="return_section" value="sessions">
                <button type="submit" class="sec-btn sec-btn-outline sec-btn-sm" <?= $reauthRem === 0 ? 'disabled' : '' ?>>Sign Out</button>
              </form>
            <?php endif ?>
          </div>
        <?php endforeach ?>
      </div>
    </section>

  <?php elseif ($section === 'devices'): ?>
    <div class="sec-grid">
      <section class="sec-card">
        <h2>Register Current Browser</h2>
        <p class="sec-sub">Trusted devices help track familiar logins via revocable HttpOnly tokens and never bypass sign-in or sensitive re-authentication.</p>
        <?php if ($currentBrowserTrusted): ?>
          <div class="sec-alert ok">This browser is already registered as a Trusted Device.</div>
        <?php else: ?>
          <form method="post" class="sec-form">
            <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
            <input type="hidden" name="sec_action" value="trust_current_device">
            <input type="hidden" name="return_section" value="devices">
            <div><label for="devNick">Device Nickname (optional)</label><input type="text" id="devNick" name="nickname" maxlength="80" placeholder="e.g. Office MacBook Chrome"></div>
            <div><button type="submit" class="sec-btn sec-btn-gold">Trust This Browser</button></div>
          </form>
        <?php endif ?>
      </section>

      <section class="sec-card">
        <h2>Registered Trusted Devices (<?= count($trustedDevices) ?>)</h2>
        <p class="sec-sub">Remove any unfamiliar or retired device immediately.</p>
        <?php if (!$trustedDevices): ?>
          <p class="empty">No trusted devices registered yet.</p>
        <?php else: ?>
          <div class="sec-item-list">
            <?php foreach ($trustedDevices as $td): $isThis = $currentTrustHash !== '' && hash_equals((string)$td['device_token_hash'], $currentTrustHash); ?>
              <div class="sec-item">
                <div class="sec-item-meta">
                  <strong><?= sanitize($td['nickname']) ?> <?= $isThis ? '<span class="sec-badge ok">This Browser</span>' : '' ?></strong>
                  <small><?= sanitize($td['device_type'] . ' · ' . $td['browser'] . ' on ' . $td['os'] . ' · ' . ($td['ip_masked'] ?: '')) ?><br>
                  First seen: <?= sanitize(secFmtIst($td['first_seen_at'])) ?> · Last seen: <?= sanitize(secFmtIst($td['last_seen_at'])) ?></small>
                </div>
                <form method="post" style="display:flex;gap:6px;flex-wrap:wrap;">
                  <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
                  <input type="hidden" name="device_id" value="<?= (int)$td['id'] ?>">
                  <input type="hidden" name="return_section" value="devices">
                  <button type="submit" name="sec_action" value="remove_device" class="sec-btn sec-btn-danger sec-btn-sm">Remove Device</button>
                </form>
              </div>
            <?php endforeach ?>
          </div>
        <?php endif ?>
      </section>
    </div>

  <?php elseif ($section === 'logins'):
    $fFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-d', strtotime('-30 days'));
    $fTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : date('Y-m-d');
    if ($fTo < $fFrom) [$fFrom, $fTo] = [$fTo, $fFrom];
    $fMethod = (string)($_GET['method'] ?? '');
    $fType = (string)($_GET['event_type'] ?? '');
    $fStatus = (string)($_GET['status'] ?? '');
    $fAdminId = $isSuperAdmin ? (int)($_GET['admin_id'] ?? 0) : $aid;

    $utcStart = gmdate('Y-m-d H:i:s', strtotime($fFrom . ' 00:00:00') - 19800);
    $utcEnd = gmdate('Y-m-d H:i:s', strtotime($fTo . ' 23:59:59') - 19800);
    $where = ["e.created_at BETWEEN ? AND ?"];
    $args = [$utcStart, $utcEnd];
    if (!$isSuperAdmin) {
        $where[] = "e.admin_id = ?";
        $args[] = $aid;
    } elseif ($fAdminId > 0) {
        $where[] = "e.admin_id = ?";
        $args[] = $fAdminId;
    }
    if (in_array($fMethod, ['password', 'google', 'reset_link', 'reauth', 'email_link', 'session'], true)) {
        $where[] = "e.auth_method = ?";
        $args[] = $fMethod;
    }
    if ($fType !== '') {
        $where[] = "e.event_type = ?";
        $args[] = $fType;
    }
    if (in_array($fStatus, ['success', 'failure', 'info'], true)) {
        $where[] = "e.status = ?";
        $args[] = $fStatus;
    }

    $logRows = bcq(
        "SELECT e.*, a.name AS admin_name, a.email AS admin_email FROM bc_admin_security_events e LEFT JOIN admins a ON a.id=e.admin_id WHERE " . implode(' AND ', $where) . " ORDER BY e.id DESC LIMIT 100",
        $args
    )->fetchAll(PDO::FETCH_ASSOC);
    $allAdmins = $isSuperAdmin ? bcq("SELECT id, name, email FROM admins ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) : [];
    $evtTypes = bcq("SELECT DISTINCT event_type FROM bc_admin_security_events ORDER BY event_type")->fetchAll(PDO::FETCH_COLUMN);
  ?>
    <section class="sec-card">
      <h2>Administrator Login History</h2>
      <p class="sec-sub">Filter actual recorded authentication, failure, linking, password, and session events.</p>
      <form method="get" class="sec-filters">
        <input type="hidden" name="section" value="logins">
        <label>From<input type="date" name="from" value="<?= sanitize($fFrom) ?>"></label>
        <label>To<input type="date" name="to" value="<?= sanitize($fTo) ?>"></label>
        <label>Method
          <select name="method">
            <option value="">All methods</option>
            <?php foreach (['password' => 'Email & Password', 'google' => 'Google OAuth', 'reset_link' => 'Reset Link', 'email_link' => 'Email Verification', 'reauth' => 'Re-auth', 'session' => 'Session'] as $mk => $ml): ?>
              <option value="<?= $mk ?>" <?= $fMethod === $mk ? 'selected' : '' ?>><?= sanitize($ml) ?></option>
            <?php endforeach ?>
          </select>
        </label>
        <label>Event Type
          <select name="event_type">
            <option value="">All events</option>
            <?php foreach ($evtTypes as $et): ?>
              <option value="<?= sanitize($et) ?>" <?= $fType === $et ? 'selected' : '' ?>><?= sanitize($et) ?></option>
            <?php endforeach ?>
          </select>
        </label>
        <label>Outcome
          <select name="status">
            <option value="">All</option>
            <option value="success" <?= $fStatus === 'success' ? 'selected' : '' ?>>Success</option>
            <option value="failure" <?= $fStatus === 'failure' ? 'selected' : '' ?>>Failure</option>
            <option value="info" <?= $fStatus === 'info' ? 'selected' : '' ?>>Info</option>
          </select>
        </label>
        <?php if ($isSuperAdmin): ?>
          <label>Admin Account
            <select name="admin_id">
              <option value="0">All administrators</option>
              <?php foreach ($allAdmins as $aa): ?>
                <option value="<?= (int)$aa['id'] ?>" <?= $fAdminId === (int)$aa['id'] ? 'selected' : '' ?>><?= sanitize($aa['name'] . ' (' . $aa['email'] . ')') ?></option>
              <?php endforeach ?>
            </select>
          </label>
        <?php endif ?>
        <button type="submit" class="sec-btn sec-btn-gold sec-btn-sm">Filter</button>
        <a href="security.php?section=logins" class="sec-btn sec-btn-outline sec-btn-sm">Reset</a>
      </form>

      <?php if (!$logRows): ?>
        <p class="empty">No matching security or login events for the selected filters.</p>
      <?php else: ?>
        <div class="sec-table-wrap">
          <table class="sec-table">
            <thead><tr><th>Timestamp (IST)</th><th>Admin</th><th>Event</th><th>Method</th><th>Status</th><th>Masked IP &amp; Device</th><th>Details</th></tr></thead>
            <tbody>
              <?php foreach ($logRows as $lr): ?>
                <tr>
                  <td><?= sanitize(secFmtIst($lr['created_at'])) ?></td>
                  <td><?= sanitize($lr['admin_email'] ?: 'Unauthenticated') ?></td>
                  <td><code><?= sanitize($lr['event_type']) ?></code></td>
                  <td><?= sanitize($lr['auth_method'] ?: '—') ?></td>
                  <td><span class="sec-badge <?= $lr['status'] === 'success' ? 'ok' : ($lr['status'] === 'failure' ? 'bad' : '') ?>"><?= sanitize(ucfirst($lr['status'])) ?></span></td>
                  <td><?= sanitize(($lr['ip_masked'] ?: '—') . ' · ' . ($lr['device_label'] ?: '')) ?></td>
                  <td><?= sanitize($lr['details']) ?></td>
                </tr>
              <?php endforeach ?>
            </tbody>
          </table>
        </div>
      <?php endif ?>
    </section>

  <?php elseif ($section === 'activity'):
    $secAuditWhere = $isSuperAdmin ? '1=1' : 'au.admin_id = ?';
    $secAuditArgs = $isSuperAdmin ? [] : [$aid];
    $auditRows = bcq("SELECT au.*, a.name AS admin_name FROM bc_audit au LEFT JOIN admins a ON a.id=au.admin_id WHERE {$secAuditWhere} ORDER BY au.id DESC LIMIT 60", $secAuditArgs)->fetchAll(PDO::FETCH_ASSOC);
    $secTimeline = bcq("SELECT * FROM bc_admin_security_events WHERE admin_id=? ORDER BY id DESC LIMIT 40", [$aid])->fetchAll(PDO::FETCH_ASSOC);
  ?>
    <div class="sec-grid">
      <section class="sec-card">
        <h2>Account Security Activity</h2>
        <p class="sec-sub">Chronological log of credential changes, Google links, session revocations, and device activity.</p>
        <?php if (!$secTimeline): ?><p class="empty">No recorded security activity yet.</p>
        <?php else: ?>
          <div class="sec-item-list">
            <?php foreach ($secTimeline as $st): ?>
              <div class="sec-item">
                <div class="sec-item-meta">
                  <strong><code><?= sanitize($st['event_type']) ?></code> · <?= sanitize($st['details']) ?></strong>
                  <small><?= sanitize(secFmtIst($st['created_at']) . ' · ' . ($st['ip_masked'] ?: '') . ' · ' . ($st['device_label'] ?: '')) ?></small>
                </div>
                <span class="sec-badge <?= $st['status'] === 'success' ? 'ok' : ($st['status'] === 'failure' ? 'bad' : '') ?>"><?= sanitize(ucfirst($st['status'])) ?></span>
              </div>
            <?php endforeach ?>
          </div>
        <?php endif ?>
      </section>

      <section class="sec-card">
        <h2>Security &amp; Compliance Audit Ledger</h2>
        <p class="sec-sub">Immutable records written to `bc_audit` for sensitive security &amp; customer actions.</p>
        <?php if (!$auditRows): ?><p class="empty">No audit ledger entries yet.</p>
        <?php else: ?>
          <div class="sec-item-list">
            <?php foreach ($auditRows as $ar): ?>
              <div class="sec-item">
                <div class="sec-item-meta">
                  <strong><?= sanitize($ar['action']) ?> <small style="display:inline;">(<?= sanitize($ar['reference']) ?>)</small></strong>
                  <small><?= sanitize($ar['reason']) ?> — <?= sanitize($ar['changes']) ?><br><?= sanitize(($ar['admin_name'] ?: 'Admin') . ' (' . $ar['role'] . ') · ' . secFmtIst($ar['created_at'])) ?></small>
                </div>
              </div>
            <?php endforeach ?>
          </div>
        <?php endif ?>
      </section>
    </div>

  <?php elseif ($section === 'recovery'): ?>
    <div class="sec-grid">
      <section class="sec-card">
        <h2>Recovery &amp; Security Preferences</h2>
        <p class="sec-sub">Configure backup recovery email, session idle timeout, and security email alert preferences.</p>
        <form method="post" class="sec-form">
          <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
          <input type="hidden" name="sec_action" value="save_recovery">
          <input type="hidden" name="return_section" value="recovery">

          <div>
            <label for="recMail">Backup Recovery Email (optional)</label>
            <input type="email" id="recMail" name="recovery_email" value="<?= sanitize($admin['recovery_email'] ?? '') ?>" placeholder="backup-owner@domain.com">
          </div>
          <div>
            <label for="sessTimeout">Session Idle Timeout (minutes, 15–1440)</label>
            <input type="number" id="sessTimeout" name="session_timeout_minutes" min="15" max="1440" value="<?= (int)($admin['session_timeout_minutes'] ?: 480) ?>">
          </div>
          <label style="display:flex;gap:8px;align-items:center;font-weight:500;">
            <input type="checkbox" name="notify_new_device" value="1" <?= !empty($admin['notify_new_device']) ? 'checked' : '' ?>>
            <span>Send alert on unfamiliar device logins (when mail service configured)</span>
          </label>
          <label style="display:flex;gap:8px;align-items:center;font-weight:500;">
            <input type="checkbox" name="notify_failed_logins" value="1" <?= !empty($admin['notify_failed_logins']) ? 'checked' : '' ?>>
            <span>Send alert after repeated failed admin login attempts</span>
          </label>
          <label style="display:flex;gap:8px;align-items:center;font-weight:500;">
            <input type="checkbox" name="notify_security_changes" value="1" <?= !empty($admin['notify_security_changes']) ? 'checked' : '' ?>>
            <span>Send alert for password, email, Google linking, and session revocations</span>
          </label>

          <div><button type="submit" class="sec-btn sec-btn-gold" <?= $reauthRem === 0 ? 'disabled' : '' ?>>Save Recovery Settings →</button></div>
        </form>
      </section>

      <section class="sec-card">
        <h2>Server Infrastructure Readiness</h2>
        <p class="sec-sub">Live server capabilities read from environment configuration (secrets hidden).</p>
        <div class="sec-item-list">
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Google Authenticator (TOTP 2FA)</strong>
              <small>6-digit rotating codes via Google Authenticator app</small>
            </div>
            <span class="sec-badge ok">Built-in</span>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Mail / SMTP Delivery</strong>
              <small><?= $mailCfg['configured'] ? 'Transport: ' . strtoupper($mailCfg['driver']) . ' (' . sanitize($mailCfg['from_email']) . ')' : 'Configure SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, MAIL_FROM' ?></small>
            </div>
            <span class="sec-badge <?= $mailCfg['configured'] ? 'ok' : 'warn' ?>"><?= $mailCfg['configured'] ? 'Configured' : 'Unconfigured' ?></span>
          </div>
          <div class="sec-item">
            <div class="sec-item-meta">
              <strong>Customer vs Admin Isolation</strong>
              <small>Customer session: <code>BCSESSID</code> · Admin session: <code>BCADMINSID</code></small>
            </div>
            <span class="sec-badge ok">Isolated</span>
          </div>
        </div>
      </section>
    </div>
  <?php endif ?>

</main>

<?php if ($sectionScope !== ''): ?>
<dialog id="bcReauthModal" aria-labelledby="bcReauthTitle">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;">
    <h2 id="bcReauthTitle" style="margin:0;">Verify Your Identity</h2>
    <button type="button" class="sec-btn sec-btn-outline sec-btn-sm" onclick="document.getElementById('bcReauthModal').close()">×</button>
  </div>
  <p style="font-size:13px;color:var(--soft);margin:0 0 16px;">Re-authenticate to unlock <strong><?= sanitize($sections[$section]) ?></strong> changes for 5 minutes.</p>

  <?php if ($hasPassword): ?>
    <form method="post" class="sec-form" style="margin-bottom:14px;">
      <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
      <input type="hidden" name="sec_action" value="reauth_password">
      <input type="hidden" name="reauth_scope" value="<?= sanitize($sectionScope) ?>">
      <input type="hidden" name="return_section" value="<?= sanitize($section) ?>">
      <div>
        <label for="modalReauthPw">Current Admin Password</label>
        <div class="sec-pw-row">
          <input type="password" id="modalReauthPw" name="reauth_password" autocomplete="current-password" required>
          <button type="button" data-sec-show="modalReauthPw">Show</button>
        </div>
      </div>
      <button type="submit" class="sec-btn sec-btn-gold">Verify with Password →</button>
    </form>
  <?php endif ?>

  <?php if ($totpLink): ?>
    <?php if ($hasPassword): ?><div style="text-align:center;font-size:11px;font-weight:700;color:var(--soft);margin:10px 0;">OR</div><?php endif ?>
    <form method="post" class="sec-form">
      <input type="hidden" name="csrf_token" value="<?= sanitize(get_csrf_token()) ?>">
      <input type="hidden" name="sec_action" value="reauth_totp">
      <input type="hidden" name="reauth_scope" value="<?= sanitize($sectionScope) ?>">
      <input type="hidden" name="return_section" value="<?= sanitize($section) ?>">
      <div>
        <label for="modalReauthTotp">6-Digit Google Authenticator Code</label>
        <input type="text" id="modalReauthTotp" name="reauth_totp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required style="letter-spacing:0.25em;text-align:center;font-weight:700;">
      </div>
      <button type="submit" class="sec-btn sec-btn-outline" style="width:100%;">Verify with Authenticator App →</button>
    </form>
  <?php endif ?>
</dialog>
<?php endif ?>

<script>
(() => {
  document.querySelectorAll('[data-sec-show]').forEach(btn => {
    btn.addEventListener('click', () => {
      const el = document.getElementById(btn.dataset.secShow);
      if (!el) return;
      el.type = el.type === 'password' ? 'text' : 'password';
      btn.textContent = el.type === 'password' ? 'Show' : 'Hide';
    });
  });

  const pwEl = document.getElementById('secNewPw');
  const meter = document.getElementById('secPwMeter');
  const hint = document.getElementById('secPwHint');
  if (pwEl && meter) {
    pwEl.addEventListener('input', () => {
      const v = pwEl.value;
      let s = 0;
      if (v.length >= 10) s++;
      if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
      if (/[0-9]/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v) || v.length >= 14) s++;
      meter.dataset.s = v.length ? String(Math.max(1, s)) : '0';
      const msg = ['Minimum 10 characters with letters and digits/symbols.', 'Too short or weak.', 'Fair strength — add digits & symbols.', 'Good admin password.', 'Strong admin password!'];
      hint.textContent = v.length ? msg[Math.max(1, s)] : msg[0];
    });
  }

  const modal = document.getElementById('bcReauthModal');
  const openBtn = document.getElementById('secOpenReauthBtn');
  if (modal && openBtn) {
    openBtn.addEventListener('click', () => modal.showModal());
    <?php if ($openReauthOnLoad): ?>modal.showModal();<?php endif ?>
  }

  const cd = document.getElementById('secReauthCountdown');
  if (cd) {
    let rem = Number(cd.dataset.secs || 0);
    const t = setInterval(() => {
      rem--;
      if (rem <= 0) {
        clearInterval(t);
        cd.textContent = 'Expired';
        return;
      }
      const m = String(Math.floor(rem / 60)).padStart(2, '0');
      const s = String(rem % 60).padStart(2, '0');
      cd.textContent = `${m}:${s}`;
    }, 1000);
  }
})();
</script>
</body>
</html>

<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/google_oidc.php';
header('Cache-Control: no-store');

try {
    $verified = bc_google_verify_callback($_GET);
    $mode = $verified['mode'];
    $sub = $verified['sub'];
    $gEmail = $verified['email'];

    if ($mode === 'login') {
        // Strict: match ONLY by stable Google subject identifier linked to an active admin
        $row = bcq(
            "SELECT a.*, i.id AS identity_id, i.provider_email
             FROM bc_admin_identities i
             JOIN admins a ON a.id = i.admin_id
             WHERE i.provider='google' AND i.provider_subject=? LIMIT 1",
            [$sub]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$row || ($row['status'] ?? 'active') !== 'active') {
            $ipKey = hash('sha256', 'google|' . $gEmail . '|' . bc_client_ip());
            bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('admin', ?, ?, 0)", [$ipKey, $row ? (int)$row['id'] : null]);
            bc_admin_log_event($pdo, $row ? (int)$row['id'] : null, 'google_login_rejected', 'google', 'failure', 'Rejected unlinked or unauthorized Google sign-in attempt (' . $gEmail . ').');
            $_SESSION['admin_login_error'] = 'Google sign-in denied: no active administrator account is linked to this Google identity.';
            header('Location: login.php');
            exit();
        }

        bcq(
            "UPDATE bc_admin_identities SET provider_email=?, email_verified=1, last_login_at=UTC_TIMESTAMP() WHERE id=?",
            [$gEmail, (int)$row['identity_id']]
        );
        bc_admin_complete_login($pdo, $row, 'google', false);
        header('Location: index.php');
        exit();
    }

    if ($mode === 'link') {
        require_admin();
        $aid = (int)$_SESSION['admin_id'];
        if ((int)($verified['admin_id'] ?? 0) !== $aid || !bc_admin_has_reauth($aid, 'google_identity')) {
            throw new DomainException('Secure re-authentication expired before Google linking finished. Please re-verify and try again.');
        }

        $existingOwner = bcq(
            "SELECT admin_id FROM bc_admin_identities WHERE provider='google' AND provider_subject=? LIMIT 1",
            [$sub]
        )->fetchColumn();

        if ($existingOwner !== false && (int)$existingOwner !== $aid) {
            bc_admin_log_event($pdo, $aid, 'google_linked', 'google', 'failure', "Blocked duplicate link: Google identity already belongs to another administrator.");
            throw new DomainException('This Google account is already linked to another ButterCrunch administrator.');
        }

        $adm = bcq("SELECT * FROM admins WHERE id=? AND status='active' LIMIT 1", [$aid])->fetch(PDO::FETCH_ASSOC);
        if (!$adm) throw new DomainException('Administrator account unavailable.');

        $currentLink = bcq("SELECT id, provider_email FROM bc_admin_identities WHERE admin_id=? AND provider='google' LIMIT 1", [$aid])->fetch(PDO::FETCH_ASSOC);
        if ($currentLink) {
            bcq(
                "UPDATE bc_admin_identities SET provider_subject=?, provider_email=?, email_verified=1, connected_at=UTC_TIMESTAMP() WHERE id=?",
                [$sub, $gEmail, (int)$currentLink['id']]
            );
            $auditDetail = "Changed linked Google account from {$currentLink['provider_email']} to {$gEmail}";
        } else {
            bcq(
                "INSERT INTO bc_admin_identities (admin_id, provider, provider_subject, provider_email, email_verified, connected_at) VALUES (?,?,?,?,1,UTC_TIMESTAMP())",
                [$aid, 'google', $sub, $gEmail]
            );
            $auditDetail = "Linked Google account ({$gEmail})";
        }

        bc_admin_clear_reauth();
        bc_admin_log_event($pdo, $aid, 'google_linked', 'google', 'success', $auditDetail);
        bc_admin_audit($pdo, $aid, 'admin_google_linked', 'Administrator linked Google OpenID identity', $auditDetail);
        bc_admin_notify_security($pdo, $adm, 'notify_security_changes', 'Google account linked to Admin console', "{$auditDetail} at " . gmdate('Y-m-d H:i') . " UTC.");

        $_SESSION['sec_flash_ok'] = 'Google account (' . $gEmail . ') securely linked for administrator sign-in.';
        header('Location: security.php?section=google');
        exit();
    }

    if ($mode === 'reauth') {
        require_admin();
        $aid = (int)$_SESSION['admin_id'];
        if ((int)($verified['admin_id'] ?? 0) !== $aid) {
            throw new DomainException('Session mismatch during Google re-authentication.');
        }

        $linked = bcq(
            "SELECT provider_subject, provider_email FROM bc_admin_identities WHERE admin_id=? AND provider='google' LIMIT 1",
            [$aid]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$linked || !hash_equals((string)$linked['provider_subject'], $sub)) {
            bc_admin_log_event($pdo, $aid, 'reauth_failed', 'google', 'failure', 'Google re-authentication used a different Google account.');
            throw new DomainException('Re-authentication failed: please verify with the exact Google account linked to your administrator profile.');
        }

        $scope = (string)($verified['reauth_scope'] ?: 'profile_sensitive');
        bc_admin_issue_reauth($aid, $scope, 'google');
        bc_admin_log_event($pdo, $aid, 'reauth_success', 'google', 'success', "Fresh Google re-authentication granted for: {$scope}");

        $_SESSION['sec_flash_ok'] = 'Identity verified via Google for 5 minutes. You may now complete your sensitive change.';
        $dest = bc_safe_redirect_path($verified['return_to'], 'security.php');
        header('Location: ' . $dest);
        exit();
    }

    throw new DomainException('Unsupported OAuth flow.');
} catch (Throwable $e) {
    $msg = $e instanceof DomainException ? $e->getMessage() : 'Google authentication failed. Please try again.';
    if (is_admin()) {
        $_SESSION['sec_flash_err'] = $msg;
        header('Location: security.php?section=google');
        exit();
    }
    $_SESSION['admin_login_error'] = $msg;
    header('Location: login.php');
    exit();
}

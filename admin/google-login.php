<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/google_oidc.php';
header('Cache-Control: no-store');

$mode = (string)($_GET['mode'] ?? 'login');
if (!in_array($mode, ['login', 'link', 'reauth'], true)) {
    $mode = 'login';
}

try {
    if ($mode === 'login') {
        if (is_admin()) {
            header('Location: index.php');
            exit();
        }
        $authUrl = bc_google_begin_auth('login', null, '', 'index.php');
        header('Location: ' . $authUrl);
        exit();
    }

    require_admin();
    $aid = (int)$_SESSION['admin_id'];

    if ($mode === 'link') {
        if (!bc_admin_has_reauth($aid, 'google_identity')) {
            $_SESSION['sec_flash_err'] = 'Please complete secure re-authentication before linking or changing your Google account.';
            header('Location: security.php?section=google&reauth=google_identity');
            exit();
        }
        $authUrl = bc_google_begin_auth('link', $aid, 'google_identity', 'security.php?section=google');
        header('Location: ' . $authUrl);
        exit();
    }

    // mode === 'reauth'
    $linked = bcq("SELECT id FROM bc_admin_identities WHERE admin_id=? AND provider='google' LIMIT 1", [$aid])->fetchColumn();
    if (!$linked) {
        $_SESSION['sec_flash_err'] = 'No Google account is linked to this administrator yet.';
        header('Location: security.php?section=google');
        exit();
    }
    $scope = preg_replace('/[^a-z0-9_]/', '', (string)($_GET['scope'] ?? 'profile_sensitive')) ?: 'profile_sensitive';
    $returnTo = bc_safe_redirect_path((string)($_GET['return_to'] ?? 'security.php'), 'security.php');
    $authUrl = bc_google_begin_auth('reauth', $aid, $scope, $returnTo);
    header('Location: ' . $authUrl);
    exit();
} catch (Throwable $e) {
    if ($mode === 'login') {
        $_SESSION['admin_login_error'] = $e instanceof DomainException ? $e->getMessage() : 'Unable to start Google sign-in.';
        header('Location: login.php');
        exit();
    }
    $_SESSION['sec_flash_err'] = $e instanceof DomainException ? $e->getMessage() : 'Unable to start Google verification.';
    header('Location: security.php?section=google');
    exit();
}

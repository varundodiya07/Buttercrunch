<?php
/**
 * ButterCrunch Administrator Authentication, Session Registry, Trusted Devices & Security Center Engine
 */

if (!function_exists('bc_admin_cookie_opts')) {
    function bc_admin_cookie_opts(int $expires = 0): array {
        $adminPath = defined('BC_ADMIN_COOKIE_PATH') ? BC_ADMIN_COOKIE_PATH : '/admin/';
        return [
            'expires' => $expires,
            'path' => $adminPath,
            'httponly' => true,
            'secure' => bc_is_https_request(),
            'samesite' => 'Lax',
        ];
    }
}

if (!function_exists('bc_admin_has_password')) {
    function bc_admin_has_password(array $admin): bool {
        $hash = (string)($admin['password'] ?? '');
        if ($hash === '' || str_starts_with($hash, '!')) return false;
        $info = password_get_info($hash);
        return ($info['algo'] ?? null) !== null;
    }
}

if (!function_exists('bc_admin_role')) {
    function bc_admin_role(PDO $pdo, int $adminId): string {
        try {
            $role = bcq("SELECT role FROM bc_admin_access WHERE admin_id=? LIMIT 1", [$adminId])->fetchColumn();
            return $role ? (string)$role : 'Staff';
        } catch (Throwable $e) {
            return 'Staff';
        }
    }
}

if (!function_exists('bc_admin_audit')) {
    function bc_admin_audit(PDO $pdo, int $adminId, string $action, string $reason, string $changes = ''): void {
        try {
            $role = bc_admin_role($pdo, $adminId);
            $ref = 'SEC-' . strtoupper(substr(bin2hex(random_bytes(10)), 0, 20));
            bcq(
                "INSERT INTO bc_audit (admin_id, role, user_id, action, reason, changes, reference, created_at) VALUES (?, ?, NULL, ?, ?, ?, ?, UTC_TIMESTAMP())",
                [$adminId, substr($role, 0, 40), substr($action, 0, 50), substr($reason, 0, 500), substr($changes, 0, 1000), $ref]
            );
        } catch (Throwable $e) {}
    }
}

if (!function_exists('bc_admin_log_event')) {
    function bc_admin_log_event(PDO $pdo, ?int $adminId, string $eventType, ?string $authMethod, string $status, string $details): void {
        try {
            $ua = bc_parse_user_agent($_SERVER['HTTP_USER_AGENT'] ?? '');
            $devLabel = substr($ua['browser'] . ' · ' . $ua['os'] . ' (' . $ua['device_type'] . ')', 0, 120);
            $ipMasked = bc_mask_ip(bc_client_ip());
            bcq(
                "INSERT INTO bc_admin_security_events (admin_id, event_type, auth_method, status, ip_masked, device_label, details, created_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())",
                [$adminId, substr($eventType, 0, 50), $authMethod ? substr($authMethod, 0, 32) : null, $status, $ipMasked, $devLabel, substr($details, 0, 500)]
            );
        } catch (Throwable $e) {}
    }
}

if (!function_exists('bc_admin_notify_security')) {
    function bc_admin_notify_security(PDO $pdo, array $admin, string $prefColumn, string $subject, string $body): bool {
        if (empty($admin[$prefColumn]) || empty($admin['email'])) {
            return false;
        }
        $mailCfg = bc_mail_config();
        if (!$mailCfg['configured']) {
            return false;
        }
        $res = bc_send_mail((string)$admin['email'], '[ButterCrunch Security] ' . $subject, $body);
        return !empty($res['sent']);
    }
}

if (!function_exists('bc_admin_match_trusted_device')) {
    function bc_admin_match_trusted_device(PDO $pdo, int $adminId): ?array {
        $raw = $_COOKIE['BC_ADMIN_TRUST'] ?? '';
        if (!is_string($raw) || !preg_match('/^[a-f0-9]{64}$/', $raw)) {
            return null;
        }
        try {
            $hash = hash('sha256', $raw);
            $row = bcq(
                "SELECT * FROM bc_admin_trusted_devices WHERE admin_id=? AND device_token_hash=? AND revoked_at IS NULL LIMIT 1",
                [$adminId, $hash]
            )->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                bcq(
                    "UPDATE bc_admin_trusted_devices SET last_seen_at=UTC_TIMESTAMP(), ip_masked=? WHERE id=?",
                    [bc_mask_ip(bc_client_ip()), (int)$row['id']]
                );
                return $row;
            }
        } catch (Throwable $e) {}
        return null;
    }
}

if (!function_exists('bc_admin_register_trusted_device')) {
    function bc_admin_register_trusted_device(PDO $pdo, int $adminId, string $nickname = ''): int {
        $ua = bc_parse_user_agent($_SERVER['HTTP_USER_AGENT'] ?? '');
        $nick = trim($nickname) !== '' ? substr(trim($nickname), 0, 80) : ($ua['browser'] . ' on ' . $ua['os']);
        $rawToken = bin2hex(random_bytes(32)); // 64 hex chars
        $hash = hash('sha256', $rawToken);
        $ipMasked = bc_mask_ip(bc_client_ip());

        bcq(
            "INSERT INTO bc_admin_trusted_devices (admin_id, device_token_hash, nickname, device_type, browser, os, ip_masked, first_seen_at, last_seen_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())",
            [$adminId, $hash, $nick, $ua['device_type'], $ua['browser'], $ua['os'], $ipMasked]
        );
        $devId = (int)$pdo->lastInsertId();
        if (!headers_sent()) {
            setcookie('BC_ADMIN_TRUST', $rawToken, bc_admin_cookie_opts(time() + 86400 * 90));
        }
        $_COOKIE['BC_ADMIN_TRUST'] = $rawToken;
        bc_admin_log_event($pdo, $adminId, 'device_trusted', 'session', 'info', "Registered trusted device: {$nick}");
        return $devId;
    }
}

if (!function_exists('bc_admin_rate_limited')) {
    function bc_admin_rate_limited(string $email): bool {
        $ipKey = hash('sha256', strtolower(trim($email)) . '|' . bc_client_ip());
        $fails = (int)bcq(
            "SELECT COUNT(*) FROM bc_login_events WHERE actor='admin' AND identity_key=? AND success=0 AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
            [$ipKey]
        )->fetchColumn();
        return $fails >= 5;
    }
}

if (!function_exists('bc_admin_complete_login')) {
    function bc_admin_complete_login(PDO $pdo, array $admin, string $method, bool $trustDevice = false): void {
        $aid = (int)$admin['id'];
        if (($admin['status'] ?? 'active') !== 'active') {
            throw new DomainException('This administrator account is currently disabled.');
        }

        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        $sidToken = bin2hex(random_bytes(32));
        $sidHash = hash('sha256', $sidToken);
        $uaRaw = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
        $ua = bc_parse_user_agent($uaRaw);
        $ipMasked = bc_mask_ip(bc_client_ip());
        $loc = bc_reliable_location();

        $trusted = bc_admin_match_trusted_device($pdo, $aid);
        $deviceId = $trusted ? (int)$trusted['id'] : null;
        if (!$trusted && $trustDevice) {
            $deviceId = bc_admin_register_trusted_device($pdo, $aid);
        }

        bcq(
            "INSERT INTO bc_admin_sessions (admin_id, session_token_hash, auth_method, device_id, device_type, browser, os, ip_masked, location_label, user_agent, logged_in_at, last_activity)
             VALUES (?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())",
            [$aid, $sidHash, $method, $deviceId, $ua['device_type'], $ua['browser'], $ua['os'], $ipMasked, $loc, $uaRaw]
        );

        $_SESSION['bc_admin_auth'] = [
            'admin_id' => $aid,
            'sid_token' => $sidToken,
            'auth_method' => $method,
            'login_at' => time(),
        ];
        $_SESSION['bc_admin_ping'] = time();
        $_SESSION['admin_id'] = $aid;
        $_SESSION['admin_name'] = trim((string)($admin['display_name'] ?: $admin['name']));
        $_SESSION['admin_email'] = $admin['email'];
        unset($_SESSION['bc_admin_reauth'], $_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_email'], $_SESSION['cart']);

        $ipKey = hash('sha256', strtolower((string)$admin['email']) . '|' . bc_client_ip());
        bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('admin', ?, ?, 1)", [$ipKey, $aid]);
        $evtType = $method === 'google' ? 'google_login_success' : 'login_success';
        bc_admin_log_event($pdo, $aid, $evtType, $method, 'success', 'Signed in via ' . ($method === 'google' ? 'Google OAuth' : 'Email & Password'));

        if (!$trusted) {
            bc_admin_notify_security(
                $pdo,
                $admin,
                'notify_new_device',
                'New administrator sign-in detected',
                "A new administrator sign-in occurred for {$admin['email']} via {$method} using {$ua['browser']} on {$ua['os']} (IP {$ipMasked}). If this was not you, revoke sessions in Admin Security Center immediately."
            );
        }
    }
}

if (!function_exists('bc_admin_attempt_password_login')) {
    function bc_admin_attempt_password_login(PDO $pdo, string $email, string $password, bool $trustDevice = false): array {
        $emailNorm = strtolower(trim($email));
        $ipKey = hash('sha256', $emailNorm . '|' . bc_client_ip());

        if ($emailNorm === '' || $password === '') {
            return ['ok' => false, 'error' => 'Please enter both your admin email address and password.'];
        }
        if (bc_admin_rate_limited($emailNorm)) {
            return ['ok' => false, 'error' => 'Too many failed attempts. Wait 15 minutes or use password recovery.'];
        }

        $admin = bcq("SELECT * FROM admins WHERE LOWER(email)=? LIMIT 1", [$emailNorm])->fetch(PDO::FETCH_ASSOC);
        if (!$admin || !bc_admin_has_password($admin) || !password_verify($password, (string)$admin['password'])) {
            bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('admin', ?, ?, 0)", [$ipKey, $admin ? (int)$admin['id'] : null]);
            bc_admin_log_event($pdo, $admin ? (int)$admin['id'] : null, 'login_failed', 'password', 'failure', 'Invalid email/password sign-in attempt for ' . substr($emailNorm, 0, 100));

            if ($admin) {
                $recentFails = (int)bcq("SELECT COUNT(*) FROM bc_login_events WHERE actor='admin' AND user_id=? AND success=0 AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [(int)$admin['id']])->fetchColumn();
                if ($recentFails === 4) {
                    bc_admin_notify_security(
                        $pdo,
                        $admin,
                        'notify_failed_logins',
                        'Multiple failed admin login attempts',
                        "We detected multiple failed password sign-in attempts against {$admin['email']} from IP " . bc_mask_ip(bc_client_ip()) . "."
                    );
                }
            }
            return ['ok' => false, 'error' => 'Invalid email address or password.'];
        }

        if (($admin['status'] ?? 'active') !== 'active') {
            bc_admin_log_event($pdo, (int)$admin['id'], 'login_failed', 'password', 'failure', 'Sign-in blocked because admin account is disabled.');
            return ['ok' => false, 'error' => 'This administrator account is currently disabled.'];
        }

        if (bc_password_needs_rehash((string)$admin['password'])) {
            try {
                bcq("UPDATE admins SET password=? WHERE id=?", [bc_password_hash($password), (int)$admin['id']]);
            } catch (Throwable $e) {}
        }

        bc_admin_complete_login($pdo, $admin, 'password', $trustDevice);
        return ['ok' => true, 'admin_id' => (int)$admin['id']];
    }
}

if (!function_exists('bc_admin_clear_session_state')) {
    function bc_admin_clear_session_state(): void {
        unset(
            $_SESSION['bc_admin_auth'],
            $_SESSION['bc_admin_reauth'],
            $_SESSION['bc_admin_oauth'],
            $_SESSION['bc_admin_ping'],
            $_SESSION['admin_id'],
            $_SESSION['admin_name'],
            $_SESSION['admin_email']
        );
    }
}

if (!function_exists('bc_admin_validate_session')) {
    function bc_admin_validate_session(PDO $pdo): bool {
        if (!defined('BC_ADMIN_CONTEXT') || !BC_ADMIN_CONTEXT) return false;
        $auth = $_SESSION['bc_admin_auth'] ?? null;
        if (!is_array($auth) || empty($auth['admin_id']) || empty($auth['sid_token'])) {
            bc_admin_clear_session_state();
            return false;
        }

        $aid = (int)$auth['admin_id'];
        $sidHash = hash('sha256', (string)$auth['sid_token']);

        try {
            $row = bcq(
                "SELECT s.id, s.last_activity, a.name, a.display_name, a.email, a.status, a.session_timeout_minutes
                 FROM bc_admin_sessions s
                 JOIN admins a ON a.id = s.admin_id
                 WHERE s.admin_id=? AND s.session_token_hash=? AND s.revoked_at IS NULL LIMIT 1",
                [$aid, $sidHash]
            )->fetch(PDO::FETCH_ASSOC);

            if (!$row || ($row['status'] ?? 'active') !== 'active') {
                bc_admin_clear_session_state();
                return false;
            }

            $timeoutMin = max(15, min(1440, (int)($row['session_timeout_minutes'] ?: 480)));
            $lastUnix = strtotime((string)$row['last_activity'] . ' UTC') ?: time();
            if ((time() - $lastUnix) > ($timeoutMin * 60)) {
                bcq("UPDATE bc_admin_sessions SET revoked_at=UTC_TIMESTAMP(), revoked_reason='Idle timeout' WHERE id=?", [(int)$row['id']]);
                bc_admin_clear_session_state();
                return false;
            }

            $_SESSION['admin_id'] = $aid;
            $_SESSION['admin_name'] = trim((string)($row['display_name'] ?: $row['name']));
            $_SESSION['admin_email'] = $row['email'];

            if ((int)($_SESSION['bc_admin_ping'] ?? 0) < time() - 60) {
                bcq("UPDATE bc_admin_sessions SET last_activity=UTC_TIMESTAMP() WHERE id=?", [(int)$row['id']]);
                bc_admin_match_trusted_device($pdo, $aid);
                $_SESSION['bc_admin_ping'] = time();
            }
            return true;
        } catch (Throwable $e) {
            bc_admin_clear_session_state();
            return false;
        }
    }
}

if (!function_exists('bc_admin_issue_reauth')) {
    function bc_admin_issue_reauth(int $adminId, string $scope, string $method): void {
        $sidToken = (string)($_SESSION['bc_admin_auth']['sid_token'] ?? '');
        if ($sidToken === '') return;
        $_SESSION['bc_admin_reauth'] = [
            'admin_id' => $adminId,
            'sid_hash' => hash('sha256', $sidToken),
            'scope' => $scope,
            'method' => $method,
            'verified_at' => time(),
            'expires_at' => time() + 300, // 5 minutes
        ];
    }
}

if (!function_exists('bc_admin_has_reauth')) {
    function bc_admin_has_reauth(int $adminId, string $scope): bool {
        $r = $_SESSION['bc_admin_reauth'] ?? null;
        $sidToken = (string)($_SESSION['bc_admin_auth']['sid_token'] ?? '');
        if (!is_array($r) || $sidToken === '') return false;
        if ((int)($r['admin_id'] ?? 0) !== $adminId) return false;
        if (!hash_equals((string)($r['sid_hash'] ?? ''), hash('sha256', $sidToken))) return false;
        if ((string)($r['scope'] ?? '') !== $scope) return false;
        if (time() > (int)($r['expires_at'] ?? 0)) {
            unset($_SESSION['bc_admin_reauth']);
            return false;
        }
        return true;
    }
}

if (!function_exists('bc_admin_reauth_remaining')) {
    function bc_admin_reauth_remaining(int $adminId, string $scope): int {
        if (!bc_admin_has_reauth($adminId, $scope)) return 0;
        return max(0, (int)$_SESSION['bc_admin_reauth']['expires_at'] - time());
    }
}

if (!function_exists('bc_admin_clear_reauth')) {
    function bc_admin_clear_reauth(): void {
        unset($_SESSION['bc_admin_reauth']);
    }
}

if (!function_exists('bc_admin_verify_reauth_password')) {
    function bc_admin_verify_reauth_password(PDO $pdo, int $adminId, string $password, string $scope): array {
        $recentFails = (int)bcq(
            "SELECT COUNT(*) FROM bc_admin_security_events WHERE admin_id=? AND event_type='reauth_failed' AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)",
            [$adminId]
        )->fetchColumn();
        if ($recentFails >= 5) {
            return ['ok' => false, 'error' => 'Too many failed verification attempts. Wait 15 minutes or verify with linked Google.'];
        }

        $admin = bcq("SELECT id, password FROM admins WHERE id=? AND status='active' LIMIT 1", [$adminId])->fetch(PDO::FETCH_ASSOC);
        if (!$admin || !bc_admin_has_password($admin)) {
            return ['ok' => false, 'error' => 'No password is configured for this account. Re-authenticate with Google instead.'];
        }
        if ($password === '' || !password_verify($password, (string)$admin['password'])) {
            bc_admin_log_event($pdo, $adminId, 'reauth_failed', 'password', 'failure', "Failed password re-authentication for operation: {$scope}");
            return ['ok' => false, 'error' => 'Current password verification failed.'];
        }

        bc_admin_issue_reauth($adminId, $scope, 'password');
        bc_admin_log_event($pdo, $adminId, 'reauth_success', 'password', 'success', "Re-authenticated via password for operation: {$scope}");
        return ['ok' => true, 'error' => ''];
    }
}

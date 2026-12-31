<?php
/**
 * ButterCrunch Customer Authentication Engine
 * Strictly Email + Password ONLY (no OTP, mobile-number auth, or social login).
 */

if (!function_exists('bc_customer_cookie_opts')) {
    function bc_customer_cookie_opts(int $expires = 0): array {
        $basePath = defined('BC_BASE_COOKIE_PATH') ? BC_BASE_COOKIE_PATH : '/';
        return [
            'expires' => $expires,
            'path' => $basePath,
            'httponly' => true,
            'secure' => bc_is_https_request(),
            'samesite' => 'Lax',
        ];
    }
}

if (!function_exists('bc_customer_issue_remember_token')) {
    function bc_customer_issue_remember_token(PDO $pdo, int $userId): void {
        try {
            $selector = bin2hex(random_bytes(12)); // 24 hex chars
            $validator = bin2hex(random_bytes(24)); // 48 hex chars
            $hash = hash('sha256', $validator);
            $expiresAt = gmdate('Y-m-d H:i:s', time() + 86400 * 30);
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);

            // Keep at most 5 active remembered devices per customer
            $oldIds = bcq("SELECT id FROM bc_customer_remember_tokens WHERE user_id=? ORDER BY id DESC LIMIT 20 OFFSET 4", [$userId])->fetchAll(PDO::FETCH_COLUMN);
            if ($oldIds) {
                $ph = implode(',', array_fill(0, count($oldIds), '?'));
                bcq("DELETE FROM bc_customer_remember_tokens WHERE id IN ($ph)", array_map('intval', $oldIds));
            }

            bcq(
                "INSERT INTO bc_customer_remember_tokens (user_id, selector, validator_hash, user_agent, expires_at, last_used_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())",
                [$userId, $selector, $hash, $ua, $expiresAt]
            );
            setcookie('BC_REMEMBER', $selector . ':' . $validator, bc_customer_cookie_opts(time() + 86400 * 30));
        } catch (Throwable $e) {}
    }
}

if (!function_exists('bc_customer_clear_remember_cookie')) {
    function bc_customer_clear_remember_cookie(?PDO $pdo = null, int $userId = 0, ?string $selector = null): void {
        try {
            if ($pdo && $selector !== null && preg_match('/^[a-f0-9]{24}$/', $selector)) {
                bcq("DELETE FROM bc_customer_remember_tokens WHERE selector=?", [$selector]);
            }
            if ($pdo && $userId > 0) {
                bcq("DELETE FROM bc_customer_remember_tokens WHERE user_id=?", [$userId]);
            }
        } catch (Throwable $e) {}
        if (!headers_sent()) {
            setcookie('BC_REMEMBER', '', bc_customer_cookie_opts(time() - 42000));
        }
        unset($_COOKIE['BC_REMEMBER']);
    }
}

if (!function_exists('bc_customer_attempt_login')) {
    function bc_customer_attempt_login(PDO $pdo, string $email, string $password, bool $rememberMe = false): array {
        $email = strtolower(trim($email));
        $ipKey = hash('sha256', $email . '|' . bc_client_ip());

        if ($email === '' || $password === '') {
            return ['ok' => false, 'error' => 'Please enter both your email address and password.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Please enter a valid email address.'];
        }

        $fails = (int)bcq(
            "SELECT COUNT(*) FROM bc_login_events WHERE actor='customer' AND identity_key=? AND success=0 AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
            [$ipKey]
        )->fetchColumn();
        if ($fails >= 5) {
            return ['ok' => false, 'error' => 'Too many failed sign-in attempts. Please wait 15 minutes or reset your password.'];
        }

        $user = bcq("SELECT * FROM users WHERE LOWER(email)=? LIMIT 1", [$email])->fetch(PDO::FETCH_ASSOC);
        if ($user && password_verify($password, (string)$user['password']) && bcLogin((int)$user['id'])) {
            $uid = (int)$user['id'];
            if (bc_password_needs_rehash((string)$user['password'])) {
                try {
                    bcq("UPDATE users SET password=? WHERE id=?", [bc_password_hash($password), $uid]);
                } catch (Throwable $e) {}
            }

            if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                session_regenerate_id(true);
            }
            bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('customer', ?, ?, 1)", [$ipKey, $uid]);

            $_SESSION['user_id'] = $uid;
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['bc_customer_auth'] = ['user_id' => $uid, 'login_at' => time()];

            // Clean any invalid cross-namespace keys
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'], $_SESSION['bc_admin_auth']);

            bc_cart_merge_on_login($uid);
            $_SESSION['bc_cart_synced'] = true;
            bc_record_session($uid);

            if ($rememberMe) {
                bc_customer_issue_remember_token($pdo, $uid);
            } else {
                bc_customer_clear_remember_cookie(null);
            }

            return ['ok' => true, 'user_id' => $uid];
        }

        bcq("INSERT INTO bc_login_events (actor, identity_key, user_id, success) VALUES ('customer', ?, ?, 0)", [$ipKey, $user ? (int)$user['id'] : null]);
        if ($user) {
            $person = bcq('SELECT * FROM bc_people WHERE user_id=?', [(int)$user['id']])->fetch(PDO::FETCH_ASSOC);
            if ($person && !bcAllowed($person)) {
                return ['ok' => false, 'error' => 'This account is currently suspended or deactivated. Contact bakery support.'];
            }
        }
        return ['ok' => false, 'error' => 'Invalid email address or password.'];
    }
}

if (!function_exists('bc_customer_resume_remembered')) {
    function bc_customer_resume_remembered(PDO $pdo): void {
        if (defined('BC_ADMIN_CONTEXT') && BC_ADMIN_CONTEXT) return;
        if (is_logged_in() || empty($_COOKIE['BC_REMEMBER']) || !is_string($_COOKIE['BC_REMEMBER'])) return;

        $parts = explode(':', $_COOKIE['BC_REMEMBER'], 2);
        if (count($parts) !== 2 || !preg_match('/^[a-f0-9]{24}$/', $parts[0]) || !preg_match('/^[a-f0-9]{48}$/', $parts[1])) {
            bc_customer_clear_remember_cookie(null);
            return;
        }
        [$selector, $validator] = $parts;

        try {
            $row = bcq(
                "SELECT t.*, u.id AS uid, u.name, u.email FROM bc_customer_remember_tokens t
                 JOIN users u ON u.id = t.user_id
                 WHERE t.selector=? AND t.expires_at > UTC_TIMESTAMP() LIMIT 1",
                [$selector]
            )->fetch(PDO::FETCH_ASSOC);

            if (!$row || !hash_equals((string)$row['validator_hash'], hash('sha256', $validator))) {
                bc_customer_clear_remember_cookie($pdo, 0, $selector);
                return;
            }

            $uid = (int)$row['uid'];
            if (!bcLogin($uid)) {
                bc_customer_clear_remember_cookie($pdo, $uid, $selector);
                return;
            }

            // Rotate single-use validator cleanly on auto-login
            $newValidator = bin2hex(random_bytes(24));
            bcq(
                "UPDATE bc_customer_remember_tokens SET validator_hash=?, last_used_at=UTC_TIMESTAMP() WHERE id=?",
                [hash('sha256', $newValidator), (int)$row['id']]
            );
            if (!headers_sent()) {
                setcookie('BC_REMEMBER', $selector . ':' . $newValidator, bc_customer_cookie_opts(strtotime($row['expires_at'] . ' UTC') ?: (time() + 86400 * 30)));
            }

            $_SESSION['user_id'] = $uid;
            $_SESSION['user_name'] = $row['name'];
            $_SESSION['user_email'] = $row['email'];
            $_SESSION['bc_customer_auth'] = ['user_id' => $uid, 'login_at' => time(), 'remembered' => true];
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email'], $_SESSION['bc_admin_auth']);
        } catch (Throwable $e) {
            bc_customer_clear_remember_cookie(null);
        }
    }
}

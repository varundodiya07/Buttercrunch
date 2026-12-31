<?php
/**
 * ButterCrunch Shared Auth Utilities, Password Policies & Context Helpers
 */

if (!function_exists('bc_password_hash')) {
    function bc_password_hash(string $password): string {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algo);
    }
}

if (!function_exists('bc_password_needs_rehash')) {
    function bc_password_needs_rehash(string $hash): bool {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_needs_rehash($hash, $algo);
    }
}

if (!function_exists('bc_validate_password_policy')) {
    function bc_validate_password_policy(string $password, int $minLen = 8): string {
        if (strlen($password) < $minLen) {
            return "Password must be at least {$minLen} characters long.";
        }
        if (strlen($password) > 72) {
            return 'Password cannot exceed 72 bytes.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9!@#$%^&*()_\-+=\[\]{};:,.?\/\\\\|~`]/', $password)) {
            return 'Password must include letters and at least one number or symbol.';
        }
        return '';
    }
}

if (!function_exists('bc_safe_redirect_path')) {
    function bc_safe_redirect_path(?string $target, string $fallback = 'index.php'): string {
        $target = trim((string)$target);
        if ($target === '' || preg_match('#^(?:https?:)?//#i', $target) || str_contains($target, "\r") || str_contains($target, "\n") || str_starts_with($target, 'javascript:') || str_starts_with($target, 'data:')) {
            return $fallback;
        }
        return $target;
    }
}

if (!function_exists('bc_client_ip')) {
    function bc_client_ip(): string {
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        return substr($ip, 0, 64);
    }
}

if (!function_exists('bc_mask_ip')) {
    function bc_mask_ip(?string $ip): string {
        $ip = trim((string)$ip);
        if ($ip === '') return 'Unavailable';
        if ($ip === '::1' || $ip === '127.0.0.1') return $ip;
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[3] = 'xxx';
            return implode('.', $parts);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $chunks = explode(':', $ip);
            $keep = array_slice($chunks, 0, 3);
            return implode(':', $keep) . ':xxxx::';
        }
        return 'Masked';
    }
}

if (!function_exists('bc_parse_user_agent')) {
    function bc_parse_user_agent(?string $ua): array {
        $ua = (string)$ua;
        $deviceType = 'Desktop';
        if (preg_match('/ipad|tablet|playbook|silk/i', $ua)) {
            $deviceType = 'Tablet';
        } elseif (preg_match('/mobile|iphone|android|ipod|blackberry|opera mini|iemobile/i', $ua)) {
            $deviceType = 'Mobile';
        }

        $os = 'Unknown OS';
        if (preg_match('/Windows NT 10/i', $ua)) $os = 'Windows 10/11';
        elseif (preg_match('/Windows/i', $ua)) $os = 'Windows';
        elseif (preg_match('/iPhone|iPad|iPod/i', $ua)) $os = 'iOS';
        elseif (preg_match('/Mac OS X/i', $ua)) $os = 'macOS';
        elseif (preg_match('/Android/i', $ua)) $os = 'Android';
        elseif (preg_match('/Linux/i', $ua)) $os = 'Linux';

        $browser = 'Browser';
        if (preg_match('/Edg\//i', $ua)) $browser = 'Microsoft Edge';
        elseif (preg_match('/OPR\/|Opera/i', $ua)) $browser = 'Opera';
        elseif (preg_match('/Chrome\//i', $ua) && !preg_match('/Chromium/i', $ua)) $browser = 'Chrome';
        elseif (preg_match('/Safari\//i', $ua) && !preg_match('/Chrome\//i', $ua)) $browser = 'Safari';
        elseif (preg_match('/Firefox\//i', $ua)) $browser = 'Firefox';

        return ['device_type' => $deviceType, 'os' => $os, 'browser' => $browser];
    }
}

if (!function_exists('bc_reliable_location')) {
    function bc_reliable_location(): ?string {
        $city = trim((string)($_SERVER['HTTP_X_VERCEL_IP_CITY'] ?? ''));
        $region = trim((string)($_SERVER['HTTP_X_VERCEL_IP_COUNTRY_REGION'] ?? ''));
        $country = trim((string)($_SERVER['HTTP_X_VERCEL_IP_COUNTRY'] ?? ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
        $city = $city !== '' ? rawurldecode($city) : '';
        $parts = array_values(array_filter([$city, $region, $country], fn($v) => $v !== '' && $v !== 'XX'));
        if ($parts) {
            return substr(implode(', ', $parts), 0, 120);
        }
        $ip = bc_client_ip();
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return 'Local Host';
        }
        return null;
    }
}

if (!function_exists('bc_is_https_request')) {
    function bc_is_https_request(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') return true;
        if (defined('BASE_URL') && str_starts_with(strtolower(BASE_URL), 'https://')) return true;
        return false;
    }
}

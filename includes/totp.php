<?php
/**
 * ButterCrunch RFC 6238 TOTP (Google Authenticator) Helper
 * Zero external dependencies — pure PHP HMAC-SHA1 + Base32.
 */

if (!function_exists('bc_base32_encode')) {
    function bc_base32_encode(string $data): string {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        for ($i = 0, $len = strlen($data); $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= $alphabet[bindec($chunk)];
        }
        return $out;
    }
}

if (!function_exists('bc_base32_decode')) {
    function bc_base32_decode(string $b32): string {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32));
        $bits = '';
        for ($i = 0, $len = strlen($b32); $i < $len; $i++) {
            $pos = strpos($alphabet, $b32[$i]);
            if ($pos === false) continue;
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}

if (!function_exists('bc_totp_generate_secret')) {
    function bc_totp_generate_secret(int $bytes = 20): string {
        return bc_base32_encode(random_bytes($bytes));
    }
}

if (!function_exists('bc_totp_code_at')) {
    function bc_totp_code_at(string $secret, int $timeSlice): string {
        $key = bc_base32_decode($secret);
        if ($key === '') return '';
        $time = pack('N*', 0) . pack('N*', $timeSlice);
        $hm = hash_hmac('sha1', $time, $key, true);
        $offset = ord(substr($hm, -1)) & 0x0F;
        $hashPart = substr($hm, $offset, 4);
        $value = unpack('N', $hashPart)[1] & 0x7FFFFFFF;
        return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('bc_totp_verify')) {
    function bc_totp_verify(string $secret, string $code, int $window = 1): bool {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $slice = (int)floor(time() / 30);
        for ($i = -$window; $i <= $window; $i++) {
            $calc = bc_totp_code_at($secret, $slice + $i);
            if ($calc !== '' && hash_equals($calc, $code)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('bc_totp_uri')) {
    function bc_totp_uri(string $accountEmail, string $secret, string $issuer = 'ButterCrunch'): string {
        $label = rawurlencode($issuer . ':' . $accountEmail);
        return 'otpauth://totp/' . $label . '?secret=' . rawurlencode($secret) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }
}

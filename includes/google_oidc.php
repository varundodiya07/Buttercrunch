<?php
/**
 * ButterCrunch Google OAuth 2.0 / OpenID Connect Server Client (Admin Only)
 * Enforces state, nonce, PKCE S256, server-side code exchange & authoritative token validation.
 */

if (!function_exists('bc_base64url_encode')) {
    function bc_base64url_encode(string $bin): string {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}

if (!function_exists('bc_google_config')) {
    function bc_google_config(): array {
        $clientId = trim((string)(getenv('GOOGLE_CLIENT_ID') ?: ''));
        $clientSecret = trim((string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''));
        $redirectUri = trim((string)(getenv('GOOGLE_REDIRECT_URI') ?: ''));
        if ($redirectUri === '' && defined('BASE_URL')) {
            $redirectUri = rtrim(BASE_URL, '/') . '/admin/google-callback.php';
        }

        $issues = [];
        if ($clientId === '') $issues[] = 'GOOGLE_CLIENT_ID is not configured.';
        if ($clientSecret === '') $issues[] = 'GOOGLE_CLIENT_SECRET is not configured.';
        if ($redirectUri === '') {
            $issues[] = 'GOOGLE_REDIRECT_URI / APP_URL is not configured.';
        } else {
            $scheme = strtolower((string)parse_url($redirectUri, PHP_URL_SCHEME));
            $host = strtolower((string)parse_url($redirectUri, PHP_URL_HOST));
            if ($scheme !== 'https' && !in_array($host, ['localhost', '127.0.0.1'], true)) {
                $issues[] = 'Production GOOGLE_REDIRECT_URI must use HTTPS.';
            }
        }
        if (!extension_loaded('curl')) {
            $issues[] = 'PHP cURL extension is required for server-side OAuth token exchange.';
        }

        return [
            'configured' => empty($issues),
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'issues' => $issues,
        ];
    }
}

if (!function_exists('bc_google_http')) {
    function bc_google_http(string $url, ?array $postFields = null): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if ($postFields !== null) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields, '', '&', PHP_QUERY_RFC3986);
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Unable to reach Google authentication servers: ' . $err);
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid response received from Google authentication servers.');
        }
        return ['http_code' => $status, 'data' => $decoded];
    }
}

if (!function_exists('bc_google_begin_auth')) {
    function bc_google_begin_auth(string $mode, ?int $adminId = null, string $scope = '', string $returnTo = 'index.php'): string {
        if (!in_array($mode, ['login', 'link', 'reauth'], true)) {
            throw new DomainException('Invalid Google OAuth mode.');
        }
        $cfg = bc_google_config();
        if (!$cfg['configured']) {
            throw new DomainException(implode(' ', $cfg['issues']));
        }
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = bc_base64url_encode(random_bytes(48));
        $challenge = bc_base64url_encode(hash('sha256', $verifier, true));

        $_SESSION['bc_admin_oauth'] = [
            'mode' => $mode,
            'state' => $state,
            'nonce' => $nonce,
            'code_verifier' => $verifier,
            'admin_id' => $adminId,
            'reauth_scope' => $scope,
            'return_to' => bc_safe_redirect_path($returnTo, 'index.php'),
            'created_at' => time(),
            'expires_at' => time() + 600,
        ];

        $params = [
            'client_id' => $cfg['client_id'],
            'redirect_uri' => $cfg['redirect_uri'],
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'access_type' => 'online',
            'include_granted_scopes' => 'false',
            'prompt' => $mode === 'reauth' ? 'login' : 'select_account',
        ];
        if ($mode === 'reauth') {
            $params['max_age'] = '0';
        }

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}

if (!function_exists('bc_google_verify_callback')) {
    function bc_google_verify_callback(array $query): array {
        $pending = $_SESSION['bc_admin_oauth'] ?? null;
        unset($_SESSION['bc_admin_oauth']); // Single-use state: prevent replay attacks

        if (!empty($query['error'])) {
            throw new DomainException('Google authentication was cancelled or declined.');
        }
        if (!is_array($pending) || time() > (int)($pending['expires_at'] ?? 0)) {
            throw new DomainException('Your Google sign-in session expired. Please try again.');
        }
        $state = (string)($query['state'] ?? '');
        $code  = (string)($query['code'] ?? '');
        if ($state === '' || $code === '' || !hash_equals((string)$pending['state'], $state)) {
            throw new DomainException('Invalid OAuth state verification. Please restart sign-in.');
        }

        $cfg = bc_google_config();
        if (!$cfg['configured']) {
            throw new DomainException('Google OAuth is not configured on this server.');
        }

        $tokResp = bc_google_http('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'redirect_uri' => $cfg['redirect_uri'],
            'code_verifier' => (string)$pending['code_verifier'],
            'grant_type' => 'authorization_code',
        ]);

        $tokData = $tokResp['data'];
        if ($tokResp['http_code'] !== 200 || empty($tokData['id_token'])) {
            throw new DomainException('Google authorization exchange failed. Please try again.');
        }

        // Verify ID Token signature, issuer, audience & expiry authoritatively via Google's tokeninfo endpoint
        $infoResp = bc_google_http('https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode((string)$tokData['id_token']));
        $claims = $infoResp['data'];
        // Clear raw tokens immediately so they are never persisted or exposed
        unset($tokData['access_token'], $tokData['refresh_token'], $tokData['id_token'], $tokResp);

        if ($infoResp['http_code'] !== 200 || empty($claims['sub'])) {
            throw new DomainException('Google ID token verification failed.');
        }

        $iss = (string)($claims['iss'] ?? '');
        $aud = (string)($claims['aud'] ?? '');
        $exp = (int)($claims['exp'] ?? 0);
        $nonce = (string)($claims['nonce'] ?? '');
        $email = strtolower(trim((string)($claims['email'] ?? '')));
        $emailVerified = $claims['email_verified'] ?? false;
        $isEmailVerified = ($emailVerified === true || $emailVerified === 'true' || $emailVerified === 1 || $emailVerified === '1');
        $sub = trim((string)($claims['sub'] ?? ''));

        if (!in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new DomainException('Untrusted OpenID token issuer rejected.');
        }
        if (!hash_equals($cfg['client_id'], $aud)) {
            throw new DomainException('Google token audience mismatch.');
        }
        if ($exp <= time() - 30) {
            throw new DomainException('Expired Google identity token.');
        }
        if ($nonce === '' || !hash_equals((string)$pending['nonce'], $nonce)) {
            throw new DomainException('OpenID nonce verification failed.');
        }
        if (!$isEmailVerified || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Your Google account email must be verified.');
        }
        if ($sub === '') {
            throw new DomainException('Google account subject identifier missing.');
        }

        return [
            'mode' => (string)$pending['mode'],
            'admin_id' => $pending['admin_id'],
            'reauth_scope' => (string)($pending['reauth_scope'] ?? ''),
            'return_to' => (string)($pending['return_to'] ?? 'index.php'),
            'sub' => $sub,
            'email' => $email,
            'email_verified' => true,
            'name' => trim((string)($claims['name'] ?? '')),
            'picture' => trim((string)($claims['picture'] ?? '')),
        ];
    }
}

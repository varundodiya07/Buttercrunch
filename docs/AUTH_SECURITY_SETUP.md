# ButterCrunch Authentication & Admin Security Center Setup Guide

## 1. Separated Authentication Model
- **Customer Portal (`BCSESSID`)**: Email address + Password only. No OTP, mobile-number auth, or Google/social login.
  - Persistent `BC_REMEMBER` cookies use rotating selector/validator SHA-256 hashed tokens in `bc_customer_remember_tokens`.
- **Administrator Console (`BCADMINSID`)**: Isolated cookie name and path (`/admin/` or `/buttercrunch/admin/`), isolated `$_SESSION['bc_admin_auth']` namespace, server-side active session registry (`bc_admin_sessions`), and two login methods:
  1. **Email & Password** (`Argon2id` / `PASSWORD_DEFAULT`, rate-limited, brute-force tracked)
  2. **Continue with Google** (Official OAuth 2.0 + OIDC Authorization Code Flow with `state`, `nonce`, and `S256` PKCE)

## 2. Database Migration (`v9`)
Automatic migration runs via `includes/migrate.php` (`BC_MIGRATED_VERSION = 9`) or manually from `database/migrations_v9_tidb.sql`:
- New tables:
  - `bc_customer_remember_tokens`
  - `bc_admin_identities` (`UNIQUE (provider, provider_subject)`, `UNIQUE (admin_id, provider)`)
  - `bc_admin_sessions` (stores SHA-256 token hashes + device/browser/OS/masked-IP/activity metadata)
  - `bc_admin_trusted_devices` (revocable `BC_ADMIN_TRUST` HttpOnly device tokens; never bypasses auth)
  - `bc_admin_security_events` (audit/filterable login & security events)
  - `bc_admin_email_changes` (single-use hashed email change verification requests)
  - `bc_admin_password_resets` (single-use hashed admin reset tokens)
- Non-destructive columns added:
  - `users`: `terms_accepted_at`, `privacy_accepted_at`, `email_verified`, `email_verified_at`
  - `admins`: `display_name`, `phone`, `job_title`, `timezone`, `email_verified`, `email_verified_at`, `password_changed_at`, `recovery_email`, `notify_new_device`, `notify_failed_logins`, `notify_security_changes`, `session_timeout_minutes`, `status`

## 3. Environment Variables (`.env.example`)
1. **Google Cloud Console OAuth 2.0 Client**:
   - Application type: Web application
   - Authorized redirect URI:
     - Production: `https://buttercrunch.vercel.app/admin/google-callback.php`
     - Local XAMPP: `http://localhost/buttercrunch/admin/google-callback.php`
   - Configure `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI`.
   - Note: Arbitrary Google accounts cannot log in or register as admins. An existing administrator must sign in first and connect their Google account inside **Security Center -> Google Authentication**.
2. **Real SMTP / Mail Configuration**:
   - Set `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION` (`tls` or `ssl`), `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM`, and `MAIL_FROM_NAME`.
   - Password reset emails, admin email change verification links, and security alerts are dispatched only when mail transport is actually configured.

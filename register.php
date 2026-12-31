<?php
require_once __DIR__ . '/config/config.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (is_logged_in()) {
    header('Location: account.php');
    exit();
}

$error = '';
$name = '';
$email = '';
$phone = '';
$refInput = trim((string)($_GET['ref'] ?? ($_POST['referral_code'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitize($_POST['name'] ?? '');
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = preg_replace('/\s+/', '', (string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $termsOk = !empty($_POST['agree_terms']);
    $privacyOk = !empty($_POST['agree_privacy']);

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please refresh the page and try again.';
    } elseif ($name === '' || mb_strlen($name) > 100) {
        $error = 'Please enter your full name (max 100 characters).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($phone !== '' && !preg_match('/^(?:\+91|91)?[6-9]\d{9}$/', $phone)) {
        $error = 'Optional delivery phone must be a valid 10-digit Indian mobile number.';
    } elseif (($pwErr = bc_validate_password_policy($password, 8)) !== '') {
        $error = $pwErr;
    } elseif ($password !== $confirm) {
        $error = 'Password and confirmation do not match.';
    } elseif (!$termsOk || !$privacyOk) {
        $error = 'Please agree to both the Terms & Conditions and Privacy Policy.';
    } elseif (bcq("SELECT id FROM users WHERE LOWER(email)=? LIMIT 1", [$email])->fetchColumn()) {
        $error = 'This email address is already registered. Please sign in.';
    } else {
        try {
            $pdo->beginTransaction();
            $hash = bc_password_hash($password);
            $insertStmt = bcq(
                "INSERT INTO users (name, email, phone, password, email_verified, terms_accepted_at, privacy_accepted_at, created_at)
                 VALUES (?,?,?,?,0,UTC_TIMESTAMP(),UTC_TIMESTAMP(),NOW())" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? " RETURNING id" : ""),
                [$name, $email, $phone, $hash]
            );
            $newUid = (int)($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? $insertStmt->fetchColumn() : $pdo->lastInsertId());
            bcRecord($newUid);
            // Explicitly keep verified = 0 until ownership verification occurs
            bcq("UPDATE bc_people SET verified=0 WHERE user_id=?", [$newUid]);

            $referredBy = null;
            if ($refInput !== '') {
                $referredBy = bcq("SELECT user_id FROM bc_user_preferences WHERE referral_code=? LIMIT 1", [strtoupper($refInput)])->fetchColumn() ?: null;
            }
            $prefix = substr(preg_replace('/[^A-Z]/', '', strtoupper($name)) ?: 'BC', 0, 4);
            $myRef = $prefix . str_pad((string)$newUid, 3, '0', STR_PAD_LEFT) . strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
            bcq("INSERT INTO bc_user_preferences (user_id, referral_code, referred_by) VALUES (?,?,?)", [$newUid, $myRef, $referredBy]);

            bc_notify_user($newUid, 'Welcome to ButterCrunch!', 'Your bakery account is ready. Explore freshly baked butter biscuits & active coupons.', 'products.php');
            $pdo->commit();

            header('Location: login.php?registered=1');
            exit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Registration could not be completed. Please verify your details and try again.';
        }
    }
}

$pageTitle = 'Create Account · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bc-wrap bc-section">
  <div class="bc-auth-card bc-auth-split">
    <div class="bc-auth-brand">
      <div>
        <div class="bc-auth-cookie-emblem" aria-hidden="true"><i class="fas fa-cookie-bite"></i></div>
        <span class="bc-eyebrow"><i class="fas fa-sparkles"></i> JOIN BUTTERCRUNCH</span>
        <h1>CREATE YOUR ACCOUNT</h1>
        <p>Create your account directly with your email address and password.</p>
      </div>
      <ul class="bc-auth-perks">
        <li><i class="fa-solid fa-bolt"></i><span>Instant checkout with saved addresses</span></li>
        <li><i class="fa-solid fa-award"></i><span>Earn loyalty points on every delivered order</span></li>
        <li><i class="fa-solid fa-shield-halved"></i><span>Protected with Argon2id password security</span></li>
      </ul>
    </div>
    <div class="bc-auth-body">
      <h2 class="h4 fw-bold mb-1">Create Account</h2>
      <p class="small text-muted mb-3">Fill in your details below to get started.</p>
      <?php if ($error): ?><div class="alert alert-danger rounded-3 small" role="alert"><?= sanitize($error) ?></div><?php endif; ?>

      <form method="POST" action="register.php" id="bcRegisterForm" class="d-grid gap-3" novalidate>
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">

        <div>
          <label class="form-label small fw-bold" for="regName">Full Name *</label>
          <input type="text" name="name" id="regName" class="form-control" maxlength="100" autocomplete="name" required value="<?= sanitize($name) ?>" placeholder="Your full name">
          <div class="bc-field-msg" id="regNameMsg"></div>
        </div>

        <div>
          <label class="form-label small fw-bold" for="regEmail">Email Address *</label>
          <input type="email" name="email" id="regEmail" class="form-control" autocomplete="email" required value="<?= sanitize($email) ?>" placeholder="you@example.com">
          <div class="bc-field-msg" id="regEmailMsg"></div>
        </div>

        <div>
          <label class="form-label small fw-bold" for="regPassword">Password *</label>
          <div class="bc-pw-wrap">
            <input type="password" name="password" id="regPassword" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required placeholder="Min. 8 chars with letter &amp; number/symbol">
            <button type="button" class="bc-pw-toggle" data-pw-toggle="regPassword" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
          </div>
          <div class="bc-strength-track" id="regStrengthTrack" data-score="0" aria-hidden="true">
            <span class="bc-strength-seg"></span><span class="bc-strength-seg"></span>
            <span class="bc-strength-seg"></span><span class="bc-strength-seg"></span>
          </div>
          <div class="bc-strength-hint" id="regStrengthHint">Use at least 8 characters including letters and a number or symbol.</div>
        </div>

        <div>
          <label class="form-label small fw-bold" for="regConfirm">Confirm Password *</label>
          <div class="bc-pw-wrap">
            <input type="password" name="confirm_password" id="regConfirm" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required placeholder="Re-enter password">
            <button type="button" class="bc-pw-toggle" data-pw-toggle="regConfirm" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
          </div>
          <div class="bc-field-msg" id="regConfirmMsg"></div>
        </div>

        <div>
          <label class="form-label small fw-bold" for="regPhone">Delivery Mobile Number <span class="text-muted fw-normal">(Optional · for courier updates only)</span></label>
          <input type="tel" name="phone" id="regPhone" class="form-control" inputmode="tel" autocomplete="tel" placeholder="10-digit Indian mobile (optional)" value="<?= sanitize($phone) ?>">
          <div class="bc-field-msg" id="regPhoneMsg"></div>
        </div>

        <div>
          <label class="form-label small fw-bold" for="regReferral">Referral Code <span class="text-muted fw-normal">(Optional)</span></label>
          <input type="text" name="referral_code" id="regReferral" class="form-control text-uppercase" value="<?= sanitize($refInput) ?>" placeholder="e.g. VARU002ABC">
        </div>

        <div class="d-grid gap-2 pt-1">
          <label class="d-flex align-items-start gap-2 small" style="cursor:pointer;">
            <input type="checkbox" name="agree_terms" id="agreeTerms" value="1" class="form-check-input mt-1" <?= !empty($_POST['agree_terms']) ? 'checked' : '' ?> required>
            <span>I agree to the ButterCrunch <button type="button" class="btn btn-link btn-sm p-0 align-baseline fw-bold" style="color:var(--bc-crimson);" onclick="document.getElementById('bcTermsDialog').showModal()">Terms &amp; Conditions</button> *</span>
          </label>
          <label class="d-flex align-items-start gap-2 small" style="cursor:pointer;">
            <input type="checkbox" name="agree_privacy" id="agreePrivacy" value="1" class="form-check-input mt-1" <?= !empty($_POST['agree_privacy']) ? 'checked' : '' ?> required>
            <span>I agree to the ButterCrunch <button type="button" class="btn btn-link btn-sm p-0 align-baseline fw-bold" style="color:var(--bc-crimson);" onclick="document.getElementById('bcPrivacyDialog').showModal()">Privacy Policy</button> *</span>
          </label>
          <div class="bc-field-msg" id="regPolicyMsg"></div>
        </div>

        <button type="submit" id="regSubmitBtn" class="bc-btn bc-btn-gold w-100">
          <span class="bc-btn-label">Create Account →</span>
        </button>
      </form>

      <div class="text-center mt-4 pt-3 border-top small d-flex flex-column gap-2">
        <div>Already have an account? <a href="login.php" class="fw-bold" style="color:var(--bc-crimson);">Sign In</a></div>
        <div><a href="index.php" class="text-muted fw-semibold"><i class="fa-solid fa-arrow-left me-1"></i>Back to Store</a></div>
      </div>
    </div>
  </div>
</main>

<dialog id="bcTermsDialog" class="bc-modal">
  <div class="bc-modal-head"><h5>Terms &amp; Conditions</h5><button type="button" class="bc-modal-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button></div>
  <div class="bc-modal-body small d-grid gap-2">
    <p>Orders placed on ButterCrunch are fulfilled subject to item stock, serviceable Indian PIN codes, and verified payment rules.</p>
    <p>Customer accounts authenticate strictly via email address and password. Sharing credentials or placing fraudulent orders may lead to suspension.</p>
  </div>
</dialog>

<dialog id="bcPrivacyDialog" class="bc-modal">
  <div class="bc-modal-head"><h5>Privacy Policy</h5><button type="button" class="bc-modal-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button></div>
  <div class="bc-modal-body small d-grid gap-2">
    <p>Your name, email address, and optional delivery phone number are used strictly to process bakery orders, dispatch notifications, and account security.</p>
    <p>Passwords are stored solely using strong one-way cryptographic hashes (`Argon2id` / `PASSWORD_DEFAULT`), and payment credentials are never stored.</p>
  </div>
</dialog>

<script>
(() => {
  document.querySelectorAll('[data-pw-toggle]').forEach(btn => {
    btn.addEventListener('click', () => {
      const inp = document.getElementById(btn.dataset.pwToggle);
      if (!inp) return;
      const show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      btn.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
    });
  });

  const pw = document.getElementById('regPassword');
  const conf = document.getElementById('regConfirm');
  const track = document.getElementById('regStrengthTrack');
  const hint = document.getElementById('regStrengthHint');
  const confMsg = document.getElementById('regConfirmMsg');
  const nameEl = document.getElementById('regName');
  const emailEl = document.getElementById('regEmail');
  const phoneEl = document.getElementById('regPhone');
  const termsEl = document.getElementById('agreeTerms');
  const privEl = document.getElementById('agreePrivacy');
  const btn = document.getElementById('regSubmitBtn');

  function evalStrength(v) {
    let score = 0;
    if (v.length >= 8) score++;
    if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) score++;
    track.dataset.score = v.length ? String(Math.max(1, score)) : '0';
    const labels = ['Enter at least 8 characters with letters & numbers/symbols.', 'Weak — add uppercase, numbers or symbols.', 'Fair — consider adding symbols or extra length.', 'Good password strength.', 'Strong password!'];
    hint.textContent = v.length ? labels[Math.max(1, score)] : labels[0];
    return v.length >= 8 && /[A-Za-z]/.test(v) && /[0-9!@#$%^&*()_\-+=\[\]{};:,.?\/\\|~`]/.test(v);
  }

  pw.addEventListener('input', () => {
    evalStrength(pw.value);
    if (conf.value) confMsg.textContent = pw.value === conf.value ? '' : 'Passwords do not match.';
  });
  conf.addEventListener('input', () => {
    confMsg.textContent = conf.value && pw.value !== conf.value ? 'Passwords do not match.' : '';
  });

  document.getElementById('bcRegisterForm').addEventListener('submit', (e) => {
    let ok = true;
    const nameMsg = document.getElementById('regNameMsg');
    const emailMsg = document.getElementById('regEmailMsg');
    const phoneMsg = document.getElementById('regPhoneMsg');
    const polMsg = document.getElementById('regPolicyMsg');

    nameMsg.textContent = nameEl.value.trim() ? '' : 'Full name is required.';
    if (!nameEl.value.trim()) ok = false;

    const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailEl.value.trim());
    emailMsg.textContent = emailOk ? '' : 'Enter a valid email address.';
    if (!emailOk) ok = false;

    const pVal = phoneEl.value.replace(/\s+/g, '');
    const phoneOk = pVal === '' || /^(?:\+91|91)?[6-9]\d{9}$/.test(pVal);
    phoneMsg.textContent = phoneOk ? '' : 'Enter a valid 10-digit Indian mobile number or leave blank.';
    if (!phoneOk) ok = false;

    if (!evalStrength(pw.value)) {
      hint.style.color = '#b91c1c';
      ok = false;
    } else {
      hint.style.color = '';
    }

    if (pw.value !== conf.value) {
      confMsg.textContent = 'Passwords do not match.';
      ok = false;
    }

    if (!termsEl.checked || !privEl.checked) {
      polMsg.textContent = 'Please accept both Terms & Conditions and Privacy Policy.';
      ok = false;
    } else {
      polMsg.textContent = '';
    }

    if (!ok) {
      e.preventDefault();
      return;
    }
    btn.classList.add('is-loading');
    btn.disabled = true;
    btn.querySelector('.bc-btn-label').innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Creating Account...';
  });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

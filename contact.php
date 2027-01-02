<?php
require_once __DIR__ . '/config/config.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$message_sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = "Security validation token expired. Please refresh the page and try again.";
    } else {
        $name    = sanitize($_POST['name'] ?? '');
        $email   = sanitize($_POST['email'] ?? '');
        $subject = sanitize($_POST['subject'] ?? '');
        $msg     = sanitize($_POST['message'] ?? '');

        if (empty($name) || empty($email) || empty($subject) || empty($msg)) {
            $error = "Please fill in all required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $email, $subject, $msg]);
                $message_sent = true;
            } catch (PDOException $e) {
                $error = "Could not send message right now. Please try again.";
            }
        }
    }
}

$pageTitle = 'Contact & Support · ButterCrunch';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bc-wrap bc-section">
  <div class="text-center mb-5">
    <span class="bc-eyebrow">WE'D LOVE TO HEAR FROM YOU</span>
    <h1 class="bc-section-title mb-2">CONTACT BUTTERCRUNCH BAKERY</h1>
    <p class="text-muted mx-auto" style="max-width:600px;">Questions about orders, custom wedding/corporate gift hampers, or dietary details? Reach out to our Surat bakery team.</p>
  </div>

  <?php if ($message_sent): ?>
    <div class="alert alert-success rounded-4 border-0 shadow-sm p-4 mb-4">
      <strong>Message Sent!</strong> Thank you, <?= sanitize($name) ?>. Our bakery team will reply to <code><?= sanitize($email) ?></code> shortly.
    </div>
  <?php elseif ($error): ?>
    <div class="alert alert-danger rounded-4 border-0 shadow-sm p-4 mb-4"><?= sanitize($error) ?></div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-5">
      <div class="bc-panel h-100 mb-0" style="background:var(--bc-grad-choco);color:#FFF8EB;border-color:rgba(255,196,83,0.28);">
        <h3 class="bc-display mb-4" style="color:#FFC453;font-size:30px;">Bakery Details</h3>
        <div class="mb-3">
          <strong class="d-block text-warning small">MAIN BAKERY</strong>
          <span class="small"><?= sanitize(bc_setting('bakery_address', 'Amrutkunj & Opera Place Society, Surat, Gujarat 394190')) ?></span>
        </div>
        <div class="mb-3">
          <strong class="d-block text-warning small">PHONE &amp; WHATSAPP</strong>
          <span class="small"><?= sanitize(bc_setting('bakery_phone', '+91 9725358466')) ?> (Mon–Sat, 8:00 AM – 8:00 PM IST)</span>
        </div>
        <div class="mb-4">
          <strong class="d-block text-warning small">EMAIL</strong>
          <span class="small"><?= sanitize(bc_setting('bakery_email', 'support@buttercrunch.com')) ?></span>
        </div>
        <a href="https://wa.me/<?= preg_replace('/\D+/', '', bc_setting('bakery_whatsapp', '919725358466')) ?>" target="_blank" rel="noopener" class="bc-btn bc-btn-gold w-100 mb-3">
          <i class="fab fa-whatsapp"></i> Chat on WhatsApp
        </a>
        <?php if (is_logged_in()): ?>
          <a href="account.php?tab=support" class="bc-btn bc-btn-outline w-100">Open Order Support Ticket →</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-lg-7">
      <div class="bc-panel h-100 mb-0">
        <h3 class="mb-3">Send Us a Message</h3>
        <form method="POST" action="contact.php" class="row g-3">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <div class="col-md-6">
            <label class="form-label small fw-bold">Your Name *</label>
            <input type="text" name="name" class="form-control" required value="<?= sanitize($_POST['name'] ?? ($_SESSION['user_name'] ?? '')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-bold">Email Address *</label>
            <input type="email" name="email" class="form-control" required value="<?= sanitize($_POST['email'] ?? ($_SESSION['user_email'] ?? '')) ?>">
          </div>
          <div class="col-12">
            <label class="form-label small fw-bold">Topic *</label>
            <select name="subject" class="form-select" required>
              <option value="" disabled selected>Choose inquiry topic...</option>
              <option value="Order Tracking & Status">Order Tracking &amp; Status</option>
              <option value="Custom Bulk / Corporate Gifts">Custom Bulk &amp; Corporate Gift Hampers</option>
              <option value="Allergen & Recipe Information">Allergen &amp; Recipe Information</option>
              <option value="Store Feedback">Store Feedback</option>
              <option value="Other">Other</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-bold">Message *</label>
            <textarea name="message" class="form-control" rows="4" required><?= sanitize($_POST['message'] ?? '') ?></textarea>
          </div>
          <div class="col-12">
            <button type="submit" class="bc-btn bc-btn-gold w-100">Send Message →</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

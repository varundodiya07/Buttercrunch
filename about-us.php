<?php
$pageTitle = 'Our Story · ' . 'ButterCrunch';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/header.php';
?>
<main class="bc-wrap bc-section">
  <div class="bc-panel" style="background:var(--bc-grad-choco);color:#FFF8EB;border-color:rgba(255,196,83,0.35);">
    <span class="bc-eyebrow" style="background:rgba(255,196,83,0.16);color:#FFC453;border-color:rgba(255,196,83,0.35);">OUR ARTISAN BAKERY</span>
    <h1 class="bc-display text-white display-4 mb-2">Every bite, <span style="color:#FFC453;font-style:italic;">pure delight.</span></h1>
    <p class="mb-0" style="color:#DFCBB5;max-width:640px;">
      <?= SITE_NAME ?> began with a clear conviction: butter biscuits should taste like they were baked fresh in a patisserie kitchen—with real cultured butter, unhurried oven warmth, and honest ingredients.
    </p>
  </div>

  <div class="row g-4 align-items-center mb-4">
    <div class="col-lg-6">
      <div class="bc-panel h-100 mb-0">
        <span class="bc-eyebrow">SMALL-BATCH CRAFT</span>
        <h2 class="bc-display mb-3" style="color:var(--bc-crimson);font-size:32px;">BAKED FRESH IN SURAT, DELIVERED ACROSS INDIA</h2>
        <p class="text-muted">From classic golden butter cookies to double dark chocolate chunk and roasted nut varieties, every batch is mixed, piped, baked, and aroma-sealed in small runs.</p>
        <p class="text-muted mb-0">We never rely on artificial butter essence or hydrogenated oils—only real dairy butter, quality flours, and thoughtfully balanced sweetness.</p>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="row g-3">
        <div class="col-sm-6">
          <div class="bc-panel h-100 mb-0">
            <i class="fas fa-cow fs-2 text-warning mb-2"></i>
            <h4>100% Creamery Butter</h4>
            <p class="small text-muted mb-0">Rich, melt-in-the-mouth texture with authentic dairy aroma.</p>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="bc-panel h-100 mb-0">
            <i class="fas fa-wheat-awn fs-2 text-warning mb-2"></i>
            <h4>Selected Grains &amp; Cocoa</h4>
            <p class="small text-muted mb-0">Whole oats, dark couverture chips, and roasted nuts.</p>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="bc-panel h-100 mb-0">
            <i class="fas fa-temperature-high fs-2 text-warning mb-2"></i>
            <h4>Precision Baking</h4>
            <p class="small text-muted mb-0">Monitored oven profiles for crisp edges and tender centres.</p>
          </div>
        </div>
        <div class="col-sm-6">
          <div class="bc-panel h-100 mb-0">
            <i class="fas fa-box-open fs-2 text-warning mb-2"></i>
            <h4>Aroma-Sealed Delivery</h4>
            <p class="small text-muted mb-0">Cushioned, airtight dispatch so every cookie arrives intact.</p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="text-center">
    <a href="products.php" class="bc-btn bc-btn-gold">Explore Our Cookie Collection →</a>
  </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

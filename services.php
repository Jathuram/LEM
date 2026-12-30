<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$services = db()->query('SELECT * FROM services WHERE is_active = 1 ORDER BY price DESC, name ASC')->fetchAll();

$pageTitle = 'Event Services';
include __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <p class="eyebrow">Service Catalogue</p>
    <h1>Individual event services &amp; rates</h1>
    <p class="muted">
      Our catalogue separates individual service rates from package base prices. Per-guest services scale with your guest count, while flat-fee services apply once per event.
    </p>
  </div>
</section>

<main class="container section">

  <?php if ($services): ?>
    <div class="grid-2" style="margin-top:1.75rem;">
      <?php foreach ($services as $srv): ?>
        <div class="card" style="display:flex; flex-direction:column; justify-content:space-between;">
          <div>
            <div style="display:flex; justify-content:space-between; align-items:start; gap:1rem;">
              <h3><?= e($srv['name']) ?></h3>
              <span class="badge <?= $srv['unit'] === 'per_guest' ? 'badge-info' : 'badge-neutral' ?>">
                <?= $srv['unit'] === 'per_guest' ? 'Per guest' : 'Flat fee / per event' ?>
              </span>
            </div>
            <p class="muted small"><?= e($srv['description']) ?></p>
          </div>
          <div style="padding-top:0.75rem; border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center;">
            <strong style="color:var(--emerald-900);">
              <?php if ((float)$srv['price'] > 0): ?>
                <?= e(format_lkr($srv['price'])) ?> <?= $srv['unit'] === 'per_guest' ? '/ guest' : '/ event' ?>
              <?php else: ?>
                Included in selected packages
              <?php endif; ?>
            </strong>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="card"><p class="muted">No active services are listed at this time.</p></div>
  <?php endif; ?>

  <div class="actions-row actions-centered" style="margin-top:2.5rem;">
    <a href="packages.php" class="btn btn-primary">Compare event packages</a>
    <a href="contact.php" class="btn btn-outline">Ask about custom services</a>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

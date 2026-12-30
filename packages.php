<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$pdo = db();
$selectedType = trim((string)($_GET['type'] ?? ''));

$eventTypes = $pdo->query('SELECT * FROM event_types WHERE is_active = 1 ORDER BY id ASC')->fetchAll();

$sql = 'SELECT p.*, et.name AS event_type_name, et.slug AS event_type_slug, gi.published_at AS cover_published
        FROM packages p
        INNER JOIN event_types et ON et.id = p.event_type_id
        LEFT JOIN gallery_images gi ON gi.id = p.cover_id
        WHERE p.is_active = 1 AND et.is_active = 1';
$params = [];
if ($selectedType !== '') {
    $sql .= ' AND et.slug = ?';
    $params[] = $selectedType;
}
$sql .= ' ORDER BY p.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$packages = $stmt->fetchAll();

$paidServices = $pdo->query('SELECT name, unit, price FROM services WHERE is_active = 1 AND price > 0 ORDER BY id ASC')->fetchAll();

$pageTitle = 'Event Packages';
include __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <p class="eyebrow">Luxury Packages</p>
    <h1>Find your package</h1>
    <p class="muted">
      The base price includes everything listed under Included. Optional extras increase your estimate only when you select them.
    </p>
  </div>
</section>

<main class="container section">

  <div class="filter-bar filter-bar-centered" aria-label="Filter packages by event type">
    <a href="packages.php" class="filter-pill <?= $selectedType === '' ? 'active' : '' ?>">All event types</a>
    <?php foreach ($eventTypes as $et): ?>
      <a href="packages.php?type=<?= e($et['slug']) ?>" class="filter-pill <?= $selectedType === $et['slug'] ? 'active' : '' ?>">
        <?= e($et['name']) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($packages): ?>
    <div class="grid-4">
      <?php foreach ($packages as $pkg): ?>
        <a href="package.php?id=<?= (int)$pkg['id'] ?><?= $selectedType !== '' ? '&from_type=' . urlencode($selectedType) : '' ?>" class="pkg-card">
          <div class="pkg-thumb">
            <?php if (!empty($pkg['cover_id']) && $pkg['cover_published'] !== null): ?>
              <img src="image.php?id=<?= (int)$pkg['cover_id'] ?>" alt="<?= e($pkg['name']) ?>">
            <?php endif; ?>
          </div>
          <div class="pkg-body">
            <p class="eyebrow"><?= e($pkg['event_type_name']) ?></p>
            <h3><?= e($pkg['name']) ?></h3>
            <p class="muted small">Up to <?= (int)$pkg['max_guests'] ?> guests</p>
            <div class="pkg-price"><?= e(format_lkr($pkg['base_price'])) ?></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="card">
      <h3>No matching packages published</h3>
      <p class="muted">There are currently no published packages in this category. You can contact our team for a custom arrangement or browse all available packages.</p>
      <div class="actions-row">
        <a href="packages.php" class="btn btn-outline">View all packages</a>
        <a href="contact.php" class="btn btn-primary">Contact our team</a>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($paidServices): ?>
    <div class="card card-warm" style="margin-top:2rem; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
      <div>
        <h3 style="margin-bottom:0.25rem;">Individual optional services</h3>
        <p class="muted small" style="margin-bottom:0;">
          <?php
          $parts = [];
          foreach ($paidServices as $ps) {
              $parts[] = $ps['name'] . ' / ' . format_lkr($ps['price']) . ($ps['unit'] === 'per_guest' ? ' per guest' : ' per event');
          }
          echo e(implode(' · ', $parts));
          ?>
        </p>
      </div>
      <a href="services.php" class="btn btn-outline btn-sm">View all services</a>
    </div>
  <?php endif; ?>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

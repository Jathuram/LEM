<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$fromType = trim((string)($_GET['from_type'] ?? ''));

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT p.*, et.name AS event_type_name, et.slug AS event_type_slug, et.is_active AS et_active,
            gi.published_at AS cover_published, gi.alt_text AS cover_alt
     FROM packages p
     INNER JOIN event_types et ON et.id = p.event_type_id
     LEFT JOIN gallery_images gi ON gi.id = p.cover_id
     WHERE p.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$pkg = $stmt->fetch();

if (!$pkg || (int)$pkg['is_active'] !== 1 || (int)$pkg['et_active'] !== 1) {
    flash('error', 'This package is unavailable or has been archived. Please select an active package.');
    redirect('packages.php');
}

// Fetch included & optional services separately (SRS F08)
$srvStmt = $pdo->prepare(
    'SELECT s.id, s.name, s.description, s.unit, s.price, s.is_active, ps.mode
     FROM package_service ps
     INNER JOIN services s ON s.id = ps.service_id
     WHERE ps.package_id = ?
     ORDER BY ps.mode ASC, s.id ASC'
);
$srvStmt->execute([$id]);
$allSrv = $srvStmt->fetchAll();

$included = [];
$optional = [];
foreach ($allSrv as $s) {
    if ($s['mode'] === 'included') {
        $included[] = $s;
    } elseif ((int)$s['is_active'] === 1) {
        $optional[] = $s;
    }
}

$pageTitle = $pkg['name'];
include __DIR__ . '/includes/header.php';
?>

<main class="container section">
  <p style="margin-bottom:1.25rem;">
    <a href="packages.php<?= $fromType !== '' ? '?type=' . urlencode($fromType) : '' ?>" class="small">&larr; Back to packages</a>
  </p>

  <div class="card">
    <div class="split-layout">
      <div class="hero-media">
        <?php if (!empty($pkg['cover_id']) && $pkg['cover_published'] !== null): ?>
          <img src="image.php?id=<?= (int)$pkg['cover_id'] ?>" alt="<?= e($pkg['cover_alt'] ?: $pkg['name']) ?>">
        <?php endif; ?>
      </div>

      <div>
        <p class="eyebrow"><?= e($pkg['event_type_name']) ?> / Up to <?= (int)$pkg['max_guests'] ?> guests</p>
        <h1><?= e($pkg['name']) ?></h1>
        <p style="font-size:1.5rem; font-weight:700; color:var(--emerald-900); margin-bottom:1rem;">
          <?= e(format_lkr($pkg['base_price'])) ?>
        </p>
        <p class="muted"><?= e($pkg['description']) ?></p>

        <hr style="border:0; border-top:1px solid var(--border); margin:1.25rem 0;">

        <h3>Included in the base price</h3>
        <?php if ($included): ?>
          <ul style="padding-left:1.25rem; margin:0.5rem 0 1.25rem;">
            <?php foreach ($included as $inc): ?>
              <li><strong><?= e($inc['name']) ?></strong> — <span class="muted small"><?= e($inc['description']) ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="muted small">Standard event coordination included.</p>
        <?php endif; ?>

        <h3>Optional services</h3>
        <?php if ($optional): ?>
          <ul style="padding-left:1.25rem; margin:0.5rem 0 1.5rem;">
            <?php foreach ($optional as $opt): ?>
              <li>
                <strong><?= e($opt['name']) ?></strong> —
                <?= e(format_lkr($opt['price'])) ?> <?= $opt['unit'] === 'per_guest' ? 'per guest' : 'per event' ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="muted small">No paid extras configured for this package.</p>
        <?php endif; ?>

        <div class="actions-row">
          <a href="budget.php?package_id=<?= (int)$pkg['id'] ?>" class="btn btn-primary">Plan my budget</a>
          <a href="contact.php?subject=<?= urlencode($pkg['name']) ?>" class="btn btn-outline">Ask a question</a>
        </div>
      </div>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

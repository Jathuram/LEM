<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$pdo = db();
$selectedType = trim((string)($_GET['type'] ?? ''));

$eventTypes = $pdo->query('SELECT * FROM event_types WHERE is_active = 1 ORDER BY id ASC')->fetchAll();

$sql = 'SELECT gi.*, et.name AS event_type_name, et.slug AS event_type_slug
        FROM gallery_images gi
        INNER JOIN event_types et ON et.id = gi.event_type_id
        WHERE gi.published_at IS NOT NULL';
$params = [];
if ($selectedType !== '') {
    $sql .= ' AND et.slug = ?';
    $params[] = $selectedType;
}
$sql .= ' ORDER BY gi.published_at DESC, gi.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$images = $stmt->fetchAll();

$pageTitle = 'Event Gallery';
include __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <p class="eyebrow">Portfolio</p>
    <h1>Event gallery</h1>
    <p class="muted">Browse published photographs from our curated weddings, birthdays, engagements and corporate evenings. Select any photograph to view it full-size.</p>
  </div>
</section>

<main id="gallery-top" class="container section">

  <div class="filter-bar filter-bar-centered" aria-label="Filter gallery by event type">
    <a href="gallery.php" class="filter-pill <?= $selectedType === '' ? 'active' : '' ?>">All events</a>
    <?php foreach ($eventTypes as $et): ?>
      <a href="gallery.php?type=<?= e($et['slug']) ?>" class="filter-pill <?= $selectedType === $et['slug'] ? 'active' : '' ?>">
        <?= e($et['name']) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($images): ?>
    <div class="grid-3">
      <?php foreach ($images as $img): ?>
        <a href="#photo-<?= (int)$img['id'] ?>" class="pkg-card">
          <div class="pkg-thumb">
            <img src="image.php?id=<?= (int)$img['id'] ?>" alt="<?= e($img['alt_text']) ?>">
          </div>
          <div class="pkg-body">
            <p class="eyebrow"><?= e($img['event_type_name']) ?></p>
            <h3 style="margin-bottom:0.25rem;"><?= e($img['caption']) ?></h3>
            <span class="muted small">Inspect photo &rarr;</span>
          </div>
        </a>

        <!-- Pure CSS Lightbox (keyboard accessible via tab/enter, no JS needed) -->
        <div id="photo-<?= (int)$img['id'] ?>" class="lightbox" role="dialog" aria-modal="true" aria-label="<?= e($img['caption']) ?>">
          <div class="lightbox-inner">
            <img src="image.php?id=<?= (int)$img['id'] ?>" alt="<?= e($img['alt_text']) ?>">
            <div class="lightbox-caption">
              <div>
                <p class="eyebrow" style="margin-bottom:0.15rem;"><?= e($img['event_type_name']) ?></p>
                <strong><?= e($img['caption']) ?></strong>
                <p class="muted small" style="margin:0.15rem 0 0;"><?= e($img['alt_text']) ?></p>
              </div>
              <a href="#gallery-top" class="btn btn-outline btn-sm">Close</a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="card">
      <p class="muted">No published photographs match this filter yet.</p>
      <a href="gallery.php" class="btn btn-outline btn-sm">Show all gallery photos</a>
    </div>
  <?php endif; ?>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

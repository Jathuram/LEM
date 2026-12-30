<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$pdo = db();
$eventTypes = $pdo->query(
    'SELECT et.*,
            (SELECT gi.id FROM gallery_images gi WHERE gi.event_type_id = et.id AND gi.published_at IS NOT NULL ORDER BY gi.id ASC LIMIT 1) AS sample_image_id
     FROM event_types et
     WHERE et.is_active = 1
     ORDER BY et.id ASC'
)->fetchAll();

$featureImg = resolve_published_image((int)setting('about_image_id', '0'));
$storyParagraphs = preg_split('/\R{2,}/', trim(setting('about_story_body', ''))) ?: [];

$pageTitle = 'About Us';
include __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <p class="eyebrow">About <?= e(setting('site_name', 'EMS')) ?></p>
    <h1><?= e(setting('about_title', 'Events shaped with care across Sri Lanka.')) ?></h1>
    <p class="muted"><?= e(setting('about_intro', 'We plan weddings, birthdays, engagement ceremonies, and corporate gatherings—combining clear LKR estimates with hands-on coordination from our local studio.')) ?></p>
  </div>
</section>

<main class="container section">
  <?php if ($featureImg): ?>
    <div class="wide-photo">
      <img src="image.php?id=<?= (int)$featureImg['id'] ?>" alt="<?= e($featureImg['alt_text']) ?>">
    </div>
  <?php endif; ?>

  <div class="grid-2" style="margin-bottom:3.5rem; align-items:start;">
    <div>
      <p class="eyebrow">Our Studio</p>
      <h2><?= e(setting('about_story_title', 'Planned personally, priced openly.')) ?></h2>
    </div>
    <div>
      <?php foreach ($storyParagraphs as $idx => $para): ?>
        <?php $para = trim($para); if ($para === '') continue; ?>
        <p class="<?= $idx > 0 ? 'muted' : '' ?>" style="<?= $idx === count($storyParagraphs) - 1 ? 'margin-bottom:0;' : '' ?>">
          <?= nl2br(e($para)) ?>
        </p>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="editorial-pillars" style="margin-bottom:4rem;">
    <div>
      <div class="editorial-pillar-num">01</div>
      <h3>Clear LKR Estimates</h3>
      <p class="muted small" style="margin-bottom:0;">Compare package inclusions and optional per-guest or flat-fee services before submitting any booking request.</p>
    </div>
    <div>
      <div class="editorial-pillar-num">02</div>
      <h3>Personal Review</h3>
      <p class="muted small" style="margin-bottom:0;">Every booking date and venue is verified by our planning team prior to confirmation.</p>
    </div>
    <div>
      <div class="editorial-pillar-num">03</div>
      <h3>Saved Price History</h3>
      <p class="muted small" style="margin-bottom:0;">Your itemized estimate and review status stay recorded in your customer account at all times.</p>
    </div>
  </div>

  <div class="section-head-split">
    <div>
      <p class="eyebrow">What We Plan</p>
      <h2>Celebration categories</h2>
    </div>
    <a href="services.php" class="btn btn-outline btn-sm">View service rates</a>
  </div>

  <div class="grid-4">
    <?php foreach ($eventTypes as $et): ?>
      <a href="packages.php?type=<?= e($et['slug']) ?>" class="pkg-card">
        <div class="pkg-thumb">
          <?php if (!empty($et['sample_image_id'])): ?>
            <img src="image.php?id=<?= (int)$et['sample_image_id'] ?>" alt="<?= e($et['name']) ?> events">
          <?php endif; ?>
        </div>
        <div class="pkg-body">
          <p class="eyebrow"><?= e($et['name']) ?></p>
          <h3><?= e($et['name']) ?></h3>
          <p class="muted small"><?= e($et['description']) ?></p>
          <div class="pkg-link">Browse packages &rarr;</div>
        </div>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="card card-warm" style="margin-top:3.5rem; display:flex; flex-direction:row; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1.5rem;">
    <div>
      <h2 style="margin-bottom:0.35rem;">Planning an upcoming event?</h2>
      <p class="muted" style="margin-bottom:0;">Explore our packages or write directly to our coordinators.</p>
    </div>
    <div class="actions-row">
      <a href="packages.php" class="btn btn-primary">Explore packages</a>
      <a href="contact.php" class="btn btn-outline">Contact us</a>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

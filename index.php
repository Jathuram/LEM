<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$pdo = db();

// Active event types (count active packages per type for practical metadata)
$eventTypes = $pdo->query(
    'SELECT et.*,
            (SELECT COUNT(*) FROM packages p WHERE p.event_type_id = et.id AND p.is_active = 1) AS package_count
     FROM event_types et
     WHERE et.is_active = 1
     ORDER BY et.id ASC'
)->fetchAll();

// Active featured packages (up to 4)
$packages = $pdo->query(
    'SELECT p.*, et.name AS event_type_name, et.slug AS event_type_slug, gi.published_at AS cover_published
     FROM packages p
     INNER JOIN event_types et ON et.id = p.event_type_id
     LEFT JOIN gallery_images gi ON gi.id = p.cover_id
     WHERE p.is_active = 1 AND et.is_active = 1
     ORDER BY p.id ASC
     LIMIT 4'
)->fetchAll();

// Admin-managed hero settings
$heroEyebrow  = setting('hero_eyebrow', 'Colombo & Islandwide · Sri Lanka');
$heroTitle    = setting('hero_title', 'Your day, beautifully planned.');
$heroSubtitle = setting('hero_subtitle', 'Plan weddings, birthdays, engagements, and corporate events with clear LKR pricing, optional add-ons, and a local team that handles the details.');
$heroCta      = setting('hero_cta_text', 'Browse Packages');
$heroImg      = resolve_published_image((int)setting('hero_image_id', '0'));

$studioPhone  = setting('contact_phone', '+94 11 234 5678');
$studioEmail  = setting('contact_email', 'concierge@aurelia.test');
$studioLoc    = setting('contact_location', 'Colombo & Islandwide, Sri Lanka');

$lowestPrice = $packages ? min(array_map(static fn($p) => (float)$p['base_price'], $packages)) : 0;
$pageTitle = 'Home';
include __DIR__ . '/includes/header.php';
?>

<!-- Asymmetric Split Hero -->
<section class="hero-split">
  <div class="container hero-split-grid">
    <div class="hero-split-copy">
      <p class="hero-kicker"><?= e($heroEyebrow) ?></p>
      <h1><?= e($heroTitle) ?></h1>
      <p class="hero-lead"><?= e($heroSubtitle) ?></p>
      <div class="actions-row">
        <a href="packages.php" class="btn btn-primary"><?= e($heroCta) ?></a>
        <a href="contact.php" class="btn btn-outline">Get a Quote</a>
      </div>

      <dl class="hero-facts">
        <div>
          <dt>Event Types</dt>
          <dd><?= count($eventTypes) ?> Categories</dd>
        </div>
        <div>
          <dt>Packages From</dt>
          <dd><?= e(format_lkr($lowestPrice)) ?></dd>
        </div>
        <div>
          <dt>Currency</dt>
          <dd>LKR (No hidden fees)</dd>
        </div>
      </dl>
    </div>

    <div class="hero-split-media">
      <?php if ($heroImg): ?>
        <div class="hero-photo-frame">
          <img src="image.php?id=<?= (int)$heroImg['id'] ?>" alt="<?= e($heroImg['alt_text']) ?>">
          <div class="hero-photo-caption">
            <span class="caption-label">Featured Setup</span>
            <span class="caption-title"><?= e($heroImg['caption'] ?: 'Outdoor Wedding Ceremony') ?></span>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Compact Category Directory (avoids repeating the same 4 photos twice) -->
<section class="section-tight category-band">
  <div class="container">
    <div class="section-bar">
      <h2>Browse by event type</h2>
      <a href="services.php" class="text-link">See all services &rarr;</a>
    </div>

    <?php if ($eventTypes): ?>
      <div class="cat-grid">
        <?php foreach ($eventTypes as $idx => $et): ?>
          <a href="packages.php?type=<?= e($et['slug']) ?>" class="cat-tile">
            <div class="cat-tile-top">
              <span class="cat-index">0<?= $idx + 1 ?></span>
              <span class="cat-count"><?= (int)$et['package_count'] ?> package<?= (int)$et['package_count'] === 1 ? '' : 's' ?></span>
            </div>
            <h3><?= e($et['name']) ?></h3>
            <p class="muted small"><?= e($et['description']) ?></p>
            <span class="cat-action">Explore <?= e(strtolower($et['name'])) ?>s &rarr;</span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="muted">No event categories are currently published.</p>
    <?php endif; ?>
  </div>
</section>

<!-- Popular Packages Photo Showcase -->
<section class="section">
  <div class="container">
    <div class="section-head-split">
      <div>
        <h2>Popular packages</h2>
        <p class="muted" style="margin-bottom:0;">Compare starting rates and guest capacities. Add photography, dining, or live music inside the calculator.</p>
      </div>
      <a href="packages.php" class="btn btn-outline btn-sm">All packages</a>
    </div>

    <?php if ($packages): ?>
      <div class="grid-2 pkg-showcase-grid">
        <?php foreach ($packages as $pkg): ?>
          <a href="package.php?id=<?= (int)$pkg['id'] ?>" class="pkg-card pkg-card-horiz">
            <div class="pkg-thumb">
              <?php if (!empty($pkg['cover_id']) && $pkg['cover_published'] !== null): ?>
                <img src="image.php?id=<?= (int)$pkg['cover_id'] ?>" alt="<?= e($pkg['name']) ?>">
              <?php endif; ?>
            </div>
            <div class="pkg-body">
              <span class="pkg-tag"><?= e($pkg['event_type_name']) ?></span>
              <h3><?= e($pkg['name']) ?></h3>
              <p class="muted small pkg-desc"><?= e($pkg['description']) ?></p>
              <div class="pkg-meta">
                <span>Up to <strong><?= (int)$pkg['max_guests'] ?></strong> guests</span>
                <span class="pkg-price-inline"><?= e(format_lkr($pkg['base_price'])) ?></span>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="card">
        <p class="muted" style="margin-bottom:0;">No packages are currently published. <a href="contact.php">Contact our team</a> for a custom quote.</p>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- Practical Booking Process + Sample LKR Quote Preview -->
<section class="section band-subtle">
  <div class="container process-split">
    <div>
      <h2>How booking works</h2>
      <p class="muted">We keep planning straightforward from your first price check through event day confirmation.</p>

      <ol class="step-list">
        <li>
          <span class="step-num">1</span>
          <div>
            <h3>Choose a package</h3>
            <p class="muted small">Open any wedding, birthday, engagement, or corporate package to review what is already included.</p>
          </div>
        </li>
        <li>
          <span class="step-num">2</span>
          <div>
            <h3>Estimate your budget in LKR</h3>
            <p class="muted small">Enter your guest count and pick optional add-ons like catering or photography to calculate the exact total.</p>
          </div>
        </li>
        <li>
          <span class="step-num">3</span>
          <div>
            <h3>Submit your date &amp; venue</h3>
            <p class="muted small">Send your booking request online. Our coordinator checks venue availability and updates your status in My Bookings.</p>
          </div>
        </li>
      </ol>
    </div>

    <aside class="quote-sample-card" aria-label="Example budget calculation">
      <div class="quote-sample-head">
        <span class="pkg-tag">Sample Estimate</span>
        <h3>Garden Vows Wedding</h3>
        <p class="muted small" style="margin-bottom:0;">Example calculation for 100 guests</p>
      </div>
      <div class="quote-lines">
        <div class="summary-row">
          <span>Base package (incl. decor &amp; coord.)</span>
          <strong>LKR 250,000</strong>
        </div>
        <div class="summary-row">
          <span>Photography (flat rate)</span>
          <strong>LKR 35,000</strong>
        </div>
        <div class="summary-row">
          <span>Dining (100 guests &times; LKR 1,500)</span>
          <strong>LKR 150,000</strong>
        </div>
      </div>
      <div class="summary-total">
        <span>Estimated Total</span>
        <span>LKR 435,000</span>
      </div>
      <p class="muted small" style="margin-bottom:1.25rem;">All totals are calculated dynamically on submission based on current package prices.</p>
      <a href="packages.php" class="btn btn-primary btn-full">Build Your Own Estimate</a>
    </aside>
  </div>
</section>

<!-- Grounded Studio Contact / About Strip -->
<section class="section">
  <div class="container">
    <div class="studio-strip">
      <div class="studio-strip-copy">
        <h2><?= e(setting('about_story_title', 'Planned personally, priced openly.')) ?></h2>
        <p class="muted"><?= e(setting('about_intro', 'We plan weddings, birthdays, engagement ceremonies, and corporate gatherings—combining clear LKR estimates with hands-on coordination from our local studio.')) ?></p>
        <div class="actions-row">
          <a href="about.php" class="btn btn-outline btn-sm">About our team</a>
          <a href="gallery.php" class="btn btn-outline btn-sm">View gallery</a>
        </div>
      </div>
      <div class="studio-strip-info">
        <div class="info-row">
          <span class="info-label">Studio</span>
          <span><?= e($studioLoc) ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Phone</span>
          <span><?= e($studioPhone) ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Email</span>
          <span><?= e($studioEmail) ?></span>
        </div>
        <a href="contact.php" class="btn btn-primary btn-sm" style="margin-top:0.85rem;align-self:flex-start;">Send an Enquiry</a>
      </div>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>

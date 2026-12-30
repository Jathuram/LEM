<?php
declare(strict_types=1);

check_maintenance_mode();

$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$authUser    = current_user();
$flashes     = get_flashes();
$brandName   = setting('site_name', 'EMS');
$annEnabled  = setting('announcement_enabled', '1') === '1';
$annText     = trim(setting('announcement_text', ''));
$title       = isset($pageTitle) ? $pageTitle . ' — ' . $brandName : $brandName . ' — ' . setting('site_tagline', 'Event Planning & Management');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
  <?php $cssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: 1; ?>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= (int)$cssVer ?>">
</head>
<body>
  <a class="skip-link" href="#main-content">Skip to main content</a>

  <?php if ($annEnabled && $annText !== ''): ?>
    <div class="top-announcement" role="region" aria-label="Studio announcement">
      <div class="container"><?= e($annText) ?></div>
    </div>
  <?php endif; ?>

  <header class="site-header">
    <div class="container header-inner">
      <a href="index.php" class="brand">
        <span class="brand-mark" aria-hidden="true"><?= e(strtoupper(substr($brandName, 0, 1))) ?></span>
        <span class="brand-text"><?= e($brandName) ?></span>
      </a>

      <nav class="nav-center" aria-label="Primary navigation">
        <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Home</a>
        <a href="packages.php" class="<?= in_array($currentPage, ['packages.php', 'package.php', 'budget.php', 'booking.php'], true) ? 'active' : '' ?>">Packages</a>
        <a href="services.php" class="<?= $currentPage === 'services.php' ? 'active' : '' ?>">Services</a>
        <a href="gallery.php" class="<?= $currentPage === 'gallery.php' ? 'active' : '' ?>">Gallery</a>
        <a href="about.php" class="<?= $currentPage === 'about.php' ? 'active' : '' ?>">About</a>
        <a href="contact.php" class="<?= $currentPage === 'contact.php' ? 'active' : '' ?>">Contact</a>
      </nav>

      <div class="nav-actions">
        <?php if ($authUser): ?>
          <?php if ($authUser['role'] === 'admin'): ?>
            <a href="admin.php" class="nav-pill">Admin Panel</a>
          <?php else: ?>
            <a href="my_bookings.php" class="<?= $currentPage === 'my_bookings.php' ? 'active' : '' ?>">My Bookings</a>
            <a href="profile.php" class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>">Profile</a>
          <?php endif; ?>
          <form method="post" action="logout.php" class="inline-form">
            <?= csrf_field() ?>
            <button type="submit" class="nav-link-btn">Sign Out</button>
          </form>
        <?php else: ?>
          <a href="login.php" class="nav-text-link <?= $currentPage === 'login.php' ? 'active' : '' ?>">Login</a>
          <a href="register.php" class="nav-pill">Register</a>
        <?php endif; ?>
      </div>

      <details class="mobile-nav">
        <summary class="mobile-menu-btn">Menu</summary>
        <nav class="mobile-drawer" aria-label="Mobile navigation">
          <a href="index.php">Home</a>
          <a href="packages.php">Packages</a>
          <a href="services.php">Services</a>
          <a href="gallery.php">Gallery</a>
          <a href="about.php">About</a>
          <a href="contact.php">Contact</a>
          <div class="mobile-drawer-divider"></div>
          <?php if ($authUser): ?>
            <?php if ($authUser['role'] === 'admin'): ?>
              <a href="admin.php">Admin Panel</a>
            <?php else: ?>
              <a href="my_bookings.php">My Bookings</a>
              <a href="profile.php">Profile</a>
            <?php endif; ?>
            <form method="post" action="logout.php">
              <?= csrf_field() ?>
              <button type="submit" class="btn btn-outline btn-full" style="margin-top:0.5rem;">Sign Out</button>
            </form>
          <?php else: ?>
            <a href="login.php">Login</a>
            <a href="register.php" class="btn btn-primary btn-full" style="margin-top:0.35rem;color:#fff;">Register</a>
          <?php endif; ?>
        </nav>
      </details>
    </div>
  </header>

  <?php if (!empty($flashes)): ?>
    <div class="container flash-stack" aria-live="polite">
      <?php foreach ($flashes as $type => $list): ?>
        <?php foreach ($list as $msg): ?>
          <div class="alert alert-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>">
            <?= e($msg) ?>
          </div>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div id="main-content">

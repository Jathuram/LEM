<?php
declare(strict_types=1);

/**
 * Shared Admin Workspace Layout (SRS pp. 13-18)
 */
function render_admin_header(string $pageTitle, string $activeNav, array $adminUser): void
{
    $flashes = get_flashes();
    $brandName = setting('site_name', 'EMS');
    $navItems = [
        'overview'  => ['admin.php',           'Overview'],
        'settings'  => ['admin_settings.php',  'Website Control'],
        'bookings'  => ['admin_bookings.php',  'Bookings'],
        'customers' => ['admin_customers.php', 'Customers'],
        'services'  => ['admin_services.php',  'Services'],
        'packages'  => ['admin_packages.php',  'Packages'],
        'gallery'   => ['admin_gallery.php',   'Gallery'],
        'enquiries' => ['admin_enquiries.php', 'Enquiries'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e($brandName) ?> Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
  <?php $cssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: 1; ?>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= (int)$cssVer ?>">
</head>
<body class="admin-body">
  <div class="admin-shell">
    <aside class="admin-sidebar" aria-label="Administrator navigation">
      <div class="admin-brand-block">
        <a href="index.php" class="brand brand-light"><?= e($brandName) ?></a>
        <span class="admin-eyebrow">EVENTS / ADMIN</span>
      </div>
      <nav class="admin-nav">
        <?php foreach ($navItems as $key => [$href, $label]): ?>
          <a href="<?= e($href) ?>" class="<?= $activeNav === $key ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <a href="index.php" class="admin-nav-secondary">View Public Site</a>
        <form method="post" action="logout.php" style="margin-top: 0.75rem;">
          <?= csrf_field() ?>
          <button type="submit" class="admin-signout-btn">Sign out</button>
        </form>
      </nav>
    </aside>

    <div class="admin-main">
      <header class="admin-topbar">
        <h1><?= e($pageTitle) ?></h1>
        <div class="admin-user-pill">Admin / <?= e(user_initials($adminUser['name'])) ?></div>
      </header>

      <main class="admin-content">
        <?php if (!empty($flashes)): ?>
          <div class="flash-stack" aria-live="polite">
            <?php foreach ($flashes as $type => $list): ?>
              <?php foreach ($list as $msg): ?>
                <div class="alert alert-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>">
                  <?= e($msg) ?>
                </div>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
    <?php
}

function render_admin_footer(): void
{
    ?>
      </main>
    </div>
  </div>
</body>
</html>
    <?php
}

<?php
declare(strict_types=1);

/**
 * One-click Database & Seed Installer for Aurelia (XAMPP / MySQL).
 * Visit http://localhost/Luxury%20event%20planing%20and%20management%20system/setup.php
 */
date_default_timezone_set('Asia/Colombo');
require_once __DIR__ . '/config/database.php';

// Block web-based installer in production unless explicitly enabled via ALLOW_WEB_SETUP=1
if (is_production_env() && env_value('ALLOW_WEB_SETUP') !== '1') {
    http_response_code(403);
    exit('Forbidden: setup.php is disabled in production. Use scripts/init_db.php or import database/init_railway.sql.');
}

$messages = [];
$errors   = [];
$done     = false;
$generatedCredentials = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['run'])) {
    try {
        // 1. Connect without DB name to create database if missing
        $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
        $pdo = new PDO($serverDsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `' . DB_NAME . '`');
        $messages[] = 'Database `' . DB_NAME . '` verified/created.';

        // 2. Execute schema.sql statements
        $sqlFile = __DIR__ . '/database/schema.sql';
        if (!is_file($sqlFile)) {
            throw new RuntimeException('Missing database/schema.sql');
        }
        $sql = file_get_contents($sqlFile);
        // Strip SQL comments and split by semicolon
        $lines = preg_split('/\R/', (string)$sql);
        $clean = '';
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $clean .= $line . "\n";
        }
        $statements = array_filter(array_map('trim', explode(';', $clean)));
        foreach ($statements as $stmt) {
            if ($stmt !== '') {
                $pdo->exec($stmt);
            }
        }
        $messages[] = 'All 12 MySQL tables verified/created.';

        // 3. Seed data only if users table is empty
        $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($userCount === 0) {
            $pdo->beginTransaction();

            // Generate random passwords (or read from env) instead of hardcoding credentials in source
            $adminEmail = env_value('INIT_ADMIN_EMAIL', 'admin@aurelia.test');
            $adminPass  = env_value('INIT_ADMIN_PASSWORD') ?? ('Adm-' . bin2hex(random_bytes(8)));
            $demoPass   = env_value('INIT_DEMO_CUSTOMER_PASSWORD') ?? ('Usr-' . bin2hex(random_bytes(8)));

            // Users
            $insUser = $pdo->prepare('INSERT INTO users (name, email, phone, password, role, is_active) VALUES (?, ?, ?, ?, ?, 1)');
            $insUser->execute(['Aurelia Admin', $adminEmail, '+94 11 234 5678', password_hash($adminPass, PASSWORD_DEFAULT), 'admin']);
            $adminId = (int)$pdo->lastInsertId();

            $insUser->execute(['Maya Silva', 'maya@example.test', '077 000 0000', password_hash($demoPass, PASSWORD_DEFAULT), 'customer']);
            $mayaId = (int)$pdo->lastInsertId();

            $insUser->execute(['Nila Arun', 'nila@example.test', '071 234 5678', password_hash($demoPass, PASSWORD_DEFAULT), 'customer']);
            $nilaId = (int)$pdo->lastInsertId();

            $insUser->execute(['Ari Perera', 'ari@example.test', '076 987 6543', password_hash($demoPass, PASSWORD_DEFAULT), 'customer']);
            $ariId = (int)$pdo->lastInsertId();

            $generatedCredentials = [
                ['Administrator', $adminEmail, $adminPass],
                ['Customer (Maya Silva)', 'maya@example.test', $demoPass],
            ];

            // Event types
            $insType = $pdo->prepare('INSERT INTO event_types (slug, name, description, is_active) VALUES (?, ?, ?, 1)');
            $typesData = [
                ['wedding',    'Wedding',    'Bespoke ceremonies, floral architecture and full-day coordination.'],
                ['birthday',   'Birthday',   'Intimate soirées, bespoke styling and curated dessert displays.'],
                ['engagement', 'Engagement', 'Golden-hour dinners, candlelit tablescapes and family celebrations.'],
                ['corporate',  'Corporate',  'Executive galas, award evenings and refined hospitality management.'],
            ];
            $typeIds = [];
            foreach ($typesData as $t) {
                $insType->execute($t);
                $typeIds[$t[0]] = (int)$pdo->lastInsertId();
            }

            // Services
            $insSrv = $pdo->prepare('INSERT INTO services (name, description, unit, price, is_active) VALUES (?, ?, ?, ?, 1)');
            $srvData = [
                'arch'  => ['Floral arch & aisle arrangements', 'Custom seasonal florals along the ceremony aisle and focal arch.', 'flat', '0.00'],
                'coord' => ['On-site coordination', 'Dedicated lead planner and event floor team throughout the celebration.', 'flat', '0.00'],
                'table' => ['Signature table styling', 'Curated linen, charger plates, crystal glassware and warm candlelight.', 'flat', '0.00'],
                'photo' => ['Photography', 'Full-day editorial photography coverage with curated digital gallery.', 'flat', '35000.00'],
                'dine'  => ['Dining', 'Three-course plated gourmet menu and beverage service per guest.', 'per_guest', '1500.00'],
                'music' => ['Live acoustic quartet', 'Curated string and acoustic ensemble for reception ambiance.', 'flat', '45000.00'],
            ];
            $srvIds = [];
            foreach ($srvData as $key => $s) {
                $insSrv->execute($s);
                $srvIds[$key] = (int)$pdo->lastInsertId();
            }

            // Gallery images
            $now = date('Y-m-d H:i:s');
            $insImg = $pdo->prepare('INSERT INTO gallery_images (event_type_id, uploaded_by, path, caption, alt_text, published_at) VALUES (?, ?, ?, ?, ?, ?)');
            $imgData = [
                'wedding'    => [$typeIds['wedding'],    $adminId, 'wedding-1.jpg',          'Sunset beachfront ceremony arch', 'White floral wedding arch overlooking the ocean at sunset', $now],
                'birthday'   => [$typeIds['birthday'],   $adminId, 'birthday-1.jpg',         'Blush & gold dessert showcase',   'Tiered floral birthday cake with golden candles and soft lighting', $now],
                'engagement' => [$typeIds['engagement'], $adminId, 'engagement-1.jpg',       'Golden-hour candlelit dining',    'Luxury engagement dinner table with blush roses and crystal glassware', $now],
                'corporate'  => [$typeIds['corporate'],  $adminId, 'corporate-1.jpg',        'Emerald ballroom gala dinner',    'Black-tie corporate banquet hall with crystal chandeliers and white florals', $now],
                'draft_wed'  => [$typeIds['wedding'],    $adminId, 'wedding-draft-real.jpg', 'Evening garden lights (Draft)',   'Unpublished draft preview of candlelit tropical garden tables', null],
            ];
            $galleryDir = gallery_storage_dir();
            $imgIds = [];
            foreach ($imgData as $key => $img) {
                $insImg->execute($img);
                $imgIds[$key] = (int)$pdo->lastInsertId();
            }

            // Packages
            $insPkg = $pdo->prepare('INSERT INTO packages (event_type_id, cover_id, slug, name, description, base_price, max_guests, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $pkgData = [
                'garden_vows' => [$typeIds['wedding'],    $imgIds['wedding'],    'garden-vows',        'Garden Vows',        'An effortless coastal or garden wedding with bespoke floral architecture, aisle styling and full on-site coordination.', '250000.00', 200, 1],
                'blush_bloom' => [$typeIds['birthday'],   $imgIds['birthday'],   'blush-and-bloom',    'Blush & Bloom',      'A refined birthday celebration featuring signature table styling, floral accents and seamless hosting.', '85000.00', 80, 1],
                'golden_hour' => [$typeIds['engagement'], $imgIds['engagement'], 'golden-hour',        'Golden Hour',        'Warm candlelit engagement celebration designed for intimate dining and unforgettable family portraits.', '150000.00', 120, 1],
                'gala_evening'=> [$typeIds['corporate'],  $imgIds['corporate'],  'gala-evening',       'Gala Evening',       'Executive corporate gala with stage presence, luxury tablescapes and dedicated hospitality coordination.', '350000.00', 300, 1],
                'archived_pkg'=> [$typeIds['wedding'],    $imgIds['wedding'],    'heritage-courtyard', 'Heritage Courtyard', 'Seasonal archived wedding collection kept for historical reference.', '220000.00', 150, 0],
            ];
            $pkgIds = [];
            foreach ($pkgData as $key => $p) {
                $insPkg->execute($p);
                $pkgIds[$key] = (int)$pdo->lastInsertId();
            }

            // Package <-> Service mapping
            $insPS = $pdo->prepare('INSERT INTO package_service (package_id, service_id, mode) VALUES (?, ?, ?)');
            $psMappings = [
                [$pkgIds['garden_vows'], $srvIds['arch'],  'included'],
                [$pkgIds['garden_vows'], $srvIds['coord'], 'included'],
                [$pkgIds['garden_vows'], $srvIds['table'], 'included'],
                [$pkgIds['garden_vows'], $srvIds['photo'], 'optional'],
                [$pkgIds['garden_vows'], $srvIds['dine'],  'optional'],

                [$pkgIds['blush_bloom'], $srvIds['coord'], 'included'],
                [$pkgIds['blush_bloom'], $srvIds['table'], 'included'],
                [$pkgIds['blush_bloom'], $srvIds['photo'], 'optional'],
                [$pkgIds['blush_bloom'], $srvIds['dine'],  'optional'],

                [$pkgIds['golden_hour'], $srvIds['coord'], 'included'],
                [$pkgIds['golden_hour'], $srvIds['table'], 'included'],
                [$pkgIds['golden_hour'], $srvIds['photo'], 'optional'],
                [$pkgIds['golden_hour'], $srvIds['dine'],  'optional'],
                [$pkgIds['golden_hour'], $srvIds['music'], 'optional'],

                [$pkgIds['gala_evening'], $srvIds['coord'], 'included'],
                [$pkgIds['gala_evening'], $srvIds['table'], 'included'],
                [$pkgIds['gala_evening'], $srvIds['photo'], 'optional'],
                [$pkgIds['gala_evening'], $srvIds['dine'],  'optional'],
                [$pkgIds['gala_evening'], $srvIds['music'], 'optional'],

                [$pkgIds['archived_pkg'], $srvIds['coord'], 'included'],
            ];
            foreach ($psMappings as $m) {
                $insPS->execute($m);
            }

            // Sample Bookings (AV-1040, AV-1041, AV-1042 matching SRS)
            $insEvent = $pdo->prepare('INSERT INTO events (event_type_id, event_date, location, guest_count, notes) VALUES (?, ?, ?, ?, ?)');
            $insBook  = $pdo->prepare('INSERT INTO bookings (user_id, event_id, package_id, reference, request_key, package_name, base_price, estimated_total, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insItem  = $pdo->prepare('INSERT INTO booking_items (booking_id, service_id, service_name, mode, unit, unit_price, quantity, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $insLog   = $pdo->prepare('INSERT INTO booking_status_logs (booking_id, actor_id, from_status, to_status, customer_message) VALUES (?, ?, ?, ?, ?)');

            // AV-1040 (Ari Perera - Corporate)
            $insEvent->execute([$typeIds['corporate'], '2027-10-04', 'Grand Ballroom, Colombo 03', 150, 'Annual leadership awards night.']);
            $ev1 = (int)$pdo->lastInsertId();
            $insBook->execute([$ariId, $ev1, $pkgIds['gala_evening'], 'AV-1040', 'seed-req-av-1040', 'Gala Evening', '350000.00', '610000.00', 'Pending']);
            $b1 = (int)$pdo->lastInsertId();
            $insItem->execute([$b1, $srvIds['coord'], 'On-site coordination', 'included', 'flat', '0.00', 1, '0.00']);
            $insItem->execute([$b1, $srvIds['table'], 'Signature table styling', 'included', 'flat', '0.00', 1, '0.00']);
            $insItem->execute([$b1, $srvIds['photo'], 'Photography', 'optional', 'flat', '35000.00', 1, '35000.00']);
            $insItem->execute([$b1, $srvIds['dine'],  'Dining', 'optional', 'per_guest', '1500.00', 150, '225000.00']);
            $insLog->execute([$b1, $ariId, null, 'Pending', 'Booking request submitted by customer.']);

            // AV-1041 (Nila Arun - Birthday)
            $insEvent->execute([$typeIds['birthday'], '2027-08-06', 'The Lawn Pavilion, Kandy', 50, 'Evening garden dinner.']);
            $ev2 = (int)$pdo->lastInsertId();
            $insBook->execute([$nilaId, $ev2, $pkgIds['blush_bloom'], 'AV-1041', 'seed-req-av-1041', 'Blush & Bloom', '85000.00', '160000.00', 'Pending']);
            $b2 = (int)$pdo->lastInsertId();
            $insItem->execute([$b2, $srvIds['coord'], 'On-site coordination', 'included', 'flat', '0.00', 1, '0.00']);
            $insItem->execute([$b2, $srvIds['table'], 'Signature table styling', 'included', 'flat', '0.00', 1, '0.00']);
            $insItem->execute([$b2, $srvIds['dine'],  'Dining', 'optional', 'per_guest', '1500.00', 50, '75000.00']);
            $insLog->execute([$b2, $nilaId, null, 'Pending', 'Booking request submitted by customer.']);

            // AV-1042 (Maya Silva - Wedding Garden Vows, LKR 435,000)
            $insEvent->execute([$typeIds['wedding'], '2027-09-18', 'Seaside Garden, Batticaloa', 100, 'Outdoor ceremony before sunset.']);
            $ev3 = (int)$pdo->lastInsertId();
            $insBook->execute([$mayaId, $ev3, $pkgIds['garden_vows'], 'AV-1042', 'seed-req-av-1042', 'Garden Vows', '250000.00', '435000.00', 'Pending']);
            $b3 = (int)$pdo->lastInsertId();
            $insItem->execute([$b3, $srvIds['arch'],  'Floral arch & aisle arrangements', 'included', 'flat', '0.00', 1, '0.00']);
            $insItem->execute([$b3, $srvIds['coord'], 'On-site coordination', 'included', 'flat', '0.00', 1, '0.00']);
            $insItem->execute([$b3, $srvIds['table'], 'Signature table styling', 'included', 'flat', '0.00', 1, '0.00']);
            $insItem->execute([$b3, $srvIds['photo'], 'Photography', 'optional', 'flat', '35000.00', 1, '35000.00']);
            $insItem->execute([$b3, $srvIds['dine'],  'Dining', 'optional', 'per_guest', '1500.00', 100, '150000.00']);
            $insLog->execute([$b3, $mayaId, null, 'Pending', 'Booking request submitted by customer.']);

            // Enquiries
            $insEnq = $pdo->prepare('INSERT INTO enquiries (user_id, name, email, subject, message, request_key, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $insEnq->execute([$mayaId, 'Maya Silva', 'maya@example.test', 'Garden Vows', 'Can we include a sunset ceremony?', 'seed-enq-1', 'New']);
            $insEnq->execute([$ariId, 'Ari Perera', 'ari@example.test', 'Gala Evening', 'Could you share audio-visual options for 150 executives?', 'seed-enq-2', 'New']);

            $pdo->commit();
            $messages[] = 'Seeded sample users, 4 event types, 6 services, 5 packages (4 active + 1 archived), gallery photos, 3 pending bookings (including AV-1042), and 2 enquiries.';
        } else {
            $messages[] = 'Database already contains data (' . $userCount . ' users). Existing records were preserved.';
        }

        // Seed default site_settings rows safely (INSERT IGNORE preserves admin edits)
        require_once __DIR__ . '/includes/init.php';
        $insSetting = $pdo->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)');
        foreach (default_site_settings() as $sKey => $sVal) {
            $insSetting->execute([$sKey, $sVal]);
        }
        $messages[] = 'Default website control settings verified.';

        $done = true;
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors[] = 'Setup failed: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Aurelia — Database Setup</title>
  <?php $cssVer = @filemtime(__DIR__ . '/assets/css/style.css') ?: 1; ?>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= (int)$cssVer ?>">
</head>
<body>
  <main class="container section" style="max-width: 720px;">
    <p class="eyebrow">Aurelia / MySQL Installer</p>
    <h1>Database &amp; Sample Data Setup</h1>
    <p class="muted">This installer creates the <code><?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?></code> MySQL database, builds all 11 tables, and inserts the sample packages, gallery, bookings, and demo accounts.</p>

    <?php if ($errors): ?>
      <div class="alert alert-error" role="alert">
        <?php foreach ($errors as $err): ?>
          <p><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($messages): ?>
      <div class="alert alert-success" role="status">
        <ul>
          <?php foreach ($messages as $m): ?>
            <li><?= htmlspecialchars($m, ENT_QUOTES, 'UTF-8') ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <?php if (!$done): ?>
      <form method="post" class="card">
        <p><strong>Connection target:</strong> <code><?= htmlspecialchars(DB_USER . '@' . DB_HOST . ':' . DB_PORT . '/' . DB_NAME, ENT_QUOTES, 'UTF-8') ?></code></p>
        <p class="muted">Make sure <strong>MySQL</strong> is running in your XAMPP Control Panel before clicking below.</p>
        <button type="submit" class="btn btn-primary">Create Database &amp; Seed Sample Data</button>
      </form>
    <?php else: ?>
      <div class="card">
        <h2>Setup Complete</h2>
        <?php if ($generatedCredentials): ?>
          <p>Save these one-time generated credentials now (they are not stored in source code):</p>
          <table class="data-table">
            <thead>
              <tr><th>Role</th><th>Email</th><th>Password</th></tr>
            </thead>
            <tbody>
              <?php foreach ($generatedCredentials as [$roleLabel, $accEmail, $accPass]): ?>
                <tr>
                  <td><strong><?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?></strong></td>
                  <td><code><?= htmlspecialchars($accEmail, ENT_QUOTES, 'UTF-8') ?></code></td>
                  <td><code><?= htmlspecialchars($accPass, ENT_QUOTES, 'UTF-8') ?></code></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php else: ?>
          <p>Existing database records were preserved. Sign in with your existing account credentials.</p>
        <?php endif; ?>
        <div class="actions-row" style="margin-top: 1.25rem;">
          <a href="index.php" class="btn btn-primary">Open Aurelia Website</a>
          <a href="login.php" class="btn btn-outline">Go to Sign In</a>
        </div>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>

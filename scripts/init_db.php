<?php
declare(strict_types=1);

/**
 * Safe, Idempotent CLI Database Initializer for Railway / Production.
 *
 * Usage:
 *   php scripts/init_db.php           # Ensure all 12 tables + default site_settings exist (never overwrites data)
 *   php scripts/init_db.php --seed    # Same as above, plus seeds initial sample data ONLY if `users` is empty
 *
 * Safety guarantees:
 *   - CLI-only (refuses web execution)
 *   - Uses CREATE TABLE IF NOT EXISTS (never drops or truncates tables)
 *   - Uses INSERT IGNORE for default site_settings (preserves admin edits)
 *   - Seeds sample data ONLY when `users` table has 0 rows
 *   - Reads admin password from INIT_ADMIN_PASSWORD env var if provided
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

date_default_timezone_set('Asia/Colombo');
require_once __DIR__ . '/../config/database.php';

$shouldSeed = in_array('--seed', $argv ?? [], true) || env_value('SEED_SAMPLE_DATA') === '1';

try {
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $sqlFile = __DIR__ . '/../database/init_railway.sql';
    if (!is_file($sqlFile)) {
        throw new RuntimeException('Missing database/init_railway.sql');
    }

    $sql = (string)file_get_contents($sqlFile);
    $lines = preg_split('/\R/', $sql) ?: [];
    $clean = '';
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $clean .= $line . "\n";
    }

    $statements = array_filter(array_map('trim', explode(';', $clean)));
    $createdCount = 0;
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            $pdo->exec($stmt);
            $createdCount++;
        }
    }
    echo "[init_db] Verified {$createdCount} schema statements in database '" . DB_NAME . "'.\n";

    // Always ensure default site_settings rows exist without overwriting existing edits
    $defaults = [
        'site_name'            => 'EMS',
        'site_tagline'         => 'Luxury Event Planning & Management — Sri Lanka',
        'announcement_enabled' => '0',
        'announcement_text'    => 'Now accepting 2027 bookings across Colombo, Kandy, Galle & Batticaloa — transparent LKR estimates.',
        'maintenance_mode'     => '0',
        'hero_eyebrow'         => 'Sri Lanka · Bespoke Celebrations',
        'hero_title'           => 'Your day, beautifully planned.',
        'hero_subtitle'        => 'Curated weddings, birthdays, engagements, and corporate galas with transparent LKR budget estimates and dedicated on-site coordination.',
        'hero_cta_text'        => 'Explore packages',
        'hero_image_id'        => '1',
        'about_title'          => 'Events shaped with care across Sri Lanka.',
        'about_intro'          => 'We plan weddings, birthdays, engagement ceremonies, and corporate gatherings—combining clear LKR estimates with hands-on coordination from our local studio.',
        'about_story_title'    => 'Planned personally, priced openly.',
        'about_story_body'     => "Organising a family celebration or formal dinner shouldn't mean chasing scattered quotes. With Aurelia, you can review fixed package fees, add optional photography or dining per guest, and see an accurate LKR estimate before choosing a date.\n\nOnce you submit a request, our coordinators personally check venue capacity and schedule availability before confirming your event—so your day has our full attention.",
        'about_image_id'       => '1',
        'contact_location'     => 'Colombo & Islandwide, Sri Lanka',
        'contact_phone'        => '+94 11 234 5678',
        'contact_email'        => 'concierge@aurelia.test',
        'contact_hours'        => 'Monday – Saturday, 9:00 AM – 6:00 PM (Asia/Colombo)',
        'footer_note'          => 'Luxury Event Planning & Management — Sri Lanka. Weddings, birthdays, engagements & corporate galas.',
    ];
    $insSetting = $pdo->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $insSetting->execute([$k, $v]);
    }
    echo "[init_db] Default site_settings verified (existing values preserved).\n";

    if ($shouldSeed) {
        $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($userCount > 0) {
            echo "[init_db] Existing data found ({$userCount} users). Skipping seed to preserve production records.\n";
            exit(0);
        }

        $adminEmail = env_value('INIT_ADMIN_EMAIL', 'admin@aurelia.test');
        $adminPass  = env_value('INIT_ADMIN_PASSWORD');
        if ($adminPass === null || strlen($adminPass) < 12) {
            throw new RuntimeException('Set INIT_ADMIN_PASSWORD (at least 12 characters) before running --seed in production.');
        }

        $pdo->beginTransaction();

        $insUser = $pdo->prepare('INSERT INTO users (name, email, phone, password, role, is_active) VALUES (?, ?, ?, ?, ?, 1)');
        $insUser->execute(['Aurelia Admin', $adminEmail, '+94 11 234 5678', password_hash($adminPass, PASSWORD_DEFAULT), 'admin']);
        $adminId = (int)$pdo->lastInsertId();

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

        $now = date('Y-m-d H:i:s');
        $insImg = $pdo->prepare('INSERT INTO gallery_images (event_type_id, uploaded_by, path, caption, alt_text, published_at) VALUES (?, ?, ?, ?, ?, ?)');
        $imgData = [
            'wedding'    => [$typeIds['wedding'],    $adminId, 'wedding-1.jpg',          'Sunset beachfront ceremony arch', 'White floral wedding arch overlooking the ocean at sunset', $now],
            'wedding_2'  => [$typeIds['wedding'],    $adminId, 'wedding-2.jpg',          'Grand floral aisle styling',      'Wedding aisle styled with lush white floral arrangements', $now],
            'wedding_3'  => [$typeIds['wedding'],    $adminId, 'wedding-3.jpg',          'Outdoor garden reception',        'Candlelit outdoor wedding reception under string lights', $now],
            'wedding_4'  => [$typeIds['wedding'],    $adminId, 'wedding-4.jpg',          'Evening bridal banquet',          'Luxury wedding banquet table with crystal glassware', $now],
            'birthday'   => [$typeIds['birthday'],   $adminId, 'birthday-1.jpg',         'Blush & gold dessert showcase',   'Tiered floral birthday cake with golden candles and soft lighting', $now],
            'birthday_2' => [$typeIds['birthday'],   $adminId, 'birthday-2.jpg',         'Intimate soirée tablescape',      'Bespoke birthday dinner table with warm lighting', $now],
            'birthday_3' => [$typeIds['birthday'],   $adminId, 'birthday-3.jpg',         'Floral celebration lounge',       'Curated birthday lounge decor with fresh blooms', $now],
            'birthday_4' => [$typeIds['birthday'],   $adminId, 'birthday-4.jpg',         'Evening milestone dinner',        'Milestone birthday celebration dinner setup', $now],
            'engagement' => [$typeIds['engagement'], $adminId, 'engagement-1.jpg',       'Golden-hour candlelit dining',    'Luxury engagement dinner table with blush roses and crystal glassware', $now],
            'eng_2'      => [$typeIds['engagement'], $adminId, 'engagement-2.jpg',       'Floral engagement arch',          'Romantic engagement ceremony backdrop with fresh florals', $now],
            'eng_3'      => [$typeIds['engagement'], $adminId, 'engagement-3.jpg',       'Garden toast setting',            'Outdoor engagement reception table at dusk', $now],
            'eng_4'      => [$typeIds['engagement'], $adminId, 'engagement-4.jpg',       'Signature couple table',          'Intimate decorated sweetheart table for engagement evening', $now],
            'corporate'  => [$typeIds['corporate'],  $adminId, 'corporate-1.jpg',        'Emerald ballroom gala dinner',    'Black-tie corporate banquet hall with crystal chandeliers and white florals', $now],
            'corp_2'     => [$typeIds['corporate'],  $adminId, 'corporate-2.jpg',        'Executive awards stage',          'Modern corporate gala stage and lighting arrangement', $now],
            'corp_3'     => [$typeIds['corporate'],  $adminId, 'corporate-3.jpg',        'Formal banquet hospitality',      'Refined corporate dining hall ready for guests', $now],
            'corp_4'     => [$typeIds['corporate'],  $adminId, 'corporate-4.jpg',        'Annual summit reception',         'Evening corporate networking and dining setup', $now],
            'draft_wed'  => [$typeIds['wedding'],    $adminId, 'wedding-draft-real.jpg', 'Evening garden lights (Draft)',   'Unpublished draft preview of candlelit tropical garden tables', null],
        ];
        $imgIds = [];
        foreach ($imgData as $key => $img) {
            $insImg->execute($img);
            $imgIds[$key] = (int)$pdo->lastInsertId();
        }

        $insPkg = $pdo->prepare('INSERT INTO packages (event_type_id, cover_id, slug, name, description, base_price, max_guests, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $pkgData = [
            'garden_vows'  => [$typeIds['wedding'],    $imgIds['wedding'],    'garden-vows',        'Garden Vows',        'An effortless coastal or garden wedding with bespoke floral architecture, aisle styling and full on-site coordination.', '250000.00', 200, 1],
            'blush_bloom'  => [$typeIds['birthday'],   $imgIds['birthday'],   'blush-and-bloom',    'Blush & Bloom',      'A refined birthday celebration featuring signature table styling, floral accents and seamless hosting.', '85000.00', 80, 1],
            'golden_hour'  => [$typeIds['engagement'], $imgIds['engagement'], 'golden-hour',        'Golden Hour',        'Warm candlelit engagement celebration designed for intimate dining and unforgettable family portraits.', '150000.00', 120, 1],
            'gala_evening' => [$typeIds['corporate'],  $imgIds['corporate'],  'gala-evening',       'Gala Evening',       'Executive corporate gala with stage presence, luxury tablescapes and dedicated hospitality coordination.', '350000.00', 300, 1],
            'archived_pkg' => [$typeIds['wedding'],    $imgIds['wedding'],    'heritage-courtyard', 'Heritage Courtyard', 'Seasonal archived wedding collection kept for historical reference.', '220000.00', 150, 0],
        ];
        $pkgIds = [];
        foreach ($pkgData as $key => $p) {
            $insPkg->execute($p);
            $pkgIds[$key] = (int)$pdo->lastInsertId();
        }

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

        $pdo->commit();
        echo "[init_db] Seeded initial admin ({$adminEmail}), event types, services, packages, and 17 gallery records.\n";
    }

    exit(0);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, '[init_db] ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}

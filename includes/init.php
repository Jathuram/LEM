<?php
declare(strict_types=1);

/**
 * Shared bootstrap: Asia/Colombo timezone, secure session, CSRF, flash messages,
 * formatting helpers, authentication & active-account enforcement.
 */
date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') ||
        ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
    );
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';

/** Escape HTML output safely */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format numeric amount in LKR */
function format_lkr(float|int|string $amount, bool $withDecimals = false): string
{
    $num = (float)$amount;
    return 'LKR ' . number_format($num, $withDecimals ? 2 : 0, '.', ',');
}

/** Generate a v4 UUID for idempotent request keys */
function generate_uuid(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/** CSRF token helpers */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || empty($_SESSION['_csrf_token']) || !hash_equals($_SESSION['_csrf_token'], $token)) {
        http_response_code(419);
        flash('error', 'Your session expired or the security token was invalid. Please try again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? 'index.php';
        header('Location: ' . safe_internal_redirect($ref));
        exit;
    }
}

/** Flash messages */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][$type][] = $message;
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $flashes;
}

/** Safe internal redirect (prevents open redirects) */
function safe_internal_redirect(string $url, string $fallback = 'index.php'): string
{
    $url = trim($url);
    if ($url === '') {
        return $fallback;
    }
    // Allow simple relative php paths like "budget.php?package_id=1"
    if (preg_match('/^[a-zA-Z0-9_\-]+\.php(\?[a-zA-Z0-9_\-=&%+.]+)?$/', $url)) {
        return $url;
    }
    $parsed = parse_url($url);
    if ($parsed !== false && !empty($parsed['path'])) {
        $base = basename($parsed['path']);
        if (preg_match('/^[a-zA-Z0-9_\-]+\.php$/', $base)) {
            return $base . (isset($parsed['query']) ? '?' . $parsed['query'] : '');
        }
    }
    return $fallback;
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Current authenticated user (re-validated from DB on every request so
 * suspended accounts are invalidated immediately on their next request).
 */
function current_user(): ?array
{
    static $loaded = false;
    static $user   = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('SELECT id, name, email, phone, role, is_active, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row || (int)$row['is_active'] !== 1) {
        // Suspended or removed account: invalidate session immediately
        $_SESSION = [];
        session_regenerate_id(true);
        flash('error', 'Your account session is no longer active. Please sign in again.');
        return null;
    }

    $user = $row;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === 'admin';
}

function is_customer(): bool
{
    $u = current_user();
    return $u !== null && $u['role'] === 'customer';
}

/** Require authenticated active customer */
function require_customer(): array
{
    $user = current_user();
    if (!$user) {
        $target = basename($_SERVER['PHP_SELF'] ?? 'my_bookings.php');
        if (!empty($_SERVER['QUERY_STRING'])) {
            $target .= '?' . $_SERVER['QUERY_STRING'];
        }
        $_SESSION['intended_url'] = safe_internal_redirect($target, 'my_bookings.php');
        flash('info', 'Please sign in to continue.');
        redirect('login.php');
    }
    if ($user['role'] !== 'customer') {
        http_response_code(403);
        flash('error', 'This area is for customer accounts.');
        redirect('admin.php');
    }
    return $user;
}

/** Require authenticated active administrator */
function require_admin(): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['intended_url'] = 'admin.php';
        flash('info', 'Please sign in with an administrator account.');
        redirect('login.php');
    }
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        render_403();
        exit;
    }
    return $user;
}

function render_403(): void
{
    $pageTitle = 'Access Denied';
    include __DIR__ . '/header.php';
    echo '<main class="container section"><div class="card" style="max-width:560px;margin:2rem auto;text-align:center;">';
    echo '<p class="eyebrow">403 / Forbidden</p><h1>Access Restricted</h1>';
    echo '<p class="muted">You do not have permission to view this page.</p>';
    echo '<p style="margin-top:1.25rem;"><a class="btn btn-primary" href="index.php">Return Home</a></p>';
    echo '</div></main>';
    include __DIR__ . '/footer.php';
}

/** Validation helpers matching SRS page 21 */
function normalize_email(string $email): string
{
    return mb_strtolower(trim($email), 'UTF-8');
}

function validate_phone(string $phone): bool
{
    $trimmed = trim($phone);
    $digits  = preg_replace('/[^0-9]/', '', $trimmed);
    if ($digits === null) {
        return false;
    }
    $len = strlen($digits);
    return $len >= 7 && $len <= 15 && preg_match('/^\+?[0-9\s\-()]+$/', $trimmed) === 1;
}

function is_future_colombo_date(string $dateStr): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr, new DateTimeZone('Asia/Colombo'));
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return false;
    }
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
    return $dt > $today;
}

/** Status badge CSS helper */
function status_badge(string $status): string
{
    $cls = match ($status) {
        'Confirmed', 'Active', 'Published' => 'badge-success',
        'Declined', 'Inactive'             => 'badge-danger',
        'In progress'                      => 'badge-info',
        'Closed', 'Draft', 'Archived'      => 'badge-neutral',
        default                            => 'badge-warning', // Pending, New
    };
    return '<span class="badge ' . $cls . '">' . e($status) . '</span>';
}

/** Format user initials for avatar */
function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $initials .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
    }
    return $initials !== '' ? $initials : 'AU';
}

/** Default Admin-controlled website settings */
function default_site_settings(): array
{
    return [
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
}

/**
 * Load all site settings from MySQL, auto-creating and seeding the table
 * if an existing database has not been upgraded yet.
 */
function site_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $defaults = default_site_settings();
    $pdo = db();

    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `site_settings` (
                  `setting_key` VARCHAR(80) NOT NULL,
                  `setting_value` TEXT NOT NULL,
                  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`setting_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            $ins = $pdo->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)');
            foreach ($defaults as $k => $v) {
                $ins->execute([$k, $v]);
            }
            $rows = [];
        } else {
            throw $e;
        }
    }

    $merged = $defaults;
    foreach ($rows as $row) {
        $merged[(string)$row['setting_key']] = (string)$row['setting_value'];
    }
    $cache = $merged;
    return $cache;
}

/** Get a single site setting value */
function setting(string $key, string $default = ''): string
{
    $all = site_settings();
    return $all[$key] ?? $default;
}

/** Persist one or more site settings to MySQL */
function save_site_settings(array $pairs): void
{
    $pdo = db();
    // Ensure table exists before writing
    site_settings();
    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach ($pairs as $k => $v) {
        $stmt->execute([(string)$k, (string)$v]);
    }
    site_settings(true);
}

/**
 * Resolve a published gallery image ID for Hero or About banners,
 * falling back to the first published gallery image if unset or unpublished.
 */
function resolve_published_image(int $preferredId): ?array
{
    $pdo = db();
    if ($preferredId > 0) {
        $stmt = $pdo->prepare('SELECT id, caption, alt_text FROM gallery_images WHERE id = ? AND published_at IS NOT NULL LIMIT 1');
        $stmt->execute([$preferredId]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
    }
    $fallback = $pdo->query('SELECT id, caption, alt_text FROM gallery_images WHERE published_at IS NOT NULL ORDER BY id ASC LIMIT 1')->fetch();
    return $fallback ?: null;
}

/** Enforce Admin-controlled Maintenance Mode on public pages */
function check_maintenance_mode(): void
{
    if (setting('maintenance_mode', '0') !== '1') {
        return;
    }

    $page = basename($_SERVER['PHP_SELF'] ?? '');
    if (
        $page === 'login.php' ||
        $page === 'logout.php' ||
        $page === 'image.php' ||
        $page === 'health.php' ||
        $page === 'setup.php' ||
        str_starts_with($page, 'admin')
    ) {
        return;
    }

    if (is_admin()) {
        return;
    }

    $brand = e(setting('site_name', 'EMS'));
    $phone = e(setting('contact_phone', '+94 11 234 5678'));
    $email = e(setting('contact_email', 'concierge@aurelia.test'));
    http_response_code(503);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . $brand . ' — Scheduled Maintenance</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">';
    $cssVer = @filemtime(__DIR__ . '/../assets/css/style.css') ?: 1;
    echo '<link rel="stylesheet" href="assets/css/style.css?v=' . (int)$cssVer . '"></head><body>';
    echo '<main class="container" style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem 1.5rem;">';
    echo '<div class="card" style="max-width:560px;width:100%;text-align:center;padding:3rem 2.25rem;">';
    echo '<p class="brand" style="display:inline-block;margin-bottom:1.25rem;">' . $brand . '</p>';
    echo '<p class="eyebrow">Scheduled Maintenance</p>';
    echo '<h1 style="font-size:2.2rem;">We will return shortly.</h1>';
    echo '<p class="muted">Our studio is updating our seasonal collections and event calendar. For urgent enquiries, please reach us at <strong>' . $phone . '</strong> or <a href="mailto:' . $email . '">' . $email . '</a>.</p>';
    echo '<div style="margin-top:1.75rem;"><a href="login.php" class="btn btn-outline btn-sm">Administrator Sign In</a></div>';
    echo '</div></main></body></html>';
    exit;
}

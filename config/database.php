<?php
declare(strict_types=1);

/**
 * MySQL Database Configuration (XAMPP compatible)
 * Default XAMPP credentials: user = 'root', password = ''
 */
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'luxury_events');
define('DB_USER', 'root');
define('DB_PASS', '');

/**
 * Returns a shared PDO instance connected to the luxury_events MySQL database.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Database Setup Required</title>';
        echo '<style>body{font-family:system-ui,sans-serif;background:#faf8f5;color:#18382c;padding:2rem;max-width:680px;margin:2rem auto;line-height:1.6}';
        echo '.box{background:#fff;border:1px solid #d9d2c5;border-radius:10px;padding:1.5rem}a{color:#18382c;font-weight:600}</style></head><body>';
        echo '<div class="box"><h1>Database Connection Needed</h1>';
        echo '<p>Could not connect to MySQL database <strong>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</strong>.</p>';
        echo '<p>1. Make sure <strong>MySQL</strong> is started in your XAMPP Control Panel.<br>';
        echo '2. Run <a href="setup.php">setup.php</a> once to automatically create the database, tables, and sample data (or import <code>database/schema.sql</code> in phpMyAdmin).</p>';
        echo '</div></body></html>';
        exit;
    }

    return $pdo;
}

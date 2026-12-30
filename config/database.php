<?php
declare(strict_types=1);

/**
 * Environment-aware MySQL Database Configuration.
 * Supports Railway MySQL variables, DATABASE_URL / MYSQL_URL, custom DB_* vars,
 * and falls back cleanly to local XAMPP defaults for development.
 */
if (!function_exists('env_value')) {
    function env_value(string $key, ?string $default = null): ?string
    {
        $val = getenv($key);
        if ($val === false) {
            if (array_key_exists($key, $_ENV)) {
                $val = (string)$_ENV[$key];
            } elseif (array_key_exists($key, $_SERVER)) {
                $val = (string)$_SERVER[$key];
            } else {
                return $default;
            }
        }
        $trimmed = trim((string)$val);
        return $trimmed === '' ? $default : $trimmed;
    }
}

if (!function_exists('is_production_env')) {
    function is_production_env(): bool
    {
        $appEnv = strtolower((string)env_value('APP_ENV', ''));
        if ($appEnv === 'production' || $appEnv === 'prod') {
            return true;
        }
        if (env_value('RAILWAY_ENVIRONMENT') !== null || env_value('RAILWAY_PROJECT_ID') !== null) {
            return true;
        }
        return false;
    }
}

if (!function_exists('resolve_db_config')) {
    /**
     * Resolve MySQL connection settings with priority:
     * 1. DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASS
     * 2. MYSQLHOST / MYSQLPORT / MYSQLDATABASE / MYSQLUSER / MYSQLPASSWORD (Railway MySQL plugin)
     * 3. MYSQL_URL / MYSQL_PUBLIC_URL / DATABASE_URL
     * 4. Local XAMPP fallback (non-production only)
     */
    function resolve_db_config(): array
    {
        $host = env_value('DB_HOST') ?? env_value('MYSQLHOST');
        $port = env_value('DB_PORT') ?? env_value('MYSQLPORT');
        $name = env_value('DB_NAME') ?? env_value('MYSQLDATABASE');
        $user = env_value('DB_USER') ?? env_value('MYSQLUSER');
        $pass = env_value('DB_PASS');
        if ($pass === null) {
            $passEnv = getenv('MYSQLPASSWORD');
            $pass = ($passEnv !== false) ? (string)$passEnv : null;
        }

        // Parse connection URL if individual host/db/user variables are not fully set
        $url = env_value('MYSQL_URL') ?? env_value('DATABASE_URL') ?? env_value('MYSQL_PUBLIC_URL');
        if ($url !== null) {
            $parts = parse_url($url);
            if (is_array($parts)) {
                $host = $host ?? ($parts['host'] ?? null);
                $port = $port ?? (isset($parts['port']) ? (string)$parts['port'] : null);
                if ($name === null && !empty($parts['path'])) {
                    $name = ltrim((string)$parts['path'], '/');
                }
                $user = $user ?? (isset($parts['user']) ? rawurldecode((string)$parts['user']) : null);
                if ($pass === null && isset($parts['pass'])) {
                    $pass = rawurldecode((string)$parts['pass']);
                }
            }
        }

        // Fallback to local XAMPP defaults when not running in production
        $host = $host ?? '127.0.0.1';
        $port = $port ?? '3306';
        $name = $name ?? 'luxury_events';
        $user = $user ?? 'root';
        $pass = $pass ?? '';

        return [
            'host' => $host,
            'port' => $port,
            'name' => $name,
            'user' => $user,
            'pass' => $pass,
        ];
    }
}

$__dbCfg = resolve_db_config();

define('DB_HOST', $__dbCfg['host']);
define('DB_PORT', $__dbCfg['port']);
define('DB_NAME', $__dbCfg['name']);
define('DB_USER', $__dbCfg['user']);
define('DB_PASS', $__dbCfg['pass']);

if (!function_exists('storage_base_dir')) {
    /**
     * Resolve persistent storage base directory.
     * Supports Railway Volume mount paths via STORAGE_PATH or RAILWAY_VOLUME_MOUNT_PATH.
     */
    function storage_base_dir(): string
    {
        $configured = env_value('STORAGE_PATH') ?? env_value('RAILWAY_VOLUME_MOUNT_PATH');
        if ($configured !== null) {
            return rtrim(str_replace('\\', '/', $configured), '/');
        }
        return str_replace('\\', '/', dirname(__DIR__) . '/storage');
    }
}

if (!function_exists('gallery_storage_dir')) {
    /**
     * Returns the gallery image storage directory with a trailing slash.
     */
    function gallery_storage_dir(): string
    {
        return storage_base_dir() . '/gallery/';
    }
}

/**
 * Returns a shared PDO instance connected to the MySQL database.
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
        error_log('[LEM DB ERROR] ' . $e->getMessage());
        http_response_code(503);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Service Unavailable</title>';
        echo '<style>body{font-family:system-ui,sans-serif;background:#faf8f5;color:#18382c;padding:2rem;max-width:680px;margin:2rem auto;line-height:1.6}';
        echo '.box{background:#fff;border:1px solid #d9d2c5;border-radius:10px;padding:1.5rem}a{color:#18382c;font-weight:600}</style></head><body>';
        echo '<div class="box"><h1>Database Connection Unavailable</h1>';
        if (is_production_env()) {
            echo '<p>The application is temporarily unable to connect to the database. Please try again shortly.</p>';
        } else {
            echo '<p>Could not connect to MySQL database <strong>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</strong>.</p>';
            echo '<p>1. Make sure <strong>MySQL</strong> is started in your local environment.<br>';
            echo '2. Run <a href="setup.php">setup.php</a> once to create the database, tables, and sample data (or import <code>database/schema.sql</code>).</p>';
        }
        echo '</div></body></html>';
        exit;
    }

    return $pdo;
}

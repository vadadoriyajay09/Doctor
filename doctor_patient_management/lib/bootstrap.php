<?php
declare(strict_types=1);

/** Loads config.php (or the file named in the APP_CONFIG environment variable). */
function config(string $key, $default = null)
{
    static $config = null;

    if ($config === null) {
        $file = getenv('APP_CONFIG') ?: dirname(__DIR__) . '/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('config.php is missing. Copy config.example.php to config.php and fill it in.');
        }
        $config = require $file;
    }

    $value = $config[$key] ?? null;
    return ($value === null || $value === '') ? $default : $value;
}

date_default_timezone_set((string) config('timezone', 'Asia/Kolkata'));

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

try {
    $pdo = new PDO(
        'mysql:host=' . config('db_host', 'localhost') . ';port=' . (int) config('db_port', 3306)
            . ';dbname=' . config('db_name', '') . ';charset=utf8mb4',
        (string) config('db_user', ''),
        (string) config('db_pass', ''),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    // Token dates and waiting times must use clinic time, whatever the server uses.
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Check the database settings in config.php.');
}

function db(): PDO
{
    global $pdo;
    return $pdo;
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/otp.php';
require_once __DIR__ . '/queue.php';
require_once __DIR__ . '/clinic.php';
require_once __DIR__ . '/appointments.php';

if (!defined('SKIP_CSRF')) {
    verify_csrf();
}

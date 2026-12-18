<?php
/**
 * Bootstrap: config, timezone, session, database (PDO) at mga karaniwang include.
 * Isinasama ito ng bawat page: require __DIR__ . '/inc/bootstrap.php';
 */
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');
mb_internal_encoding('UTF-8');
define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'Multi-School E-Grade System');
define('APP_VERSION', '1.9');

require_once __DIR__ . '/config_path.php';
$configFile = egrade_config_path(APP_ROOT);
if (!is_file($configFile)) {
    if (PHP_SAPI !== 'cli') {
        header('Location: setup.php');
    }
    exit("Wala pang config.php. Buksan ang setup.php para i-install ang system.\n");
}
$CONFIG = require $configFile;

error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');
ini_set('log_errors', '1');

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        global $CONFIG;
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $CONFIG['db_host'], (int)($CONFIG['db_port'] ?? 3306), $CONFIG['db_name']);
        $pdo = new PDO($dsn, $CONFIG['db_user'], $CONFIG['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}

/** Prepared statement helper. Lahat ng query ay dumadaan dito. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute(array_values($params));
    return $st;
}

/** "?, ?, ?" para sa IN (...) na may tamang bilang ng placeholder. */
function in_marks(array $values): string
{
    return implode(',', array_fill(0, count($values), '?'));
}

if (PHP_SAPI !== 'cli') {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('egrade');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/grading.php';
require __DIR__ . '/layout.php';

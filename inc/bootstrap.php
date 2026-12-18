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
define('APP_VERSION', '1.14.1');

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

/**
 * Kapag may bagong migration na hindi pa napapatakbo (hal. katatapos lang mag-deploy), huwag hayaang mag-error ang mga page:
 * ang SuperAdmin ay dinadala sa migrate.php; ang iba ay sinasabihang maghintay. Ang SuperAdmin pa rin ang nagpapatakbo ng upgrade.
 */
/** True kapag may migration file na hindi pa napapatakbo. False kapag wala pang talaan ng migration (dating daloy: setup.php / migrate.php). */
function upgrade_pending(): bool
{
    try {
        $nFiles = count(glob(APP_ROOT . '/install/migrations/*.sql') ?: []);
        return $nFiles > (int)db()->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/** Logout button (POST + CSRF) na walang kailangang stylesheet; gamit ng maintenance page at ng login.php. */
function logout_form(string $label = 'Mag-logout'): string
{
    return '<form method="post" action="logout.php" style="margin:0">' . csrf_field()
        . '<button style="font:inherit;font-weight:600;padding:10px 18px;border:0;border-radius:10px;background:#1e3a8a;color:#fff;cursor:pointer">' . h($label) . '</button></form>';
}

if (PHP_SAPI !== 'cli' && !in_array(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), ['migrate.php', 'login.php', 'logout.php', 'setup.php'], true) && upgrade_pending()) {
    $me = current_user();
    if ($me && is_admin($me)) {
        flash('May bagong upgrade ng database. Pindutin ang button sa ibaba para matapos ang update.', 'err');
        redirect('migrate.php');
    }
    http_response_code(503);
    header('Retry-After: 300');
    exit('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="refresh" content="60"><title>Ina-update ang system</title>'
        . '<body style="font-family:system-ui,sans-serif;background:#f8fafc;color:#1d293d;display:grid;place-items:center;min-height:100vh;margin:0">'
        . '<div style="max-width:440px;margin:16px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;text-align:center">'
        . '<h1 style="font-size:20px;color:#0f172b">Ina-update ang system</h1><p>May bagong bersyon na inilalagay. Ligtas ang lahat ng datos.</p>'
        . '<p><strong>Gaano katagal:</strong> karaniwang wala pang 5 minuto mula sa oras na pindutin ng SuperAdmin ang upgrade. Kusang susubok muli ang page na ito kada 1 minuto.</p>'
        . ($me
            ? '<p style="color:#62748e;font-size:14px">Naka-login ka bilang ' . h($me['full_name']) . '. Para sa SuperAdmin: mag-logout muna rito, tapos mag-login at pindutin ang "I-upgrade ang Database".</p>'
                . '<div style="display:flex;justify-content:center">' . logout_form() . '</div>'
            : '<p style="color:#62748e;font-size:14px">Para sa SuperAdmin: <a href="login.php">mag-login</a> at pindutin ang "I-upgrade ang Database".</p>')
        . '</div>');
}

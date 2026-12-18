<?php
/**
 * Unang pag-install: gumagawa ng config.php, mga table (install/schema.sql) at SuperAdmin account.
 * Hindi na gumagana kapag may SuperAdmin na.
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Manila');
session_name('egrade_setup');
session_start();
require __DIR__ . '/inc/helpers.php';
require __DIR__ . '/inc/migrate_lib.php';

require_once __DIR__ . '/inc/config_path.php';
$configFile = egrade_config_path(__DIR__);
$errors = [];
$done = false;

function setup_pdo(array $c): PDO
{
    return new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], $c['db_port'], $c['db_name']),
        $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

$installed = false;
if (is_file($configFile)) {
    try {
        $pdo = setup_pdo(require $configFile);
        $installed = (bool)$pdo->query("SHOW TABLES LIKE 'users'")->fetch()
            && (bool)$pdo->query("SELECT 1 FROM users WHERE role = 'superadmin' LIMIT 1")->fetch();
    } catch (Throwable $e) {
        $installed = false;
    }
}

if (!$installed && is_post()) {
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        $errors['form'] = 'Nag-expire ang form. I-refresh ang page at subukan muli.';
    }
    $c = [
        'db_host' => post_str('db_host') ?: 'localhost',
        'db_port' => (int)(post_str('db_port') ?: 3306),
        'db_name' => post_str('db_name'),
        'db_user' => post_str('db_user'),
        'db_pass' => (string)($_POST['db_pass'] ?? ''),
        'debug' => false,
    ];
    $username = strtolower(post_str('username', 60));
    $fullName = post_str('full_name', 150);
    $password = (string)($_POST['password'] ?? '');
    if ($c['db_name'] === '') { $errors['db_name'] = 'Ilagay ang pangalan ng database.'; }
    if ($c['db_user'] === '') { $errors['db_user'] = 'Ilagay ang user ng database.'; }
    if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) { $errors['username'] = 'Username: 3 o higit pang letra, numero, tuldok, - o _.'; }
    if ($fullName === '') { $errors['full_name'] = 'Ilagay ang buong pangalan.'; }
    if (strlen($password) < 10) { $errors['password'] = 'Password: hindi bababa sa 10 character.'; }
    if (!$errors) {
        try {
            $pdo = setup_pdo($c);
            run_sql_file($pdo, __DIR__ . '/install/schema.sql');
            ensure_migrations_table($pdo);
            foreach (array_keys(migration_files()) as $name) {
                mark_migration($pdo, $name);
            }
            if (!$pdo->query("SELECT 1 FROM users WHERE role = 'superadmin' LIMIT 1")->fetch()) {
                $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, 'superadmin')")
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName]);
            }
            if (!is_file($configFile)) {
                $ok = file_put_contents($configFile, "<?php\n// Ginawa ng setup.php. Huwag ibahagi ang file na ito.\nreturn " . var_export($c, true) . ";\n");
                if ($ok === false) {
                    throw new RuntimeException('Hindi maisulat ang config.php. Gawing writable ang folder o gumawa ng config.php mula sa config.sample.php.');
                }
            }
            $done = true;
        } catch (Throwable $e) {
            $errors['form'] = 'Hindi natuloy: ' . $e->getMessage();
        }
    }
}
?><!doctype html><html lang="fil"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup · E-Grade System</title><link rel="stylesheet" href="assets/style.css"></head><body>
<header class="topbar"><div class="topbar-in"><span class="brand"><span class="brand-mark">EG</span><span>E-Grade System · Setup</span></span></div></header>
<main style="max-width:640px">
<?php if ($installed): ?>
  <div class="card"><h1>Naka-install na</h1><p>May SuperAdmin na ang system. Para sa upgrade, mag-login at buksan ang <code>migrate.php</code>.</p><a class="btn" href="login.php">Mag-login</a></div>
<?php elseif ($done): ?>
  <div class="card"><h1>Tapos na ang pag-install</h1><p>Nagawa na ang mga table at ang SuperAdmin account.</p><a class="btn btn-gold" href="login.php">Mag-login</a></div>
<?php else: ?>
  <h1>I-install ang E-Grade System</h1>
  <?php if (isset($errors['form'])): ?><div class="flash flash-err"><?= h($errors['form']) ?></div><?php endif; ?>
  <form method="post" class="card" novalidate>
    <?= csrf_field() ?>
    <h2>Database (mula sa Hostinger hPanel &rarr; Databases)</h2>
    <div class="row">
      <label>Host<input type="text" name="db_host" value="<?= h($_POST['db_host'] ?? 'localhost') ?>"></label>
      <label>Port<input type="number" name="db_port" value="<?= h($_POST['db_port'] ?? '3306') ?>"></label>
    </div>
    <label>Pangalan ng database<input type="text" name="db_name" value="<?= h($_POST['db_name'] ?? '') ?>"><?= field_error($errors, 'db_name') ?></label>
    <div class="row">
      <label>User ng database<input type="text" name="db_user" value="<?= h($_POST['db_user'] ?? '') ?>"><?= field_error($errors, 'db_user') ?></label>
      <label>Password ng database<input type="password" name="db_pass" autocomplete="off"></label>
    </div>
    <h2 style="margin-top:1rem">SuperAdmin account</h2>
    <label>Buong pangalan<input type="text" name="full_name" value="<?= h($_POST['full_name'] ?? '') ?>"><?= field_error($errors, 'full_name') ?></label>
    <div class="row">
      <label>Username<input type="text" name="username" value="<?= h($_POST['username'] ?? '') ?>" autocomplete="username"><?= field_error($errors, 'username') ?></label>
      <label>Password (10+ character)<input type="password" name="password" autocomplete="new-password"><?= field_error($errors, 'password') ?></label>
    </div>
    <p style="margin-top:1rem"><button class="btn btn-gold">I-install</button></p>
  </form>
<?php endif; ?>
</main></body></html>

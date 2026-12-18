<?php
require __DIR__ . '/inc/bootstrap.php';

if ($me = current_user()) {
    if (!is_admin($me) && upgrade_pending()) {
        // Habang may nakabinbing upgrade, hindi makakapasok ang hindi SuperAdmin; bigyan ng paraan para makapag-logout sa halip na paikutin sa index.php
        page_header('Mag-login');
        echo '<div class="card" style="max-width:460px;margin:2rem auto;text-align:center"><h2>Ina-update ang system</h2>'
            . '<p>Naka-login ka bilang ' . h($me['full_name']) . '. Mag-logout para makapag-login ang SuperAdmin.</p>'
            . '<div style="display:flex;justify-content:center">' . logout_form() . '</div></div>';
        page_footer();
        exit;
    }
    redirect('index.php');
}
$error = '';
$username = '';
if (is_post()) {
    require_post_csrf();
    $username = strtolower(post_str('username', 60));
    $password = (string)($_POST['password'] ?? '');
    // Simpleng panangga sa paulit-ulit na hula: 8 mali sa loob ng 10 minuto kada session
    $fails = array_filter($_SESSION['login_fails'] ?? [], fn($t) => $t > time() - 600);
    if (count($fails) >= 8) {
        $error = 'Masyadong maraming maling subok. Maghintay ng 10 minuto.';
    } else {
        $u = q('SELECT id, password_hash, active FROM users WHERE username = ?', [$username])->fetch();
        if ($u && (int)$u['active'] === 1 && password_verify($password, $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION = ['uid' => (int)$u['id']];
            // Tandaan ang paaralan sa device na ito para lumabas ang pangalan at logo nito sa login page (ID lang ng paaralan, walang ibang datos)
            $sid = (int)q('SELECT school_id FROM users WHERE id = ?', [(int)$u['id']])->fetchColumn();
            if ($sid) { setcookie('egrade_school', (string)$sid, ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]); }
            redirect('index.php');
        }
        $fails[] = time();
        $error = 'Mali ang username o password.';
    }
    $_SESSION['login_fails'] = $fails;
}
page_header('Mag-login');
?>
<?php $ls = login_school(); $lsLogo = $ls ? school_logo_img((int)$ls['id'], 'Logo ng ' . $ls['name'], 'school-logo big') : ''; ?>
<div class="login-brand"><?= $lsLogo !== '' ? $lsLogo : '<span class="brand-mark">EG</span>' ?>
  <div><?= h($ls ? $ls['name'] : APP_NAME) ?></div>
  <small><?= $ls ? h(APP_NAME) . ($ls['motto'] !== '' ? ' · ' . h($ls['motto']) : '') : 'Class records at DepEd School Forms (SF1–SF10)' ?></small></div>
<div class="card" style="max-width:420px;margin:0 auto 2rem">
  <h1>Mag-login</h1>
  <?php if ($error !== ''): ?><div class="flash flash-err"><?= h($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label>Username<input type="text" name="username" value="<?= h($username) ?>" autocomplete="username" required autofocus></label>
    <label style="margin-top:.6rem">Password<input type="password" name="password" autocomplete="current-password" required></label>
    <p style="margin-top:1rem"><button class="btn btn-gold" style="width:100%">Mag-login</button></p>
  </form>
</div>
<?php page_footer();

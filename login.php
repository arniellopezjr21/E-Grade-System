<?php
require __DIR__ . '/inc/bootstrap.php';

if (current_user()) {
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
            redirect('index.php');
        }
        $fails[] = time();
        $error = 'Mali ang username o password.';
    }
    $_SESSION['login_fails'] = $fails;
}
page_header('Mag-login');
?>
<div class="login-brand"><span class="brand-mark">EG</span><div><?= h(APP_NAME) ?></div><small>Class records at DepEd School Forms (SF1–SF10)</small></div>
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

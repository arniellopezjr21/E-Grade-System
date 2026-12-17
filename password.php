<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
$errors = [];
if (is_post()) {
    require_post_csrf();
    $row = q('SELECT password_hash FROM users WHERE id = ?', [$u['id']])->fetch();
    $new = (string)($_POST['new'] ?? '');
    if (!password_verify((string)($_POST['current'] ?? ''), $row['password_hash'])) {
        $errors['current'] = 'Mali ang kasalukuyang password.';
    }
    if (strlen($new) < 10) {
        $errors['new'] = 'Hindi bababa sa 10 character ang bagong password.';
    } elseif ($new !== (string)($_POST['again'] ?? '')) {
        $errors['again'] = 'Hindi magkapareho ang dalawang bagong password.';
    }
    if (!$errors) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        flash('Napalitan na ang password.');
        redirect('index.php');
    }
}
page_header('Palitan ang Password');
?>
<div class="card" style="max-width:460px">
  <h1>Palitan ang Password</h1>
  <form method="post">
    <?= csrf_field() ?>
    <label>Kasalukuyang password<input type="password" name="current" autocomplete="current-password"><?= field_error($errors, 'current') ?></label>
    <label style="margin-top:.6rem">Bagong password<input type="password" name="new" autocomplete="new-password"><?= field_error($errors, 'new') ?></label>
    <label style="margin-top:.6rem">Ulitin ang bagong password<input type="password" name="again" autocomplete="new-password"><?= field_error($errors, 'again') ?></label>
    <p style="margin-top:1rem"><button class="btn">I-save</button></p>
  </form>
</div>
<?php page_footer();

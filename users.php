<?php
/** Mga User (SuperAdmin): mga teacher at school head. SuperAdmin lang ang gumagawa ng school head. */
require __DIR__ . '/inc/bootstrap.php';
$me = require_admin();

$errors = [];
$editId = (int)($_GET['edit'] ?? 0);
$form = null;
$roles = ['teacher' => 'Teacher', 'school_head' => 'School Head', 'superadmin' => 'SuperAdmin'];
$schools = q('SELECT id, name, level FROM schools ORDER BY name')->fetchAll();
$schoolOpts = array_column($schools, 'name', 'id');

if (is_post()) {
    require_post_csrf();
    $editId = (int)($_POST['id'] ?? 0);
    $form = ['username' => strtolower(post_str('username', 60)), 'full_name' => post_str('full_name', 150),
        'role' => post_str('role'), 'school_id' => (int)($_POST['school_id'] ?? 0), 'active' => isset($_POST['active']) ? 1 : 0];
    $password = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[a-z0-9._-]{3,60}$/', $form['username'])) { $errors['username'] = '3 o higit pang letra, numero, tuldok, - o _.'; }
    elseif (q('SELECT 1 FROM users WHERE username = ? AND id <> ?', [$form['username'], $editId])->fetch()) { $errors['username'] = 'May gumagamit na ng username na ito.'; }
    if ($form['full_name'] === '') { $errors['full_name'] = 'Ilagay ang buong pangalan.'; }
    if (!isset($roles[$form['role']])) { $errors['role'] = 'Pumili ng role.'; }
    if ($form['role'] !== 'superadmin' && !isset($schoolOpts[$form['school_id']])) { $errors['school_id'] = 'Pumili ng paaralan.'; }
    if ($form['role'] === 'school_head' && isset($schoolOpts[$form['school_id']])) {
        $lvl = array_column($schools, 'level', 'id')[$form['school_id']];
        if ($lvl !== 'k12') { $errors['role'] = 'Para lang sa K-12 na paaralan ang School Head.'; }
    }
    if ((!$editId || $password !== '') && strlen($password) < 10) { $errors['password'] = 'Hindi bababa sa 10 character.'; }
    if ($editId === (int)$me['id'] && ($form['role'] !== 'superadmin' || !$form['active'])) { $errors['role'] = 'Hindi mo puwedeng alisin ang sarili mong SuperAdmin access.'; }
    if (!$errors) {
        $schoolId = $form['role'] === 'superadmin' ? null : $form['school_id'];
        if ($editId) {
            q('UPDATE users SET username=?, full_name=?, role=?, school_id=?, active=? WHERE id=?', [$form['username'], $form['full_name'], $form['role'], $schoolId, $form['active'], $editId]);
            if ($password !== '') {
                q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($password, PASSWORD_DEFAULT), $editId]);
            }
        } else {
            q('INSERT INTO users (username, password_hash, full_name, role, school_id, active) VALUES (?,?,?,?,?,?)',
                [$form['username'], password_hash($password, PASSWORD_DEFAULT), $form['full_name'], $form['role'], $schoolId, $form['active']]);
            // Ikabit sa Personnel profile na kapangalan sa parehong paaralan, kung meron at wala pang account.
            $newId = (int)db()->lastInsertId();
            if ($schoolId) {
                foreach (q('SELECT id, full_name FROM personnel WHERE school_id = ? AND user_id IS NULL', [$schoolId])->fetchAll() as $p) {
                    if (mb_strtolower(name_from_listing($p['full_name'])) === mb_strtolower($form['full_name'])) {
                        q('UPDATE personnel SET user_id = ? WHERE id = ?', [$newId, $p['id']]);
                        break;
                    }
                }
            }
        }
        flash('Na-save ang user.');
        redirect('users.php');
    }
}
if ($form === null && $editId) {
    $form = q('SELECT * FROM users WHERE id = ?', [$editId])->fetch();
    if (!$form) { abort(404, 'Walang ganitong user.'); }
}
if ($form === null && isset($_GET['add'])) {
    $form = ['username' => '', 'full_name' => '', 'role' => 'teacher', 'school_id' => 0, 'active' => 1];
}

page_header('Mga User');
if ($form !== null) {
    echo '<h1>' . ($editId ? 'I-edit ang User' : 'Magdagdag ng User') . '</h1>';
    ?>
    <form method="post" class="card" novalidate>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$editId ?>">
      <div class="row">
        <?php
        // Mga mungkahi: mga nasa Personnel na wala pang account. Pagpili, kusang mapipili ang paaralan.
        $sug = [];
        foreach (q('SELECT p.full_name, p.school_id, p.position, s.name AS school_name FROM personnel p JOIN schools s ON s.id = p.school_id WHERE p.user_id IS NULL ORDER BY p.full_name')->fetchAll() as $p) {
            $sug[] = ['value' => name_from_listing($p['full_name']), 'label' => trim($p['position'] . ' · ' . $p['school_name'], ' ·'), 'data' => ['school' => $p['school_id']]];
        }
        ?>
        <label>Buong pangalan<input type="text" name="full_name" id="f-fullname" list="dl-fullname" autocomplete="off" placeholder="Mag-type o pumili mula sa Personnel" value="<?= h($form['full_name']) ?>"><?= field_error($errors, 'full_name') ?></label>
        <?= name_datalist('dl-fullname', $sug) ?>
        <label>Username<input type="text" name="username" value="<?= h($form['username']) ?>" autocomplete="off"><?= field_error($errors, 'username') ?></label>
      </div>
      <div class="row" style="margin-top:.6rem">
        <label>Role<select name="role"><?= options($roles, $form['role']) ?></select><?= field_error($errors, 'role') ?></label>
        <label>Paaralan<select name="school_id" id="f-school"><?= options($schoolOpts, $form['school_id'], true) ?></select><?= field_error($errors, 'school_id') ?></label>
        <label><?= $editId ? 'Bagong password (iwanang blangko kung hindi papalitan)' : 'Password (10+ character)' ?><input type="password" name="password" autocomplete="new-password"><?= field_error($errors, 'password') ?></label>
      </div>
      <label class="check" style="margin-top:.6rem"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>> Aktibo (nakakapag-login)</label>
      <p style="margin-top:1rem" class="actions"><button class="btn btn-gold">I-save</button><a class="btn btn-light" href="users.php">Kanselahin</a></p>
    </form>
    <script>
    document.getElementById('f-fullname').addEventListener('change', function () {
      var v = this.value, school = document.getElementById('f-school');
      document.querySelectorAll('#dl-fullname option').forEach(function (o) { if (o.value === v && o.dataset.school) { school.value = o.dataset.school; } });
    });
    </script>
    <?php
} else {
    $rows = q('SELECT u.*, s.name AS school_name FROM users u LEFT JOIN schools s ON s.id = u.school_id ORDER BY u.role, u.full_name')->fetchAll();
    echo '<div class="head-row"><h1>Mga User</h1><a class="btn btn-gold" href="users.php?add=1">Magdagdag</a></div>';
    echo '<div class="table-wrap"><table><tr><th>Pangalan</th><th>Username</th><th>Role</th><th>Paaralan</th><th>Kalagayan</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . h($r['full_name']) . '</td><td>' . h($r['username']) . '</td><td><span class="tag' . ($r['role'] !== 'teacher' ? ' tag-gold' : '') . '">' . h($roles[$r['role']]) . '</span></td><td>' . h($r['school_name'] ?? '—') . '</td><td>' . ($r['active'] ? '<span class="tag tag-ok">Aktibo</span>' : '<span class="tag tag-err">Naka-off</span>') . '</td><td><a class="btn btn-light btn-sm" href="users.php?edit=' . (int)$r['id'] . '">I-edit</a></td></tr>';
    }
    echo '</table></div>';
}
page_footer();

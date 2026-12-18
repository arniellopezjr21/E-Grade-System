<?php
/** Personnel (SuperAdmin; School Head para sa sariling paaralan): profile at teaching load para sa SF7. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$u = require_login();
if (!is_admin($u) && !(is_school_head($u) && user_has_k12($u))) {
    abort(403, 'Para lang ito sa SuperAdmin at School Head.');
}
$schools = schools_for_user($u, 'k12');
$schoolOpts = array_column($schools, 'name', 'id');
$cats = ['teaching' => 'Teaching', 'teaching_related' => 'Teaching-Related', 'non_teaching' => 'Non-Teaching'];
$errors = [];
$form = null;
$editId = (int)($_GET['edit'] ?? $_POST['id'] ?? 0);
$own = function (int $id) use ($schoolOpts): array {
    $p = q('SELECT * FROM personnel WHERE id = ?', [$id])->fetch();
    if (!$p) { abort(404, 'Walang ganitong personnel.'); }
    if (!isset($schoolOpts[$p['school_id']])) { abort(403, 'Hindi sa paaralan mo ang personnel na ito.'); }
    return $p;
};
$current = $editId ? $own($editId) : null;

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    if ($action === 'delete' && $current) {
        q('DELETE FROM personnel WHERE id = ?', [$editId]);
        flash('Binura ang personnel.');
        redirect('personnel.php');
    }
    if ($action === 'add_load' && $current) {
        $subject = post_str('subject', 120);
        $from = post_str('time_from');
        $to = post_str('time_to');
        $mins = post_str('minutes_per_week');
        $okTime = fn(string $t) => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
        if ($subject === '') { $errors['subject'] = 'Ilagay ang subject at grade/section.'; }
        if (!$okTime($from) || !$okTime($to) || $to <= $from) { $errors['time'] = 'Ilagay ang wastong oras (mula at hanggang).'; }
        if (!ctype_digit($mins) || $mins > 3000) { $errors['minutes_per_week'] = 'Bilang ng minuto kada linggo (0 hanggang 3000).'; }
        if (!$errors) {
            q('INSERT INTO personnel_loads (personnel_id, subject, days, time_from, time_to, minutes_per_week) VALUES (?,?,?,?,?,?)', [$editId, $subject, post_str('days', 20) ?: 'M-F', $from, $to, (int)$mins]);
            flash('Naidagdag ang teaching load.');
            redirect('personnel.php?edit=' . $editId);
        }
    } elseif ($action === 'delete_load' && $current) {
        q('DELETE FROM personnel_loads WHERE id = ? AND personnel_id = ?', [(int)($_POST['load_id'] ?? 0), $editId]);
        flash('Inalis ang teaching load.');
        redirect('personnel.php?edit=' . $editId);
    } elseif ($action === 'save') {
        $form = ['school_id' => (int)($_POST['school_id'] ?? 0), 'user_id' => (int)($_POST['user_id'] ?? 0), 'full_name' => post_str('full_name', 150),
            'employee_no' => post_str('employee_no', 30), 'sex' => post_str('sex') === 'M' ? 'M' : 'F', 'category' => post_str('category'),
            'position' => post_str('position', 80), 'appointment' => post_str('appointment', 60), 'fund_source' => post_str('fund_source', 60),
            'highest_degree' => post_str('highest_degree', 100), 'major' => post_str('major', 80), 'minor' => post_str('minor', 80),
            'ancillary' => post_str('ancillary', 200), 'remarks' => post_str('remarks', 200)];
        if (!isset($schoolOpts[$form['school_id']])) { $errors['school_id'] = 'Pumili ng paaralan.'; }
        if ($form['full_name'] === '') { $errors['full_name'] = 'Ilagay ang pangalan (Apelyido, Pangalan, M.I.).'; }
        if (!isset($cats[$form['category']])) { $errors['category'] = 'Pumili ng uri.'; }
        if ($form['position'] === '') { $errors['position'] = 'Ilagay ang posisyon.'; }
        if ($form['user_id']) {
            if (!q('SELECT 1 FROM users WHERE id = ? AND school_id = ?', [$form['user_id'], $form['school_id']])->fetch()) { $errors['user_id'] = 'Hindi user ng paaralang ito.'; }
            elseif (q('SELECT 1 FROM personnel WHERE user_id = ? AND id <> ?', [$form['user_id'], $editId])->fetch()) { $errors['user_id'] = 'May profile na ang user na ito.'; }
        }
        if (!$errors) {
            $cols = array_keys($form);
            $vals = array_values($form);
            $vals[1] = $form['user_id'] ?: null;
            if ($editId) {
                q('UPDATE personnel SET ' . implode(' = ?, ', $cols) . ' = ? WHERE id = ?', [...$vals, $editId]);
            } else {
                q('INSERT INTO personnel (' . implode(', ', $cols) . ') VALUES (?' . str_repeat(',?', count($cols) - 1) . ')', $vals);
                $editId = (int)db()->lastInsertId();
            }
            flash('Na-save ang profile. Idagdag ang teaching load sa ibaba.');
            redirect('personnel.php?edit=' . $editId);
        }
    }
}
if ($form === null && $current) { $form = $current; }
if ($form === null && isset($_GET['add'])) {
    $form = ['school_id' => count($schools) === 1 ? (int)$schools[0]['id'] : 0, 'user_id' => 0, 'full_name' => '', 'employee_no' => '', 'sex' => 'F', 'category' => 'teaching',
        'position' => '', 'appointment' => 'Permanent', 'fund_source' => 'National', 'highest_degree' => '', 'major' => '', 'minor' => '', 'ancillary' => '', 'remarks' => ''];
}

page_header('Personnel');
if ($form !== null) {
    $ids = array_keys($schoolOpts);
    $users = $ids ? q("SELECT id, full_name, school_id FROM users WHERE role <> 'superadmin' AND school_id IN (" . in_marks($ids) . ') ORDER BY full_name', $ids)->fetchAll() : [];
    $t = fn(string $k, string $label, string $ph = '') => '<label>' . h($label) . '<input type="text" name="' . $k . '" value="' . h($form[$k]) . '" placeholder="' . h($ph) . '">' . field_error($errors, $k) . '</label>';
    echo '<div class="head-row"><h1>' . ($editId ? 'I-edit ang Personnel' : 'Magdagdag ng Personnel') . '</h1><a class="btn btn-light" href="personnel.php">&larr; Personnel</a></div>';
    ?>
    <form method="post" class="card" novalidate>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$editId ?>"><input type="hidden" name="action" value="save">
      <div class="row">
        <label style="flex:2 1 220px">Paaralan<select name="school_id" id="f-school"><?= options($schoolOpts, $form['school_id'], count($schoolOpts) !== 1) ?></select><?= field_error($errors, 'school_id') ?></label>
        <label style="flex:2 1 220px">Account sa system (kung meron)<select name="user_id" id="f-user"><option value="0">— Walang account —</option>
          <?php foreach ($users as $x) { echo '<option value="' . (int)$x['id'] . '"' . selected($x['id'], $form['user_id']) . '>' . h($x['full_name'] . (count($schoolOpts) > 1 ? ' — ' . $schoolOpts[$x['school_id']] : '')) . '</option>'; } ?></select><?= field_error($errors, 'user_id') ?></label>
      </div>
      <?php
      // Mga mungkahi: mga user na wala pang Personnel profile. Pagpili, kusang mapipili ang account at paaralan.
      $taken = array_flip(array_map('intval', q('SELECT user_id FROM personnel WHERE user_id IS NOT NULL AND id <> ?', [$editId])->fetchAll(PDO::FETCH_COLUMN)));
      $sug = [];
      // Kasama rin ang SuperAdmin bilang pangalan lang (walang ikakabit na account dahil wala siyang paaralan).
      if (is_admin($u)) {
          foreach (q("SELECT full_name FROM users WHERE role = 'superadmin' AND active = 1 ORDER BY full_name")->fetchAll(PDO::FETCH_COLUMN) as $n) { $sug[] = ['value' => name_to_listing($n), 'label' => 'SuperAdmin']; }
      }
      foreach ($users as $x) {
          if (!isset($taken[(int)$x['id']])) { $sug[] = ['value' => name_to_listing($x['full_name']), 'label' => $schoolOpts[$x['school_id']], 'data' => ['user' => $x['id'], 'school' => $x['school_id']]]; }
      }
      ?>
      <div class="row" style="margin-top:.6rem"><label>Pangalan (Apelyido, Pangalan, M.I.)<input type="text" name="full_name" id="f-fullname" list="dl-fullname" autocomplete="off" placeholder="Mag-type o pumili mula sa mga user" value="<?= h($form['full_name']) ?>"><?= field_error($errors, 'full_name') ?></label><?= name_datalist('dl-fullname', $sug) ?><?= $t('employee_no', 'Employee No. o TIN') ?>
        <label>Kasarian<select name="sex"><?= options(['F' => 'Babae', 'M' => 'Lalaki'], $form['sex']) ?></select></label>
        <label>Uri<select name="category"><?= options($cats, $form['category']) ?></select><?= field_error($errors, 'category') ?></label></div>
      <div class="row" style="margin-top:.6rem"><?= $t('position', 'Posisyon / Designation', 'hal. Teacher I') ?><?= $t('appointment', 'Nature of Appointment', 'Permanent, Contractual, Substitute') ?><?= $t('fund_source', 'Fund Source', 'National, Local School Board, PTA') ?></div>
      <div class="row" style="margin-top:.6rem"><?= $t('highest_degree', 'Pinakamataas na natapos', 'hal. BSEd, MAEd') ?><?= $t('major', 'Major / Specialization') ?><?= $t('minor', 'Minor') ?></div>
      <div class="row" style="margin-top:.6rem"><?= $t('ancillary', 'Iba pang tungkulin (ancillary)', 'hal. Guidance Coordinator') ?><?= $t('remarks', 'Remarks', 'hal. On leave, detailed sa...') ?></div>
      <p style="margin-top:1rem"><button class="btn btn-gold">I-save</button></p>
    </form>
    <script>
    document.getElementById('f-fullname').addEventListener('change', function () {
      var v = this.value;
      document.querySelectorAll('#dl-fullname option').forEach(function (o) {
        if (o.value === v && o.dataset.user) { document.getElementById('f-school').value = o.dataset.school; document.getElementById('f-user').value = o.dataset.user; }
      });
    });
    </script>
    <?php if ($editId):
        $loads = q('SELECT * FROM personnel_loads WHERE personnel_id = ? ORDER BY time_from', [$editId])->fetchAll(); ?>
      <div class="card"><h2>Mga subject at daily program</h2>
        <div class="table-wrap"><table><tr><th>Subject (may Grade at Section)</th><th>Araw</th><th>Mula</th><th>Hanggang</th><th class="num">Minuto kada linggo</th><th></th></tr>
          <?php foreach ($loads as $l): ?><tr><td><?= h($l['subject']) ?></td><td><?= h($l['days']) ?></td><td><?= h(substr((string)$l['time_from'], 0, 5)) ?></td><td><?= h(substr((string)$l['time_to'], 0, 5)) ?></td><td class="num"><?= (int)$l['minutes_per_week'] ?></td>
            <td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $editId ?>"><input type="hidden" name="action" value="delete_load"><input type="hidden" name="load_id" value="<?= (int)$l['id'] ?>"><button class="btn btn-danger btn-sm">Alisin</button></form></td></tr><?php endforeach; ?>
          <?php if (!$loads): ?><tr><td colspan="6" class="empty">Wala pang teaching load.</td></tr><?php endif; ?>
          <?php if ($loads): ?><tr><td colspan="4"><strong>Kabuuan</strong></td><td class="num"><strong><?= array_sum(array_column($loads, 'minutes_per_week')) ?></strong></td><td></td></tr><?php endif; ?>
        </table></div>
        <form method="post" style="margin-top:.8rem" novalidate>
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $editId ?>"><input type="hidden" name="action" value="add_load">
          <div class="row">
            <label style="flex:2 1 220px">Subject at section<input type="text" name="subject" value="<?= h($_POST['subject'] ?? '') ?>" placeholder="hal. Math 7 - Rizal"><?= field_error($errors, 'subject') ?></label>
            <label>Araw<input type="text" name="days" value="<?= h($_POST['days'] ?? 'M-F') ?>"></label>
            <label>Mula<input type="time" name="time_from" value="<?= h($_POST['time_from'] ?? '') ?>"></label>
            <label>Hanggang<input type="time" name="time_to" value="<?= h($_POST['time_to'] ?? '') ?>"><?= field_error($errors, 'time') ?></label>
            <label>Minuto kada linggo<input type="number" name="minutes_per_week" value="<?= h($_POST['minutes_per_week'] ?? '') ?>"><?= field_error($errors, 'minutes_per_week') ?></label>
            <div class="fit"><button class="btn">Magdagdag</button></div>
          </div>
        </form>
      </div>
      <form method="post" data-confirm="Burahin ang personnel na ito at ang teaching load niya?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $editId ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-danger btn-sm">Burahin ang personnel na ito</button></form>
    <?php endif;
} else {
    $ids = array_keys($schoolOpts);
    $rows = $ids ? q('SELECT p.*, s.name AS school_name, (SELECT COALESCE(SUM(minutes_per_week), 0) FROM personnel_loads l WHERE l.personnel_id = p.id) AS mins
                      FROM personnel p JOIN schools s ON s.id = p.school_id WHERE p.school_id IN (' . in_marks($ids) . ') ORDER BY s.name, p.full_name', $ids)->fetchAll() : [];
    echo '<div class="head-row"><h1>Personnel</h1><div class="actions"><a class="btn btn-gold" href="personnel.php?add=1">Magdagdag</a>';
    foreach ($schools as $s) { echo '<a class="btn btn-light" href="sf7.php?school=' . (int)$s['id'] . '">SF7' . (count($schools) > 1 ? ' · ' . h($s['name']) : '') . '</a>'; }
    echo '</div></div><div class="table-wrap"><table><tr><th>Pangalan</th><th>Posisyon</th><th>Uri</th><th>Appointment / Fund source</th>' . (is_admin($u) ? '<th>Paaralan</th>' : '') . '<th class="num">Minuto kada linggo</th><th></th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . h($r['full_name']) . '<div class="muted small">' . h($r['employee_no']) . '</div></td><td>' . h($r['position']) . '</td><td><span class="tag">' . h($cats[$r['category']]) . '</span></td><td>' . h(trim($r['appointment'] . ' / ' . $r['fund_source'], ' /')) . '</td>' . (is_admin($u) ? '<td>' . h($r['school_name']) . '</td>' : '') . '<td class="num">' . (int)$r['mins'] . '</td><td><a class="btn btn-light btn-sm" href="personnel.php?edit=' . (int)$r['id'] . '">I-edit</a></td></tr>';
    }
    if (!$rows) { echo '<tr><td colspan="7" class="empty">Wala pang personnel. Pindutin ang "Magdagdag".</td></tr>'; }
    echo '</table></div>';
}
page_footer();

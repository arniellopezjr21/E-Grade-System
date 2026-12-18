<?php
/** Tala ng pag-uugali (behavior / anecdotal log) ng mga learner ng section. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$u = current_user();
$sid = (int)$section['id'];
$cats = ['positive' => ['Mabuting gawa', 'tag-ok'], 'concern' => ['Dapat bantayan', 'tag-warn'], 'incident' => ['Insidente', 'tag-err'], 'note' => ['Tala', 'tag-gold']];
$learners = section_learners($sid);
$byId = array_column($learners, null, 'id');
$errors = [];
$filter = (int)($_GET['student'] ?? 0);
if ($filter && !isset($byId[$filter])) { $filter = 0; }

if (is_post()) {
    require_post_csrf();
    if (post_str('action') === 'delete') {
        $log = q('SELECT * FROM behavior_logs WHERE id = ? AND section_id = ?', [(int)($_POST['log_id'] ?? 0), $sid])->fetch();
        if (!$log) { abort(404, 'Walang ganitong tala sa section na ito.'); }
        q('DELETE FROM behavior_logs WHERE id = ?', [$log['id']]);
        flash('Binura ang tala.');
        redirect('advisory_behavior.php?section=' . $sid . ($filter ? '&student=' . $filter : ''));
    }
    $st = (int)($_POST['student_id'] ?? 0);
    $date = valid_date(post_str('log_date'));
    $cat = post_str('category');
    $note = post_str('note', 600);
    if (!isset($byId[$st])) { $errors['student_id'] = 'Pumili ng learner ng section na ito.'; }
    if (!$date || $date > date('Y-m-d')) { $errors['log_date'] = 'Ilagay ang wastong petsa (hindi sa hinaharap).'; }
    if (!isset($cats[$cat])) { $errors['category'] = 'Pumili ng uri.'; }
    if ($note === '') { $errors['note'] = 'Isulat ang nangyari.'; }
    if (!$errors) {
        q('INSERT INTO behavior_logs (section_id, student_id, log_date, category, note, action_taken, created_by, created_by_name) VALUES (?,?,?,?,?,?,?,?)', [$sid, $st, $date, $cat, $note, post_str('action_taken', 300), $u['id'], $u['full_name']]);
        flash('Naidagdag ang tala.');
        redirect('advisory_behavior.php?section=' . $sid . ($filter ? '&student=' . $filter : ''));
    }
}
$logs = q('SELECT b.*, st.last_name, st.first_name, st.middle_name, st.name_ext FROM behavior_logs b JOIN students st ON st.id = b.student_id WHERE b.section_id = ?' . ($filter ? ' AND b.student_id = ?' : '') . ' ORDER BY b.log_date DESC, b.id DESC LIMIT 500', $filter ? [$sid, $filter] : [$sid])->fetchAll();
$opts = [];
foreach ($learners as $l) { $opts[(int)$l['id']] = person_name($l); }

page_header('Behavior · ' . section_title($section));
advisory_nav($section, 'advisory_behavior.php');
?>
<form method="post" class="card no-print" novalidate>
  <h2><?= icon('plus') ?> Bagong tala</h2>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>">
  <div class="row">
    <label style="flex:2 1 220px">Learner<select name="student_id"><?= options($opts, $_POST['student_id'] ?? $filter, true) ?></select><?= field_error($errors, 'student_id') ?></label>
    <label>Petsa<input type="date" name="log_date" value="<?= h($_POST['log_date'] ?? date('Y-m-d')) ?>"><?= field_error($errors, 'log_date') ?></label>
    <label>Uri<select name="category"><?= options(array_map(fn($c) => $c[0], $cats), $_POST['category'] ?? 'note') ?></select><?= field_error($errors, 'category') ?></label>
  </div>
  <label style="margin-top:.6rem">Ano ang nangyari<textarea name="note" rows="2" maxlength="600"><?= h($_POST['note'] ?? '') ?></textarea><?= field_error($errors, 'note') ?></label>
  <label style="margin-top:.6rem">Ginawang hakbang (opsyonal)<input type="text" name="action_taken" maxlength="300" value="<?= h($_POST['action_taken'] ?? '') ?>" placeholder="hal. Kinausap ang magulang"></label>
  <p class="actions" style="margin-top:.8rem"><button class="btn"><?= icon('check') ?> I-save ang tala</button></p>
</form>
<form method="get" class="actions no-print" style="margin-bottom:.8rem"><input type="hidden" name="section" value="<?= $sid ?>">
  <select name="student" style="width:auto" onchange="this.form.submit()" aria-label="Salain ayon sa learner"><option value="0">Lahat ng learner</option><?= options($opts, $filter) ?></select>
  <button type="button" class="btn btn-light" onclick="window.print()"><?= icon('print') ?> I-print</button></form>
<?php
if (!$logs) {
    empty_state('Wala pang tala', 'Dito itinatala ang mabubuting gawa, mga dapat bantayan, at mga insidente ng bawat learner.', '', 'file');
} else {
    echo '<div class="table-wrap"><table><tr><th>Petsa</th><th>Learner</th><th>Uri</th><th>Tala</th><th>Ginawang hakbang</th><th>Nagtala</th><th class="no-print"></th></tr>';
    foreach ($logs as $r) {
        [$cl, $cc] = $cats[$r['category']] ?? $cats['note'];
        echo '<tr><td>' . h(fmt_date($r['log_date'])) . '</td><td><a href="learner_record.php?section=' . $sid . '&student=' . (int)$r['student_id'] . '">' . h(person_name($r)) . '</a></td><td><span class="tag ' . $cc . '">' . h($cl) . '</span></td><td>' . nl2br(h($r['note'])) . '</td><td>' . h($r['action_taken']) . '</td><td>' . h($r['created_by_name']) . '</td>'
            . '<td class="no-print"><form method="post" class="inline" data-confirm="Burahin ang talang ito?">' . csrf_field() . '<input type="hidden" name="section" value="' . $sid . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="log_id" value="' . (int)$r['id'] . '"><button class="btn btn-danger btn-sm" aria-label="Burahin">' . icon('trash') . '</button></form></td></tr>';
    }
    echo '</table></div>';
}
page_footer();

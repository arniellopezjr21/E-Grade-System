<?php
/** Tab na Subjects ng isang section: bawat subject ay may sariling class record, subject teacher at bigat. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/class_lib.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));   // admin, head, o adviser ng section
$u = current_user();
$sid = (int)$section['id'];
$grade = (string)$section['grade_level'];
$shs = is_shs($grade);
$canPick = in_array($section['my_role'], ['admin', 'head'], true);
$areas = learning_area_options($grade);
$teachers = q("SELECT id, full_name FROM users WHERE school_id = ? AND active = 1 AND role <> 'superadmin' ORDER BY full_name", [$section['school_id']])->fetchAll(PDO::FETCH_KEY_PAIR);
$errors = [];

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    if ($action === 'add_subject') {
        $area = post_str('learning_area', 80);
        $sem = $shs && in_array(post_str('semester'), ['1', '2'], true) ? (int)post_str('semester') : null;
        $owner = $canPick ? (int)($_POST['teacher_id'] ?? 0) : (int)$u['id'];
        $useAdviser = isset($_POST['use_adviser']);
        $tname = $useAdviser ? (string)($section['adviser_name'] ?? '') : post_str('subject_teacher', 150);
        if ($area === '') { $errors['learning_area'] = 'Pumili o mag-type ng subject.'; }
        elseif (!$shs && !in_array($area, $areas, true)) { $errors['learning_area'] = 'Pumili mula sa listahan.'; }
        if ($shs && $sem === null) { $errors['semester'] = 'Pumili ng semester.'; }
        if (!isset($teachers[$owner])) { $errors['teacher_id'] = 'Pumili ng account ng teacher na hahawak ng class record.'; }
        if (!$errors && q('SELECT 1 FROM classes WHERE section_id = ? AND learning_area = ?' . ($sem ? ' AND (semester IS NULL OR semester = ' . $sem . ')' : ''), [$sid, $area])->fetch()) {
            $errors['learning_area'] = 'May ganito nang subject sa section na ito.';
        }
        if (!$errors) {
            // Bagong subject lang ang binibigyan ng preset na bigat ng DepEd; hindi ginagalaw ang mga dati nang klase
            $preset = preset_for_subject($area, $grade);
            $w = $preset ? weight_presets()[$preset] : null;
            $weights = $w ? json_encode(['ww' => $w[1], 'pt' => $w[2], 'ex' => $w[3]]) : null;
            q('INSERT INTO classes (school_id, teacher_id, school_year, subject, grade_level, section_label, semester, section_id, learning_area, weights, subject_teacher) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$section['school_id'], $owner, $section['school_year'], $area . (ctype_digit($grade) && !$shs ? ' ' . $grade : ''), $grade, $section['name'], $sem, $sid, $area, $weights, $tname]);
            [$added] = sync_class_with_section((int)db()->lastInsertId(), $sid);
            flash('Naidagdag ang ' . $area . '. ' . $added . ' na learner ang nailagay sa class record nito.');
            redirect('advisory_subjects.php?section=' . $sid);
        }
    } elseif ($action === 'save_teacher') {
        $cls = q('SELECT id, locked FROM classes WHERE id = ? AND section_id = ?', [(int)($_POST['class_id'] ?? 0), $sid])->fetch();
        if (!$cls) { abort(404, 'Walang ganitong subject sa section na ito.'); }
        if ($cls['locked']) {
            flash('Naka-lock ang class record ng subject na iyan. I-unlock muna.', 'err');
        } else {
            q('UPDATE classes SET subject_teacher = ? WHERE id = ?', [isset($_POST['use_adviser']) ? (string)($section['adviser_name'] ?? '') : post_str('subject_teacher', 150), $cls['id']]);
            flash('Na-save ang subject teacher.');
        }
        redirect('advisory_subjects.php?section=' . $sid);
    }
}

$classes = q('SELECT c.*, t.full_name AS teacher_name, s.level AS school_level, s.settings AS school_settings,
                     (SELECT COUNT(*) FROM learners l WHERE l.class_id = c.id) AS n_learners,
                     (SELECT COUNT(*) FROM items i WHERE i.class_id = c.id) AS n_items
              FROM classes c JOIN users t ON t.id = c.teacher_id JOIN schools s ON s.id = c.school_id
              WHERE c.section_id = ? ORDER BY c.semester, c.learning_area, c.subject', [$sid])->fetchAll();
$nLearners = (int)q("SELECT COUNT(*) FROM enrolments WHERE section_id = ? AND status NOT IN ('transferred_out','dropped','nls')", [$sid])->fetchColumn();

page_header('Subjects · ' . section_title($section));
advisory_nav($section, 'advisory_subjects.php');
if ($nLearners === 0) {
    echo '<div class="card" style="background:#fffbeb;border-color:#ffd230"><strong>Wala pang learner sa section na ito.</strong> Hindi mabubuksan ang class record hangga\'t walang learner. '
        . '<a class="btn btn-yellow btn-sm" href="advisory_students.php?section=' . $sid . '">Magdagdag ng learners</a></div>';
}
if (!$classes) {
    empty_state('Wala pang subject', 'Magdagdag ng subject sa ibaba. Bawat subject ay may sariling class record kada term.', '', 'book');
} else {
    echo '<div class="table-wrap"><table><tr><th>Subject</th><th>Subject teacher</th><th>Bigat</th><th class="num">Learners</th><th class="num">Mga gawain</th><th>Katayuan</th><th></th></tr>';
    foreach ($classes as $c) {
        $set = class_grading(grading_settings($c['school_level'], $c['school_settings']), $c['weights']);
        $mine = is_admin($u) || (int)$c['teacher_id'] === (int)$u['id'];
        $tn = $c['subject_teacher'] !== '' ? $c['subject_teacher'] : $c['teacher_name'];
        echo '<tr><td><strong>' . h($c['learning_area'] ?: $c['subject']) . '</strong>' . ($c['semester'] ? ' <span class="muted small">Sem ' . (int)$c['semester'] . '</span>' : '') . '</td>';
        echo '<td>' . h($tn) . ($c['subject_teacher'] !== '' && $c['subject_teacher'] !== $c['teacher_name'] ? '<div class="muted small">Account: ' . h($c['teacher_name']) . '</div>' : '') . '</td>';
        echo '<td><span class="tag tag-gold">' . h(weights_label($set)) . '</span></td><td class="num">' . (int)$c['n_learners'] . '</td><td class="num">' . (int)$c['n_items'] . '</td>';
        echo '<td>' . ($c['locked'] ? '<span class="tag tag-err">Naka-lock</span>' : '<span class="tag tag-ok">Bukas</span>') . '</td><td class="actions" style="white-space:nowrap">';
        if ($nLearners === 0) { echo '<span class="muted small">Kailangan muna ng learners</span>'; }
        elseif ($mine) { echo '<a class="btn btn-sm" href="class.php?id=' . (int)$c['id'] . '&view=scores">Class Record ' . icon('arrow') . '</a>'; }
        else { echo '<span class="muted small">Hawak ni ' . h($c['teacher_name']) . '</span>'; }
        if (!$c['locked']) {
            echo ' <button type="button" class="btn btn-light btn-sm" data-modal="tmodal" data-tc="' . (int)$c['id'] . '" data-tn="' . h($c['subject_teacher']) . '" data-ts="' . h($c['learning_area'] ?: $c['subject']) . '">' . icon('edit') . ' Teacher</button>';
        }
        echo '</td></tr>';
    }
    echo '</table></div>';
}
?>
<form method="post" class="card" novalidate style="margin-top:1rem">
  <h2><?= icon('plus') ?> Magdagdag ng subject</h2>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="action" value="add_subject">
  <div class="row">
    <label style="flex:2 1 220px">Subject / Learning area
      <?php if ($shs): ?><input type="text" name="learning_area" list="dl-areas" maxlength="80" value="<?= h($_POST['learning_area'] ?? '') ?>" placeholder="Mag-type o pumili"><datalist id="dl-areas"><?php foreach ($areas as $a) { echo '<option value="' . h($a) . '">'; } ?></datalist>
      <?php else: ?><select name="learning_area"><?= options(array_combine($areas, $areas), $_POST['learning_area'] ?? '', true) ?></select><?php endif; ?>
      <?= field_error($errors, 'learning_area') ?></label>
    <?php if ($shs): ?><label>Semester<select name="semester"><?= options(['1' => '1st Semester', '2' => '2nd Semester'], $_POST['semester'] ?? '', true) ?></select><?= field_error($errors, 'semester') ?></label><?php endif; ?>
    <?php if ($canPick): ?><label style="flex:2 1 200px">Account na hahawak ng class record<select name="teacher_id"><?= options($teachers, $_POST['teacher_id'] ?? ($section['adviser_id'] ?? ''), true) ?></select><?= field_error($errors, 'teacher_id') ?></label><?php endif; ?>
  </div>
  <div class="row" style="margin-top:.6rem">
    <label style="flex:2 1 220px">Pangalan ng subject teacher (lalabas sa mga ulat)<input type="text" name="subject_teacher" maxlength="150" value="<?= h($_POST['subject_teacher'] ?? '') ?>" placeholder="Iwanang blangko kung ang may-ari ng account"></label>
    <label class="check fit" style="align-self:flex-end;padding-bottom:.6rem"><input type="checkbox" name="use_adviser"<?= isset($_POST['use_adviser']) ? ' checked' : '' ?>> Gamitin ang Adviser<?= !empty($section['adviser_name']) ? ' (' . h($section['adviser_name']) . ')' : '' ?></label>
    <div class="fit"><button class="btn"><?= icon('plus') ?> Idagdag</button></div>
  </div>
  <p class="muted small" style="margin:.6rem 0 0">Kusang nilalagyan ng bigat ng DepEd ang bagong subject (hal. Languages 30/50/20, Math at Science 40/40/20, MAPEH/TLE 20/60/20). Mababago ito sa class record, tab na "Ayos at Ulat".</p>
</form>
<p class="actions no-print" style="margin-top:1rem"><a class="btn btn-light" href="section_data.php?section=<?= $sid ?>"><?= icon('download') ?> Export / Import ng section (JSON)</a><a class="btn btn-light" href="recycle.php"><?= icon('trash') ?> Recycle Bin</a></p>
<dialog class="modal" id="tmodal">
  <div class="modal-head"><h2>Subject teacher</h2><button type="button" data-modal-close aria-label="Isara"><?= icon('x') ?></button></div>
  <form method="post"><div class="modal-body">
    <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="action" value="save_teacher"><input type="hidden" name="class_id" id="t-class">
    <p style="margin-top:0"><strong id="t-subj"></strong></p>
    <label>Pangalan ng subject teacher<input type="text" name="subject_teacher" id="t-name" maxlength="150"></label>
    <label class="check" style="margin-top:.6rem"><input type="checkbox" name="use_adviser"> Gamitin ang Adviser<?= !empty($section['adviser_name']) ? ' (' . h($section['adviser_name']) . ')' : '' ?></label>
  </div><div class="modal-foot"><button type="button" class="btn btn-light" data-modal-close>Kanselahin</button><button class="btn"><?= icon('check') ?> I-save</button></div></form>
</dialog>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-tc]'); if (!b) { return; }
  document.getElementById('t-class').value = b.dataset.tc; document.getElementById('t-name').value = b.dataset.tn; document.getElementById('t-subj').textContent = b.dataset.ts;
});
</script>
<?php
page_footer();

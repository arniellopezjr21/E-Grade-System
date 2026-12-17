<?php
/** SF10: eligibility ng learner at mga record mula sa ibang paaralan (mano-manong ine-encode). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf10_lib.php';
$section = require_section_for_form('sf10', (int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$studentId = (int)($_GET['student'] ?? $_POST['student'] ?? 0);
$st = q('SELECT st.* FROM students st JOIN enrolments e ON e.student_id = st.id WHERE st.id = ? AND e.section_id = ?', [$studentId, $sid])->fetch();
if (!$st) { abort(404, 'Walang ganitong mag-aaral sa section na ito.'); }
$self = 'sf10_edit.php?section=' . $sid . '&student=' . $studentId;
$errors = [];
$ext = ['school_name' => '', 'school_code' => '', 'district' => '', 'division' => '', 'region' => '', 'grade_level' => '', 'section_name' => '',
    'school_year' => '', 'adviser_name' => '', 'general_average' => '', 'grades' => ''];

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    if ($action === 'eligibility') {
        $e = [];
        foreach (array_keys(sf10_eligibility_fields()) as $k) { $e[$k] = post_str('e_' . $k, 150); }
        q('UPDATE students SET eligibility = ? WHERE id = ?', [json_encode($e), $studentId]);
        flash('Na-save ang eligibility.');
        redirect($self);
    }
    if ($action === 'delete_external') {
        q('DELETE FROM sf10_external WHERE id = ? AND student_id = ?', [(int)($_POST['external_id'] ?? 0), $studentId]);
        flash('Binura ang record.');
        redirect($self);
    }
    if ($action === 'add_external') {
        foreach ($ext as $k => $v) { $ext[$k] = $k === 'grades' ? trim((string)($_POST['grades'] ?? '')) : post_str($k, 150); }
        if ($ext['school_name'] === '') { $errors['school_name'] = 'Ilagay ang pangalan ng paaralan.'; }
        if (!isset(grade_levels()[$ext['grade_level']])) { $errors['grade_level'] = 'Pumili ng grade level.'; }
        if (!valid_sy($ext['school_year'])) { $errors['school_year'] = 'Ganito ang anyo: 2025-2026.'; }
        $grades = [];
        foreach (preg_split('/\r?\n/', $ext['grades']) as $i => $line) {
            if (trim($line) === '') { continue; }
            $p = array_map('trim', strpos($line, "\t") !== false ? explode("\t", $line) : explode(',', $line));
            if ($p[0] === '' || count($p) < 5) { $errors['grades'] = 'Linya ' . ($i + 1) . ': kailangan ng learning area, tatlong term at final rating.'; break; }
            $grades[] = array_map(fn($x) => mb_substr($x, 0, 60), array_slice(array_pad($p, 6, ''), 0, 6));
        }
        if (!$grades && !isset($errors['grades'])) { $errors['grades'] = 'Maglagay ng kahit isang learning area.'; }
        if (!$errors) {
            q('INSERT INTO sf10_external (student_id, school_name, school_code, district, division, region, grade_level, section_name, school_year, adviser_name, general_average, grades) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$studentId, $ext['school_name'], mb_substr($ext['school_code'], 0, 20), $ext['district'], $ext['division'], mb_substr($ext['region'], 0, 60), $ext['grade_level'],
                    mb_substr($ext['section_name'], 0, 60), $ext['school_year'], $ext['adviser_name'], mb_substr($ext['general_average'], 0, 10), json_encode($grades)]);
            flash('Naidagdag ang record mula sa ibang paaralan.');
            redirect($self);
        }
    }
}
$elig = json_decode((string)$st['eligibility'], true) ?: [];
$externals = q('SELECT * FROM sf10_external WHERE student_id = ? ORDER BY school_year', [$studentId])->fetchAll();
page_header('SF10 · ' . person_name($st));
echo '<div class="head-row"><div><h1>SF10: ' . h(person_name($st)) . '</h1><p class="muted" style="margin:0">LRN ' . h($st['lrn']) . '</p></div><a class="btn btn-light" href="sf10.php?section=' . $sid . '&student=' . $studentId . '">&larr; Tingnan ang SF10</a></div>';
?>
<form method="post" class="card">
  <h2>Eligibility for enrolment</h2>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="student" value="<?= $studentId ?>"><input type="hidden" name="action" value="eligibility">
  <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.6rem">
    <?php foreach (sf10_eligibility_fields() as $k => $label): ?><label><?= h($label) ?><input type="text" name="e_<?= $k ?>" value="<?= h($elig[$k] ?? '') ?>"></label><?php endforeach; ?>
  </div>
  <p style="margin-top:.8rem"><button class="btn btn-gold">I-save ang eligibility</button></p>
</form>
<div class="card">
  <h2>Mga record mula sa ibang paaralan</h2>
  <p class="muted small">Ang mga school year na nasa system na ay kusang lumalabas sa SF10. Dito ilalagay ang mga taon mula sa paaralang wala sa system.</p>
  <div class="table-wrap"><table><tr><th>School year</th><th>Grade</th><th>Paaralan</th><th>General Average</th><th></th></tr>
    <?php foreach ($externals as $x): ?><tr><td><?= h($x['school_year']) ?></td><td><?= h(grade_label($x['grade_level'])) ?></td><td><?= h($x['school_name']) ?></td><td><?= h($x['general_average']) ?></td>
      <td><form method="post" class="inline" data-confirm="Burahin ang record na ito?"><?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="student" value="<?= $studentId ?>"><input type="hidden" name="action" value="delete_external"><input type="hidden" name="external_id" value="<?= (int)$x['id'] ?>"><button class="btn btn-danger btn-sm">Burahin</button></form></td></tr><?php endforeach; ?>
    <?php if (!$externals): ?><tr><td colspan="5" class="empty">Wala pang na-encode.</td></tr><?php endif; ?>
  </table></div>
</div>
<form method="post" class="card" novalidate>
  <h2>Magdagdag ng record mula sa ibang paaralan</h2>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="student" value="<?= $studentId ?>"><input type="hidden" name="action" value="add_external">
  <div class="row">
    <label style="flex:2 1 240px">Paaralan<input type="text" name="school_name" value="<?= h($ext['school_name']) ?>"><?= field_error($errors, 'school_name') ?></label>
    <label>School ID<input type="text" name="school_code" value="<?= h($ext['school_code']) ?>"></label>
    <label>District<input type="text" name="district" value="<?= h($ext['district']) ?>"></label>
    <label>Division<input type="text" name="division" value="<?= h($ext['division']) ?>"></label>
    <label>Region<input type="text" name="region" value="<?= h($ext['region']) ?>"></label>
  </div>
  <div class="row" style="margin-top:.6rem">
    <label>Grade level<select name="grade_level"><?= options(grade_levels(), $ext['grade_level'], true) ?></select><?= field_error($errors, 'grade_level') ?></label>
    <label>Section<input type="text" name="section_name" value="<?= h($ext['section_name']) ?>"></label>
    <label>School year<input type="text" name="school_year" value="<?= h($ext['school_year']) ?>" placeholder="2025-2026"><?= field_error($errors, 'school_year') ?></label>
    <label>Adviser<input type="text" name="adviser_name" value="<?= h($ext['adviser_name']) ?>"></label>
    <label>General Average<input type="text" name="general_average" value="<?= h($ext['general_average']) ?>"></label>
  </div>
  <label style="margin-top:.6rem">Mga marka: isang learning area bawat linya — <span class="muted">Learning area, <?= h(implode(', ', sf_config()['terms'])) ?>, Final rating, Remarks</span>
    <textarea name="grades" placeholder="Filipino, 88, 90, 91, 90, Passed"><?= h($ext['grades']) ?></textarea><?= field_error($errors, 'grades') ?></label>
  <p style="margin-top:.8rem"><button class="btn btn-gold">Magdagdag</button></p>
</form>
<?php page_footer();

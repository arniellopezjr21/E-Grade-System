<?php
/** Aking Advisory: remedial class ng mga may bagsak na learning area (lumalabas sa SF10). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$cfg = sf_config();
$g = sf_grades([$section], grading_settings('k12', $section['school_settings']))[$sid];
$rows = [];
foreach ($g['learners'] as $id => $l) {
    if (enrol_exited($l)) { continue; }
    foreach ($g['students'][$id]['failed'] as $area) { $rows[$id . '|' . $area] = [$l, $area, $g['students'][$id]['areas'][$area]['final']]; }
}
$rowErrors = [];
$dates = ['from' => '', 'to' => ''];

if (is_post()) {
    require_post_csrf();
    $dates = ['from' => post_str('date_from'), 'to' => post_str('date_to')];
    $from = valid_date($dates['from']);
    $to = valid_date($dates['to']);
    if (($dates['from'] !== '' && !$from) || ($dates['to'] !== '' && !$to) || ($from && $to && $to < $from)) { $rowErrors['dates'] = 'Hindi wasto ang mga petsa ng remedial class.'; }
    $save = [];
    foreach ((array)($_POST['m'] ?? []) as $key => $mark) {
        if (!isset($rows[$key])) { continue; }
        $mark = trim((string)$mark);
        if ($mark !== '' && (!is_numeric($mark) || $mark < 0 || $mark > 100)) { $rowErrors[$key] = 'Numero mula 0 hanggang 100.'; }
        $save[$key] = $mark === '' ? null : (float)$mark;
    }
    if (!$rowErrors) {
        foreach ($save as $key => $mark) {
            [$l, $area] = $rows[$key];
            q('INSERT INTO remedials (section_id, student_id, learning_area, date_from, date_to, remedial_mark) VALUES (?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE date_from = VALUES(date_from), date_to = VALUES(date_to), remedial_mark = VALUES(remedial_mark)', [$sid, $l['id'], $area, $from, $to, $mark]);
        }
        flash('Na-save ang remedial class.');
        redirect('advisory_remedial.php?section=' . $sid);
    }
}
$existing = [];
foreach (q('SELECT * FROM remedials WHERE section_id = ?', [$sid]) as $r) {
    $existing[$r['student_id'] . '|' . $r['learning_area']] = $r;
    if ($dates['from'] === '' && $r['date_from']) { $dates = ['from' => $r['date_from'], 'to' => (string)$r['date_to']]; }
}
page_header('Remedial · ' . section_title($section));
advisory_nav($section, 'advisory_remedial.php');
sf_warnings($g['missing']);
?>
<p class="muted">Nakalista rito ang mga learner na may Final Grade na mas mababa sa <?= (int)$cfg['passing'] ?>. Ang Recomputed Final Grade ay average ng Final Grade at ng Remedial Class Mark, at makikita sa SF10.</p>
<form method="post" novalidate>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>">
  <div class="row" style="margin-bottom:.8rem">
    <label class="fit">Simula ng remedial class<input type="date" name="date_from" value="<?= h($dates['from']) ?>"></label>
    <label class="fit">Katapusan<input type="date" name="date_to" value="<?= h($dates['to']) ?>"></label>
  </div>
  <?= field_error($rowErrors, 'dates') ?>
  <div class="table-wrap"><table>
    <tr><th>Mag-aaral</th><th>Learning area</th><th class="ctr">Final Grade</th><th>Remedial Class Mark</th><th class="ctr">Recomputed Final Grade</th><th>Remarks</th></tr>
    <?php foreach ($rows as $key => [$l, $area, $final]):
        $mark = $_POST['m'][$key] ?? ($existing[$key]['remedial_mark'] ?? '');
        $re = is_numeric($mark) ? (int)round(($final + (float)$mark) / 2) : null; ?>
      <tr><td><?= h(person_name($l)) ?></td><td><?= h($area) ?></td><td class="ctr"><?= (int)$final ?></td>
        <td><input type="number" step="any" min="0" max="100" name="m[<?= h($key) ?>]" value="<?= h($mark === '' ? '' : rtrim(rtrim((string)$mark, '0'), '.')) ?>" style="width:6rem" aria-label="Remedial mark"><?= field_error($rowErrors, $key) ?></td>
        <td class="ctr"><?= $re === null ? '' : $re ?></td><td><?= $re === null ? '' : ($re >= $cfg['passing'] ? '<span class="tag tag-ok">Passed</span>' : '<span class="tag tag-err">Failed</span>') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="empty">Walang learner na may bagsak na Final Grade sa ngayon.</td></tr><?php endif; ?>
  </table></div>
  <?php if ($rows): ?><p style="margin-top:.8rem"><button class="btn btn-gold">I-save</button></p><?php endif; ?>
</form>
<?php page_footer();

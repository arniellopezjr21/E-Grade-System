<?php
/** Buod ng isang learner sa section: mga marka, attendance, kalusugan (BMI), pagbasa, observed values at tala ng pag-uugali. Ipi-print sa A4 landscape. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
$section = require_section((int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$stId = (int)($_GET['student'] ?? 0);
$l = null;
foreach (section_learners($sid) as $r) { if ((int)$r['id'] === $stId) { $l = $r; } }
if (!$l) { abort(404, 'Walang ganitong learner sa section na ito.'); }
$cfg = sf_config();
$set = grading_settings('k12', $section['school_settings']);
$g = sf_grades([$section], $set, null, $stId)[$sid];
$s = $g['students'][$stId] ?? ['areas' => [], 'ga_round' => null, 'action' => null];
$att = q('SELECT status, COUNT(*) AS n FROM attendance WHERE section_id = ? AND student_id = ? GROUP BY status', [$sid, $stId])->fetchAll(PDO::FETCH_KEY_PAIR);
$health = q('SELECT * FROM health_records WHERE section_id = ? AND student_id = ? ORDER BY measured_on', [$sid, $stId])->fetchAll();
$reading = q('SELECT * FROM reading_records WHERE section_id = ? AND student_id = ?', [$sid, $stId])->fetchAll();
$values = [];
foreach (q('SELECT term, behavior, mark FROM sf9_values WHERE section_id = ? AND student_id = ?', [$sid, $stId]) as $v) { $values[$v['behavior']][(int)$v['term']] = $v['mark']; }
$logs = q('SELECT * FROM behavior_logs WHERE section_id = ? AND student_id = ? ORDER BY log_date DESC, id DESC', [$sid, $stId])->fetchAll();
$cats = ['positive' => 'Positive', 'concern' => 'For monitoring', 'incident' => 'Incident', 'note' => 'Note'];

page_header(person_name($l), ['print' => 'A4 landscape']);
echo '<div class="print-bar no-print"><a class="btn btn-light" href="advisory_students.php?section=' . $sid . '">&larr; Learners</a><button class="btn" type="button" onclick="window.print()">' . icon('print') . ' I-print / I-save bilang PDF</button>'
    . '<a class="btn btn-light" href="sf9.php?section=' . $sid . '&student=' . $stId . '">SF9</a><a class="btn btn-light" href="sf10.php?section=' . $sid . '&student=' . $stId . '">SF10</a>'
    . '<a class="btn btn-light" href="advisory_behavior.php?section=' . $sid . '&student=' . $stId . '">Magdagdag ng tala</a></div>';
echo '<div class="sheet a4l">';
print_letterhead((int)$section['school_id'], $section['school_name'], 'SY ' . $section['school_year']);
sf_title_block("LEARNER'S RECORD", section_title($section) . ' · SY ' . $section['school_year'], ['Name' => person_name($l), 'LRN' => $l['lrn'], 'Sex' => $l['sex'], 'Birth Date' => fmt_date($l['birthdate']),
    'School' => $section['school_name'], 'Adviser' => $section['adviser_name'] ?? '', 'Status' => enrol_remark($l) ?: 'Enrolled']);
echo '<div class="cols"><div style="flex:3">';
// Mga marka
echo '<table class="sf"><thead><tr><th>LEARNING AREA</th>';
foreach ($set['terms'] as $t) { echo '<th style="width:16mm">' . h($t) . '</th>'; }
echo '<th style="width:18mm">Final</th><th style="width:22mm">Remarks</th></tr></thead><tbody>';
foreach ($g['areas'] as $a) {
    $name = is_array($a) ? ($a['name'] ?? '') : (string)$a;
    $row = $s['areas'][$name] ?? null;
    echo '<tr><td>' . h($name) . '</td>';
    foreach (array_keys($set['terms']) as $t) { echo '<td class="c">' . h(show_grade($row['terms'][$t] ?? null)) . '</td>'; }
    $fin = $row['final'] ?? null;
    echo '<td class="c"><b>' . h(show_grade($fin)) . '</b></td><td class="c">' . ($fin === null ? '' : ($fin >= $set['passing'] ? 'Passed' : 'Failed')) . '</td></tr>';
}
if (!$g['areas']) { echo '<tr><td colspan="' . (3 + count($set['terms'])) . '" class="c">No subjects linked to this section yet.</td></tr>'; }
echo '<tr class="total"><td colspan="' . (1 + count($set['terms'])) . '">GENERAL AVERAGE</td><td class="c">' . h(show_grade($s['ga_round'] ?? null)) . '</td><td class="c">' . h($s['action'] ? $cfg['actions'][$s['action']] : '') . '</td></tr></tbody></table>';
// Tala ng pag-uugali
echo '<table class="sf" style="margin-top:4mm"><thead><tr><th colspan="4">BEHAVIOR LOG</th></tr><tr><th style="width:22mm">Date</th><th style="width:26mm">Type</th><th>Note</th><th>Action taken</th></tr></thead><tbody>';
foreach ($logs as $b) { echo '<tr><td class="c">' . h(fmt_date($b['log_date'])) . '</td><td class="c">' . h($cats[$b['category']] ?? 'Note') . '</td><td>' . nl2br(h($b['note'])) . '</td><td>' . h($b['action_taken']) . '</td></tr>'; }
if (!$logs) { echo '<tr><td colspan="4" class="c">No entries.</td></tr>'; }
echo '</tbody></table></div><div style="flex:2">';
// Attendance
$ab = (int)($att['absent'] ?? 0); $ta = (int)($att['tardy'] ?? 0);
echo '<table class="sf"><tr><th colspan="2">ATTENDANCE (whole school year so far)</th></tr><tr><th>Days absent</th><th>Days tardy</th></tr><tr><td class="c">' . $ab . '</td><td class="c">' . $ta . '</td></tr></table>';
// Kalusugan
echo '<table class="sf" style="margin-top:4mm"><tr><th colspan="5">HEALTH AND NUTRITION</th></tr><tr><th>Date</th><th>Weight (kg)</th><th>Height (m)</th><th>BMI</th><th>Nutritional Status</th></tr>';
foreach ($health as $h) { echo '<tr><td class="c">' . h(fmt_date($h['measured_on'])) . '</td><td class="c">' . h($h['weight_kg']) . '</td><td class="c">' . h($h['height_m']) . '</td><td class="c">' . h($h['bmi']) . '</td><td class="c">' . h($h['bmi_category']) . '</td></tr>'; }
if (!$health) { echo '<tr><td colspan="5" class="c">No record.</td></tr>'; }
echo '</table>';
// Pagbasa
echo '<table class="sf" style="margin-top:4mm"><tr><th colspan="5">READING PROFILE (Phil-IRI)</th></tr><tr><th>Language</th><th>Test</th><th>Word %</th><th>Comp. %</th><th>Level</th></tr>';
foreach ($reading as $r) { echo '<tr><td class="c">' . h(ucfirst($r['language'])) . '</td><td class="c">' . ($r['period'] === 'pre' ? 'Pre-test' : 'Post-test') . '</td><td class="c">' . h($r['word_pct'] ?? '') . '</td><td class="c">' . h($r['comp_pct'] ?? '') . '</td><td class="c">' . h($r['level']) . '</td></tr>'; }
if (!$reading) { echo '<tr><td colspan="5" class="c">No record.</td></tr>'; }
echo '</table>';
// Observed values
echo '<table class="sf" style="margin-top:4mm"><tr><th colspan="' . (2 + count($set['terms'])) . '">OBSERVED VALUES</th></tr><tr><th>Core Value</th><th>Behavior Statement</th>';
foreach (array_keys($set['terms']) as $t) { echo '<th style="width:9mm">' . (int)$t . '</th>'; }
echo '</tr>';
foreach ($cfg['core_values'] as $core => $items) {
    foreach ($items as $k => $text) {
        echo '<tr><td>' . h($core) . '</td><td style="font-size:6.5pt">' . h($text) . '</td>';
        foreach (array_keys($set['terms']) as $t) { echo '<td class="c">' . h($values[$k][$t] ?? '') . '</td>'; }
        echo '</tr>';
    }
}
echo '</table></div></div>';
sf_signature([['Prepared by:', $section['adviser_name'] ?? '', 'Class Adviser'], ['Noted:', $section['head_name'], 'School Head']]);
echo '</div>';
page_footer();

<?php
/** SF9 Learner's Progress Report Card: nakatiklop na ayos (harap/likod, loob), isa o lahat ng learner. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
require __DIR__ . '/inc/sf_attendance.php';
$section = require_section_for_form('sf9', (int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$cfg = sf_config();
$syInfo = sy_info((int)$section['school_id'], $section['school_year']);
$studentId = (int)($_GET['student'] ?? 0);
$all = isset($_GET['all']);
$learners = section_learners($sid);
$byId = array_column($learners, null, 'id');
if ($studentId && !isset($byId[$studentId])) { abort(404, 'Walang ganitong mag-aaral sa section na ito.'); }

if (!$studentId && !$all) {
    page_header('SF9 · ' . section_title($section));
    echo '<div class="head-row"><div><h1>SF9 Report Card</h1><p class="muted" style="margin:0">' . h(section_title($section)) . ' · SY ' . h($section['school_year']) . '</p></div><div class="actions">'
        . '<a class="btn btn-gold" href="sf9.php?section=' . $sid . '&all=1">I-print lahat</a><a class="btn" href="sf9.php?section=' . $sid . '&all=1&format=xlsx">I-download lahat (Excel)</a>'
        . '<a class="btn btn-light" href="advisory_values.php?section=' . $sid . '">Core Values</a><a class="btn btn-light" href="school_forms.php?section=' . $sid . '">&larr; School Forms</a></div></div>';
    echo '<div class="table-wrap"><table><tr><th>#</th><th>LRN</th><th>Pangalan</th><th></th></tr>';
    foreach ($learners as $i => $l) {
        echo '<tr><td>' . ($i + 1) . '</td><td>' . h($l['lrn']) . '</td><td>' . h(person_name($l)) . (enrol_exited($l) ? ' <span class="tag tag-err">' . h($cfg['enrol_status'][$l['status']][1]) . '</span>' : '') . '</td><td class="actions"><a class="btn btn-light btn-sm" href="sf9.php?section=' . $sid . '&student=' . (int)$l['id'] . '">Tingnan / I-print</a><a class="btn btn-light btn-sm" href="sf9.php?section=' . $sid . '&student=' . (int)$l['id'] . '&format=xlsx">Excel</a></td></tr>';
    }
    if (!$learners) { echo '<tr><td colspan="4" class="empty">Wala pang mag-aaral sa section na ito.</td></tr>'; }
    echo '</table></div>';
    page_footer();
    exit;
}

$set = grading_settings('k12', $section['school_settings']);
$g = sf_grades([$section], $set)[$sid];
$att = att_year_summary($sid, $learners, $syInfo);
$values = [];
foreach (q('SELECT student_id, term, behavior, mark FROM sf9_values WHERE section_id = ?', [$sid]) as $v) { $values[(int)$v['student_id']][$v['behavior']][(int)$v['term']] = $v['mark']; }
$targets = $studentId ? [$byId[$studentId]] : array_values(array_filter($learners, fn($l) => !enrol_exited($l)));
$months = sy_months($syInfo);
$termKeys = array_keys($cfg['terms']);

/** Mga hanay ng marka: [label, t1, t2, t3, final, remarks, bahagi?] */
$gradeRows = function (int $id) use ($g, $cfg): array {
    $rows = [];
    foreach ($g['areas'] as $a) {
        $x = $g['students'][$id]['areas'][$a['name']];
        $rem = $x['final'] === null ? '' : ($x['final'] >= $cfg['passing'] ? 'Passed' : 'Failed');
        $rows[] = array_merge([$a['name']], array_map('show_grade', array_values($x['terms'])), [show_grade($x['final']), $rem, false]);
        foreach ($x['components'] as $cn => $part) {
            $rows[] = array_merge([$cn], array_map('show_grade', array_values($part['terms'])), [show_grade($part['final']), '', true]);
        }
    }
    return $rows;
};
$attRows = function (int $id) use ($att, $months): array {
    $r = ['days' => [], 'present' => [], 'absent' => []];
    foreach (array_keys($months) as $ym) {
        $m = $att['students'][$id][$ym] ?? null;
        $has = ($att['months'][$ym] ?? 0) > 0;
        $r['days'][] = $has ? (string)$att['months'][$ym] : '';
        $r['present'][] = $has && $m ? (string)($m['days'] - $m['absent']) : '';
        $r['absent'][] = $has && $m ? (string)$m['absent'] : '';
    }
    foreach ($r as $k => $vals) { $r[$k][] = array_filter($vals, 'strlen') ? (string)array_sum(array_map('intval', $vals)) : ''; }
    return $r;
};
$remarkOf = function (int $id) use ($g, $cfg): string {
    $s = $g['students'][$id];
    return trim(($s['action'] ? $cfg['actions'][$s['action']] : '') . ($s['excellence'] ? ' · ' . $cfg['excellence']['label'] : ''));
};

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $sheets = [];
    foreach ($targets as $l) {
        $id = (int)$l['id'];
        $rows = xlsx_header_rows("School Form 9 (SF9) Learner's Progress Report Card", $cfg['policy'], sf_header_pairs($section, $section));
        // Mga column: A = learning area / core value, B pataas = makikitid na column (9). Ang mahahabang teksto ay naka-merge.
        $mer = [];
        $rn = count($rows) + 1;
        $rows[] = [xc('Name: ' . person_name($l), 'b'), '', '', '', xc('LRN: ' . $l['lrn'], 'b'), '', '', '', xc('Sex: ' . $l['sex'], 'b'), '', xc('Age: ' . (age_on($l['birthdate'], $syInfo['first_friday']) ?? ''), 'b')];
        array_push($mer, "A$rn:D$rn", "E$rn:H$rn", "I$rn:J$rn", "K$rn:L$rn");
        $rows[] = [];
        $rows[] = [xc('REPORT ON LEARNING PROGRESS AND ACHIEVEMENT', 'b')];
        $nt = count($termKeys);
        $rc = xcol($nt + 3); $rc2 = xcol($nt + 5);   // Remarks: 3 column ang sakop
        $rn = count($rows) + 1;
        $rows[] = xrow(array_merge(['Learning Areas'], array_values($cfg['terms']), ['Final Grade', 'Remarks', '', '']), 'hH24');
        $mer[] = "$rc$rn:$rc2$rn";
        foreach ($gradeRows($id) as $r) {
            $rn = count($rows) + 1;
            $rows[] = array_merge([xc(($r[6] ? '    ' : '') . $r[0])], xrow(array_merge(array_slice($r, 1, 5), ['', '']), 'dc'));
            $mer[] = "$rc$rn:$rc2$rn";
        }
        $rn = count($rows) + 1;
        $rows[] = array_merge([xc('General Average', 'db')], xrow(array_merge(array_fill(0, $nt, ''), [show_grade($g['students'][$id]['ga_round']), $remarkOf($id), '', '']), 'dbcwH24'));
        $mer[] = "$rc$rn:$rc2$rn";
        $rows[] = [];
        $rows[] = [xc('REPORT ON ATTENDANCE', 'b')];
        $rows[] = xrow(array_merge([''], array_map(fn($m) => substr($m, 0, 3), array_values($months)), ['Total']), 'h');
        $a = $attRows($id);
        foreach (['days' => 'No. of school days', 'present' => 'No. of days present', 'absent' => 'No. of days absent'] as $k => $label) { $rows[] = array_merge([xc($label)], xrow($a[$k], 'dc')); }
        $rows[] = [];
        $rows[] = [xc("REPORT ON LEARNER'S OBSERVED VALUES", 'b')];
        $rn = count($rows) + 1;
        $rows[] = xrow(array_merge(['Core Values', 'Behavior Statements', '', '', '', '', ''], array_values($cfg['terms'])), 'h');
        $mer[] = "B$rn:G$rn";
        foreach ($cfg['core_values'] as $core => $behaviors) {
            $first = count($rows) + 1;
            foreach ($behaviors as $bk => $text) {
                $rn = count($rows) + 1;
                $rows[] = array_merge([xc($rn === $first ? $core : '', 'db'), xc($text, 'dwH26')], xrow(['', '', '', '', ''], 'd'), xrow(array_map(fn($t) => $values[$id][$bk][$t] ?? '', $termKeys), 'dc'));
                $mer[] = "B$rn:G$rn";
            }
            if ($rn > $first) { $mer[] = "A$first:A$rn"; }
        }
        $rows[] = [];
        $rows[] = [xc('Marking: ' . implode('; ', array_map(fn($k, $v) => $k . ' - ' . $v, array_keys($cfg['value_marks']), $cfg['value_marks'])), '')];
        $rows[] = [];
        $rows[] = [];
        $rn = count($rows) + 1;
        $rows[] = ['<center><b>' . xt(mb_strtoupper($section['adviser_name'] ?? '')) . '</b></center>', '', '', '', '', '', '<center><b>' . xt(mb_strtoupper($section['head_name'])) . '</b></center>'];
        $rows[] = ['<center>Adviser</center>', '', '', '', '', '', '<center>School Head</center>'];
        array_push($mer, 'A' . $rn . ':D' . $rn, 'G' . $rn . ':L' . $rn, 'A' . ($rn + 1) . ':D' . ($rn + 1), 'G' . ($rn + 1) . ':L' . ($rn + 1));
        $sheets[$l['last_name'] . ' ' . mb_substr($l['first_name'], 0, 12)] = [$rows, [1 => 32] + array_fill(2, 12, 9.5), $mer];
    }
    if (!$sheets) { abort(404, 'Walang mag-aaral na maipapakita.'); }
    xlsx_send_sheets('SF9_' . $section['grade_level'] . '-' . $section['name'] . ($studentId ? '_' . $byId[$studentId]['last_name'] : '_lahat') . '.xlsx', $sheets);
}

page_header('SF9 · ' . section_title($section), ['print' => 'A4 landscape', 'margin' => '0']);
sf_print_bar('sf9', ['section' => $sid] + ($studentId ? ['student' => $studentId] : ['all' => 1]), 'Papel: A4, landscape, magkabilang panig (flip on short edge), tapos itiklop sa gitna.');
echo '<p class="no-print"><a href="sf9.php?section=' . $sid . '">&larr; Listahan ng mga mag-aaral</a></p>';
sf_warnings($g['missing']);
?>
<style>
  .sf9 { width: 297mm; height: 209mm; padding: 0; display: flex; font-size: 8.5pt; overflow: hidden; break-after: page; }
  .sf9 .half { flex: 1 1 50%; padding: 9mm 10mm; overflow: hidden; }
  .sf9 .half + .half { border-left: 1px dashed #999; }
  .sf9 h2 { font-size: 10pt; text-align: center; margin: 0 0 2mm; color: #000; }
  .sf9 .ctr { text-align: center; } .sf9 .field { display: flex; gap: 2mm; margin-bottom: 1.6mm; align-items: flex-end; }
  .sf9 .field span { border-bottom: 1px solid #000; flex: 1; min-height: 4.5mm; font-weight: 700; padding: 0 1mm; }
  .sf9 table.sf th, .sf9 table.sf td { font-size: 8pt; padding: 1mm 1.2mm; }
  .sf9 td.sub { padding-left: 5mm !important; font-style: italic; }
  .sf9 .signline { border-bottom: 1px solid #000; height: 8mm; margin-top: 1mm; text-align: center; font-weight: 700; display: flex; align-items: flex-end; justify-content: center; }
  @media print { .sf9 { border: 0; margin: 0; } }
</style>
<?php
foreach ($targets as $l):
    $id = (int)$l['id'];
    $s = $g['students'][$id];
    $a = $attRows($id);
?>
<div class="sheet sf9">
  <div class="half">
    <h2>REPORT ON ATTENDANCE</h2>
    <table class="sf"><tr><th></th><?php foreach ($months as $m) { echo '<th>' . h(substr($m, 0, 3)) . '</th>'; } ?><th>Total</th></tr>
      <?php foreach (['days' => 'No. of school days', 'present' => 'No. of days present', 'absent' => 'No. of days absent'] as $k => $label): ?>
        <tr><td><?= $label ?></td><?php foreach ($a[$k] as $v) { echo '<td class="c">' . h($v) . '</td>'; } ?></tr>
      <?php endforeach; ?>
    </table>
    <h2 style="margin-top:7mm">PARENT/GUARDIAN'S SIGNATURE</h2>
    <?php foreach ($cfg['terms'] as $label): ?><div class="field"><b><?= h($label) ?></b><span></span></div><?php endforeach; ?>
    <h2 style="margin-top:7mm">Certificate of Transfer</h2>
    <div class="field">Admitted to Grade:<span></span>Section:<span></span></div>
    <div class="field">Eligibility for Admission to Grade:<span></span></div>
    <div class="cols" style="margin-top:2mm"><div style="flex:1" class="ctr">Approved:<div class="signline"><?= h($section['head_name']) ?></div>Principal / School Head</div><div style="flex:1" class="ctr">&nbsp;<div class="signline"><?= h($section['adviser_name'] ?? '') ?></div>Teacher / Adviser</div></div>
    <h2 style="margin-top:7mm">Cancellation of Eligibility to Transfer</h2>
    <div class="field">Admitted in:<span></span></div><div class="field">Date:<span></span></div>
    <div class="ctr" style="width:60%;margin-left:40%"><div class="signline"></div>Principal</div>
  </div>
  <div class="half">
    <div style="font-size:7.5pt">SF 9</div>
    <div class="ctr">Republic of the Philippines<br><b>DEPARTMENT OF EDUCATION</b><br><?= h($section['region']) ?><br>Division of <?= h($section['division']) ?><br><?= h($section['district']) ?></div>
    <div class="ctr" style="margin:4mm 0 1mm;font-size:11pt;font-weight:700"><?= h($section['school_name']) ?></div>
    <div class="ctr">School ID: <?= h($section['school_code']) ?></div>
    <h2 style="margin:6mm 0 5mm;font-size:13pt">LEARNER'S PROGRESS REPORT CARD</h2>
    <div class="field">Name:<span><?= h(person_name($l)) ?></span></div>
    <div class="field">Learner Reference Number (LRN):<span><?= h($l['lrn']) ?></span></div>
    <div class="field">Age:<span><?= h(age_on($l['birthdate'], $syInfo['first_friday']) ?? '') ?></span>Sex:<span><?= $l['sex'] === 'M' ? 'Male' : 'Female' ?></span></div>
    <div class="field">Grade:<span><?= h(grade_label($section['grade_level'])) ?></span>Section:<span><?= h($section['name']) ?></span></div>
    <div class="field">School Year:<span><?= h($section['school_year']) ?></span><?= $section['strand'] !== '' ? 'Track/Strand:<span>' . h(trim($section['track'] . ' - ' . $section['strand'], ' -')) . '</span>' : '' ?></div>
    <p style="margin-top:6mm"><i>Dear Parent:</i></p>
    <p style="text-indent:8mm;text-align:justify">This report card shows the ability and progress your child has made in the different learning areas as well as his/her core values.</p>
    <p style="text-indent:8mm;text-align:justify">The school welcomes you should you desire to know more about your child's progress.</p>
    <div class="cols" style="margin-top:8mm"><div style="flex:1" class="ctr"><div class="signline"><?= h($section['head_name']) ?></div>Principal / School Head</div><div style="flex:1" class="ctr"><div class="signline"><?= h($section['adviser_name'] ?? '') ?></div>Teacher / Adviser</div></div>
  </div>
</div>
<div class="sheet sf9">
  <div class="half">
    <h2>REPORT ON LEARNING PROGRESS AND ACHIEVEMENT</h2>
    <table class="sf"><thead><tr><th rowspan="2">Learning Areas</th><th colspan="<?= count($termKeys) ?>"><?= h($cfg['term_heading']) ?></th><th rowspan="2">Final Grade</th><th rowspan="2">Remarks</th></tr>
      <tr><?php foreach ($termKeys as $t) { echo '<th>' . (int)$t . '</th>'; } ?></tr></thead><tbody>
      <?php foreach ($gradeRows($id) as $r): ?>
        <tr><td<?= $r[6] ? ' class="sub"' : '' ?>><?= h($r[0]) ?></td><?php foreach (array_slice($r, 1, 4) as $v) { echo '<td class="c">' . h($v) . '</td>'; } ?><td class="c"><?= h($r[5]) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$g['areas']): ?><tr><td colspan="<?= count($termKeys) + 3 ?>" class="c">&nbsp;</td></tr><?php endif; ?>
      <tr class="total"><td colspan="<?= count($termKeys) + 1 ?>" style="text-align:right">General Average</td><td class="c"><?= h(show_grade($s['ga_round'])) ?></td><td class="c"><?= h($s['action'] ? $cfg['actions'][$s['action']] : '') ?></td></tr>
    </tbody></table>
    <?php if ($s['excellence']): ?><p style="margin-top:2mm"><b>Award: <?= h($cfg['excellence']['label']) ?></b></p><?php endif; ?>
    <table class="sf" style="margin-top:5mm;width:80%"><tr><th>Descriptors</th><th>Grading Scale</th><th>Remarks</th></tr>
      <?php foreach ($cfg['descriptors'] as $d): ?><tr><td><?= h($d[2]) ?></td><td class="c"><?= $d[0] === 0 ? 'Below ' . ($d[1] + 1) : $d[0] . '-' . $d[1] ?></td><td class="c"><?= $d[0] >= $cfg['passing'] ? 'Passed' : 'Failed' ?></td></tr><?php endforeach; ?>
    </table>
  </div>
  <div class="half">
    <h2>REPORT ON LEARNER'S OBSERVED VALUES</h2>
    <table class="sf"><thead><tr><th rowspan="2">Core Values</th><th rowspan="2">Behavior Statements</th><th colspan="<?= count($termKeys) ?>"><?= h($cfg['term_heading']) ?></th></tr><tr><?php foreach ($termKeys as $t) { echo '<th>' . (int)$t . '</th>'; } ?></tr></thead><tbody>
      <?php foreach ($cfg['core_values'] as $core => $behaviors): $first = true; foreach ($behaviors as $bk => $text): ?>
        <tr><?php if ($first) { echo '<td rowspan="' . count($behaviors) . '"><b>' . h($core) . '</b></td>'; $first = false; } ?><td><?= h($text) ?></td>
          <?php foreach ($termKeys as $t) { echo '<td class="c">' . h($values[$id][$bk][$t] ?? '') . '</td>'; } ?></tr>
      <?php endforeach; endforeach; ?>
    </tbody></table>
    <table class="sf" style="margin-top:5mm;width:70%"><tr><th>Marking</th><th>Non-numerical Rating</th></tr>
      <?php foreach ($cfg['value_marks'] as $k => $label): ?><tr><td class="c"><b><?= h($k) ?></b></td><td><?= h($label) ?></td></tr><?php endforeach; ?>
    </table>
  </div>
</div>
<?php endforeach;
if (!$targets) { echo '<div class="card empty no-print">Walang mag-aaral na maipapakita.</div>'; }
page_footer();

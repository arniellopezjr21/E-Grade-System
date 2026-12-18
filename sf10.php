<?php
/** SF10 Learner's Permanent Academic Record: lahat ng school year ng learner at puwang para sa ibang paaralan. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_grades.php';
require __DIR__ . '/inc/sf10_lib.php';
$section = require_section_for_form('sf10', (int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$cfg = sf_config();
$studentId = (int)($_GET['student'] ?? 0);

if (!$studentId) {
    $learners = section_learners($sid);
    page_header('SF10 · ' . section_title($section));
    echo '<div class="head-row"><div><h1>SF10 Permanent Academic Record</h1><p class="muted" style="margin:0">' . h(section_title($section)) . ' · SY ' . h($section['school_year']) . '</p></div><a class="btn btn-light" href="school_forms.php?section=' . $sid . '">&larr; School Forms</a></div>';
    echo '<div class="table-wrap"><table><tr><th>#</th><th>LRN</th><th>Pangalan</th><th></th></tr>';
    foreach ($learners as $i => $l) {
        $qs = 'section=' . $sid . '&student=' . (int)$l['id'];
        echo '<tr><td>' . ($i + 1) . '</td><td>' . h($l['lrn']) . '</td><td>' . h(person_name($l)) . '</td><td class="actions"><a class="btn btn-light btn-sm" href="sf10.php?' . $qs . '">Tingnan / I-print</a><a class="btn btn-light btn-sm" href="sf10.php?' . $qs . '&format=xlsx">Excel</a><a class="btn btn-light btn-sm" href="sf10_edit.php?' . $qs . '">Eligibility at ibang paaralan</a></td></tr>';
    }
    if (!$learners) { echo '<tr><td colspan="4" class="empty">Wala pang mag-aaral sa section na ito.</td></tr>'; }
    echo '</table></div>';
    page_footer();
    exit;
}

$st = q('SELECT st.* FROM students st JOIN enrolments e ON e.student_id = st.id WHERE st.id = ? AND e.section_id = ?', [$studentId, $sid])->fetch();
if (!$st) { abort(404, 'Walang ganitong mag-aaral sa section na ito.'); }
$blocks = sf10_records($st);
$elig = json_decode((string)$st['eligibility'], true) ?: [];
$title = "School Form 10 (SF10) Learner's Permanent Academic Record";
$sub = '(Formerly Form 137) · ' . $cfg['policy'];
$terms = array_values($cfg['terms']);

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    // 12 column: A = malapad (30), B hanggang L = tig-9.5. Lahat ng bahagi ay pinagsamang cell sa grid na ito.
    $rows = [[xc($title, 't')], ['<center><i>' . xt($sub) . '</i></center>'], []];
    $mer = [];
    $nt = count($terms);
    xspan($rows, $mer, [["LEARNER'S INFORMATION", 12, 'g']]);
    xspan($rows, $mer, [['LAST NAME: ' . $st['last_name'], 3, 'd'], ['FIRST NAME: ' . $st['first_name'], 4, 'd'], ['NAME EXTN. (Jr, I, II): ' . $st['name_ext'], 2, 'dw'], ['MIDDLE NAME: ' . $st['middle_name'], 3, 'd']]);
    xspan($rows, $mer, [['Learner Reference Number (LRN): ' . $st['lrn'], 3, 'd'], ['Birthdate (mm/dd/yyyy): ' . fmt_date($st['birthdate']), 4, 'd'], ['Sex: ' . $st['sex'], 5, 'd']]);
    $rows[] = [];
    xspan($rows, $mer, [['ELIGIBILITY FOR ENROLMENT', 12, 'g']]);
    foreach (array_chunk(sf10_eligibility_fields(), 2, true) as $pair) {
        $spans = [];
        foreach ($pair as $k => $label) { $spans[] = [$label . ': ' . ($elig[$k] ?? ''), count($pair) === 1 ? 12 : ($spans ? 7 : 5), 'dw']; }
        xspan($rows, $mer, $spans);
    }
    $rows[] = [];
    xspan($rows, $mer, [['SCHOLASTIC RECORD', 12, 'g']]);
    foreach ($blocks as $b) {
        $rows[] = [];
        xspan($rows, $mer, [['School: ' . $b['school'], 5, 'd'], ['School ID: ' . $b['school_code'], 3, 'd'], ['District: ' . $b['district'], 4, 'd']]);
        xspan($rows, $mer, [['Division: ' . $b['division'], 5, 'd'], ['Region: ' . $b['region'], 3, 'd'], ['School Year: ' . $b['sy'], 4, 'd']]);
        xspan($rows, $mer, [['Classified as Grade: ' . $b['grade'], 1, 'd'], ['Section: ' . $b['section'], 4, 'd'], ['Name of Adviser/Teacher: ' . $b['adviser'], 4, 'd'], ['Signature:', 3, 'd']]);
        $areaSpan = 12 - $nt - 5;   // natitira para sa Learning Areas
        xspan($rows, $mer, array_merge([['LEARNING AREAS', $areaSpan, 'hH24']], array_map(fn($t) => [$t, 1, 'hH24'], $terms), [['FINAL RATING', 2, 'hH24'], ['REMARKS', 3, 'hH24']]));
        foreach ($b['rows'] as $r) {
            xspan($rows, $mer, array_merge([[($r[4] ? '      ' : '') . $r[0], $areaSpan, 'd']], array_map(fn($v) => [$v, 1, 'dc'], $r[1]), [[$r[2], 2, 'dc'], [$r[3], 3, 'dc']]));
        }
        xspan($rows, $mer, array_merge([['General Average', $areaSpan, 'db']], array_fill(0, $nt, ['', 1, 'd']), [[$b['ga'], 2, 'dbc'], [$b['action'], 3, 'dbcw']]));
        if ($b['remedials']) {
            xspan($rows, $mer, [['Remedial Classes: Learning Areas', 3, 'hH36'], ['Conducted from', 2, 'hH36'], ['to', 2, 'hH36'], ['Final Rating', 1, 'hH36'], ['Remedial Class Mark', 1, 'hH36'], ['Recomputed Final Grade', 1, 'hH36'], ['Remarks', 2, 'hH36']]);
            foreach ($b['remedials'] as $r) {
                xspan($rows, $mer, [[$r['area'], 3, 'd'], [fmt_date($r['from']), 2, 'dc'], [fmt_date($r['to']), 2, 'dc'], [$r['final'], 1, 'dc'], [$r['mark'], 1, 'dc'], [$r['recomputed'], 1, 'dc'], [$r['remarks'], 2, 'dc']]);
            }
        }
    }
    $rows[] = [];
    xspan($rows, $mer, [['CERTIFICATION', 12, 'g']]);
    xspan($rows, $mer, [['I CERTIFY that this is a true record of ' . person_name($st) . ' with LRN ' . $st['lrn'] . ' and that he/she is eligible for admission to Grade ________.', 12, 'dwH28']]);
    xspan($rows, $mer, [['Name of School: ' . $section['school_name'], 5, 'd'], ['School ID: ' . $section['school_code'], 3, 'd'], ['Last School Year Attended: ' . $section['school_year'], 4, 'd']]);
    $rows[] = [];
    $rows[] = [];
    xspan($rows, $mer, [['<center>' . xt(date('m/d/Y')) . '</center>', 2, 'R'], ['', 2, ''], ['<center><b>' . xt(mb_strtoupper($section['head_name'])) . '</b></center>', 5, 'R'], ['', 1, ''], ['', 2, '']]);
    xspan($rows, $mer, [['<center>Date</center>', 2, 'R'], ['', 2, ''], ['<center>Signature of Principal/School Head over Printed Name</center>', 5, 'R'], ['', 1, ''], ['<center>(Affix School Seal here)</center>', 2, 'R']]);
    xlsx_send('SF10_' . $st['last_name'] . '_' . $st['lrn'] . '.xlsx', 'SF10', $rows, [1 => 30] + array_fill(2, 11, 9.5), array_merge(['A1:L1', 'A2:L2'], $mer), false);
}

page_header('SF10 · ' . person_name($st), ['print' => 'A4 portrait', 'margin' => '9mm']);
sf_print_bar('sf10', ['section' => $sid, 'student' => $studentId], 'Papel: A4, portrait.');
echo '<p class="no-print actions"><a href="sf10.php?section=' . $sid . '">&larr; Listahan ng mga mag-aaral</a> <a class="btn btn-light btn-sm" href="sf10_edit.php?section=' . $sid . '&student=' . $studentId . '">I-edit ang eligibility / record mula sa ibang paaralan</a></p>';
$warn = [];
foreach ($blocks as $b) { foreach ($b['missing'] as $m) { $warn[] = 'SY ' . $b['sy'] . ' (' . grade_label($b['grade']) . '): ' . $m; } }
sf_warnings($warn);
?>
<style>
  .sf10 { font-size: 8.5pt; }
  .sf10 .bar { background: #d9d9d9; font-weight: 700; text-align: center; padding: .8mm; margin: 2.5mm 0 1.5mm; border: 1px solid #000; }
  .sf10 .kv { display: flex; flex-wrap: wrap; gap: 1mm 4mm; margin-bottom: 1mm; }
  .sf10 .kv div { display: flex; gap: 1mm; align-items: flex-end; }
  .sf10 .kv span { border-bottom: 1px solid #000; min-width: 18mm; padding: 0 1mm; font-weight: 700; min-height: 4mm; }
  .sf10 .block { border: 1px solid #000; padding: 1.5mm; margin-bottom: 2.5mm; break-inside: avoid; }
  .sf10 td.sub { padding-left: 5mm !important; font-style: italic; }
  .sf10 table.sf td { height: 4.6mm; }
</style>
<div class="sheet a4p sf10">
  <div style="font-size:7.5pt">SF10</div>
  <div style="text-align:center">Republic of the Philippines<br>Department of Education</div>
  <h1 class="sf-title" style="font-size:11.5pt">Learner's Permanent Academic Record (SF10)</h1>
  <p class="sf-sub">(Formerly Form 137)</p>
  <div class="bar">LEARNER'S INFORMATION</div>
  <div class="kv"><div>LAST NAME:<span><?= h($st['last_name']) ?></span></div><div>FIRST NAME:<span><?= h($st['first_name']) ?></span></div><div>NAME EXT. (Jr, I, II):<span><?= h($st['name_ext']) ?></span></div><div>MIDDLE NAME:<span><?= h($st['middle_name']) ?></span></div></div>
  <div class="kv"><div>Learner Reference Number (LRN):<span><?= h($st['lrn']) ?></span></div><div>Birthdate (mm/dd/yyyy):<span><?= h(fmt_date($st['birthdate'])) ?></span></div><div>Sex:<span><?= $st['sex'] === 'M' ? 'Male' : 'Female' ?></span></div></div>
  <div class="bar">ELIGIBILITY FOR ENROLMENT</div>
  <div class="kv"><div>Completer:<span><?= h($elig['completer'] ?? '') ?></span></div><div>General Average:<span><?= h($elig['gen_avg'] ?? '') ?></span></div><div>Citation (if any):<span><?= h($elig['citation'] ?? '') ?></span></div></div>
  <div class="kv"><div>Name of School:<span><?= h($elig['school_name'] ?? '') ?></span></div><div>School ID:<span><?= h($elig['school_id'] ?? '') ?></span></div><div>Address of School:<span><?= h($elig['school_address'] ?? '') ?></span></div></div>
  <div class="kv"><div>Other Credential Presented:<span><?= h($elig['other_credential'] ?? '') ?></span></div><div>Rating:<span><?= h($elig['rating'] ?? '') ?></span></div></div>
  <div class="kv"><div>Date of Examination/Assessment (mm/dd/yyyy):<span><?= h($elig['exam_date'] ?? '') ?></span></div><div>Name and Address of Testing Center:<span><?= h($elig['testing_center'] ?? '') ?></span></div></div>
  <div class="bar">SCHOLASTIC RECORD</div>
  <?php
  $blank = ['school' => '', 'school_code' => '', 'district' => '', 'division' => '', 'region' => '', 'grade' => '', 'section' => '', 'sy' => '', 'adviser' => '',
      'rows' => array_fill(0, 9, ['', array_fill(0, count($terms), ''), '', '', false]), 'ga' => '', 'action' => '', 'remedials' => [], 'manual' => true, 'blank' => true];
  foreach (array_merge($blocks, [$blank]) as $b): ?>
    <div class="block">
      <div class="kv"><div>School:<span><?= h($b['school']) ?></span></div><div>School ID:<span><?= h($b['school_code']) ?></span></div><div>District:<span><?= h($b['district']) ?></span></div><div>Division:<span><?= h($b['division']) ?></span></div><div>Region:<span><?= h($b['region']) ?></span></div></div>
      <div class="kv"><div>Classified as Grade:<span><?= h($b['grade'] === '' ? '' : grade_label($b['grade'])) ?></span></div><div>Section:<span><?= h($b['section']) ?></span></div><div>School Year:<span><?= h($b['sy']) ?></span></div><div>Name of Adviser/Teacher:<span><?= h($b['adviser']) ?></span></div><div>Signature:<span></span></div></div>
      <table class="sf"><thead><tr><th rowspan="2" style="width:42%">LEARNING AREAS</th><th colspan="<?= count($terms) ?>"><?= h($cfg['term_heading']) ?> Rating</th><th rowspan="2">FINAL RATING</th><th rowspan="2">REMARKS</th></tr>
        <tr><?php foreach (array_keys($cfg['terms']) as $t) { echo '<th>' . (int)$t . '</th>'; } ?></tr></thead><tbody>
        <?php foreach ($b['rows'] as $r): ?><tr><td<?= $r[4] ? ' class="sub"' : '' ?>><?= h($r[0]) ?></td><?php foreach ($r[1] as $v) { echo '<td class="c">' . h($v) . '</td>'; } ?><td class="c"><?= h($r[2]) ?></td><td class="c"><?= h($r[3]) ?></td></tr><?php endforeach; ?>
        <tr class="total"><td colspan="<?= count($terms) + 1 ?>" style="text-align:right">General Average</td><td class="c"><?= h($b['ga']) ?></td><td class="c"><?= h($b['action']) ?></td></tr>
      </tbody></table>
      <table class="sf" style="margin-top:1.2mm"><tr><th style="width:22%">Remedial Classes</th><th colspan="2">Conducted from (mm/dd/yyyy): <?= h(fmt_date($b['remedials'][0]['from'] ?? null)) ?></th><th colspan="2">to (mm/dd/yyyy): <?= h(fmt_date($b['remedials'][0]['to'] ?? null)) ?></th></tr>
        <tr><th>Learning Areas</th><th>Final Rating</th><th>Remedial Class Mark</th><th>Recomputed Final Grade</th><th>Remarks</th></tr>
        <?php foreach ($b['remedials'] ?: [['area' => '', 'final' => '', 'mark' => '', 'recomputed' => '', 'remarks' => '']] as $r): ?>
          <tr><td><?= h($r['area']) ?></td><td class="c"><?= h($r['final']) ?></td><td class="c"><?= h($r['mark']) ?></td><td class="c"><?= h($r['recomputed']) ?></td><td class="c"><?= h($r['remarks']) ?></td></tr>
        <?php endforeach; ?></table>
      <?php if (!empty($b['blank'])): ?><div class="legend no-print">Blangkong puwang para sa record mula sa ibang paaralan na isusulat-kamay. Puwede rin itong i-encode sa "I-edit ang eligibility / record mula sa ibang paaralan".</div><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <div class="block">
    <div class="bar" style="margin-top:0">CERTIFICATION</div>
    <p>I CERTIFY that this is a true record of <b><?= h(person_name($st)) ?></b> with LRN <b><?= h($st['lrn']) ?></b> and that he/she is eligible for admission to Grade ______.</p>
    <div class="kv"><div>Name of School:<span><?= h($section['school_name']) ?></span></div><div>School ID:<span><?= h($section['school_code']) ?></span></div><div>Last School Year Attended:<span><?= h($blocks ? end($blocks)['sy'] : '') ?></span></div></div>
    <?php sf_signature([['', date('m/d/Y'), 'Date'], ['', $section['head_name'], 'Signature of Principal/School Head over Printed Name'], ['', '', '(Affix School Seal here)']]); ?>
  </div>
</div>
<?php page_footer();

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
    $rows = [[xc($title, 't')], [xc($sub, '')], [], [xc("LEARNER'S INFORMATION", 'b')],
        [xc('LAST NAME:', 'b'), xc($st['last_name'], ''), xc('FIRST NAME:', 'b'), xc($st['first_name'], ''), xc('NAME EXT.:', 'b'), xc($st['name_ext'], ''), xc('MIDDLE NAME:', 'b'), xc($st['middle_name'], '')],
        [xc('LRN:', 'b'), xc($st['lrn'], ''), xc('Birthdate:', 'b'), xc(fmt_date($st['birthdate']), ''), xc('Sex:', 'b'), xc($st['sex'], '')], [],
        [xc('ELIGIBILITY FOR ENROLMENT', 'b')]];
    foreach (sf10_eligibility_fields() as $k => $label) { $rows[] = [xc($label . ':', ''), xc($elig[$k] ?? '', '')]; }
    $rows[] = [];
    $rows[] = [xc('SCHOLASTIC RECORD', 'b')];
    foreach ($blocks as $b) {
        $rows[] = [];
        $rows[] = [xc('School:', 'b'), xc($b['school'], ''), xc('School ID:', 'b'), xc($b['school_code'], ''), xc('District:', 'b'), xc($b['district'], ''), xc('Division:', 'b'), xc($b['division'], ''), xc('Region:', 'b'), xc($b['region'], '')];
        $rows[] = [xc('Classified as Grade:', 'b'), xc($b['grade'], ''), xc('Section:', 'b'), xc($b['section'], ''), xc('School Year:', 'b'), xc($b['sy'], ''), xc('Name of Adviser/Teacher:', 'b'), xc($b['adviser'], '')];
        $rows[] = xrow(array_merge(['LEARNING AREAS'], $terms, ['FINAL RATING', 'REMARKS']), 'h');
        foreach ($b['rows'] as $r) { $rows[] = array_merge([xc(($r[4] ? '    ' : '') . $r[0])], xrow(array_merge($r[1], [$r[2], $r[3]]), 'dc')); }
        $rows[] = array_merge([xc('General Average', 'db')], xrow(array_merge(array_fill(0, count($terms), ''), [$b['ga'], $b['action']]), 'dbc'));
        if ($b['remedials']) {
            $rows[] = xrow(['Remedial Classes: Learning Areas', 'Conducted from', 'to', 'Final Rating', 'Remedial Class Mark', 'Recomputed Final Grade', 'Remarks'], 'h');
            foreach ($b['remedials'] as $r) { $rows[] = xrow([$r['area'], fmt_date($r['from']), fmt_date($r['to']), $r['final'], $r['mark'], $r['recomputed'], $r['remarks']], 'dc'); }
        }
    }
    $rows[] = [];
    $rows[] = [xc('CERTIFICATION: I CERTIFY that this is a true record of ' . person_name($st) . ' with LRN ' . $st['lrn'] . '.', '')];
    $rows[] = [xc('School Head: ' . $section['head_name'], 'b')];
    xlsx_send('SF10_' . $st['last_name'] . '_' . $st['lrn'] . '.xlsx', 'SF10', $rows, [1 => 36, 2 => 18, 3 => 14, 4 => 14, 5 => 16, 6 => 18, 7 => 22, 8 => 18, 9 => 10, 10 => 14]);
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

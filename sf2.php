<?php
/** SF2 Daily Attendance Report of Learners: buwanang grid at buod ayon sa formula ng opisyal na form. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_attendance.php';
$section = require_section_for_form('sf2', (int)($_GET['section'] ?? 0));
$sid = (int)$section['id'];
$syInfo = sy_info((int)$section['school_id'], $section['school_year']);
$months = sy_months($syInfo);
$ym = get_str('month');
if (!isset($months[$ym])) { $ym = isset($months[date('Y-m')]) ? date('Y-m') : (string)array_key_first($months); }
$learners = section_learners($sid);
$data = att_load([$sid], att_lookback($ym), date('Y-m-t', strtotime($ym . '-01')));
$att = $data['att'][$sid] ?? [];
$r = sf2_compute($learners, $data['days'][$sid] ?? [], $att, $ym, $syInfo);
$isDay = array_flip($r['month_days']);
$cols = array_values(array_unique(array_merge(array_filter(month_weekdays($ym), fn($d) => $d >= $syInfo['start'] && $d <= $syInfo['end']), $r['month_days'])));
sort($cols);
$dow = ['', 'M', 'T', 'W', 'TH', 'F', 'SAT', 'SUN'];
$title = 'School Form 2 (SF2) Daily Attendance Report of Learners';
$sub = '(This replaces Form 1, Form 2 & STS Form 4 - Absenteeism and Dropout Profile)';
$pairs = sf_header_pairs($section, $section, ['Report for the Month of' => $months[$ym]]);
$groups = ['M' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'M')), 'F' => array_values(array_filter($learners, fn($l) => $l['sex'] === 'F'))];
$s = $r['sum'];
$c = $r['calc'];
$summary = [
    ['* Enrolment as of (1st Friday of the School Year)', $s['enrol_bosy'], false],
    ['Late Enrollment during the month (beyond cut-off)', $s['late_month'], false],
    ['Registered Learners as of end of the month', $s['registered'], false],
    ['Percentage of Enrolment as of end of the month', $c['pct_enrol'], true],
    ['Average Daily Attendance', $c['ada'], true],
    ['Percentage of Attendance for the month', $c['pct_att'], true],
    ['Number of students absent for 5 consecutive days', $s['consec5'], false],
    ['Drop out', $s['drop_month'], false],
    ['Transferred out', $s['to_month'], false],
    ['Transferred in', $s['ti_month'], false],
];
$cell = function (array $l, string $d) use ($isDay, $att): string {
    if (!isset($isDay[$d]) || !enrol_active_on($l, $d)) { return '-'; }
    return ['present' => '', 'absent' => 'x', 'tardy' => 'T'][$att[(int)$l['id']][$d] ?? 'present'];
};

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $h1 = count($rows) + 1;
    $nc = count($cols);
    $rows[] = xrow(array_merge(['No.', "LEARNER'S NAME\n(Last Name, First Name, Middle Name)"], array_map(fn($d) => (int)substr($d, 8), $cols), ['Total for the Month', '', 'REMARKS (If DROPPED OUT, state reason, please refer to legend number 2. If TRANSFERRED IN/OUT, write the name of School.)']), 'hH24');
    $rows[] = xrow(array_merge(['', ''], array_map(fn($d) => strtoupper($dow[(int)date('N', strtotime($d))]), $cols), ['ABSENT', 'TARDY', '']), 'hH24');
    $mer = ['A' . $h1 . ':A' . ($h1 + 1), 'B' . $h1 . ':B' . ($h1 + 1), xcol($nc + 3) . $h1 . ':' . xcol($nc + 4) . $h1, xcol($nc + 5) . $h1 . ':' . xcol($nc + 5) . ($h1 + 1)];
    foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label) {
        foreach ($groups[$sx] as $i => $l) {
            $line = [xc($i + 1, 'dc'), xc(person_name($l))];
            foreach ($cols as $d) { $line[] = xc($cell($l, $d) === '-' ? '' : $cell($l, $d), 'dc'); }
            $rows[] = array_merge($line, [xc($r['rows'][(int)$l['id']]['absent'], 'dc'), xc($r['rows'][(int)$l['id']]['tardy'], 'dc'), xc(enrol_remark($l), 'dw')]);
        }
        $rows[] = xrow(array_merge(['', $label . ' | TOTAL Per Day'], array_map(fn($d) => isset($isDay[$d]) ? $r['per_day'][$d][$sx] : '', $cols), ['', '', '']), 'dbc');
    }
    $rows[] = xrow(array_merge(['', 'Combined TOTAL PER DAY'], array_map(fn($d) => isset($isDay[$d]) ? $r['per_day'][$d]['T'] : '', $cols), ['', '', '']), 'dbc');
    $rows[] = [];
    $rows[] = ['', xc('1. CODES FOR CHECKING ATTENDANCE: (blank) - Present; (x) - Absent; T - Tardy (half shaded on the printed form)', '')];
    $rows[] = ['', xc('Month: ' . $months[$ym], 'b'), '', xc('No. of Days of Classes: ' . $r['n_days'], 'b')];
    // Summary: bawat bilang ay sakop ang 3 makikitid na column ng petsa para hindi maputol
    $sumRow = function (array $c, string $st) use (&$rows, &$mer): void {
        $rn = count($rows) + 1;
        $rows[] = ['', xc($c[0], $st === 'h' ? 'h' : 'dw'), xc($c[1], $st), xc('', $st), xc('', $st), xc($c[2], $st), xc('', $st), xc('', $st), xc($c[3], $st), xc('', $st), xc('', $st)];
        array_push($mer, "C$rn:E$rn", "F$rn:H$rn", "I$rn:K$rn");
    };
    $sumRow(['Summary', 'M', 'F', 'TOTAL'], 'h');
    foreach ($summary as [$label, $v, $dec]) {
        $sumRow([$label, $dec ? pct2($v['M']) : $v['M'], $dec ? pct2($v['F']) : $v['F'], $dec ? pct2($v['T']) : $v['T']], 'dc');
    }
    $rows[] = [];
    $rows[] = ['', xc('I certify that this is a true and correct report.', '')];
    $rows[] = ['', xc($section['adviser_name'] ?? '', 'b'), '', '', '', '', xc('Attested by: ' . $section['head_name'], 'b')];
    $rows[] = ['', xc('(Signature of Teacher over Printed Name)', ''), '', '', '', '', xc('(Signature of School Head over Printed Name)', '')];
    xlsx_send('SF2_' . $section['grade_level'] . '-' . $section['name'] . '_' . $ym . '.xlsx', 'SF2', $rows, [1 => 5, 2 => 38] + array_fill(3, count($cols), 4.5) + [count($cols) + 3 => 9, count($cols) + 4 => 9, count($cols) + 5 => 40], $mer);
}

page_header('SF2 · ' . section_title($section), ['print' => 'A4 landscape', 'margin' => '6mm']);
sf_print_bar('sf2', ['section' => $sid, 'month' => $ym], 'Papel: A4, landscape.');
echo '<form method="get" class="row no-print" style="margin-bottom:1rem"><input type="hidden" name="section" value="' . $sid . '"><label class="fit">Buwan<select name="month" onchange="this.form.submit()">' . options($months, $ym) . '</select></label></form>';
$warn = [];
if ($r['n_days'] === 0) { $warn[] = 'Wala pang nakatakdang araw ng klase sa ' . $months[$ym] . '. Itakda ito sa Attendance ng section.'; }
if (!$syInfo['is_set']) { $warn[] = 'Hindi pa nakatakda ang unang araw ng klase; ginamit ang ' . fmt_date($syInfo['first_friday']) . ' bilang 1st Friday.'; }
sf_warnings($warn);
?>
<style>
  .sf2 td.dcell { width: 5.2mm; height: 4.4mm; text-align: center; padding: 0; font-weight: 700; }
  .sf2 td.off { background: #cfcfcf; }
  .sf2 td.tardy { background: linear-gradient(to bottom right, #555 0 50%, #fff 50% 100%); }
  .sf2 td.nm { white-space: nowrap; max-width: 62mm; overflow: hidden; }
  .sf2-notes { font-size: 6.3pt; line-height: 1.25; }
  .sf2-notes p { margin: 0 0 .6mm; }
</style>
<div class="sheet a4l sf2">
<?php sf_title_block($title, $sub, $pairs); ?>
<table class="sf"><thead>
  <tr><th rowspan="2">No.</th><th rowspan="2">LEARNER'S NAME<br>(Last Name, First Name, Middle Name)</th>
    <?php foreach ($cols as $d) { echo '<th>' . (int)substr($d, 8) . '</th>'; } ?>
    <th colspan="2">Total for the Month</th><th rowspan="2">REMARKS (If DROPPED OUT, state reason. If TRANSFERRED IN/OUT, write the name of School.)</th></tr>
  <tr><?php foreach ($cols as $d) { echo '<th>' . $dow[(int)date('N', strtotime($d))] . '</th>'; } ?><th>ABSENT</th><th>TARDY</th></tr>
</thead><tbody>
<?php foreach (['M' => 'MALE', 'F' => 'FEMALE'] as $sx => $label):
    foreach ($groups[$sx] as $i => $l): ?>
      <tr><td class="c"><?= $i + 1 ?></td><td class="nm"><?= h(person_name($l)) ?></td>
        <?php foreach ($cols as $d) { $v = $cell($l, $d); echo '<td class="dcell' . ($v === '-' ? ' off' : ($v === 'T' ? ' tardy' : '')) . '">' . ($v === 'x' ? 'x' : '') . '</td>'; } ?>
        <td class="c"><?= $r['rows'][(int)$l['id']]['absent'] ?: '' ?></td><td class="c"><?= $r['rows'][(int)$l['id']]['tardy'] ?: '' ?></td><td><?= h(enrol_remark($l)) ?></td></tr>
    <?php endforeach; ?>
    <tr class="total"><td></td><td><?= $label ?> | TOTAL Per Day</td><?php foreach ($cols as $d) { echo '<td class="c">' . (isset($isDay[$d]) ? $r['per_day'][$d][$sx] : '') . '</td>'; } ?><td></td><td></td><td></td></tr>
<?php endforeach; ?>
  <tr class="total"><td></td><td>Combined TOTAL PER DAY</td><?php foreach ($cols as $d) { echo '<td class="c">' . (isset($isDay[$d]) ? $r['per_day'][$d]['T'] : '') . '</td>'; } ?><td></td><td></td><td></td></tr>
</tbody></table>
<div class="cols keep sf2-notes" style="margin-top:2mm">
  <div style="flex:3">
    <p><b>GUIDELINES:</b></p>
    <p>1. The attendance shall be accomplished daily. Refer to the codes for checking learners' attendance.</p>
    <p>2. Dates shall be written in the columns after Learner's Name.</p>
    <p>3. To compute the following:</p>
    <p>&nbsp; a. Percentage of Enrolment = (Registered Learners as of end of the month ÷ Enrolment as of 1st Friday of the school year) x 100</p>
    <p>&nbsp; b. Average Daily Attendance = Total Daily Attendance ÷ Number of School Days in reporting month</p>
    <p>&nbsp; c. Percentage of Attendance for the month = (Average daily attendance ÷ Registered Learners as of end of the month) x 100</p>
    <p>4. Every end of the month, the class adviser will submit this form to the office of the principal for recording of summary table into School Form 4. Once signed by the principal, this form should be returned to the adviser.</p>
    <p>5. The adviser will provide necessary interventions including but not limited to home visitation to learner/s who were absent for 5 consecutive days and/or those at risk of dropping out.</p>
    <p>6. Attendance performance of learners will be reflected in Form 137 and Form 138 every grading period.</p>
    <p>* Beginning of School Year cut-off report is every 1st Friday of the School Year</p>
  </div>
  <div style="flex:2">
    <p><b>1. CODES FOR CHECKING ATTENDANCE</b></p>
    <p>(blank) - Present; (x) - Absent; Tardy (half shaded = Upper for Late Comer, Lower for Cutting Classes)</p>
    <p><b>2. REASONS/CAUSES FOR DROPPING OUT</b></p>
    <p><b>a. Domestic-Related Factors:</b> a.1. Had to take care of siblings; a.2. Early marriage/pregnancy; a.3. Parents' attitude toward schooling; a.4. Family problems</p>
    <p><b>b. Individual-Related Factors:</b> b.1. Illness; b.2. Overage; b.3. Death; b.4. Drug Abuse; b.5. Poor academic performance; b.6. Lack of interest/Distractions; b.7. Hunger/Malnutrition</p>
    <p><b>c. School-Related Factors:</b> c.1. Teacher Factor; c.2. Physical condition of classroom; c.3. Peer influence</p>
    <p><b>d. Geographic/Environmental:</b> d.1. Distance between home and school; d.2. Armed conflict (incl. Tribal wars &amp; clan feuds); d.3. Calamities/Disasters</p>
    <p><b>e. Financial-Related:</b> e.1. Child labor, work &nbsp; <b>f. Others</b> (Specify)</p>
  </div>
  <div style="flex:3">
    <table class="sf">
      <tr><th style="text-align:left">Month: <?= h($months[$ym]) ?></th><th colspan="3" style="text-align:left">No. of Days of Classes: <?= (int)$r['n_days'] ?></th></tr>
      <tr><th>Summary</th><th>M</th><th>F</th><th>TOTAL</th></tr>
      <?php foreach ($summary as [$label, $v, $dec]): ?>
        <tr><td><?= h($label) ?></td><?php foreach (['M', 'F', 'T'] as $k) { echo '<td class="c">' . h($dec ? pct2($v[$k]) : $v[$k]) . '</td>'; } ?></tr>
      <?php endforeach; ?>
    </table>
    <?php if ($r['consec_names']): ?><p style="margin-top:1mm"><b>Absent for 5 consecutive days:</b> <?= h(implode('; ', $r['consec_names'])) ?></p><?php endif; ?>
    <p style="margin-top:1.5mm"><i>I certify that this is a true and correct report.</i></p>
    <?php sf_signature([['', $section['adviser_name'] ?? '', '(Signature of Teacher over Printed Name)'], ['Attested by:', $section['head_name'], '(Signature of School Head over Printed Name)']]); ?>
  </div>
</div>
</div>
<?php page_footer();

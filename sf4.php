<?php
/** SF4 Monthly Learner's Movement and Attendance: buod ng buong paaralan kada grade at section. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_attendance.php';
$school = require_school_for_form('sf4', (int)($_GET['school'] ?? (current_user()['school_id'] ?? 0)));
$schoolId = (int)$school['id'];
$sy = sf_school_year($school);
$syInfo = sy_info($schoolId, $sy);
$months = sy_months($syInfo);
$ym = get_str('month');
if (!isset($months[$ym])) { $ym = isset($months[date('Y-m')]) ? date('Y-m') : (string)array_key_first($months); }
$sections = school_sections($schoolId, $sy);
$ids = array_map(fn($s) => (int)$s['id'], $sections);
$learners = learners_by_section($ids);
$data = att_load($ids, att_lookback($ym), date('Y-m-t', strtotime($ym . '-01')));

// Mga column: [key sa sum/calc, decimal?]
$metrics = [['registered', false], ['ada', true], ['pct_att', true], ['drop_prev', false], ['drop_month', false], ['drop_cum', false],
    ['to_prev', false], ['to_month', false], ['to_cum', false], ['ti_prev', false], ['ti_month', false], ['ti_cum', false]];
$blank = fn() => array_fill_keys(array_column($metrics, 0), ['M' => 0, 'F' => 0, 'T' => 0]);
$lines = [];
$byGrade = [];
$grand = $blank();
$noDays = [];
foreach ($sections as $sec) {
    $r = sf2_compute($learners[(int)$sec['id']], $data['days'][(int)$sec['id']] ?? [], $data['att'][(int)$sec['id']] ?? [], $ym, $syInfo);
    if ($r['n_days'] === 0) { $noDays[] = section_title($sec); }
    $v = $blank();
    foreach (['M', 'F', 'T'] as $k) {
        $v['registered'][$k] = $r['sum']['registered'][$k];
        $v['ada'][$k] = $r['calc']['ada'][$k] ?? 0.0;
        foreach (['drop', 'to', 'ti'] as $m) {
            $v[$m . '_prev'][$k] = $r['sum'][$m . '_prev'][$k];
            $v[$m . '_month'][$k] = $r['sum'][$m . '_month'][$k];
            $v[$m . '_cum'][$k] = $r['sum'][$m . '_prev'][$k] + $r['sum'][$m . '_month'][$k];
        }
    }
    $g = $sec['grade_level'];
    $byGrade[$g] ??= $blank();
    foreach ($v as $key => $mf) {
        foreach ($mf as $k => $n) { $byGrade[$g][$key][$k] += $n; $grand[$key][$k] += $n; }
    }
    $lines[] = ['section' => $sec, 'v' => $v];
}
// Percentage of attendance = ADA ÷ registered x 100 (para rin sa mga subtotal)
$withPct = function (array $v): array {
    foreach (['M', 'F', 'T'] as $k) { $v['pct_att'][$k] = $v['registered'][$k] > 0 ? $v['ada'][$k] / $v['registered'][$k] * 100 : null; }
    return $v;
};
$cells = function (array $v) use ($metrics, $withPct): array {
    $v = $withPct($v);
    $out = [];
    foreach ($metrics as [$key, $dec]) {
        foreach (['M', 'F', 'T'] as $k) { $out[] = $dec ? pct2($v[$key][$k] === null ? null : (float)$v[$key][$k]) : (string)$v[$key][$k]; }
    }
    return $out;
};
$title = "School Form 4 (SF4) Monthly Learner's Movement and Attendance";
$sub = '(This replaces Form 3 & STS Form 4-Absenteeism and Dropout Profile)';
$pairs = sf_header_pairs($school, null, ['School Year' => $sy, 'Report for the Month of' => $months[$ym]]);
$heads = ['REGISTERED LEARNERS (As of End of the Month)', 'Daily Average', 'Percentage for the Month', '(A) Cumulative as of Previous Month', '(B) For the Month', '(A+B) Cumulative as of End of the Month'];

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $top = ['GRADE/ YEAR LEVEL', 'SECTION', 'NAME OF ADVISER', 'REGISTERED LEARNERS (As of End of the Month)', '', '', 'ATTENDANCE: Daily Average', '', '', 'ATTENDANCE: Percentage for the Month', '', ''];
    foreach (['DROPPED OUT', 'TRANSFERRED OUT', 'TRANSFERRED IN'] as $grp) {
        foreach (['(A) Cumulative as of Previous Month', '(B) For the Month', '(A+B) Cumulative as of End of the Month'] as $x) { array_push($top, $grp . ' ' . $x, '', ''); }
    }
    $hdrRow = count($rows) + 1;
    $rows[] = xrow($top, 'h');
    $rows[] = xrow(array_merge(['', '', ''], array_merge(...array_fill(0, 12, ['M', 'F', 'T']))), 'h');
    $prev = null;
    foreach ($lines as $ln) {
        $g = $ln['section']['grade_level'];
        if ($prev !== null && $prev !== $g) { $rows[] = xrow(array_merge([grade_label($prev) . ' TOTAL', '', ''], $cells($byGrade[$prev])), 'dbc'); }
        $prev = $g;
        $rows[] = array_merge([xc(grade_label($g)), xc($ln['section']['name']), xc($ln['section']['adviser_name'] ?? '')], xrow($cells($ln['v']), 'dc'));
    }
    if ($prev !== null) { $rows[] = xrow(array_merge([grade_label($prev) . ' TOTAL', '', ''], $cells($byGrade[$prev])), 'dbc'); }
    $rows[] = xrow(array_merge(['TOTAL', '', ''], $cells($grand)), 'dbc');
    $rows[] = [];
    $rows[] = [xc('Prepared and Submitted by: ' . $school['head_name'], 'b')];
    $rows[] = [xc('(Signature of School Head over Printed Name)', '')];
    $merges = xmerges($hdrRow, 4, 12, 3);
    xlsx_send('SF4_' . $school['school_code'] . '_' . $ym . '.xlsx', 'SF4', $rows, [1 => 14, 2 => 16, 3 => 26] + array_fill(4, 36, 7), $merges);
}

page_header('SF4 · ' . $school['name'], ['print' => 'legal landscape', 'margin' => '6mm']);
sf_print_bar('sf4', ['school' => $schoolId, 'sy' => $sy, 'month' => $ym], 'Papel: Legal, landscape.');
echo '<form method="get" class="row no-print" style="margin-bottom:1rem"><input type="hidden" name="school" value="' . $schoolId . '"><input type="hidden" name="sy" value="' . h($sy) . '"><label class="fit">Buwan<select name="month" onchange="this.form.submit()">' . options($months, $ym) . '</select></label></form>';
$warn = [];
if (!$sections) { $warn[] = 'Walang section sa SY ' . $sy . '.'; }
if ($noDays) { $warn[] = 'Walang nakatakdang araw ng klase sa ' . $months[$ym] . ' ang: ' . implode(', ', $noDays) . '. Blangko ang attendance nila.'; }
sf_warnings($warn);
echo '<div class="sheet legl"><style>.sf4 th, .sf4 td { font-size: 7.4pt !important; padding: .8mm .5mm !important; }</style>';
sf_title_block($title, $sub, $pairs);
echo '<table class="sf sf4"><thead><tr><th rowspan="3">GRADE/ YEAR LEVEL</th><th rowspan="3">SECTION</th><th rowspan="3">NAME OF ADVISER</th><th rowspan="2" colspan="3">REGISTERED LEARNERS<br>(As of End of the Month)</th><th colspan="6">ATTENDANCE</th><th colspan="9">DROPPED OUT</th><th colspan="9">TRANSFERRED OUT</th><th colspan="9">TRANSFERRED IN</th></tr><tr><th colspan="3">Daily Average</th><th colspan="3">Percentage for the Month</th>';
for ($i = 0; $i < 3; $i++) { echo '<th colspan="3">(A) Cumulative as of Previous Month</th><th colspan="3">(B) For the Month</th><th colspan="3">(A+B) Cumulative as of End of the Month</th>'; }
echo '</tr><tr>' . str_repeat('<th>M</th><th>F</th><th>T</th>', 12) . '</tr></thead><tbody>';
$tds = fn(array $vals) => implode('', array_map(fn($x) => '<td class="c">' . h($x) . '</td>', $vals));
$prev = null;
foreach ($lines as $ln) {
    $g = $ln['section']['grade_level'];
    if ($prev !== null && $prev !== $g) { echo '<tr class="total"><td colspan="3">' . h(grade_label($prev)) . ' TOTAL</td>' . $tds($cells($byGrade[$prev])) . '</tr>'; }
    $prev = $g;
    echo '<tr><td>' . h(grade_label($g)) . '</td><td>' . h($ln['section']['name']) . '</td><td>' . h($ln['section']['adviser_name'] ?? '') . '</td>' . $tds($cells($ln['v'])) . '</tr>';
}
if ($prev !== null) { echo '<tr class="total"><td colspan="3">' . h(grade_label($prev)) . ' TOTAL</td>' . $tds($cells($byGrade[$prev])) . '</tr>'; }
echo '<tr class="grp"><td colspan="3">TOTAL</td>' . $tds($cells($grand)) . '</tr></tbody></table>';
echo '<div class="legend"><b>GUIDELINES:</b> 1. This form shall be accomplished every end of the month using the summary box of SF2 submitted by the teachers/advisers to update figures for the month. 2. Furnish the Division Office with a copy a week after June 30, October 30 &amp; March 31. 3. Enrolment and other related data shall be reported by the School Head in the LIS.</div>';
sf_signature([['Prepared and Submitted by:', $school['head_name'], '(Signature of School Head over Printed Name)']]);
echo '</div>';
page_footer();

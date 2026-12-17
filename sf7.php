<?php
/** SF7 School Personnel Assignment List and Basic Profile (buong paaralan). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$school = require_school_for_form('sf7', (int)($_GET['school'] ?? (current_user()['school_id'] ?? 0)));
$schoolId = (int)$school['id'];
$sy = sf_school_year($school);
$people = q("SELECT * FROM personnel WHERE school_id = ? ORDER BY category = 'non_teaching', category = 'teaching', full_name", [$schoolId])->fetchAll();
$loads = [];
if ($people) {
    $ids = array_column($people, 'id');
    foreach (q('SELECT * FROM personnel_loads WHERE personnel_id IN (' . in_marks($ids) . ') ORDER BY time_from', $ids) as $l) { $loads[(int)$l['personnel_id']][] = $l; }
}
$advisory = [];
foreach (school_sections($schoolId, $sy) as $s) { if ($s['adviser_id']) { $advisory[(int)$s['adviser_id']][] = section_title($s); } }
$isNational = fn(array $p) => stripos($p['fund_source'], 'national') !== false;
// (A) Nationally-funded teaching at teaching-related, (B) nationally-funded non-teaching, (C) iba pang pondo
$A = []; $B = []; $C = [];
foreach ($people as $p) {
    if ($isNational($p) && $p['category'] !== 'non_teaching') { $A[$p['position']] = ($A[$p['position']] ?? 0) + 1; }
    elseif ($isNational($p)) { $B[$p['position']] = ($B[$p['position']] ?? 0) + 1; }
    else {
        $k = $p['position'] . '|' . $p['appointment'] . '|' . $p['fund_source'];
        $C[$k] ??= ['t' => 0, 'n' => 0];
        $C[$k][$p['category'] === 'non_teaching' ? 'n' : 't']++;
    }
}
$assign = function (array $p) use ($advisory): string {
    $parts = [];
    if ($p['user_id'] && isset($advisory[(int)$p['user_id']])) { $parts[] = 'Adviser: ' . implode(', ', $advisory[(int)$p['user_id']]); }
    if ($p['ancillary'] !== '') { $parts[] = $p['ancillary']; }
    return implode('; ', $parts);
};
$t5 = fn(?string $t) => $t ? date('g:i A', strtotime($t)) : '';
$title = 'School Form 7 (SF7) School Personnel Assignment List and Basic Profile';
$sub = '(This replaces Form 12-Monthly Status Report for Teachers, Form 19-Assignment List, Form 29-Teacher Program and Form 31-Summary Information of Teachers)';
$pairs = sf_header_pairs($school, null, ['School Year' => $sy]);
$heads = ['Employee No. (or Tax Identification Number - T.I.N.)', 'Name of School Personnel (Arrange by Position, Descending)', 'Sex', 'Fund Source', 'Position/ Designation',
    'Nature of Appointment/ Employment Status', 'Degree / Post Graduate', 'Major/ Specialization', 'Minor', 'Subject Taught (include Grade & Section), Advisory Class & Other Ancillary Assignment',
    'DAY (M/T/W/TH/F)', 'From (00:00)', 'To (00:00)', 'Total Actual Teaching Minutes per Week', 'Remarks (For Detailed Items, Indicate name of school/office, For IP - Ethnicity)'];

if (get_str('format') === 'xlsx') {
    require __DIR__ . '/inc/xlsx.php';
    $rows = xlsx_header_rows($title, $sub, $pairs);
    $rows[] = xrow(['(A) Nationally-Funded Teaching Related Items: Title of Plantilla Position', 'Number of Incumbent'], 'h');
    foreach ($A as $pos => $n) { $rows[] = xrow([$pos, $n]); }
    $rows[] = xrow(['(B) Nationally-Funded Non Teaching Items: Title of Plantilla Position', 'Number of Incumbent'], 'h');
    foreach ($B as $pos => $n) { $rows[] = xrow([$pos, $n]); }
    $rows[] = xrow(['(C) Other Appointments and Funding Sources: Title of Designation', 'Appointment (Contractual, Substitute, Volunteer, others)', 'Fund Source', 'Teaching', 'Non-Teaching'], 'h');
    foreach ($C as $k => $n) { $rows[] = xrow(array_merge(explode('|', $k), [$n['t'], $n['n']])); }
    $rows[] = [];
    $rows[] = xrow($heads, 'h');
    foreach ($people as $p) {
        $mine = $loads[(int)$p['id']] ?? [[]];
        $total = array_sum(array_column($loads[(int)$p['id']] ?? [], 'minutes_per_week'));
        foreach ($mine as $i => $l) {
            $base = $i === 0 ? [$p['employee_no'], $p['full_name'], $p['sex'], $p['fund_source'], $p['position'], $p['appointment'], $p['highest_degree'], $p['major'], $p['minor']] : array_fill(0, 9, '');
            $subj = trim(($l['subject'] ?? '') . ($i === 0 && $assign($p) !== '' ? ' | ' . $assign($p) : ''), ' |');
            $rows[] = xrow(array_merge($base, [$subj, $l['days'] ?? '', $t5($l['time_from'] ?? null), $t5($l['time_to'] ?? null), $i === 0 && $total ? $total : '', $i === 0 ? $p['remarks'] : '']), 'dw');
        }
    }
    $rows[] = [];
    $rows[] = [xc('Updated as of: ' . date('m/d/Y'), ''), '', '', xc('Prepared by: ' . $school['head_name'] . ' (Signature of School Head over Printed Name)', '')];
    xlsx_send('SF7_' . $school['school_code'] . '_' . $sy . '.xlsx', 'SF7', $rows, [1 => 22, 2 => 30, 3 => 12, 4 => 16, 5 => 20, 6 => 20, 7 => 18, 8 => 18, 9 => 14, 10 => 44, 11 => 10, 12 => 11, 13 => 11, 14 => 14, 15 => 26]);
}

page_header('SF7 · ' . $school['name'], ['print' => 'legal landscape', 'margin' => '7mm']);
sf_print_bar('sf7', ['school' => $schoolId, 'sy' => $sy], 'Papel: Legal, landscape.');
sf_warnings($people ? [] : ['Wala pang personnel profile. Idagdag sa "Personnel".']);
echo '<div class="sheet legl">';
sf_title_block($title, $sub, $pairs);
echo '<div class="cols"><div style="flex:1"><table class="sf"><tr><th colspan="2">(A) Nationally-Funded Teaching Related Items</th></tr><tr><th>Title of Plantilla Position (as appeared in the appointment document/PSIPOP)</th><th>Number of Incumbent</th></tr>';
foreach ($A ?: ['' => ''] as $pos => $n) { echo '<tr><td>' . h($pos) . '&nbsp;</td><td class="c">' . h($n) . '</td></tr>'; }
echo '</table></div><div style="flex:1"><table class="sf"><tr><th colspan="2">(B) Nationally-Funded Non Teaching Items</th></tr><tr><th>Title of Plantilla Position (as appeared in the appointment document/PSIPOP)</th><th>Number of Incumbent</th></tr>';
foreach ($B ?: ['' => ''] as $pos => $n) { echo '<tr><td>' . h($pos) . '&nbsp;</td><td class="c">' . h($n) . '</td></tr>'; }
echo '</table></div><div style="flex:1.6"><table class="sf"><tr><th colspan="5">(C) Other Appointments and Funding Sources</th></tr><tr><th rowspan="2">Title of Designation (as appear in the contract/document: Teacher, Clerk, Security Guard, Driver etc.)</th><th rowspan="2">Appointment: (Contractual, Substitute, Volunteer, others specify)</th><th rowspan="2">Fund Source (SEF, PTA, NGO\'s etc.)</th><th colspan="2">Number of Incumbent</th></tr><tr><th>Teaching</th><th>Non-Teaching</th></tr>';
foreach ($C ?: ['||' => ['t' => '', 'n' => '']] as $k => $n) { [$a, $b, $c] = explode('|', $k); echo '<tr><td>' . h($a) . '&nbsp;</td><td>' . h($b) . '</td><td>' . h($c) . '</td><td class="c">' . h($n['t']) . '</td><td class="c">' . h($n['n']) . '</td></tr>'; }
echo '</table></div></div>';
echo '<table class="sf" style="margin-top:3mm"><thead><tr><th rowspan="2">Employee No. (or Tax Identification Number - T.I.N.)</th><th rowspan="2">Name of School Personnel<br>(Arrange by Position, Descending)</th><th rowspan="2">Sex</th><th rowspan="2">Fund Source</th><th rowspan="2">Position/ Designation</th><th rowspan="2">Nature of Appointment/ Employment Status</th><th colspan="3">EDUCATIONAL QUALIFICATION</th><th rowspan="2">Subject Taught (include Grade &amp; Section), Advisory Class &amp; Other Ancillary Assignment</th><th colspan="3">Daily Program (time duration)</th><th rowspan="2">Total Actual Teaching Minutes per Week</th><th rowspan="2">Remarks (For Detailed Items, Indicate name of school/office, For IP - Ethnicity)</th></tr><tr><th>Degree / Post Graduate</th><th>Major/ Specialization</th><th>Minor</th><th>DAY (M/T/W/TH/F)</th><th>From (00:00)</th><th>To (00:00)</th></tr></thead><tbody>';
foreach ($people as $p) {
    $mine = $loads[(int)$p['id']] ?? [];
    $extra = $assign($p);
    $lines = $mine;
    if ($extra !== '' || !$mine) { $lines[] = ['subject' => $extra, 'days' => '', 'time_from' => null, 'time_to' => null]; }
    $n = count($lines);
    $total = array_sum(array_column($mine, 'minutes_per_week'));
    foreach ($lines as $i => $l) {
        echo '<tr>';
        if ($i === 0) {
            foreach ([$p['employee_no'], $p['full_name'], $p['sex'], $p['fund_source'], $p['position'], $p['appointment'], $p['highest_degree'], $p['major'], $p['minor']] as $k => $v) { echo '<td rowspan="' . $n . '"' . ($k === 2 ? ' class="c"' : '') . '>' . h($v) . '</td>'; }
        }
        echo '<td>' . h($l['subject']) . '</td><td class="c">' . h($l['days']) . '</td><td class="c">' . h($t5($l['time_from'])) . '</td><td class="c">' . h($t5($l['time_to'])) . '</td>';
        if ($i === 0) { echo '<td rowspan="' . $n . '" class="c">' . ($total ?: '') . '</td><td rowspan="' . $n . '">' . h($p['remarks']) . '</td>'; }
        echo '</tr>';
    }
}
if (!$people) { echo '<tr><td colspan="15">&nbsp;</td></tr>'; }
echo '</tbody></table>';
echo '<div class="legend"><b>GUIDELINES:</b> 1. This form shall be accomplished at the beginning of the school year by the school head. In case of movement of teachers and personnel during the school year, an updated Form 7 must be submitted to the Division Office. 2. All school personnel, regardless of position/nature of appointment should be included in this form and should be listed from the highest rank down to the lowest. 3. Please reflect subjects being taught and if teacher handling advisory class or Ancillary Assignment. Other administrative duties must be reflected in the Remarks column. 4. Daily Program Column is for teaching personnel only.</div>';
sf_signature([['Updated as of:', date('m/d/Y'), ''], ['Prepared by:', $school['head_name'], '(Signature of School Head over Printed Name)']]);
echo '</div>';
page_footer();
